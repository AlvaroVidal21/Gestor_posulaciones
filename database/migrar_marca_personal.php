<?php
/**
 * database/migrar_marca_personal.php
 * Migración: crea las tablas "temas_marca" y "piezas_marca" (DEC-015).
 *
 * Las bases creadas después de esta decisión ya traen ambas tablas desde
 * database/schema.sql. Este script existe para las bases anteriores y para
 * que la migración quede registrada en el repositorio.
 *
 * Uso:
 *   php database/migrar_marca_personal.php           # aplica la migración
 *   php database/migrar_marca_personal.php --estado  # solo informa, no modifica
 *
 * Es idempotente: usa CREATE TABLE IF NOT EXISTS, así que si las tablas ya
 * existen no hace nada. No toca ninguna tabla existente.
 */

require_once __DIR__ . '/../app/config.php';

/**
 * Comprueba si una tabla existe en la base SQLite.
 */
function tabla_marca_existe(PDO $pdo, string $nombre): bool {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM sqlite_master
        WHERE type = 'table' AND name = :nombre
    ");
    $stmt->execute([':nombre' => $nombre]);
    return (int) $stmt->fetchColumn() > 0;
}

/**
 * Crea las tablas "temas_marca" y "piezas_marca" si faltan.
 *
 * @return array{temas_creada: bool, piezas_creada: bool}
 */
function migrar_marca_personal(PDO $pdo): array {
    $temas_existia = tabla_marca_existe($pdo, 'temas_marca');
    $piezas_existia = tabla_marca_existe($pdo, 'piezas_marca');

    if (!$temas_existia) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS temas_marca (
                id              INTEGER PRIMARY KEY AUTOINCREMENT,
                titulo          TEXT    NOT NULL,
                storytelling    TEXT    NOT NULL DEFAULT 'estado_a_privado'
                                CHECK (storytelling IN ('estado_a_privado','practicas','transversal')),
                idea            TEXT,
                angulo          TEXT,
                estado          TEXT    NOT NULL DEFAULT 'idea'
                                CHECK (estado IN ('idea','en_curso','archivado')),
                creada          TEXT    NOT NULL,
                actualizada     TEXT    NOT NULL
            )
        ");
    }

    if (!$piezas_existia) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS piezas_marca (
                id              INTEGER PRIMARY KEY AUTOINCREMENT,
                tema_id         INTEGER NOT NULL REFERENCES temas_marca(id) ON DELETE CASCADE,
                red             TEXT    NOT NULL
                                CHECK (red IN ('x','linkedin','tiktok')),
                formato         TEXT    NOT NULL DEFAULT 'post'
                                CHECK (formato IN ('post','hilo','guion_video')),
                borrador        TEXT,
                imagen_tipo     TEXT    NOT NULL DEFAULT 'ninguna'
                                CHECK (imagen_tipo IN ('ninguna','captura','pinterest','generada')),
                imagen_ref      TEXT,
                estado          TEXT    NOT NULL DEFAULT 'borrador'
                                CHECK (estado IN ('borrador','aprobado','publicado','descartado')),
                url_publicada   TEXT,
                publicada_en    TEXT,
                notas           TEXT,
                creada          TEXT    NOT NULL,
                actualizada     TEXT    NOT NULL
            )
        ");
    }

    return [
        'temas_creada'  => !$temas_existia,
        'piezas_creada' => !$piezas_existia,
    ];
}

// Sólo se ejecuta el script cuando se invoca el archivo directamente.
if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $solo_informar = in_array('--estado', $argv, true);
    $pdo = obtener_conexion();

    $temas_existe = tabla_marca_existe($pdo, 'temas_marca');
    $piezas_existe = tabla_marca_existe($pdo, 'piezas_marca');

    if ($temas_existe && $piezas_existe) {
        echo "Las tablas \"temas_marca\" y \"piezas_marca\" ya existen. No hay nada que migrar.\n";
    } elseif ($solo_informar) {
        if (!$temas_existe) {
            echo "Falta la tabla \"temas_marca\".\n";
        }
        if (!$piezas_existe) {
            echo "Falta la tabla \"piezas_marca\".\n";
        }
        echo "Ejecuta el script sin --estado para crearlas.\n";
    } else {
        $resultado = migrar_marca_personal($pdo);
        if ($resultado['temas_creada']) {
            echo "Tabla \"temas_marca\" creada.\n";
        }
        if ($resultado['piezas_creada']) {
            echo "Tabla \"piezas_marca\" creada.\n";
        }
    }

    if (($temas_existe && $piezas_existe) || !$solo_informar) {
        $total_temas = (int) $pdo->query('SELECT COUNT(*) FROM temas_marca')->fetchColumn();
        $total_piezas = (int) $pdo->query('SELECT COUNT(*) FROM piezas_marca')->fetchColumn();
        $aprobadas = (int) $pdo->query("SELECT COUNT(*) FROM piezas_marca WHERE estado = 'aprobado'")->fetchColumn();
        echo "  temas: {$total_temas}\n";
        echo "  piezas: {$total_piezas}\n";
        echo "  aprobadas: {$aprobadas}\n";
    }
}
