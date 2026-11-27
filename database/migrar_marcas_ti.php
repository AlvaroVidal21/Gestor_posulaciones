<?php
/**
 * database/migrar_marcas_ti.php
 * Migración: agrega las columnas "es_practica" y "es_ti" (DEC-014).
 *
 * Las bases creadas después de esta decisión ya traen las columnas desde
 * database/schema.sql. Este script existe para las bases anteriores y para
 * que la migración quede registrada en el repositorio.
 *
 * Uso:
 *   php database/migrar_marcas_ti.php           # aplica la migración
 *   php database/migrar_marcas_ti.php --estado  # solo informa, no modifica
 *
 * Es idempotente: las columnas que ya existen no se vuelven a crear.
 * Los registros existentes quedan en 0 (sin marca), porque nadie las marcó.
 */

require_once __DIR__ . '/../app/config.php';

$solo_informar = in_array('--estado', $argv ?? [], true);

$pdo = obtener_conexion();

// PRAGMA table_info devuelve una fila por columna existente.
$columnas = $pdo->query('PRAGMA table_info(postulaciones)')->fetchAll(PDO::FETCH_COLUMN, 1);

$pendientes = array_values(array_diff(['es_practica', 'es_ti'], $columnas));

if (!$pendientes) {
    echo "Las columnas \"es_practica\" y \"es_ti\" ya existen. No hay nada que migrar.\n";
} elseif ($solo_informar) {
    echo 'Faltan las columnas: ' . implode(', ', $pendientes) . ".\n";
    echo "Ejecuta el script sin --estado para crearlas.\n";
} else {
    foreach ($pendientes as $columna) {
        $pdo->exec("
            ALTER TABLE postulaciones
            ADD COLUMN {$columna} INTEGER NOT NULL DEFAULT 0
            CHECK ({$columna} IN (0, 1))
        ");
        echo "Columna \"{$columna}\" agregada.\n";
    }
    echo "Los registros anteriores quedaron sin marca (0).\n";
}

// Conteo de marcas, para verificar el resultado de un vistazo.
$conteo = $pdo->query('
    SELECT
        SUM(es_practica) AS practicas,
        SUM(es_ti)       AS ti,
        SUM(CASE WHEN es_practica = 1 AND es_ti = 1 THEN 1 ELSE 0 END) AS ambas,
        COUNT(*)         AS total
    FROM postulaciones
')->fetch(PDO::FETCH_ASSOC);

echo "  prácticas: {$conteo['practicas']}\n";
echo "  TI: {$conteo['ti']}\n";
echo "  práctica y TI a la vez: {$conteo['ambas']}\n";
echo "  total de postulaciones: {$conteo['total']}\n";
