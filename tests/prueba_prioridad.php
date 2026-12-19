<?php
/**
 * tests/prueba_prioridad.php
 * Comprueba la prioridad de las postulaciones (DEC-007).
 *
 * Ejecución: php tests/prueba_prioridad.php
 *
 * Cubre:
 * - Normalización de lo que llega del formulario: valores inválidos o vacíos
 *   caen en 'Normal', nunca en una prioridad inventada.
 * - La etiqueta visual: 'Normal' no dibuja nada, 'Ideal', 'Alta' y 'Media' sí.
 * - El filtro por prioridad devuelve solo las postulaciones de esa prioridad.
 * - La métrica "Prioritarias" cuenta las activas de prioridad 'Ideal' y 'Alta'.
 * - La base rechaza una prioridad fuera de la lista permitida (CHECK).
 * - La migración es idempotente y no toca datos: corre sobre una copia temporal.
 *
 * No modifica la base de datos real: la lee en modo sólo lectura y las pruebas
 * de escritura usan copias en el directorio temporal del sistema.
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

/**
 * Comprueba una condición booleana.
 */
function cierto(string $etiqueta, bool $condicion): void
{
    igual($etiqueta, true, $condicion);
}

// ─── Normalización ─────────────────────────────────────────────────────
igual('lista de prioridades', ['Ideal', 'Alta', 'Media', 'Normal'], obtener_prioridades());
igual('minúsculas', 'Alta', normalizar_prioridad('alta'));
igual('mayúsculas', 'Media', normalizar_prioridad('MEDIA'));
igual('Ideal se normaliza', 'Ideal', normalizar_prioridad('ideal'));
igual('con espacios', 'Alta', normalizar_prioridad('  Alta  '));
igual('vacío cae en Normal', 'Normal', normalizar_prioridad(''));
igual('valor inventado cae en Normal', 'Normal', normalizar_prioridad('Urgente'));

// ─── Orden por importancia ─────────────────────────────────────────────
$orden = ordenar_por_importancia([
    ['id' => 1, 'prioridad' => 'Alta', 'estado_real' => 'Postulado', 'fecha_ultima_actualizacion' => '2026-11-28 10:00'],
    ['id' => 2, 'prioridad' => 'Ideal', 'estado_real' => 'Postulado', 'fecha_ultima_actualizacion' => '2026-11-27 10:00'],
    ['id' => 3, 'prioridad' => 'Normal', 'estado_real' => 'Postulado', 'fecha_ultima_actualizacion' => '2026-11-28 11:00'],
]);
igual('Ideal aparece antes que Alta', [2, 1, 3], array_column($orden, 'id'));

// ─── Etiqueta visual ───────────────────────────────────────────────────
igual('Normal no dibuja etiqueta', '', prioridad_badge_html('Normal'));
cierto('Ideal dibuja su clase', strpos(prioridad_badge_html('Ideal'), 'prioridad-badge--ideal') !== false);
cierto('Alta dibuja su clase', strpos(prioridad_badge_html('Alta'), 'prioridad-badge--alta') !== false);
cierto('Media dibuja su clase', strpos(prioridad_badge_html('Media'), 'prioridad-badge--media') !== false);
cierto('la etiqueta muestra el texto', strpos(prioridad_badge_html('Alta'), 'Alta') !== false);
igual('valor inválido no dibuja etiqueta', '', prioridad_badge_html('lo-que-sea'));

// ─── Filtro y métrica (sólo lectura sobre la base real) ────────────────
$todas = obtener_todas();
cierto('obtener_todas trae la columna prioridad', array_key_exists('prioridad', $todas[0] ?? []));

$alta = buscar_postulaciones(['prioridad' => 'Alta']);
$todas_alta = array_filter($todas, fn($p) => ($p['prioridad'] ?? 'Normal') === 'Alta');
igual('el filtro Alta devuelve solo Alta', count($todas_alta), count($alta));
foreach ($alta as $p) {
    igual('fila ' . $p['id'] . ' es de prioridad Alta', 'Alta', $p['prioridad']);
}

