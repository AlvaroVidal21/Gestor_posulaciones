<?php
/**
 * database/migrar_prioridad.php
 * Migración: agrega la columna "prioridad" a postulaciones (DEC-007).
 *
 * Las bases creadas después de esta decisión ya traen la columna desde
 * database/schema.sql. Este script existe para las bases anteriores y para
 * que la migración quede registrada en el repositorio.
 *
 * Uso:
 *   php database/migrar_prioridad.php           # aplica la migración
 *   php database/migrar_prioridad.php --estado  # solo informa, no modifica
 *
 * Es idempotente: si la columna ya existe, no hace nada.
 * Los registros existentes quedan en 'Normal', que es el valor por defecto.
 */

require_once __DIR__ . '/../app/config.php';

$solo_informar = in_array('--estado', $argv ?? [], true);

$pdo = obtener_conexion();

// PRAGMA table_info devuelve una fila por columna existente.
$columnas = $pdo->query('PRAGMA table_info(postulaciones)')->fetchAll(PDO::FETCH_COLUMN, 1);

if (in_array('prioridad', $columnas, true)) {
    echo "La columna \"prioridad\" ya existe. No hay nada que migrar.\n";
} elseif ($solo_informar) {
    echo "Falta la columna \"prioridad\". Ejecuta el script sin --estado para crearla.\n";
} else {
    $pdo->exec("
        ALTER TABLE postulaciones
        ADD COLUMN prioridad TEXT NOT NULL DEFAULT 'Normal'
        CHECK (prioridad IN ('Alta', 'Media', 'Normal'))
    ");
    echo "Columna \"prioridad\" agregada. Los registros anteriores quedaron en 'Normal'.\n";
}

// Conteo por prioridad, para verificar el resultado de un vistazo.
$conteo = $pdo->query('
    SELECT prioridad, COUNT(*) AS total
    FROM postulaciones
    GROUP BY prioridad
    ORDER BY prioridad
')->fetchAll(PDO::FETCH_KEY_PAIR);

foreach ($conteo as $prioridad => $total) {
    echo "  {$prioridad}: {$total}\n";
}
