<?php
/**
 * tests/prueba_roadmap.php
 * Pruebas del Roadmap de aprendizaje y contenido (DEC-021).
 *
 * Uso: php tests/prueba_roadmap.php
 *
 * Trabaja únicamente sobre bases temporales, nunca sobre la base real.
 */

require_once __DIR__ . '/../app/roadmap.php';
require_once __DIR__ . '/../database/migrar_roadmap.php';

$fallos = 0;
$total = 0;

function igual($esperado, $real, string $mensaje): void {
    global $fallos, $total;
    $total++;
    if ($esperado === $real) {
        return;
    }
    $fallos++;
    echo "FALLA: {$mensaje}\n";
    echo '  esperado: ' . var_export($esperado, true) . "\n";
    echo '  real:     ' . var_export($real, true) . "\n";
}

function cierto($condicion, string $mensaje): void {
    igual(true, (bool) $condicion, $mensaje);
}

function lanza_excepcion(callable $fn, string $mensaje): void {
    global $fallos, $total;
    $total++;
    try {
        $fn();
        $fallos++;
        echo "FALLA: {$mensaje} (no lanzó excepción)\n";
    } catch (InvalidArgumentException $e) {
        return;
    } catch (Throwable $e) {
        $fallos++;
        echo "FALLA: {$mensaje} (lanzó " . get_class($e) . ")\n";
    }
}

function lanza_error_bd(callable $fn, string $mensaje): void {
    global $fallos, $total;
    $total++;
    try {
        $fn();
        $fallos++;
        echo "FALLA: {$mensaje} (la base lo aceptó)\n";
    } catch (PDOException $e) {
        return;
    } catch (Throwable $e) {
        $fallos++;
        echo "FALLA: {$mensaje} (lanzó " . get_class($e) . ")\n";
    }
}

$rutas_tmp = [];
function ruta_temporal(string $nombre): string {
    global $rutas_tmp;
    $r = sys_get_temp_dir() . '/prueba_roadmap_' . getmypid() . '_' . $nombre . '.sqlite';
    @unlink($r);
    $rutas_tmp[] = $r;
    return $r;
}

function pdo_temporal(string $ruta): PDO {
    $pdo = new PDO('sqlite:' . $ruta);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}

$pdo = pdo_temporal(ruta_temporal('general'));
$pdo->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));

// 1. Catálogo de 3 rutas y guía de contenido de 5 redes
$rutas = roadmap_rutas();
igual(3, count($rutas), 'hay exactamente 3 rutas');
cierto(isset($rutas['ti_practicas'], $rutas['fraude_entry'], $rutas['riesgo_mis']), 'claves de las 3 rutas presentes');

$catalogo = roadmap_catalogo_hitos();
igual(27, count($catalogo), 'catálogo tiene 27 hitos totales');
foreach ($catalogo as $clave_h => $h_item) {
    cierto(isset($h_item['subpuntos']) && count($h_item['subpuntos']) >= 4, "hito {$clave_h} tiene al menos 4 subpuntos");
    cierto(isset($h_item['sustento']) && trim($h_item['sustento']) !== '', "hito {$clave_h} tiene sustento real");
    cierto(trim(roadmap_guia_inicio_hito($clave_h)) !== '', "hito {$clave_h} tiene guía de arranque");
    foreach ($h_item['subpuntos'] as $sp) {
        cierto(trim(roadmap_explicacion_subpunto($clave_h, $sp['clave'])) !== '', "subpunto {$clave_h}:{$sp['clave']} tiene explicación ad hoc");
    }
}
cierto(strpos($catalogo['rm_c1']['sustento'], '272-2017') !== false && strpos($catalogo['rm_c1']['sustento'], '2116-2009') !== false, 'rm_c1 cita Res. SBS 272-2017 y 2116-2009');
cierto(strpos($catalogo['rm_c3']['sustento'], '11356-2008') !== false, 'rm_c3 cita Res. SBS 11356-2008');

$guia = roadmap_guia_contenido();
igual(5, count($guia), 'guía de contenido cubre 5 plataformas');
$claves_redes = array_column($guia, 'clave');
igual(['linkedin', 'x', 'instagram', 'tiktok', 'youtube_shorts'], $claves_redes, '5 redes esperadas en orden');

// 2. Progreso inicial vacío
$resumen_inicial = resumen_progreso_roadmap($pdo);
igual(27, $resumen_inicial['global']['total'], 'resumen inicial cuenta 27 hitos');
igual(0, $resumen_inicial['global']['dominados'], '0 dominados inicialmente');
igual(0, $resumen_inicial['global']['porcentaje'], '0% inicialmente');

// 3. Guardar y actualizar progreso + notas
guardar_progreso_hito('ti_t1', 'en_curso', 'Practicando Window Functions en SQLite', $pdo);
$prog = obtener_progreso_roadmap($pdo);
cierto(isset($prog['ti_t1']), 'ti_t1 guardado en progreso');
igual('en_curso', $prog['ti_t1']['estado'], 'estado en_curso guardado');
igual('Practicando Window Functions en SQLite', $prog['ti_t1']['notas'], 'notas guardadas');
cierto(preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $prog['ti_t1']['actualizada']) === 1, 'actualizada formato ISO');

// Cambiar estado a dominado sin pasar notas conserva la nota previa
guardar_progreso_hito('ti_t1', 'dominado', null, $pdo);
$prog2 = obtener_progreso_roadmap($pdo);
igual('dominado', $prog2['ti_t1']['estado'], 'estado actualizado a dominado');
igual('Practicando Window Functions en SQLite', $prog2['ti_t1']['notas'], 'notas previas preservadas al cambiar solo estado');