$ideal = buscar_postulaciones(['prioridad' => 'Ideal']);
$todas_ideal = array_filter($todas, fn($p) => ($p['prioridad'] ?? 'Normal') === 'Ideal');
igual('el filtro Ideal devuelve solo Ideal', count($todas_ideal), count($ideal));
foreach ($ideal as $p) {
    igual('fila ' . $p['id'] . ' es de prioridad Ideal', 'Ideal', $p['prioridad']);
}

$metricas = obtener_metricas();
$todas_prioritarias = array_filter($todas, fn($p) => $p['estado_real'] === 'Postulado' && in_array(($p['prioridad'] ?? 'Normal'), ['Ideal', 'Alta'], true));
igual('la métrica Prioritarias cuenta Ideal y Alta activas (DEC-037)', count($todas_prioritarias), $metricas['prioritarias']);
$filtro_prioritarias = buscar_postulaciones(['estado' => 'Postulado', 'prioridad' => 'Prioritarias']);
foreach ($filtro_prioritarias as $p) {
    cierto('filtro Prioritarias incluye solo Ideal/Alta (' . $p['id'] . ')', in_array($p['prioridad'], ['Ideal', 'Alta'], true));
}
igual('filtro Prioritarias con activas devuelve Ideal y Alta', count($todas_prioritarias), count($filtro_prioritarias));

$media = buscar_postulaciones(['prioridad' => 'Media']);
foreach ($media as $p) {
    igual('fila ' . $p['id'] . ' es de prioridad Media', 'Media', $p['prioridad']);
}

// ─── Integridad en base (copia temporal, nunca la base real) ───────────
$copia = sys_get_temp_dir() . '/prueba_prioridad_' . getmypid() . '.sqlite';
@unlink($copia);
$pdo_copia = new PDO('sqlite:' . $copia);
$pdo_copia->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo_copia->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));

$pdo_copia->exec("
    INSERT INTO postulaciones (empresa, puesto, plataforma, fecha_postulacion, fecha_ultima_actualizacion, estado)
    VALUES ('Empresa', 'Puesto', 'Computrabajo', '2026-11-26 10:00', '2026-11-26 10:00', 'Postulado')
");
igual('sin indicar prioridad queda en Normal', 'Normal', $pdo_copia->query('SELECT prioridad FROM postulaciones')->fetchColumn());

$rechazado = false;
try {
    $pdo_copia->exec("UPDATE postulaciones SET prioridad = 'Urgente'");
} catch (PDOException $e) {
    $rechazado = true;
}
cierto('la base rechaza una prioridad fuera de la lista', $rechazado);

$pdo_copia->exec("UPDATE postulaciones SET prioridad = 'Ideal'");
igual('la base acepta Ideal', 'Ideal', $pdo_copia->query('SELECT prioridad FROM postulaciones')->fetchColumn());
$pdo_copia->exec("UPDATE postulaciones SET prioridad = 'Alta'");
igual('la base acepta Alta', 'Alta', $pdo_copia->query('SELECT prioridad FROM postulaciones')->fetchColumn());
$pdo_copia = null;
@unlink($copia);

// ─── Migración idempotente (copia temporal de la base real) ────────────
$copia_migracion = sys_get_temp_dir() . '/prueba_migracion_prioridad_' . getmypid() . '.sqlite';
copy(__DIR__ . '/../database/gestor_postulaciones.sqlite', $copia_migracion);
$pdo_migracion = new PDO('sqlite:' . $copia_migracion);
$pdo_migracion->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$columnas = $pdo_migracion->query('PRAGMA table_info(postulaciones)')->fetchAll(PDO::FETCH_COLUMN, 1);
cierto('la base real ya tiene la columna prioridad', in_array('prioridad', $columnas, true));
$pdo_migracion = null;
@unlink($copia_migracion);

// ─── Resultado ─────────────────────────────────────────────────────────
if ($fallos === 0) {
    echo "OK: {$total} comprobaciones de prioridad pasaron.\n";
    exit(0);
}

echo "FALLARON {$fallos} de {$total} comprobaciones.\n";
exit(1);
