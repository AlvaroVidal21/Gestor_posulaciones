<?php
/**
 * database/migrar_briefing.php
 * Migración: crea las tablas "briefings" y "personas_interes_mensajes" (T1 de
 * odd/tasks/brief-diario.md; DEC-016 en docs/05_decisiones.md).
 *
 * Las bases creadas después de esta decisión ya traen las dos tablas desde
 * database/schema.sql. Este script existe para las bases anteriores y para
 * que la migración quede registrada en el repositorio.
 *
 * Uso:
 *   php database/migrar_briefing.php           # aplica la migración
 *   php database/migrar_briefing.php --estado  # solo informa, no modifica
 *
 * Es idempotente: usa CREATE TABLE IF NOT EXISTS y consulta sqlite_master
 * antes de crear, así que si las tablas ya existen no hace nada. No toca
 * ninguna tabla existente: postulaciones, seguimientos, recordatorios,
 * acciones estratégicas, marca personal y personas de interés quedan como
 * están. Si la base es tan vieja que no tiene personas_interes, la crea
 * reutilizando migrar_personas_interes() porque los mensajes la referencian.
 *
 * La creación vive en migrar_briefing() y no en el cuerpo del script para que
 * las pruebas puedan correrla sobre una base temporal sin abrir la base real.
 * El cuerpo sólo se ejecuta cuando se invoca el archivo directamente
 * (php database/migrar_briefing.php).
 */

require_once __DIR__ . '/../app/config.php';
require_once __DIR__ . '/migrar_personas_interes.php';

/**
 * Comprueba si una tabla existe en la base.
 */
function existe_tabla_briefing(PDO $pdo, string $tabla): bool {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = :tabla");
    $stmt->execute([':tabla' => $tabla]);
    return (int) $stmt->fetchColumn() > 0;
}

/**
 * Crea las tablas del brief si faltan.
 *
 * @return array{personas_interes: bool, briefings: bool, personas_interes_mensajes: bool}
 *         true por cada tabla que esta llamada creó, false si ya existía.
 */
function migrar_briefing(PDO $pdo): array {
    $resultado = [
        'personas_interes'          => false,
        'briefings'                 => false,
        'personas_interes_mensajes' => false,
    ];

    // Los mensajes referencian personas_interes: en una base vieja, la tabla
    // de personas puede faltar y la FK quedaría apuntando a la nada.
    $resultado['personas_interes'] = migrar_personas_interes($pdo);

    if (!existe_tabla_briefing($pdo, 'briefings')) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS briefings (
                id              INTEGER PRIMARY KEY AUTOINCREMENT,
                fecha           TEXT    NOT NULL,
                periodo         TEXT    NOT NULL CHECK (periodo IN ('manana','noche')),
                estado          TEXT    NOT NULL DEFAULT 'pendiente'
                                CHECK (estado IN ('pendiente','en_curso','completo','parcial','error')),
                resumen         TEXT,
                datos_json      TEXT,
                fuentes_json    TEXT,
                error           TEXT,
                creada          TEXT    NOT NULL,
                actualizada     TEXT    NOT NULL,
                finalizada      TEXT,
                UNIQUE (fecha, periodo)
            )
        ");
        $resultado['briefings'] = true;
    }

    if (!existe_tabla_briefing($pdo, 'personas_interes_mensajes')) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS personas_interes_mensajes (
                id              INTEGER PRIMARY KEY AUTOINCREMENT,
                persona_id      INTEGER NOT NULL REFERENCES personas_interes(id) ON DELETE CASCADE,
                fecha           TEXT    NOT NULL,
                direccion       TEXT    NOT NULL CHECK (direccion IN ('enviado','recibido')),
                resumen         TEXT    NOT NULL,
                url_hilo        TEXT,
                sincronizado_en TEXT    NOT NULL,
                creada          TEXT    NOT NULL,
                clave           TEXT    NOT NULL UNIQUE
            )
        ");
        $resultado['personas_interes_mensajes'] = true;
    }

    return $resultado;
}

// Sólo se ejecuta el script cuando se invoca el archivo, no cuando otra
// página o una prueba lo incluye para usar la función de arriba.
if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $solo_informar = in_array('--estado', $argv, true);

    $pdo = obtener_conexion();

    $tablas = ['personas_interes', 'briefings', 'personas_interes_mensajes'];
    $faltantes = [];
    foreach ($tablas as $tabla) {
        if (!existe_tabla_briefing($pdo, $tabla)) {
            $faltantes[] = $tabla;
        }
    }

    if ($faltantes === []) {
        echo "Las tablas del brief ya existen. No hay nada que migrar.\n";
    } elseif ($solo_informar) {
        echo 'Faltan las tablas: ' . implode(', ', $faltantes) . ".\n";
        echo "Ejecuta el script sin --estado para crearlas.\n";
    } else {
        $resultado = migrar_briefing($pdo);
        if ($resultado['personas_interes']) {
            echo "Tabla \"personas_interes\" creada (la necesitan los mensajes).\n";
        }
        if ($resultado['briefings']) {
            echo "Tabla \"briefings\" creada.\n";
        }
        if ($resultado['personas_interes_mensajes']) {
            echo "Tabla \"personas_interes_mensajes\" creada.\n";
        }
    }

    // Conteo de control, para verificar el resultado de un vistazo. Sólo se
    // consultan las tablas que existen: en modo --estado puede faltar alguna.
    if (existe_tabla_briefing($pdo, 'briefings')) {
        $total = (int) $pdo->query('SELECT COUNT(*) FROM briefings')->fetchColumn();
        $ultimo = $pdo->query('
            SELECT fecha, periodo, estado FROM briefings
            ORDER BY fecha DESC,
                CASE periodo WHEN \'noche\' THEN 0 WHEN \'manana\' THEN 1 ELSE 2 END ASC,
                id DESC
            LIMIT 1
        ')->fetch();

        echo "  briefings: {$total}\n";
        if ($ultimo) {
            echo "  último: {$ultimo['fecha']} {$ultimo['periodo']} ({$ultimo['estado']})\n";
        }
    }
    if (existe_tabla_briefing($pdo, 'personas_interes_mensajes')) {
        $mensajes = (int) $pdo->query('SELECT COUNT(*) FROM personas_interes_mensajes')->fetchColumn();
        echo "  mensajes sincronizados: {$mensajes}\n";
    }
}
