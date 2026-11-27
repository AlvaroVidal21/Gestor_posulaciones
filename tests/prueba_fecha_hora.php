<?php
/**
 * tests/prueba_fecha_hora.php
 * Comprueba que las postulaciones guarden y muestren fecha y hora (S1, DEC-005).
 *
 * Ejecución: php tests/prueba_fecha_hora.php
 *
 * Cubre:
 * - Interpretación y normalización de las fechas que llegan del formulario.
 * - Formato de los valores que se guardan en la base de datos.
 * - Formato de los valores que se muestran en la interfaz.
 * - Regla de vencimiento (más de 15 días) con fecha y hora.
 * - Invariante de datos guardados: toda fecha almacenada incluye la hora.
 * - Idempotencia de database/migrar_hora.php, siempre sobre una copia temporal.
 *
 * No modifica la base de datos real: la lee en modo sólo lectura.
 */

require_once __DIR__ . '/../app/postulacion.php';

$fallos = 0;
$total = 0;

/**
 * Compara el valor obtenido con el esperado y acumula el resultado.
 */
function igual(string $etiqueta, $esperado, $obtenido): void
{
    global $fallos, $total;
    $total++;

    if ($esperado === $obtenido) {
        return;
    }

    $fallos++;
    echo "FALLA {$etiqueta}: esperado=" . var_export($esperado, true)
        . " obtenido=" . var_export($obtenido, true) . "\n";
}

// --- Normalización de lo que llega del formulario ---
igual('normalizar datetime-local', '2026-06-16 14:30', normalizar_fecha_hora('2026-06-16T14:30'));
igual('normalizar con espacio', '2026-06-16 14:30', normalizar_fecha_hora('2026-06-16 14:30'));
igual('normalizar sólo fecha', '2026-06-16 00:00', normalizar_fecha_hora('2026-06-16'));
igual('normalizar con segundos', '2026-06-16 14:30', normalizar_fecha_hora('2026-06-16T14:30:59'));
igual('normalizar 31 de febrero', '', normalizar_fecha_hora('2026-02-31T10:00'));
igual('normalizar texto', '', normalizar_fecha_hora('texto basura'));
igual('normalizar vacío', '', normalizar_fecha_hora(''));

// --- Formatos de presentación ---
igual('mostrar con hora', '16 jun 2026 · 14:30', formatear_fecha_hora('2026-06-16 14:30'));
igual('mostrar registro antiguo', '16 jun 2026 · 00:00', formatear_fecha_hora('2026-06-16'));
igual('mostrar sólo fecha', '16 jun 2026', formatear_fecha_corta('2026-06-16 14:30'));
igual('valor para el input', '2026-06-16T14:30', valor_para_input_fecha_hora('2026-06-16 14:30'));
igual('valor para el input antiguo', '2026-06-16T00:00', valor_para_input_fecha_hora('2026-06-16'));
igual('valor para el input inválido', '', valor_para_input_fecha_hora('texto basura'));

// --- Regla de vencimiento con fecha y hora ---
$estado = function (string $fecha, string $estado_guardado = 'Postulado'): string {
    return calcular_estado([
        'estado' => $estado_guardado,
        'fecha_ultima_actualizacion' => $fecha,
    ]);
};

igual('vencida a los 16 días', 'Vencido', $estado(date('Y-m-d H:i', strtotime('-16 days -1 hour'))));
igual('activa a los 15 días', 'Postulado', $estado(date('Y-m-d H:i', strtotime('-15 days'))));
igual('vencida sin hora (registro antiguo)', 'Vencido', $estado(date('Y-m-d', strtotime('-20 days'))));
igual('rechazada manda', 'Rechazado', $estado(date('Y-m-d H:i', strtotime('-99 days')), 'Rechazado'));
igual('sin fecha no afirma vencimiento', 'Postulado', $estado(''));

// --- Invariante de datos guardados (sólo lectura) ---
$patron = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/';
$pdo = new PDO('sqlite:file:' . DB_PATH . '?mode=ro', '', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

foreach ($pdo->query('SELECT id, fecha_postulacion, fecha_ultima_actualizacion FROM postulaciones') as $fila) {
    igual('formato fecha_postulacion id=' . $fila['id'], 1, preg_match($patron, (string) $fila['fecha_postulacion']));
    igual('formato fecha_ultima_actualizacion id=' . $fila['id'], 1, preg_match($patron, (string) $fila['fecha_ultima_actualizacion']));
}

// --- Migración idempotente, siempre sobre una copia temporal ---
$carpeta = sys_get_temp_dir() . '/prueba_migracion_' . getmypid();
@mkdir($carpeta . '/app', 0777, true);
@mkdir($carpeta . '/database', 0777, true);

foreach (['config.php', 'postulacion.php'] as $archivo) {
    copy(__DIR__ . '/../app/' . $archivo, $carpeta . '/app/' . $archivo);
}
copy(__DIR__ . '/../database/migrar_hora.php', $carpeta . '/database/migrar_hora.php');
copy(DB_PATH, $carpeta . '/database/gestor_postulaciones.sqlite');

$ejecutar = fn(): string => (string) shell_exec(
    'php ' . escapeshellarg($carpeta . '/database/migrar_hora.php') . ' 2>&1'
);

$ejecutar();
$hash_primera = md5_file($carpeta . '/database/gestor_postulaciones.sqlite');
$segunda_salida = $ejecutar();
$hash_segunda = md5_file($carpeta . '/database/gestor_postulaciones.sqlite');

igual('segunda migración no cambia nada', $hash_primera, $hash_segunda);
igual('segunda migración informa cero cambios', 1, preg_match('/migradas: 0/', $segunda_salida));

array_map('unlink', glob($carpeta . '/{app,database}/*', GLOB_BRACE));
@rmdir($carpeta . '/app');
@rmdir($carpeta . '/database');
@rmdir($carpeta);

if ($fallos === 0) {
    echo "OK: {$total} comprobaciones\n";
    exit(0);
}

echo "FALLOS: {$fallos} de {$total}\n";
exit(1);
