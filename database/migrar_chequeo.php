<?php
/**
 * database/migrar_chequeo.php
 * Migración: crea la tabla "chequeos_empresa" (T1 de
 * odd/tasks/chequeo-empresa.md; S1, S3 y S4).
 *
 * Las bases creadas después de esta decisión ya traen la tabla si alguien
 * corre esta migración; este script existe para las bases anteriores y para
 * que la migración quede registrada en el repositorio.
 *
 * Uso:
 *   php database/migrar_chequeo.php           # aplica la migración
 *   php database/migrar_chequeo.php --estado  # solo informa, no modifica
 *
 * Es idempotente: usa CREATE TABLE IF NOT EXISTS y consulta sqlite_master
 * antes de crear, así que si la tabla ya existe no hace nada. Antes de
 * modificar la base crea un respaldo junto al archivo (mismo patrón que
 * migrar_about.php) y nunca borra datos: sólo agrega la tabla, sin tocar
 * postulaciones, seguimientos, recordatorios ni el resto.
 *
 * El chequeo guarda exactamente las cinco señales de la spec, cada una con
 * tres valores (`si`, `no`, `no_dice`), y una fila por postulación
 * (`UNIQUE`). El veredicto NO se guarda: se calcula al leer (S2), igual que
 * "Vencido" en postulaciones.
 *
 * La variable de entorno GESTOR_DB permite aplicarla a una base temporal, que
 * es lo que usan las pruebas: sin ella se trabaja sobre la base real.
 *
 * La creación vive en migrar_chequeo() y no en el cuerpo del script para que
 * las pruebas puedan correrla sobre una base temporal sin abrir la base real.
 * El cuerpo sólo se ejecuta cuando se invoca el archivo directamente
 * (php database/migrar_chequeo.php).
 */

require_once __DIR__ . '/../app/config.php';

/**
 * Comprueba si una tabla existe en la base.
 */
function existe_tabla_chequeo(PDO $pdo, string $tabla): bool {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = :tabla");
    $stmt->execute([':tabla' => $tabla]);
    return (int) $stmt->fetchColumn() > 0;
}

/**
 * Crea la tabla chequeos_empresa si falta.
 *
 * @return bool true si esta llamada creó la tabla, false si ya existía.
 */
function migrar_chequeo(PDO $pdo): bool {
    if (existe_tabla_chequeo($pdo, 'chequeos_empresa')) {
        return false;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS chequeos_empresa (
            id                INTEGER PRIMARY KEY AUTOINCREMENT,
            postulacion_id    INTEGER NOT NULL UNIQUE
                              REFERENCES postulaciones(id) ON DELETE CASCADE,
            planilla          TEXT    NOT NULL CHECK (planilla IN ('si','no','no_dice')),
            modalidad_real    TEXT    NOT NULL CHECK (modalidad_real IN ('si','no','no_dice')),
            sede_viable       TEXT    NOT NULL CHECK (sede_viable IN ('si','no','no_dice')),
            reputacion        TEXT    NOT NULL CHECK (reputacion IN ('si','no','no_dice')),
            sin_quejas_plata  TEXT    NOT NULL CHECK (sin_quejas_plata IN ('si','no','no_dice')),
            creada            TEXT    NOT NULL,
            actualizada       TEXT    NOT NULL
        )
    ");

    return true;
}

/**
 * Conexión y ruta del archivo que se va a migrar.
 *
 * @return array{0: PDO, 1: string} conexión y ruta absoluta o relativa del archivo.
 */
function conexion_migracion_chequeo(): array {
    $ruta = getenv('GESTOR_DB');
    if (is_string($ruta) && trim($ruta) !== '') {
        $ruta = trim($ruta);
        $pdo = new PDO('sqlite:' . $ruta);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');
        return [$pdo, $ruta];
    }
    return [obtener_conexion(), DB_PATH];
}

// Sólo se ejecuta el script cuando se invoca el archivo, no cuando otra página
// o una prueba lo incluye para usar la función de arriba.
if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $solo_informar = in_array('--estado', $argv, true);

    [$pdo, $ruta] = conexion_migracion_chequeo();

    if (existe_tabla_chequeo($pdo, 'chequeos_empresa')) {
        echo "La tabla \"chequeos_empresa\" ya existe. No hay nada que migrar.\n";
    } elseif ($solo_informar) {
        echo "Falta la tabla \"chequeos_empresa\".\n";
        echo "Ejecuta el script sin --estado para crearla.\n";
    } else {
        $respaldo = $ruta . '.bak-chequeo-' . date('Y-m-d-His');
        if (!is_file($ruta) || !copy($ruta, $respaldo)) {
            fwrite(STDERR, "No se pudo crear el respaldo. Migración cancelada.\n");
            exit(1);
        }
        echo "Respaldo creado: {$respaldo}\n";

        migrar_chequeo($pdo);
        echo "Tabla \"chequeos_empresa\" creada.\n";
    }

    // Conteo de control, para verificar el resultado de un vistazo.
    if (existe_tabla_chequeo($pdo, 'chequeos_empresa')) {
        $total = (int) $pdo->query('SELECT COUNT(*) FROM chequeos_empresa')->fetchColumn();
        echo "  chequeos registrados: {$total}\n";
    }
}
