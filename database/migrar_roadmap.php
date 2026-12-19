<?php
/**
 * database/migrar_roadmap.php
 * Migración: crea la tabla "roadmap_progreso" y asegura la columna
 * "subpuntos_json" en bases anteriores (DEC-021).
 *
 * Uso:
 *   php database/migrar_roadmap.php           # aplica la migración
 *   php database/migrar_roadmap.php --estado  # solo informa, no modifica
 *
 * Idempotente: no toca ninguna otra tabla ni pierde datos previos.
 */

require_once __DIR__ . '/../app/config.php';

function roadmap_tiene_columna_subpuntos(PDO $pdo): bool {
    $cols = $pdo->query('PRAGMA table_info(roadmap_progreso)')->fetchAll();
    foreach ($cols as $c) {
        if (($c['name'] ?? '') === 'subpuntos_json') {
            return true;
        }
    }
    return false;
}

function migrar_roadmap(PDO $pdo): bool {
    $existe = (int) $pdo->query("
        SELECT COUNT(*) FROM sqlite_master
        WHERE type = 'table' AND name = 'roadmap_progreso'
    ")->fetchColumn() > 0;

    if (!$existe) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS roadmap_progreso (
                hito_clave      TEXT    PRIMARY KEY,
                estado          TEXT    NOT NULL DEFAULT 'pendiente'
                                CHECK (estado IN ('pendiente','en_curso','dominado')),
                subpuntos_json  TEXT,
                notas           TEXT,
                actualizada     TEXT    NOT NULL
            )
        ");
        return true;
    }

    if (!roadmap_tiene_columna_subpuntos($pdo)) {
        $pdo->exec('ALTER TABLE roadmap_progreso ADD COLUMN subpuntos_json TEXT');
        return true;
    }

    return false;
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $solo_informar = in_array('--estado', $argv, true);
    $pdo = obtener_conexion();

    $existe = (int) $pdo->query("
        SELECT COUNT(*) FROM sqlite_master
        WHERE type = 'table' AND name = 'roadmap_progreso'
    ")->fetchColumn() > 0;

    $tiene_col = $existe && roadmap_tiene_columna_subpuntos($pdo);

    if ($existe && $tiene_col) {
        echo "La tabla \"roadmap_progreso\" ya está actualizada (incluye subpuntos_json). No hay nada que migrar.\n";
    } elseif ($solo_informar) {
        if (!$existe) {
            echo "Falta la tabla \"roadmap_progreso\".\n";
        } elseif (!$tiene_col) {
            echo "Falta la columna \"subpuntos_json\" en \"roadmap_progreso\".\n";
        }
        echo "Ejecuta el script sin --estado para migrar.\n";
    } elseif (migrar_roadmap($pdo)) {
        echo !$existe
            ? "Tabla \"roadmap_progreso\" creada.\n"
            : "Columna \"subpuntos_json\" agregada a \"roadmap_progreso\".\n";
    }

    if (($existe && $tiene_col) || !$solo_informar) {
        $total = (int) $pdo->query('SELECT COUNT(*) FROM roadmap_progreso')->fetchColumn();
        $dominados = (int) $pdo->query("SELECT COUNT(*) FROM roadmap_progreso WHERE estado = 'dominado'")->fetchColumn();
        echo "  hitos con registro: {$total}\n";
        echo "  dominados: {$dominados}\n";
    }
}
