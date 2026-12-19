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
 * - Regla de vencimiento (más de VENCIMIENTO_DIAS = 12 días) con fecha y hora.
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
        'fecha_postulacion' => $fecha,
        'fecha_ultima_actualizacion' => date('Y-m-d H:i'), // Editar hoy no cuenta (DEC-041).
    ]);
};

igual('vencida a los 13 días', 'Vencido', $estado(date('Y-m-d H:i', strtotime('-13 days -1 hour'))));
igual('activa a los 12 días', 'Postulado', $estado(date('Y-m-d H:i', strtotime('-12 days'))));
igual('vencida sin hora (registro antiguo)', 'Vencido', $estado(date('Y-m-d', strtotime('-20 days'))));
igual('rechazada manda', 'Rechazado', $estado(date('Y-m-d H:i', strtotime('-99 days')), 'Rechazado'));
igual('sin fecha no afirma vencimiento', 'Postulado', $estado(''));

// --- Plazo de 7 días con negociación en curso (DEC-037) ---
$hace = fn(int $dias): string => date('Y-m-d H:i', strtotime("-{$dias} days -1 hour"));
$en_negociacion = fn(int $postulada, int $movimiento, string $guardado = 'Postulado', bool $en_curso = true): string => calcular_estado([
    'estado' => $guardado,
    'fecha_postulacion' => $hace($postulada),
    'movimiento_fecha' => $hace($movimiento),
    'en_negociacion' => $en_curso,
]);
igual('negociación: 7 días sigue activa', 'Postulado', $en_negociacion(7, 7));
igual('negociación: 8 días vence', 'Vencido', $en_negociacion(8, 8));
igual('un movimiento reciente la mantiene activa', 'Postulado', $en_negociacion(30, 2));
igual('postular después de conversar cuenta', 'Postulado', $en_negociacion(2, 30));
igual('movimiento sin respuesta: 12 días sigue activa', 'Postulado', $en_negociacion(30, 12, 'Postulado', false));
igual('movimiento sin respuesta: 13 días vence', 'Vencido', $en_negociacion(30, 13, 'Postulado', false));
igual('rechazada manda también en negociación', 'Rechazado', $en_negociacion(1, 1, 'Rechazado'));
$vence = fn(string $postulada, ?string $movimiento): ?string => fecha_vencimiento([
    'fecha_postulacion' => $postulada,
    'movimiento_fecha' => $movimiento,
    'en_negociacion' => $movimiento !== null,
])?->format('Y-m-d H:i');
igual('vence al cumplir 13 días sin negociación', '2026-12-20 14:14', $vence('2026-12-07 14:14', null));
igual('vence al cumplir 8 días con negociación', '2026-12-23 13:02', $vence('2026-12-01 09:00', '2026-12-15 13:02:29'));
igual('sin fecha no hay vencimiento', null, $vence('', null));

$mov = fn(string $tipo, string $resultado): array => ['tipo' => $tipo, 'resultado' => $resultado, 'fecha' => '2026-12-01 10:00:00', 'detalle' => ''];
igual('sin historial no hay negociación', false, negociacion_en_curso([]));
igual('escribir sin respuesta no es negociación', false, negociacion_en_curso([$mov('contacto', 'pendiente')]));
igual('que respondan sí lo es', true, negociacion_en_curso([$mov('contacto', 'interesado')]));
igual('una entrevista sí lo es', true, negociacion_en_curso([$mov('entrevista', 'pendiente')]));
igual('sigue en curso tras un nuevo contacto', true, negociacion_en_curso([$mov('entrevista', 'pendiente'), $mov('contacto', 'pendiente')]));
igual('cerrada deja de estar en curso', false, negociacion_en_curso([$mov('entrevista', 'pendiente'), $mov('cierre', 'descartado')]));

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

foreach (['config.php', 'postulacion.php', 'seguimiento.php'] as $archivo) {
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
