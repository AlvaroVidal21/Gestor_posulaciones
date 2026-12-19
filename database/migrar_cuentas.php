<?php
/**
 * database/migrar_cuentas.php
 * Migración: crea las tablas "cuentas" y "boveda_config"
 * (DEC-022 en docs/05_decisiones.md; ver app/boveda.php).
 *
 * Uso:
 *   php database/migrar_cuentas.php           # aplica la migración
 *   php database/migrar_cuentas.php --estado  # solo informa, no modifica
 *
 * Es idempotente: consulta sqlite_master antes de crear y usa
 * CREATE TABLE IF NOT EXISTS, así que si las tablas ya existen no hace nada.
 * No toca ninguna tabla existente: postulaciones, seguimientos, recordatorios,
 * briefings, abouts, marca personal, personas de interés, fichas, roadmap,
 * acciones y órdenes asistidas quedan como están.
 *
 * La creación vive en migrar_cuentas() y no en el cuerpo del script para que
 * las pruebas puedan correrla sobre una base temporal sin abrir la base real.
 * El cuerpo sólo se ejecuta cuando se invoca el archivo directamente
 * (php database/migrar_cuentas.php).
 */

require_once __DIR__ . '/../app/config.php';

/**
 * Comprueba si una tabla existe en la base.
 *
 * @param PDO $pdo Conexión a la base
 * @param string $tabla Nombre de la tabla
 * @return bool true si la tabla existe
 */
function existe_tabla_cuentas(PDO $pdo, string $tabla): bool {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = :tabla");
    $stmt->execute([':tabla' => $tabla]);

    return (int) $stmt->fetchColumn() > 0;
}

/**
 * Crea las tablas de la bóveda si faltan.
 *
 * "cuentas" guarda un acceso por portal y usuario. La contraseña nunca se
 * guarda en claro: `secreto_cifrado`, `iv` y `tag` son el resultado de
 * AES-256-GCM con un nonce aleatorio por registro y la llave derivada de la
 * frase maestra (ver app/boveda.php). "boveda_config" guarda la sal de
 * PBKDF2, el número de iteraciones y un verificador cifrado que permite saber
 * si la frase maestra ingresada es la misma sin almacenarla.
 *
 * @param PDO $pdo Conexión a la base
 * @return bool true si esta llamada creó alguna tabla, false si ya existían
 */
function migrar_cuentas(PDO $pdo): bool {
    $creado = false;

    if (!existe_tabla_cuentas($pdo, 'cuentas')) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS cuentas (
                id             INTEGER PRIMARY KEY AUTOINCREMENT,
                portal         TEXT NOT NULL,
                url            TEXT,
                usuario        TEXT NOT NULL,
                notas          TEXT,
                secreto_cifrado BLOB,
                iv             BLOB,
                tag            BLOB,
                creada         TEXT NOT NULL,
                actualizada    TEXT NOT NULL,
                UNIQUE (portal, usuario)
            )
        ");
        $creado = true;
    }

    if (!existe_tabla_cuentas($pdo, 'boveda_config')) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS boveda_config (
                id          INTEGER PRIMARY KEY CHECK (id = 1),
                sal         TEXT    NOT NULL,
                verificador TEXT    NOT NULL,
                iteraciones INTEGER NOT NULL,
                creada      TEXT    NOT NULL
            )
        ");
        $creado = true;
    }

    return $creado;
}

// Sólo se ejecuta el script cuando se invoca el archivo, no cuando otra página
// o una prueba lo incluye para usar la función de arriba.
if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $solo_informar = in_array('--estado', $argv, true);

    try {
        $pdo = obtener_conexion();
    } catch (PDOException $e) {
        echo "Error al abrir la base de datos: " . $e->getMessage() . "\n";
        exit(1);
    }

    $existe_cuentas = existe_tabla_cuentas($pdo, 'cuentas');
    $existe_config = existe_tabla_cuentas($pdo, 'boveda_config');

    if ($existe_cuentas && $existe_config) {
        echo "Las tablas \"cuentas\" y \"boveda_config\" ya existen. No hay nada que migrar.\n";
    } elseif ($solo_informar) {
        echo 'Faltan tablas: ' . ($existe_cuentas ? '' : 'cuentas ') . ($existe_config ? '' : 'boveda_config') . "\n";
        echo "Ejecuta el script sin --estado para crearlas.\n";
    } elseif (migrar_cuentas($pdo)) {
        echo "Tablas de la bóveda creadas.\n";
    }

    // Conteo de control, para verificar el resultado de un vistazo.
    if (existe_tabla_cuentas($pdo, 'cuentas') && existe_tabla_cuentas($pdo, 'boveda_config')) {
        $total = (int) $pdo->query('SELECT COUNT(*) FROM cuentas')->fetchColumn();
        echo "  cuentas guardadas: {$total}\n";
        echo '  configuración de la bóveda: ' . (int) $pdo->query('SELECT COUNT(*) FROM boveda_config')->fetchColumn() . "\n";
    }

    echo "Archivo: " . DB_PATH . "\n";
}
