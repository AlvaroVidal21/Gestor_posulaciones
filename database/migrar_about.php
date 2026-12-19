<?php
/**
 * database/migrar_about.php
 * Migración: crea la tabla "empresas_about" y su índice (T2 de
 * odd/tasks/about-empresas.md; S1, S4, S6, S7).
 *
 * Las bases creadas después de esta decisión ya traen la tabla desde
 * database/schema.sql. Este script existe para las bases anteriores y para que
 * la migración quede registrada en el repositorio.
 *
 * Uso:
 *   php database/migrar_about.php           # aplica la migración
 *   php database/migrar_about.php --estado  # solo informa, no modifica
 *
 * Es idempotente: usa CREATE TABLE IF NOT EXISTS y consulta sqlite_master
 * antes de crear, así que si la tabla ya existe no hace nada. Antes de
 * modificar la base crea un respaldo junto al archivo (mismo patrón que
 * migrar_prioridad_ideal.php) y nunca borra datos: sólo agrega la tabla y el
 * índice, sin tocar postulaciones, seguimientos, recordatorios ni el resto.
 *
 * La variable de entorno GESTOR_DB permite aplicarla a una base temporal, que
 * es lo que usan las pruebas: sin ella se trabaja sobre la base real.
 *
 * La creación vive en migrar_about() y no en el cuerpo del script para que las
 * pruebas puedan correrla sobre una base temporal sin abrir la base real. El
 * cuerpo sólo se ejecuta cuando se invoca el archivo directamente
 * (php database/migrar_about.php).
 */

require_once __DIR__ . '/../app/config.php';

/**
 * Comprueba si una tabla existe en la base.
 */
function existe_tabla_about(PDO $pdo, string $tabla): bool {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = :tabla");
    $stmt->execute([':tabla' => $tabla]);
    return (int) $stmt->fetchColumn() > 0;
}

/**
 * Crea la tabla empresas_about y su índice si faltan.
 *
 * @return bool true si esta llamada creó la tabla, false si ya existía.
 */
function migrar_about(PDO $pdo): bool {
    if (existe_tabla_about($pdo, 'empresas_about')) {
        return false;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS empresas_about (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            postulacion_id  INTEGER REFERENCES postulaciones(id) ON DELETE SET NULL,
            empresa_clave   TEXT    NOT NULL,
            empresa_texto   TEXT    NOT NULL,
            puesto          TEXT    NOT NULL DEFAULT '',
            alcance         TEXT    NOT NULL CHECK (alcance IN ('empresa','empresa_puesto')),
            profundidad     TEXT    NOT NULL CHECK (profundidad IN ('rapida','profunda')),
            prioridad       TEXT    NOT NULL CHECK (prioridad IN ('Alta','Ideal')),
            version         INTEGER NOT NULL,
            estado          TEXT    NOT NULL CHECK (estado IN ('en_curso','completo','parcial','error')),
            contenido_md    TEXT,
            datos_json      TEXT,
            fuentes_json    TEXT,
            modelo          TEXT,
            error           TEXT,
            creada          TEXT    NOT NULL,
            actualizada     TEXT    NOT NULL,
            finalizada      TEXT,
            UNIQUE (empresa_clave, puesto, version)
        )
    ");
    $pdo->exec("
        CREATE INDEX IF NOT EXISTS idx_empresas_about_clave
            ON empresas_about (empresa_clave, puesto, version DESC)
    ");

    return true;
}

/**
 * Conexión y ruta del archivo que se va a migrar.
 *
 * @return array{0: PDO, 1: string} conexión y ruta absoluta o relativa del archivo.
 */
function conexion_migracion_about(): array {
    $ruta = getenv('GESTOR_DB');
    if (is_string($ruta) && trim($ruta) !== '') {
        $ruta = trim($ruta);
        $pdo = new PDO('sqlite:' . $ruta);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');
        return [$pdo, $ruta];
    }
    return [obtener_conexion(), DB_PATH];
}

// Sólo se ejecuta el script cuando se invoca el archivo, no cuando otra página
// o una prueba lo incluye para usar la función de arriba.
if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $solo_informar = in_array('--estado', $argv, true);

    [$pdo, $ruta] = conexion_migracion_about();

    if (existe_tabla_about($pdo, 'empresas_about')) {
        echo "La tabla \"empresas_about\" ya existe. No hay nada que migrar.\n";
    } elseif ($solo_informar) {
        echo "Falta la tabla \"empresas_about\".\n";
        echo "Ejecuta el script sin --estado para crearla.\n";
    } else {
        $respaldo = $ruta . '.bak-about-' . date('Y-m-d-His');
        if (!is_file($ruta) || !copy($ruta, $respaldo)) {
            fwrite(STDERR, "No se pudo crear el respaldo. Migración cancelada.\n");
            exit(1);
        }
        echo "Respaldo creado: {$respaldo}\n";

        migrar_about($pdo);
        echo "Tabla \"empresas_about\" creada con su índice.\n";
    }

    // Conteo de control, para verificar el resultado de un vistazo.
    if (existe_tabla_about($pdo, 'empresas_about')) {
        $total = (int) $pdo->query('SELECT COUNT(*) FROM empresas_about')->fetchColumn();
        echo "  abouts registrados: {$total}\n";
    }
}
