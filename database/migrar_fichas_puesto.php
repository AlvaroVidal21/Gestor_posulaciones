<?php
/**
 * database/migrar_fichas_puesto.php
 * Migración: crea la tabla "fichas_puesto" (DEC-020).
 *
 * Uso:
 *   php database/migrar_fichas_puesto.php           # aplica la migración
 *   php database/migrar_fichas_puesto.php --estado  # solo informa, no modifica
 *
 * Idempotente: no toca tablas existentes ni modifica postulaciones.
 */

require_once __DIR__ . '/../app/config.php';

function migrar_fichas_puesto(PDO $pdo): bool {
    $existe = (int) $pdo->query("
        SELECT COUNT(*) FROM sqlite_master
        WHERE type = 'table' AND name = 'fichas_puesto'
    ")->fetchColumn();

    if ($existe > 0) {
        return false;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fichas_puesto (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            postulacion_id  INTEGER NOT NULL UNIQUE REFERENCES postulaciones(id) ON DELETE CASCADE,
            resumen_rol     TEXT,
            conceptos_clave TEXT,
            que_hacer       TEXT,
            preguntas_clave TEXT,
            generada_por    TEXT,
            creada          TEXT    NOT NULL,
            actualizada     TEXT    NOT NULL
        )
    ");

    return true;
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $solo_informar = in_array('--estado', $argv, true);
    $pdo = obtener_conexion();

    $existe = (int) $pdo->query("
        SELECT COUNT(*) FROM sqlite_master
        WHERE type = 'table' AND name = 'fichas_puesto'
    ")->fetchColumn() > 0;

    if ($existe) {
        echo "La tabla \"fichas_puesto\" ya existe. No hay nada que migrar.\n";
    } elseif ($solo_informar) {
        echo "Falta la tabla \"fichas_puesto\". Ejecuta el script sin --estado para crearla.\n";
    } elseif (migrar_fichas_puesto($pdo)) {
        echo "Tabla \"fichas_puesto\" creada.\n";
    }

    if ($existe || !$solo_informar) {
        $total = (int) $pdo->query('SELECT COUNT(*) FROM fichas_puesto')->fetchColumn();
        echo "  fichas: {$total}\n";
    }
}
