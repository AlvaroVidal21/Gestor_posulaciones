<?php
/**
 * database/migrar_hora.php
 * Normaliza las fechas de las postulaciones al formato "YYYY-MM-DD HH:MM".
 *
 * Ejecución: php database/migrar_hora.php
 *
 * Por qué existe este script:
 * Antes las fechas se guardaban solo como "YYYY-MM-DD" y la hora se perdía.
 * La hora no se puede reconstruir, así que los registros antiguos conservan
 * su fecha y reciben "00:00" como hora. La migración es idempotente: si se
 * ejecuta dos veces no cambia nada, porque los valores ya migrados tienen hora.
 *
 * Hacer una copia del archivo .sqlite antes de ejecutarlo.
 */

require_once __DIR__ . '/../app/postulacion.php';

// Patrones de lo que se considera una fecha sin hora o con hora
const PATRON_SIN_HORA = '/^\d{4}-\d{2}-\d{2}$/';

try {
    $pdo = obtener_conexion();
} catch (PDOException $e) {
    echo "Error al abrir la base de datos: " . $e->getMessage() . "\n";
    exit(1);
}

$filas = $pdo->query('SELECT id, fecha_postulacion, fecha_ultima_actualizacion FROM postulaciones ORDER BY id')->fetchAll();

if ($filas === []) {
    echo "No hay postulaciones para migrar.\n";
    exit(0);
}

/**
 * Devuelve la fecha normalizada a "YYYY-MM-DD HH:MM".
 *
 * Las fechas sin hora conservan su día y reciben "00:00" porque
 * la hora original nunca se registró.
 *
 * @return string|null Fecha normalizada, o null si no se pudo interpretar
 */
function normalizar_para_migrar(string $fecha): ?string
{
    if (preg_match(PATRON_SIN_HORA, $fecha) === 1) {
        return $fecha . ' 00:00';
    }

    $normalizada = normalizar_fecha_hora($fecha);

    return $normalizada === '' ? null : $normalizada;
}

$stmt = $pdo->prepare('
    UPDATE postulaciones
    SET fecha_postulacion = :fecha_postulacion,
        fecha_ultima_actualizacion = :fecha_ultima_actualizacion
    WHERE id = :id
');

$migradas = 0;
$sin_cambios = 0;
$ilegibles = 0;

try {
    $pdo->beginTransaction();

    foreach ($filas as $fila) {
        $fecha_postulacion = normalizar_para_migrar((string) $fila['fecha_postulacion']);
        $fecha_actualizacion = normalizar_para_migrar((string) $fila['fecha_ultima_actualizacion']);

        if ($fecha_postulacion === null || $fecha_actualizacion === null) {
            $ilegibles++;
            echo "Aviso: postulación {$fila['id']} tiene una fecha ilegible y no se tocó.\n";
            continue;
        }

        if ($fecha_postulacion === $fila['fecha_postulacion']
            && $fecha_actualizacion === $fila['fecha_ultima_actualizacion']) {
            $sin_cambios++;
            continue;
        }

        $stmt->execute([
            ':id' => $fila['id'],
            ':fecha_postulacion' => $fecha_postulacion,
            ':fecha_ultima_actualizacion' => $fecha_actualizacion,
        ]);
        $migradas++;
    }

    $pdo->commit();
} catch (PDOException $e) {
    $pdo->rollBack();
    echo "Error al migrar, no se guardó ningún cambio: " . $e->getMessage() . "\n";
    exit(1);
}

echo "Postulaciones migradas: {$migradas}\n";
echo "Ya estaban en fecha y hora: {$sin_cambios}\n";
if ($ilegibles > 0) {
    echo "Postulaciones con fecha ilegible: {$ilegibles}\n";
}
echo "Archivo: " . DB_PATH . "\n";
