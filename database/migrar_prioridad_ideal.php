<?php
/**
 * database/migrar_prioridad_ideal.php
 * Migración: agrega "Ideal" al catálogo de prioridades de postulaciones.
 *
 * SQLite no permite alterar un CHECK en una tabla existente. La migración
 * reconstruye la tabla dentro de una transacción, conserva todas las columnas,
 * datos y referencias de otras tablas, y deja un respaldo antes de empezar.
 *
 * Uso:
 *   php database/migrar_prioridad_ideal.php           # aplica la migración
 *   php database/migrar_prioridad_ideal.php --estado  # solo informa, no modifica
 *
 * Es idempotente: si el CHECK ya incluye "Ideal", no hace nada.
 */

require_once __DIR__ . '/../app/config.php';

$solo_informar = in_array('--estado', $argv ?? [], true);
$pdo = obtener_conexion();

$fila_tabla = $pdo->query("
    SELECT sql
    FROM sqlite_master
    WHERE type = 'table' AND name = 'postulaciones'
")->fetch(PDO::FETCH_ASSOC);

if (!$fila_tabla || empty($fila_tabla['sql'])) {
    fwrite(STDERR, "No existe la tabla postulaciones. Ejecuta primero database/init.php.\n");
    exit(1);
}

$sql_original = (string) $fila_tabla['sql'];
$ya_incluye_ideal = (bool) preg_match(
    "/prioridad\s+IN\s*\([^)]*'Ideal'[^)]*\)/i",
    $sql_original
);

if ($ya_incluye_ideal) {
    echo "La prioridad \"Ideal\" ya existe. No hay nada que migrar.\n";
} elseif ($solo_informar) {
    echo "Falta la prioridad \"Ideal\". Ejecuta el script sin --estado para migrar.\n";
} else {
    $respaldo = DB_PATH . '.bak-prioridad-ideal-' . date('Y-m-d-His');
    if (!copy(DB_PATH, $respaldo)) {
        fwrite(STDERR, "No se pudo crear el respaldo. Migración cancelada.\n");
        exit(1);
    }
    echo "Respaldo creado: {$respaldo}\n";

    // Cambiar el CHECK sin perder columnas futuras: reutiliza el CREATE TABLE
    // vigente y solo reemplaza el catálogo de prioridad y el nombre temporal.
    $sql_nueva = preg_replace(
        '/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?postulaciones/i',
        'CREATE TABLE postulaciones_nueva',
        $sql_original,
        1
    );
    $sql_nueva = preg_replace(
        "/prioridad\s+IN\s*\([^)]*\)/i",
        "prioridad IN ('Ideal', 'Alta', 'Media', 'Normal')",
        $sql_nueva,
        1
    );

    if (!$sql_nueva || $sql_nueva === $sql_original) {
        fwrite(STDERR, "No se pudo construir la nueva tabla. Migración cancelada.\n");
        exit(1);
    }

    $columnas = $pdo->query('PRAGMA table_info(postulaciones)')->fetchAll(PDO::FETCH_ASSOC);
    $nombres = array_map(static fn(array $col): string => '"' . str_replace('"', '""', $col['name']) . '"', $columnas);
    $lista_columnas = implode(', ', $nombres);

    $pdo->exec('PRAGMA foreign_keys = OFF');
    try {
        $pdo->beginTransaction();
        $pdo->exec($sql_nueva);
        $pdo->exec("INSERT INTO postulaciones_nueva ({$lista_columnas}) SELECT {$lista_columnas} FROM postulaciones");
        $pdo->exec('DROP TABLE postulaciones');
        $pdo->exec('ALTER TABLE postulaciones_nueva RENAME TO postulaciones');
        $pdo->commit();
        echo "Prioridad \"Ideal\" agregada. Datos y referencias conservados.\n";
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $pdo->exec('PRAGMA foreign_keys = ON');
        fwrite(STDERR, "Error al migrar; se revirtió la transacción: " . $e->getMessage() . "\n");
        exit(1);
    }
    $pdo->exec('PRAGMA foreign_keys = ON');
}

$conteo = $pdo->query('
    SELECT prioridad, COUNT(*) AS total
    FROM postulaciones
    GROUP BY prioridad
    ORDER BY CASE prioridad
        WHEN "Ideal" THEN 1
        WHEN "Alta" THEN 2
        WHEN "Media" THEN 3
        ELSE 4
    END
')->fetchAll(PDO::FETCH_KEY_PAIR);

foreach ($conteo as $prioridad => $total) {
    echo "  {$prioridad}: {$total}\n";
}
