<?php
/**
 * database/migrar_recordatorios.php
 * Migración: crea la tabla "recordatorios" (DEC-008).
 *
 * Las bases creadas después de esta decisión ya traen la tabla desde
 * database/schema.sql. Este script existe para las bases anteriores y para
 * que la migración quede registrada en el repositorio.
 *
 * Uso:
 *   php database/migrar_recordatorios.php           # aplica la migración
 *   php database/migrar_recordatorios.php --estado  # solo informa, no modifica
 *
 * Es idempotente: usa CREATE TABLE IF NOT EXISTS, así que si la tabla ya
 * existe no hace nada. No toca ninguna tabla existente.
 */

require_once __DIR__ . '/../app/config.php';

$solo_informar = in_array('--estado', $argv ?? [], true);

$pdo = obtener_conexion();

$existe = $pdo->query("
    SELECT COUNT(*) FROM sqlite_master
    WHERE type = 'table' AND name = 'recordatorios'
")->fetchColumn();

if ($existe) {
    echo "La tabla \"recordatorios\" ya existe. No hay nada que migrar.\n";
} elseif ($solo_informar) {
    echo "Falta la tabla \"recordatorios\". Ejecuta el script sin --estado para crearla.\n";
} else {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS recordatorios (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            titulo          TEXT    NOT NULL,
            entidad         TEXT,
            puesto          TEXT,
            url             TEXT,
            fecha           TEXT    NOT NULL,
            postulacion_id  INTEGER REFERENCES postulaciones(id) ON DELETE SET NULL,
            notas           TEXT,
            hecho           INTEGER NOT NULL DEFAULT 0 CHECK (hecho IN (0, 1))
        )
    ");
    echo "Tabla \"recordatorios\" creada.\n";
}

// Conteo por estado calculado, para verificar el resultado de un vistazo.
// Sólo tiene sentido si la tabla existe (en modo --estado puede no existir).
if ($existe || !$solo_informar) {
    $total = (int) $pdo->query('SELECT COUNT(*) FROM recordatorios')->fetchColumn();
    $pendientes = (int) $pdo->query('SELECT COUNT(*) FROM recordatorios WHERE hecho = 0')->fetchColumn();
    $vencidos = (int) $pdo->query("
        SELECT COUNT(*) FROM recordatorios
        WHERE hecho = 0 AND fecha < date('now', 'localtime')
    ")->fetchColumn();

    echo "  total: {$total}\n";
    echo "  pendientes: {$pendientes}\n";
    echo "  vencidos sin marcar: {$vencidos}\n";
}
