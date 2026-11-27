<?php
/**
 * database/migrar_hora_recordatorio.php
 * Migración: agrega la columna "hora" a recordatorios (DEC-009).
 *
 * Las bases creadas después de esta decisión ya traen la columna desde
 * database/schema.sql. Este script existe para las bases anteriores y para
 * que la migración quede registrada en el repositorio.
 *
 * Uso:
 *   php database/migrar_hora_recordatorio.php           # aplica la migración
 *   php database/migrar_hora_recordatorio.php --estado  # solo informa, no modifica
 *
 * Es idempotente: si la columna ya existe, no hace nada.
 * Los registros existentes quedan con hora NULL, es decir, de todo el día:
 * la hora original nunca se registró y no se puede reconstruir.
 */

require_once __DIR__ . '/../app/config.php';

$solo_informar = in_array('--estado', $argv ?? [], true);

$pdo = obtener_conexion();

// PRAGMA table_info devuelve una fila por columna existente.
$columnas = $pdo->query('PRAGMA table_info(recordatorios)')->fetchAll(PDO::FETCH_COLUMN, 1);

if (in_array('hora', $columnas, true)) {
    echo "La columna \"hora\" ya existe. No hay nada que migrar.\n";
} elseif ($solo_informar) {
    echo "Falta la columna \"hora\". Ejecuta el script sin --estado para crearla.\n";
} else {
    // Formato HH:MM (24 h); NULL significa recordatorio de todo el día.
    $pdo->exec('ALTER TABLE recordatorios ADD COLUMN hora TEXT');
    echo "Columna \"hora\" agregada. Los recordatorios anteriores quedaron sin hora (todo el día).\n";
}

// Conteo para verificar el resultado de un vistazo, sólo si la columna existe.
if (in_array('hora', $pdo->query('PRAGMA table_info(recordatorios)')->fetchAll(PDO::FETCH_COLUMN, 1), true)) {
    $total = (int) $pdo->query('SELECT COUNT(*) FROM recordatorios')->fetchColumn();
    $con_hora = (int) $pdo->query('SELECT COUNT(*) FROM recordatorios WHERE hora IS NOT NULL')->fetchColumn();
    echo "  Recordatorios con hora: {$con_hora} de {$total}\n";
}
