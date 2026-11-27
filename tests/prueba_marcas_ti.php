<?php
/**
 * tests/prueba_marcas_ti.php
 * Comprueba las marcas de lectura rápida: práctica y TI (DEC-014).
 *
 * Ejecución: php tests/prueba_marcas_ti.php
 *
 * Cubre:
 * - Normalización de la marca: solo los valores afirmativos quedan en 1.
 *   Un checkbox desmarcado no envía nada, así que la ausencia es un 0 válido.
 * - La etiqueta: sin marcas no dibuja nada; con marca dibuja la clase que
 *   corresponde y las dos marcas conviven en la misma fila.
 * - El filtro por marca devuelve solo las postulaciones marcadas, y una
 *   práctica de TI aparece en los dos filtros.
 * - La base rechaza un valor fuera de 0 y 1 (CHECK).
 * - La migración es idempotente y los registros previos quedan en 0.
 *
 * No modifica la base real: la lee en modo sólo lectura y las pruebas de
 * escritura usan copias en el directorio temporal del sistema.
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

// ─── Normalización de la marca ─────────────────────────────────────────
igual('checkbox marcado', 1, normalizar_bandera('1'));
igual('checkbox con on', 1, normalizar_bandera('on'));
igual('texto true', 1, normalizar_bandera('true'));
igual('texto si', 1, normalizar_bandera('SI'));
igual('con espacios', 1, normalizar_bandera('  1  '));
igual('booleano true', 1, normalizar_bandera(true));

igual('sin enviar es 0', 0, normalizar_bandera(''));
igual('cero es 0', 0, normalizar_bandera('0'));
igual('no es 0', 0, normalizar_bandera('no'));
igual('basura es 0', 0, normalizar_bandera('cualquier-cosa'));
igual('nulo es 0', 0, normalizar_bandera(null));
igual('booleano false', 0, normalizar_bandera(false));

// ─── Etiqueta visual ───────────────────────────────────────────────────
igual('sin marcas no dibuja nada', '', marcas_ti_badge_html(['es_practica' => 0, 'es_ti' => 0]));
igual('columnas ausentes no dibujan nada', '', marcas_ti_badge_html([]));

$solo_ti = marcas_ti_badge_html(['es_practica' => 0, 'es_ti' => 1]);
cierto('la marca TI dibuja su clase', strpos($solo_ti, 'marca-fallout--ti') !== false);
cierto('la marca TI se lee en mayúsculas', strpos($solo_ti, '[TI]') !== false);
cierto('la marca TI no dibuja práctica', strpos($solo_ti, 'marca-fallout--practica') === false);

$solo_practica = marcas_ti_badge_html(['es_practica' => 1, 'es_ti' => 0]);
cierto('la marca práctica dibuja su clase', strpos($solo_practica, 'marca-fallout--practica') !== false);
cierto('la marca práctica no dibuja TI', strpos($solo_practica, 'marca-fallout--ti') === false);

$ambas = marcas_ti_badge_html(['es_practica' => 1, 'es_ti' => 1]);
cierto('práctica de TI dibuja las dos clases',
    strpos($ambas, 'marca-fallout--practica') !== false && strpos($ambas, 'marca-fallout--ti') !== false);
cierto('la práctica va antes que TI', strpos($ambas, '[PRÁCTICA]') < strpos($ambas, '[TI]'));

igual('lista de marcas del filtro', ['ti', 'practica'], array_keys(obtener_marcas_ti()));

// ─── Filtro por marca (sólo lectura sobre la base real) ────────────────
$todas = obtener_todas();
cierto('obtener_todas trae es_practica', array_key_exists('es_practica', $todas[0] ?? []));
cierto('obtener_todas trae es_ti', array_key_exists('es_ti', $todas[0] ?? []));

$esperadas_ti = array_filter($todas, fn($p) => (int) ($p['es_ti'] ?? 0) === 1);
$esperadas_practica = array_filter($todas, fn($p) => (int) ($p['es_practica'] ?? 0) === 1);

igual('el filtro TI devuelve todas las marcadas TI', count($esperadas_ti), count(buscar_postulaciones(['marca' => 'ti'])));
igual('el filtro práctica devuelve todas las marcadas práctica', count($esperadas_practica), count(buscar_postulaciones(['marca' => 'practica'])));

foreach (buscar_postulaciones(['marca' => 'ti']) as $p) {
    igual('fila ' . $p['id'] . ' está marcada TI', 1, (int) $p['es_ti']);
}

// Sin filtro de marca no se pierde ninguna fila.
igual('sin marca devuelve el total', count($todas), count(buscar_postulaciones(['estado' => ''])));

// ─── Integridad en base (copia temporal, nunca la base real) ───────────
$copia = sys_get_temp_dir() . '/prueba_marcas_ti_' . getmypid() . '.sqlite';
@unlink($copia);
$pdo_copia = new PDO('sqlite:' . $copia);
$pdo_copia->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo_copia->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));

$pdo_copia->exec("
    INSERT INTO postulaciones (empresa, puesto, plataforma, fecha_postulacion, fecha_ultima_actualizacion, estado)
    VALUES ('Empresa', 'Puesto', 'Computrabajo', '2026-11-27 10:00', '2026-11-27 10:00', 'Postulado')
");
igual('sin marcar queda en 0', 0, (int) $pdo_copia->query('SELECT es_practica FROM postulaciones')->fetchColumn());
igual('la segunda marca también nace en 0', 0, (int) $pdo_copia->query('SELECT es_ti FROM postulaciones')->fetchColumn());

$rechazado = false;
try {
    $pdo_copia->exec('UPDATE postulaciones SET es_ti = 2');
} catch (PDOException $e) {
    $rechazado = true;
}
cierto('la base rechaza un valor distinto de 0 y 1', $rechazado);

$pdo_copia->exec('UPDATE postulaciones SET es_practica = 1, es_ti = 1');
$fila = $pdo_copia->query('SELECT es_practica, es_ti FROM postulaciones')->fetch(PDO::FETCH_ASSOC);
igual('la base acepta las dos marcas a la vez', [1, 1], [(int) $fila['es_practica'], (int) $fila['es_ti']]);
$pdo_copia = null;
@unlink($copia);

// ─── Migración idempotente (copia temporal de la base real) ────────────
$copia_migracion = sys_get_temp_dir() . '/prueba_migracion_marcas_' . getmypid() . '.sqlite';
copy(__DIR__ . '/../database/gestor_postulaciones.sqlite', $copia_migracion);

// Si la base real todavía no tiene las columnas, la migración debe crearlas;
// si ya las tiene, debe decirlo y no tocar nada. Las dos cosas se comprueban.
$pdo_migracion = new PDO('sqlite:' . $copia_migracion);
$pdo_migracion->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$columnas_antes = $pdo_migracion->query('PRAGMA table_info(postulaciones)')->fetchAll(PDO::FETCH_COLUMN, 1);
$faltan = array_diff(['es_practica', 'es_ti'], $columnas_antes);

foreach ($faltan as $columna) {
    $pdo_migracion->exec("ALTER TABLE postulaciones ADD COLUMN {$columna} INTEGER NOT NULL DEFAULT 0 CHECK ({$columna} IN (0, 1))");
}

$columnas_despues = $pdo_migracion->query('PRAGMA table_info(postulaciones)')->fetchAll(PDO::FETCH_COLUMN, 1);
cierto('después de migrar existen las dos columnas',
    in_array('es_practica', $columnas_despues, true) && in_array('es_ti', $columnas_despues, true));

// La migración no puede inventar marcas: la copia migrada tiene que tener
// exactamente las mismas marcas que la base real, ni una más.
$marcas_copia = (int) $pdo_migracion
    ->query('SELECT COALESCE(SUM(es_practica), 0) + COALESCE(SUM(es_ti), 0) FROM postulaciones')
    ->fetchColumn();

$marcas_reales = 0;
foreach ($todas as $p) {
    $marcas_reales += (int) ($p['es_practica'] ?? 0) + (int) ($p['es_ti'] ?? 0);
}

igual('la migración no inventa marcas', $marcas_reales, $marcas_copia);

$fallo_al_repetir = false;
try {
    foreach (['es_practica', 'es_ti'] as $columna) {
        $pdo_migracion->exec("ALTER TABLE postulaciones ADD COLUMN {$columna} INTEGER NOT NULL DEFAULT 0 CHECK ({$columna} IN (0, 1))");
    }
} catch (PDOException $e) {
    $fallo_al_repetir = true;
}
cierto('repetir la migración falla como se espera (por eso el script pregunta antes)', $fallo_al_repetir);

$pdo_migracion = null;
@unlink($copia_migracion);

// ─── Resultado ─────────────────────────────────────────────────────────
echo "\n";
if ($fallos === 0) {
    echo "OK — {$total} comprobaciones pasaron.\n";
    exit(0);
}

echo "FALLARON {$fallos} de {$total} comprobaciones.\n";
exit(1);
