<?php
/**
 * database/migrar_personas_interes.php
 * Migración: crea la tabla "personas_interes" (DEC-015).
 *
 * Las bases creadas después de esta decisión ya traen la tabla desde
 * database/schema.sql. Este script existe para las bases anteriores y para
 * que la migración quede registrada en el repositorio.
 *
 * Uso:
 *   php database/migrar_personas_interes.php           # aplica la migración
 *   php database/migrar_personas_interes.php --estado  # solo informa, no modifica
 *
 * Es idempotente: usa CREATE TABLE IF NOT EXISTS, así que si la tabla ya
 * existe no hace nada. No toca ninguna tabla existente: las postulaciones,
 * los seguimientos, los recordatorios y las acciones estratégicas quedan
 * como están.
 *
 * La creación vive en migrar_personas_interes() y no en el cuerpo del
 * script para que las pruebas puedan correrla sobre una base temporal sin
 * abrir la base real. El cuerpo sólo se ejecuta cuando se invoca el archivo
 * directamente (php database/migrar_personas_interes.php).
 */

require_once __DIR__ . '/../app/config.php';

/**
 * Crea la tabla "personas_interes" si falta.
 *
 * @return bool true si la creó, false si ya existía.
 */
function migrar_personas_interes(PDO $pdo): bool {
    $existe = (int) $pdo->query("
        SELECT COUNT(*) FROM sqlite_master
        WHERE type = 'table' AND name = 'personas_interes'
    ")->fetchColumn();

    if ($existe > 0) {
        return false;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS personas_interes (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            nombre          TEXT    NOT NULL,
            cargo           TEXT,
            empresa         TEXT,
            area            TEXT,
            linkedin_url    TEXT,
            prioridad       TEXT    NOT NULL DEFAULT 'Normal'
                            CHECK (prioridad IN ('Alta','Media','Normal')),
            estado          TEXT    NOT NULL DEFAULT 'pendiente'
                            CHECK (estado IN ('pendiente','contactada','respondio','recomendo','descartada')),
            notas           TEXT,
            creada          TEXT    NOT NULL,
            actualizada     TEXT    NOT NULL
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
        WHERE type = 'table' AND name = 'personas_interes'
    ")->fetchColumn() > 0;

    if ($existe) {
        echo "La tabla \"personas_interes\" ya existe. No hay nada que migrar.\n";
    } elseif ($solo_informar) {
        echo "Falta la tabla \"personas_interes\". Ejecuta el script sin --estado para crearla.\n";
    } elseif (migrar_personas_interes($pdo)) {
        echo "Tabla \"personas_interes\" creada.\n";
    }

    // Conteo por estado, para verificar el resultado de un vistazo. Sólo tiene
    // sentido si la tabla existe (en modo --estado puede no existir).
    if ($existe || !$solo_informar) {
        $total = (int) $pdo->query('SELECT COUNT(*) FROM personas_interes')->fetchColumn();
        $pendientes = (int) $pdo->query("
            SELECT COUNT(*) FROM personas_interes WHERE estado = 'pendiente'
        ")->fetchColumn();

        echo "  total: {$total}\n";
        echo "  pendientes: {$pendientes}\n";
    }
}
