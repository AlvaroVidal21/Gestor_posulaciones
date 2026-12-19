<?php
/**
 * database/migrar_cancelacion_recordatorio.php
 * Migración: agrega "motivo_cancelacion" a recordatorios (DEC-036).
 *
 * Uso:
 *   php database/migrar_cancelacion_recordatorio.php           # aplica la migración
 *   php database/migrar_cancelacion_recordatorio.php --estado  # solo informa, no modifica
 *
 * Es idempotente. Los recordatorios existentes quedan con NULL (no cancelados).
 */

require_once __DIR__ . '/../app/config.php';

$pdo = obtener_conexion();
$columnas = $pdo->query('PRAGMA table_info(recordatorios)')->fetchAll(PDO::FETCH_COLUMN, 1);

if (in_array('motivo_cancelacion', $columnas, true)) {
    echo "La columna \"motivo_cancelacion\" ya existe. No hay nada que migrar.\n";
} elseif (in_array('--estado', $argv ?? [], true)) {
    echo "Falta la columna \"motivo_cancelacion\". Ejecuta el script sin --estado para crearla.\n";
} else {
    $pdo->exec("ALTER TABLE recordatorios ADD COLUMN motivo_cancelacion TEXT
        CHECK (motivo_cancelacion IN ('no_sigo', 'plazo_vencido'))");
    echo "Columna \"motivo_cancelacion\" agregada.\n";
}
