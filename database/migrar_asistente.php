<?php
/**
 * database/migrar_asistente.php
 * Migración: crea la tabla "postulaciones_asistidas" (DEC-019 en
 * docs/05_decisiones.md; Regla 13 en docs/02_reglas_negocio.md).
 *
 * Uso:
 *   php database/migrar_asistente.php           # aplica la migración
 *   php database/migrar_asistente.php --estado  # solo informa, no modifica
 *
 * Es idempotente: consulta sqlite_master antes de crear y usa
 * CREATE TABLE IF NOT EXISTS, así que si la tabla ya existe no hace nada.
 * No toca ninguna tabla existente: postulaciones, seguimientos, recordatorios,
 * briefings, abouts, marca personal y personas de interés quedan como están.
 *
 * La creación vive en migrar_asistente() y no en el cuerpo del script para que
 * las pruebas puedan correrla sobre una copia temporal sin abrir la base real.
 * El cuerpo sólo se ejecuta cuando se invoca el archivo directamente
 * (php database/migrar_asistente.php).
 */

require_once __DIR__ . '/../app/config.php';

/**
 * Comprueba si una tabla existe en la base.
 *
 * @param PDO $pdo Conexión a la base
 * @param string $tabla Nombre de la tabla
 * @return bool true si la tabla existe
 */
function existe_tabla_asistente(PDO $pdo, string $tabla): bool {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = :tabla");
    $stmt->execute([':tabla' => $tabla]);

    return (int) $stmt->fetchColumn() > 0;
}

/**
 * Crea la tabla de órdenes asistidas si falta.
 *
 * La tabla guarda una orden de trabajo por vacante, no la postulación: la
 * postulación se crea recién cuando el humano confirma el envío. Por eso
 * `postulacion_id` es opcional y se pone en nulo si la postulación se borra.
 *
 * @param PDO $pdo Conexión a la base
 * @return bool true si esta llamada creó la tabla, false si ya existía
 */
function migrar_asistente(PDO $pdo): bool {
    if (existe_tabla_asistente($pdo, 'postulaciones_asistidas')) {
        return false;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS postulaciones_asistidas (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            vacante_id      TEXT,
            url             TEXT    NOT NULL,
            empresa         TEXT    NOT NULL,
            puesto          TEXT    NOT NULL,
            plataforma      TEXT,
            estado          TEXT    NOT NULL DEFAULT 'pendiente'
                            CHECK (estado IN ('pendiente','en_curso','enviada','fallida','descartada')),
            respuestas_json TEXT,
            notas           TEXT,
            postulacion_id  INTEGER REFERENCES postulaciones(id) ON DELETE SET NULL,
            creada          TEXT    NOT NULL,
            actualizada     TEXT    NOT NULL,
            UNIQUE (url)
        )
    ");

    return true;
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

    $existe = existe_tabla_asistente($pdo, 'postulaciones_asistidas');

    if ($existe) {
        echo "La tabla \"postulaciones_asistidas\" ya existe. No hay nada que migrar.\n";
    } elseif ($solo_informar) {
        echo "Falta la tabla: postulaciones_asistidas.\n";
        echo "Ejecuta el script sin --estado para crearla.\n";
    } elseif (migrar_asistente($pdo)) {
        echo "Tabla \"postulaciones_asistidas\" creada.\n";
    }

    // Conteo de control, para verificar el resultado de un vistazo.
    if (existe_tabla_asistente($pdo, 'postulaciones_asistidas')) {
        $total = (int) $pdo->query('SELECT COUNT(*) FROM postulaciones_asistidas')->fetchColumn();
        $pendientes = (int) $pdo->query("SELECT COUNT(*) FROM postulaciones_asistidas WHERE estado = 'pendiente'")->fetchColumn();
        echo "  órdenes: {$total}\n";
        echo "  pendientes: {$pendientes}\n";
    }

    echo "Archivo: " . DB_PATH . "\n";
}