// Limpiar notas explícitamente
guardar_notas_hito('ti_t1', '   ', $pdo);
igual(null, obtener_progreso_roadmap($pdo)['ti_t1']['notas'], 'guardar_notas_hito con blanco limpia a NULL');

// Resumen recalculado
guardar_progreso_hito('fr_c1', 'dominado', 'Repasado phishing y smishing', $pdo);
guardar_progreso_hito('rm_c3', 'en_curso', null, $pdo);
$resumen2 = resumen_progreso_roadmap($pdo);
igual(2, $resumen2['global']['dominados'], '2 hitos dominados');
igual(1, $resumen2['global']['en_curso'], '1 hito en curso');
igual(24, $resumen2['global']['pendientes'], '24 hitos pendientes');
igual(10, $resumen2['por_ruta']['ti_practicas']['porcentaje'], '1/10 dominado en TI = 10%');
igual(20, $resumen2['por_ruta']['ti_practicas']['carriles']['tecnico']['porcentaje'], '1/5 técnico en TI = 20%');

// 4. Validaciones y CHECK SQLite
lanza_excepcion(fn() => guardar_progreso_hito('inexistente', 'dominado', null, $pdo), 'rechaza hito inexistente');
lanza_excepcion(fn() => guardar_progreso_hito('ti_c1', 'hecho', null, $pdo), 'rechaza estado fuera de catálogo');
lanza_excepcion(fn() => guardar_notas_hito('inexistente', 'nota', $pdo), 'guardar_notas_hito rechaza hito inexistente');
lanza_error_bd(
    fn() => $pdo->exec("INSERT INTO roadmap_progreso (hito_clave, estado, actualizada) VALUES ('ti_c1', 'invalido', '2026-12-01 15:00:00')"),
    'CHECK SQLite bloquea estado inválido'
);

// 5. Puente a Marca personal (temas_marca)
$tema_ti = enviar_hito_a_marca_personal('ti_t1', $pdo);
$tema_fr = enviar_hito_a_marca_personal('fr_c1', $pdo);
$t_ti = obtener_tema_marca($tema_ti, $pdo);
$t_fr = obtener_tema_marca($tema_fr, $pdo);
cierto($t_ti !== null && $t_fr !== null, 'temas creados en temas_marca');
igual('practicas', $t_ti['storytelling'], 'hito TI usa storytelling practicas');
igual('estado_a_privado', $t_fr['storytelling'], 'hito Fraude usa storytelling estado_a_privado');

// 6. Checklist de subpuntos (toggle_subpunto_hito)
$r_t1 = toggle_subpunto_hito('rm_c1', 's1', $pdo);
igual('en_curso', $r_t1['estado'], 'marcar 1 subpunto pasa el hito a en_curso');
igual(['s1'], $r_t1['marcados'], 's1 queda marcado');

toggle_subpunto_hito('rm_c1', 's2', $pdo);
toggle_subpunto_hito('rm_c1', 's3', $pdo);
toggle_subpunto_hito('rm_c1', 's4', $pdo);
$r_t5 = toggle_subpunto_hito('rm_c1', 's5', $pdo);
igual('dominado', $r_t5['estado'], 'marcar todos los subpuntos pasa el hito a dominado');
igual(5, count($r_t5['marcados']), 'los 5 subpuntos están marcados');

$r_un = toggle_subpunto_hito('rm_c1', 's2', $pdo);
igual('en_curso', $r_un['estado'], 'desmarcar 1 subpunto vuelve el hito a en_curso');

toggle_subpunto_hito('rm_c1', 's1', $pdo);
toggle_subpunto_hito('rm_c1', 's3', $pdo);
toggle_subpunto_hito('rm_c1', 's4', $pdo);
$r_zero = toggle_subpunto_hito('rm_c1', 's5', $pdo);
igual('pendiente', $r_zero['estado'], 'desmarcar todos vuelve el hito a pendiente');
igual([], $r_zero['marcados'], 'sin subpuntos marcados');

lanza_excepcion(fn() => toggle_subpunto_hito('rm_c1', 's99', $pdo), 'rechaza subpunto inexistente');

// 7. Migración idempotente, columna faltante y tolerancia sin tabla
$pdo_vieja = pdo_temporal(ruta_temporal('migracion'));
igual([], obtener_progreso_roadmap($pdo_vieja), 'obtener_progreso_roadmap tolera tabla ausente');
igual(true, migrar_roadmap($pdo_vieja), 'primera migración crea roadmap_progreso');
igual(false, migrar_roadmap($pdo_vieja), 'segunda migración es idempotente');

$pdo_sin_col = pdo_temporal(ruta_temporal('migracion_col'));
$pdo_sin_col->exec("
    CREATE TABLE roadmap_progreso (
        hito_clave TEXT PRIMARY KEY,
        estado TEXT NOT NULL DEFAULT 'pendiente',
        notas TEXT,
        actualizada TEXT NOT NULL
    )
");
igual(true, migrar_roadmap($pdo_sin_col), 'migración agrega subpuntos_json si faltaba');
igual(false, migrar_roadmap($pdo_sin_col), 'segunda corrida con subpuntos_json ya presente es idempotente');

foreach ($rutas_tmp as $r) {
    @unlink($r);
}

echo "prueba_roadmap: {$total} comprobaciones, {$fallos} fallos.\n";
exit($fallos === 0 ? 0 : 1);
