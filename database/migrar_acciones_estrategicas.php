<?php
/**
 * database/migrar_acciones_estrategicas.php
 * Migración: crea la tabla "acciones_estrategicas" (DEC-013).
 *
 * Las bases creadas después de esta decisión ya traen la tabla desde
 * database/schema.sql. Este script existe para las bases anteriores y para
 * que la migración quede registrada en el repositorio.
 *
 * Uso:
 *   php database/migrar_acciones_estrategicas.php           # aplica la migración
 *   php database/migrar_acciones_estrategicas.php --estado  # solo informa, no modifica
 *
 * Es idempotente: usa CREATE TABLE IF NOT EXISTS, así que si la tabla ya
 * existe no hace nada. No toca ninguna tabla existente: las postulaciones,
 * los seguimientos y los recordatorios quedan como están.
 *
 * La creación vive en migrar_acciones_estrategicas() y no en el cuerpo del
 * script para que las pruebas puedan correrla sobre una base temporal sin
 * abrir la base real. El cuerpo sólo se ejecuta cuando se invoca el archivo
 * directamente (php database/migrar_acciones_estrategicas.php).
 */

require_once __DIR__ . '/../app/config.php';

/**
 * Crea la tabla "acciones_estrategicas" si falta.
 *
 * @return bool true si la creó, false si ya existía.
 */
function migrar_acciones_estrategicas(PDO $pdo): bool {
    $existe = (int) $pdo->query("
        SELECT COUNT(*) FROM sqlite_master
        WHERE type = 'table' AND name = 'acciones_estrategicas'
    ")->fetchColumn();

    if ($existe > 0) {
        return false;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS acciones_estrategicas (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            titulo          TEXT    NOT NULL,
            detalle         TEXT,
            categoria       TEXT    NOT NULL DEFAULT 'certificacion'
                            CHECK (categoria IN ('certificacion','formacion','experiencia','red','documento','otro')),
            frente          TEXT    NOT NULL DEFAULT 'transversal'
                            CHECK (frente IN ('banca_finanzas','datos_desarrollo','sector_publico','mineria','transversal')),
            estado          TEXT    NOT NULL DEFAULT 'pendiente'
                            CHECK (estado IN ('pendiente','en_curso','hecha','descartada')),
            prioridad       TEXT    NOT NULL DEFAULT 'Media'
                            CHECK (prioridad IN ('Alta','Media','Normal')),
            fecha_objetivo  TEXT,
            enlace          TEXT,
            notas           TEXT,
            creada          TEXT    NOT NULL,
            actualizada     TEXT    NOT NULL,
            completada      TEXT
        )
    ");

    return true;
}

// Sólo se ejecuta el script cuando se invoca el archivo, no cuando otra
// página o una prueba lo incluye para usar la función de arriba.
if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $solo_informar = in_array('--estado', $argv, true);

    $pdo = obtener_conexion();

    $existe = (int) $pdo->query("
        SELECT COUNT(*) FROM sqlite_master
        WHERE type = 'table' AND name = 'acciones_estrategicas'
    ")->fetchColumn() > 0;

    if ($existe) {
        echo "La tabla \"acciones_estrategicas\" ya existe. No hay nada que migrar.\n";
    } elseif ($solo_informar) {
        echo "Falta la tabla \"acciones_estrategicas\". Ejecuta el script sin --estado para crearla.\n";
    } elseif (migrar_acciones_estrategicas($pdo)) {
        echo "Tabla \"acciones_estrategicas\" creada.\n";
    }

    // Conteo por estado, para verificar el resultado de un vistazo. Sólo tiene
    // sentido si la tabla existe (en modo --estado puede no existir).
    if ($existe || !$solo_informar) {
        $total = (int) $pdo->query('SELECT COUNT(*) FROM acciones_estrategicas')->fetchColumn();
        $abiertas = (int) $pdo->query("
            SELECT COUNT(*) FROM acciones_estrategicas
            WHERE estado IN ('pendiente','en_curso')
        ")->fetchColumn();

        echo "  total: {$total}\n";
        echo "  abiertas: {$abiertas}\n";
    }
}
