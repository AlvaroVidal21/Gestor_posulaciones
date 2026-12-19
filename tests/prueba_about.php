<?php
/**
 * tests/prueba_about.php
 * Pruebas del about de empresa (T2 de odd/tasks/about-empresas.md;
 * S1, S4, S5, S6, S7).
 *
 * Uso: php tests/prueba_about.php
 *
 * Trabaja sobre bases temporales creadas desde database/schema.sql o desde
 * migrar_about(), nunca sobre database/gestor_postulaciones.sqlite. Todas las
 * funciones del modelo aceptan un PDO explícito justamente para esto.
 */

require_once __DIR__ . '/../app/empresa_about.php';
require_once __DIR__ . '/../database/migrar_about.php';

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

/**
 * Comprueba que una función lance InvalidArgumentException.
 */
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
        echo "FALLA: {$mensaje} (lanzó " . get_class($e) . ')' . "\n";
    }
}

/**
 * Comprueba el mensaje exacto de una InvalidArgumentException.
 */
function lanza_excepcion_con_mensaje(callable $fn, string $esperado, string $mensaje): void {
    global $fallos, $total;
    $total++;
    try {
        $fn();
        $fallos++;
        echo "FALLA: {$mensaje} (no lanzó excepción)\n";
    } catch (InvalidArgumentException $e) {
        if ($e->getMessage() !== $esperado) {
            $fallos++;
            echo "FALLA: {$mensaje} (mensaje distinto)\n";
            echo '  esperado: ' . var_export($esperado, true) . "\n";
            echo '  real:     ' . var_export($e->getMessage(), true) . "\n";
        }
    } catch (Throwable $e) {
        $fallos++;
        echo "FALLA: {$mensaje} (lanzó " . get_class($e) . ')' . "\n";
    }
}

/**
 * Comprueba que una escritura directa violando una restricción de SQLite
 * falle. La base responde con PDOException, no con InvalidArgumentException.
 */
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
        echo "FALLA: {$mensaje} (lanzó " . get_class($e) . ')' . "\n";
    }
}

/**
 * Comprueba que una cadena tenga el formato "YYYY-MM-DD HH:MM:SS".
 */
function cierto_marca_tiempo($valor, string $mensaje): void {
    global $fallos, $total;
    $total++;
    if (is_string($valor) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $valor) === 1) {
        return;
    }
    $fallos++;
    echo "FALLA: {$mensaje}\n";
    echo '  real: ' . var_export($valor, true) . "\n";
}

/**
 * Comprueba que un texto NO contenga un fragmento.
 */
function no_contiene(string $aguja, string $pajar, string $mensaje): void {
    global $fallos, $total;
    $total++;
    if (str_contains($pajar, $aguja)) {
        $fallos++;
        echo "FALLA: {$mensaje}\n";
        echo '  encontrado: ' . var_export($aguja, true) . "\n";
    }
}

// ─── Bases temporales ───────────────────────────────────────────────────
$rutas_temporales = [];

function ruta_temporal(string $nombre): string {
    global $rutas_temporales;
    $ruta = sys_get_temp_dir() . '/prueba_about_' . getmypid() . '_' . $nombre . '.sqlite';
    @unlink($ruta);
    $rutas_temporales[] = $ruta;
    return $ruta;
}

function pdo_temporal(string $ruta): PDO {
    $pdo = new PDO('sqlite:' . $ruta);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}

function pdo_desde_esquema(string $ruta): PDO {
    $pdo = pdo_temporal($ruta);
    $pdo->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));
    return $pdo;
}

/**
 * Siembra dos postulaciones con prioridad Ideal y Alta.
 */
function sembrar_postulaciones(PDO $pdo): void {
    $pdo->exec("
        INSERT INTO postulaciones
            (id, empresa, puesto, plataforma, url_oferta, fecha_postulacion,
             fecha_ultima_actualizacion, estado, prioridad, notas)
        VALUES
            (1, 'Banco de Crédito', 'Analista de riesgos', 'LinkedIn',
             'https://empleos.bcp.com.pe/riesgos', '2026-11-01 09:00',
             '2026-11-20 10:30', 'Postulado', 'Ideal', 'Proceso con dos entrevistas.'),
            (2, 'Interbank', 'Practicante de datos', 'Computrabajo',
             NULL, '2026-11-10 08:00', '2026-11-10 08:00', 'Postulado', 'Alta', NULL)
    ");
}

function contar_abouts(PDO $pdo): int {
    return (int) $pdo->query('SELECT COUNT(*) FROM empresas_about')->fetchColumn();
}

/**
 * Firma de columnas de una tabla para comparar esquema y migración.
 */
function columnas_bd(PDO $pdo, string $tabla): array {
    $filas = $pdo->query('PRAGMA table_info(' . $tabla . ')')->fetchAll();
    return array_map(
        fn(array $f) => $f['name'] . ':' . $f['type'] . ':' . $f['notnull'] . ':' . ($f['dflt_value'] ?? 'NULL'),
        $filas
    );
}

$pdo = pdo_desde_esquema(ruta_temporal('general'));
sembrar_postulaciones($pdo);

// ─── Catálogos ──────────────────────────────────────────────────────────
igual('empresa, empresa_puesto', implode(', ', ABOUT_ALCANCES), 'el catálogo de alcance es el acordado');
igual('rapida, profunda', implode(', ', ABOUT_PROFUNDIDADES), 'el catálogo de profundidad es el acordado');
igual('Alta, Ideal', implode(', ', ABOUT_PRIORIDADES), 'sólo Alta e Ideal generan about');
igual('en_curso, completo, parcial, error', implode(', ', ABOUT_ESTADOS), 'el catálogo de estados es el acordado');
igual('completo, parcial, error', implode(', ', ABOUT_ESTADOS_FINALES), 'los estados finales son los acordados');
cierto(estado_about_es_final('completo'), 'completo es un estado final');
cierto(estado_about_es_final('parcial'), 'parcial es un estado final');
cierto(estado_about_es_final('error'), 'error es un estado final');
cierto(!estado_about_es_final('en_curso'), 'en_curso no es final');

// ─── Normalización de la empresa ────────────────────────────────────────
igual('banco de crédito', normalizar_empresa_clave_about('  Banco   de Crédito  '), 'la clave recorta, colapsa y pasa a minúsculas');
igual('acme soluciones s.a.', normalizar_empresa_clave_about("ACME\t\tSoluciones\nS.A."), 'la clave colapsa tabs y saltos de línea');
igual('banco de crédito', normalizar_empresa_clave_about('BANCO DE CRÉDITO'), 'las mayúsculas no cambian la clave');
cierto(
    normalizar_empresa_clave_about('Telefónica') !== normalizar_empresa_clave_about('Telefonica'),
    'la clave conserva los acentos: Telefónica y Telefonica son empresas distintas'
);
lanza_excepcion_con_mensaje(
    fn() => normalizar_empresa_clave_about('   '),
    'La empresa del about no puede estar vacía.',
    'una empresa vacía se rechaza'
);

// ─── Normalización del puesto ───────────────────────────────────────────
igual('Analista de datos', normalizar_puesto_about('  Analista   de datos  '), 'el puesto recorta y colapsa espacios');
igual('Analista de datos', normalizar_puesto_about("Analista\tde\ndatos"), 'el puesto colapsa tabs y saltos de línea');
igual('Data Engineer', normalizar_puesto_about(' Data Engineer '), 'el puesto conserva mayúsculas');
igual('', normalizar_puesto_about('    '), 'un puesto en blanco significa about general');

// ─── Derivación de alcance y profundidad ────────────────────────────────
igual('empresa', derivar_alcance_about(''), 'sin puesto el alcance es empresa');
igual('empresa_puesto', derivar_alcance_about('Analista de riesgos'), 'con puesto el alcance es empresa_puesto');
igual('profunda', derivar_profundidad_about('Ideal'), 'Ideal genera investigación profunda');
igual('rapida', derivar_profundidad_about('Alta'), 'Alta genera investigación breve');
lanza_excepcion_con_mensaje(
    fn() => derivar_profundidad_about('Media'),
    'El about sólo se genera para prioridades Alta o Ideal.',
    'Media no genera about'
);
lanza_excepcion_con_mensaje(
    fn() => normalizar_prioridad_about('Normal'),
    'El about sólo se genera para prioridades Alta o Ideal.',
    'Normal no genera about'
);
igual('Alta', normalizar_prioridad_about(' Alta '), 'la prioridad se recorta y se valida');
lanza_excepcion_con_mensaje(
    fn() => normalizar_estado_about('listo'),
    'El estado del about no es válido.',
    'un estado fuera del catálogo se rechaza'
);
igual('completo', normalizar_estado_about(' completo '), 'el estado se recorta y se valida');

// ─── Validación de JSON ─────────────────────────────────────────────────
igual(null, normalizar_json_about(null, 'datos_json'), 'un JSON nulo se guarda como null');
igual(null, normalizar_json_about('   ', 'datos_json'), 'un JSON en blanco se guarda como null');
igual('{"a":1}', normalizar_json_about(['a' => 1], 'datos_json'), 'un arreglo se guarda como JSON');
igual('{"sector":"Banca"}', normalizar_json_about(['sector' => 'Banca'], 'datos_json'), 'los acentos se guardan sin escapar');
igual('{"a":1}', normalizar_json_about('{ "a" : 1 }', 'datos_json'), 'un JSON en texto se guarda canónico');
lanza_excepcion_con_mensaje(
    fn() => normalizar_json_about('{"a":', 'datos_json'),
    'El campo datos_json del about debe ser un arreglo JSON válido.',
    'un JSON mal formado se rechaza'
);
lanza_excepcion(
    fn() => normalizar_json_about('"solo texto"', 'fuentes_json'),
    'un JSON escalar se rechaza: debe ser arreglo'
);
lanza_excepcion(
    fn() => normalizar_json_about(42, 'datos_json'),
    'un número recibido como dato se rechaza'
);

// ─── Alta de un about ───────────────────────────────────────────────────
$idProfundo = crear_about_empresa([
    'postulacion_id' => 1,
    'empresa'        => '  Banco   de Crédito ',
    'puesto'         => '  Analista de riesgos ',
    'prioridad'      => 'Ideal',
    'modelo'         => 'opencode-go/deepseek-v4.1-flash',
], $pdo);

cierto($idProfundo > 0, 'crear_about_empresa devuelve un id');
$about = obtener_about_por_id($idProfundo, $pdo);
igual('banco de crédito', $about['empresa_clave'], 'se guardó la clave normalizada');
igual('Banco de Crédito', $about['empresa_texto'], 'se guardó el nombre legible');
igual('Analista de riesgos', $about['puesto'], 'se guardó el puesto normalizado');
igual('empresa_puesto', $about['alcance'], 'Ideal con puesto deriva empresa_puesto');
igual('profunda', $about['profundidad'], 'Ideal deriva profundidad profunda');
igual('Ideal', $about['prioridad'], 'se guardó la prioridad');
igual(1, (int) $about['version'], 'la primera versión es 1');
igual('en_curso', $about['estado'], 'un about nuevo nace en curso');
igual(null, $about['contenido_md'], 'un about en curso no tiene contenido');
igual(null, $about['datos_json'], 'un about en curso no tiene datos');
igual(null, $about['fuentes_json'], 'un about en curso no tiene fuentes');
igual('opencode-go/deepseek-v4.1-flash', $about['modelo'], 'se guardó el modelo');
igual(1, (int) $about['postulacion_id'], 'se guardó la postulación');
igual(null, $about['error'], 'sin error queda en null');
igual(null, $about['finalizada'], 'un about en curso no tiene finalizada');
cierto_marca_tiempo($about['creada'], 'creada trae marca de tiempo');
cierto_marca_tiempo($about['actualizada'], 'actualizada trae marca de tiempo');

// About breve para Alta, con alcance de empresa (sin puesto).
$idRapido = crear_about_empresa([
    'empresa'   => 'Interbank',
    'prioridad' => 'Alta',
], $pdo);
$rapido = obtener_about_por_id($idRapido, $pdo);
igual('empresa', $rapido['alcance'], 'sin puesto el alcance es empresa');
igual('rapida', $rapido['profundidad'], 'Alta deriva profundidad rápida');
igual('', $rapido['puesto'], 'sin puesto se guarda cadena vacía');
igual(1, (int) $rapido['version'], 'la versión general arranca en 1');
igual(null, $rapido['postulacion_id'], 'el about puede existir sin postulación');
igual(null, $rapido['modelo'], 'sin modelo queda en null');

// ─── Versiones por empresa y puesto ─────────────────────────────────────
$idV2 = crear_about_empresa([
    'empresa'   => 'banco de crédito',
    'puesto'    => 'Analista de riesgos',
    'prioridad' => 'Ideal',
], $pdo);
$v2 = obtener_about_por_id($idV2, $pdo);
igual(2, (int) $v2['version'], 'la segunda generación es la versión 2');
cierto($idV2 !== $idProfundo, 'cada generación es una fila propia');
igual('banco de crédito', $v2['empresa_texto'], 'cada versión guarda el nombre legible tal como se escribió');
igual('banco de crédito', $v2['empresa_clave'], 'las mayúsculas no cambian la clave de la empresa');

$idGeneral = crear_about_empresa([
    'empresa'   => 'Banco de Crédito',
    'prioridad' => 'Ideal',
], $pdo);
$general = obtener_about_por_id($idGeneral, $pdo);
igual(1, (int) $general['version'], 'la versión general no compite con la del puesto');
igual('empresa', $general['alcance'], 'el about general es de empresa');
// El general se cierra para comprobar el fallback de la lectura.
finalizar_about_empresa($idGeneral, 'completo', [
    'contenido_md' => "## General\n\nBanca minorista.",
    'datos_json'   => ['sector' => 'Banca'],
], $pdo);

$idV3 = crear_about_empresa([
    'empresa'   => 'BANCO DE CRÉDITO',
    'puesto'    => 'Analista de riesgos',
    'prioridad' => 'Ideal',
], $pdo);
$v3 = obtener_about_por_id($idV3, $pdo);
igual(3, (int) $v3['version'], 'la tercera generación es la versión 3');
igual('BANCO DE CRÉDITO', $v3['empresa_texto'], 'la tercera versión guarda el nombre con sus mayúsculas');
igual('banco de crédito', $v3['empresa_clave'], 'la tercera versión comparte la clave normalizada');
igual(5, contar_abouts($pdo), 'cada generación deja su fila');

// Una escritura rechazada no deja filas.
$filasAntes = contar_abouts($pdo);
lanza_excepcion_con_mensaje(
    fn() => crear_about_empresa(['empresa' => 'Interbank', 'prioridad' => 'Media'], $pdo),
    'El about sólo se genera para prioridades Alta o Ideal.',
    'una prioridad fuera del catálogo se rechaza antes de escribir'
);
lanza_excepcion_con_mensaje(
    fn() => crear_about_empresa(['empresa' => '   ', 'prioridad' => 'Alta'], $pdo),
    'La empresa del about no puede estar vacía.',
    'una empresa vacía se rechaza antes de escribir'
);
lanza_excepcion_con_mensaje(
    fn() => crear_about_empresa([
        'postulacion_id' => 999,
        'empresa'        => 'Interbank',
        'prioridad'      => 'Alta',
    ], $pdo),
    'La postulación indicada no existe.',
    'una postulación inexistente se rechaza'
);
lanza_excepcion(
    fn() => crear_about_empresa(['empresa' => 'Interbank', 'prioridad' => 'Alta', 'postulacion_id' => 0], $pdo),
    'un id de postulación no positivo se rechaza'
);
igual($filasAntes, contar_abouts($pdo), 'las escrituras rechazadas no dejan filas');

// ─── Finalización y estados ─────────────────────────────────────────────
lanza_excepcion_con_mensaje(
    fn() => finalizar_about_empresa($idV2, 'en_curso', [], $pdo),
    'Sólo se puede finalizar un about en estado completo, parcial o error (recibido: en_curso).',
    'no se puede finalizar en un estado no final'
);
lanza_excepcion_con_mensaje(
    fn() => finalizar_about_empresa($idV2, 'completo', [], $pdo),
    'Un about completo necesita contenido.',
    'un about completo sin contenido se rechaza'
);
lanza_excepcion_con_mensaje(
    fn() => finalizar_about_empresa($idV2, 'parcial', [], $pdo),
    'Un about parcial necesita contenido.',
    'un about parcial sin contenido se rechaza'
);
lanza_excepcion_con_mensaje(
    fn() => finalizar_about_empresa($idV2, 'error', [], $pdo),
    'Un about en error necesita un mensaje de error.',
    'un about en error sin motivo se rechaza'
);
lanza_excepcion_con_mensaje(
    fn() => finalizar_about_empresa(999999, 'completo', ['contenido_md' => 'x'], $pdo),
    'El about indicado no existe.',
    'finalizar un id inexistente se rechaza'
);
igual($v2, obtener_about_por_id($idV2, $pdo), 'una finalización rechazada deja la fila como estaba');

// Cierre completo con payload.
finalizar_about_empresa($idV2, 'completo', [
    'contenido_md' => "## Resumen\n\nBanco con foco en riesgos.",
    'datos_json'   => ['sector' => 'Banca', 'tamano' => 'Grande'],
    'fuentes_json' => [['titulo' => 'Memoria anual', 'url' => 'https://example.com/memoria']],
], $pdo);
$completo = obtener_about_por_id($idV2, $pdo);
igual('completo', $completo['estado'], 'el about se finaliza como completo');
igual("## Resumen\n\nBanco con foco en riesgos.", $completo['contenido_md'], 'finalizar guarda el contenido');
igual('{"sector":"Banca","tamano":"Grande"}', $completo['datos_json'], 'finalizar guarda los datos como JSON');
igual(
    '[{"titulo":"Memoria anual","url":"https://example.com/memoria"}]',
    $completo['fuentes_json'],
    'finalizar guarda las fuentes como JSON'
);
igual(null, $completo['error'], 'un about completo no tiene error');
cierto_marca_tiempo($completo['finalizada'], 'finalizar sella finalizada');

// JSON inválido en el cierre: rechazo y fila intacta.
$antesJson = obtener_about_por_id($idV2, $pdo);
lanza_excepcion_con_mensaje(
    fn() => finalizar_about_empresa($idV2, 'parcial', [
        'contenido_md' => 'Algo',
        'datos_json'   => '{"roto":',
    ], $pdo),
    'El campo datos_json del about debe ser un arreglo JSON válido.',
    'un JSON inválido en el cierre se rechaza'
);
lanza_excepcion_con_mensaje(
    fn() => finalizar_about_empresa($idV2, 'parcial', [
        'contenido_md'  => 'Algo',
        'fuentes_json'  => '"solo texto"',
    ], $pdo),
    'El campo fuentes_json del about debe ser un arreglo JSON válido.',
    'unas fuentes que no son arreglo se rechazan'
);
igual($antesJson, obtener_about_por_id($idV2, $pdo), 'un cierre rechazado no altera la fila');

// Parcial con motivo del fallback.
finalizar_about_empresa($idV2, 'parcial', [
    'contenido_md' => "## About local\n\nSin investigación web.",
    'error'        => 'OpenCode no está disponible.',
], $pdo);
$parcial = obtener_about_por_id($idV2, $pdo);
igual('parcial', $parcial['estado'], 'el about se finaliza como parcial');
igual('OpenCode no está disponible.', $parcial['error'], 'el about parcial deja el motivo visible');
igual(
    '{"sector":"Banca","tamano":"Grande"}',
    $parcial['datos_json'],
    'el cierre parcial conserva los datos anteriores si no se pasan otros'
);
cierto_marca_tiempo($parcial['finalizada'], 'el about parcial también sella finalizada');

// Error sin contenido.
$idError = crear_about_empresa(['empresa' => 'Interbank', 'prioridad' => 'Alta'], $pdo);
finalizar_about_empresa($idError, 'error', ['error' => 'La IA devolvió una respuesta vacía.'], $pdo);
$conError = obtener_about_por_id($idError, $pdo);
igual('error', $conError['estado'], 'el about se finaliza como error');
igual('La IA devolvió una respuesta vacía.', $conError['error'], 'el estado de error guarda el motivo');
igual(null, $conError['contenido_md'], 'el about en error puede no tener contenido');
cierto_marca_tiempo($conError['finalizada'], 'el estado de error sella finalizada');

// Reintento: volver a en_curso limpia finalizada y error.
marcar_about_en_curso($idError, $pdo);
$reintento = obtener_about_por_id($idError, $pdo);
igual('en_curso', $reintento['estado'], 'un about finalizado puede volver a en_curso');
igual(null, $reintento['finalizada'], 'volver a en_curso limpia finalizada');
igual(null, $reintento['error'], 'volver a en_curso limpia el error anterior');
lanza_excepcion_con_mensaje(
    fn() => marcar_about_en_curso(999999, $pdo),
    'El about indicado no existe.',
    'pasar a en_curso un id inexistente se rechaza'
);

// ─── About vigente e historial ──────────────────────────────────────────
// De las tres versiones del puesto, la 2 quedó parcial (contenido) y la 3
// sigue en curso: la vigente es la 2.
$vigente = obtener_about_vigente('Banco de Crédito', 'Analista de riesgos', $pdo);
igual($idV2, (int) $vigente['id'], 'la vigente es la última versión finalizada, no la que está en curso');
igual('parcial', $vigente['estado'], 'la vigente puede ser parcial');

// Sin versión finalizada del puesto, cae al about general.
$sinEspecifico = obtener_about_vigente('Banco de Crédito', 'Practicante de datos', $pdo);
igual($idGeneral, (int) $sinEspecifico['id'], 'sin versión del puesto se usa el about general');
igual('', $sinEspecifico['puesto'], 'el fallback es el about de empresa');

// El general también queda visible sin puesto explícito.
igual($idGeneral, (int) obtener_about_vigente('banco de crédito', '', $pdo)['id'], 'se lee el about general por la clave');

// Una empresa sin about no tiene vigente.
igual(null, obtener_about_vigente('Empresa Inexistente', '', $pdo), 'sin about vigente devuelve null');
igual(null, obtener_about_por_id(999999, $pdo), 'un id inexistente devuelve null');

// Historial del puesto: las tres versiones, de la más nueva a la más vieja.
$historial = historial_about_empresa('Banco de Crédito', 'Analista de riesgos', $pdo);
igual([3, 2, 1], array_map(fn(array $f) => (int) $f['version'], $historial), 'el historial va de la versión más nueva a la más vieja');
igual([$idV3, $idV2, $idProfundo], array_map(fn(array $f) => (int) $f['id'], $historial), 'el historial trae las filas del puesto');
igual([], historial_about_empresa('Empresa Inexistente', '', $pdo), 'sin versiones el historial es vacío');

// ─── About para una postulación ─────────────────────────────────────────
$postulacion = $pdo->query('SELECT * FROM postulaciones WHERE id = 1')->fetch();
$paraPostulacion = about_para_postulacion($postulacion, $pdo);
igual($idV2, (int) $paraPostulacion['id'], 'la postulación recibe el about vigente de su empresa y puesto');

$postulacion2 = $pdo->query('SELECT * FROM postulaciones WHERE id = 2')->fetch();
igual(null, about_para_postulacion($postulacion2, $pdo), 'una postulación sin about no recibe uno inventado');

// El about es informativo: no toca la postulación (S6).
$antesPostulacion = $pdo->query('SELECT * FROM postulaciones WHERE id = 1')->fetch();
finalizar_about_empresa($idV3, 'completo', ['contenido_md' => '## Cierre'], $pdo);
$despuesPostulacion = $pdo->query('SELECT * FROM postulaciones WHERE id = 1')->fetch();
igual($antesPostulacion, $despuesPostulacion, 'generar y cerrar un about no cambia la postulación');

// ─── about_esta_vencido ─────────────────────────────────────────────────
$hoy = new DateTimeImmutable('now');
igual(true, about_esta_vencido(['finalizada' => $hoy->sub(new DateInterval('P20D'))->format('Y-m-d H:i:s')]), 'un about de hace 20 días está vencido');
igual(false, about_esta_vencido(['finalizada' => $hoy->sub(new DateInterval('P10D'))->format('Y-m-d H:i:s')]), 'un about de hace 10 días no está vencido');
igual(
    false,
    about_esta_vencido(['finalizada' => $hoy->sub(new DateInterval('P15D'))->add(new DateInterval('PT1H'))->format('Y-m-d H:i:s')]),
    'a los 15 días justos, con una hora de margen, todavía no está vencido'
);
igual(
    true,
    about_esta_vencido(['finalizada' => $hoy->sub(new DateInterval('P15D'))->sub(new DateInterval('PT1H'))->format('Y-m-d H:i:s')]),
    'pasados los 15 días está vencido'
);
igual(true, about_esta_vencido(['actualizada' => $hoy->sub(new DateInterval('P16D'))->format('Y-m-d H:i:s')], 15), 'sin finalizada se mide desde actualizada');
igual(false, about_esta_vencido(['actualizada' => $hoy->sub(new DateInterval('P20D'))->format('Y-m-d H:i:s')], 30), 'el límite de días es configurable');
igual(false, about_esta_vencido([]), 'un about sin fechas no se declara vencido');
igual(false, about_esta_vencido(['finalizada' => 'ayer']), 'una fecha inválida no se declara vencida');

// ─── renderizar_about_md ────────────────────────────────────────────────
igual('', renderizar_about_md(''), 'un markdown vacío no produce html');
igual('', renderizar_about_md("   \n  "), 'un markdown en blanco no produce html');
igual('<h2>Resumen</h2>', renderizar_about_md('## Resumen'), 'los encabezados ## son h2 (título de sección)');
igual('<h2>Título</h2>', renderizar_about_md('# Título'), 'el encabezado de nivel 1 es h2');
igual('<h3>Detalle</h3>', renderizar_about_md('### Detalle'), 'los encabezados ### son h3');
igual('<h4>Muy adentro</h4>', renderizar_about_md('##### Muy adentro'), 'los encabezados muy profundos se limitan a h4');
igual(
    "<ul>\n<li>Uno</li>\n<li>Dos</li>\n</ul>",
    renderizar_about_md("- Uno\n- Dos"),
    'las listas con guion se convierten en ul'
);
igual(
    "<ul>\n<li>Uno</li>\n</ul>",
    renderizar_about_md("* Uno"),
    'las listas con asterisco también se convierten'
);
igual('<p>Texto con <strong>negrita</strong> y más</p>', renderizar_about_md('Texto con **negrita** y más'), 'las negritas se convierten');
igual('<p>Dos líneas juntas</p>', renderizar_about_md("Dos líneas\njuntas"), 'las líneas consecutivas forman un párrafo');
igual(
    "<p>Primero</p>\n<ul>\n<li>Punto</li>\n</ul>",
    renderizar_about_md("Primero\n\n- Punto"),
    'un párrafo y una lista se separan por bloque'
);
igual("<h2>Título</h2>\n<p>Cuerpo</p>", renderizar_about_md("## Título\n\nCuerpo"), 'encabezado y párrafo quedan en bloques separados');

// Seguridad: todo el HTML se escapa y sólo se agregan las etiquetas propias.
$peligroso = renderizar_about_md('<script>alert("x")</script> & <b>otro</b>');
no_contiene('<script', $peligroso, 'el HTML de entrada no se cuela como etiqueta');
igual(
    '<p>&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt; &amp; &lt;b&gt;otro&lt;/b&gt;</p>',
    $peligroso,
    'el HTML de entrada queda escapado'
);
igual('<h2>AT&amp;T</h2>', renderizar_about_md('## AT&T'), 'el ampersand del encabezado se escapa');

// ─── CHECK y UNIQUE del esquema como segunda barrera ────────────────────
$pdoBarreras = pdo_desde_esquema(ruta_temporal('barreras'));
sembrar_postulaciones($pdoBarreras);

function insertar_about_crudo(PDO $pdo, array $cambios): void {
    $base = [
        'postulacion_id' => '1',
        'empresa_clave'  => "'acme'",
        'empresa_texto'  => "'ACME'",
        'puesto'         => "''",
        'alcance'        => "'empresa'",
        'profundidad'    => "'rapida'",
        'prioridad'      => "'Alta'",
        'version'        => '1',
        'estado'         => "'en_curso'",
        'creada'         => "'2026-12-01 08:00:00'",
        'actualizada'    => "'2026-12-01 08:00:00'",
    ];
    $columnas = array_keys($base);
    $valores = array_values($base);
    foreach ($cambios as $columna => $valor) {
        $indice = array_search($columna, $columnas, true);
        if ($indice === false) {
            $columnas[] = $columna;
            $valores[] = $valor;
        } else {
            $valores[$indice] = $valor;
        }
    }
    $pdo->exec(
        'INSERT INTO empresas_about (' . implode(', ', $columnas) . ') VALUES (' . implode(', ', $valores) . ')'
    );
}

insertar_about_crudo($pdoBarreras, []);
igual(1, contar_abouts($pdoBarreras), 'la inserción cruda mínima se acepta');

lanza_error_bd(fn() => insertar_about_crudo($pdoBarreras, ['prioridad' => "'Media'", 'version' => '2']), 'el esquema rechaza prioridad Media');
lanza_error_bd(fn() => insertar_about_crudo($pdoBarreras, ['prioridad' => "'Normal'", 'version' => '2']), 'el esquema rechaza prioridad Normal');
lanza_error_bd(fn() => insertar_about_crudo($pdoBarreras, ['alcance' => "'otro'", 'version' => '2']), 'el esquema rechaza un alcance fuera del catálogo');
lanza_error_bd(fn() => insertar_about_crudo($pdoBarreras, ['profundidad' => "'media'", 'version' => '2']), 'el esquema rechaza una profundidad fuera del catálogo');
lanza_error_bd(fn() => insertar_about_crudo($pdoBarreras, ['estado' => "'pendiente'", 'version' => '2']), 'el esquema rechaza un estado fuera del catálogo');
lanza_error_bd(fn() => insertar_about_crudo($pdoBarreras, ['version' => '1']), 'el esquema impide repetir empresa, puesto y versión');
lanza_error_bd(fn() => insertar_about_crudo($pdoBarreras, ['postulacion_id' => '999', 'version' => '2']), 'el esquema exige una postulación existente');

// La empresa y las fechas son obligatorias.
lanza_error_bd(function () use ($pdoBarreras) {
    $pdoBarreras->exec("
        INSERT INTO empresas_about
            (empresa_texto, puesto, alcance, profundidad, prioridad,
             version, estado, creada, actualizada)
        VALUES ('ACME', '', 'empresa', 'rapida', 'Alta', 9, 'en_curso',
                '2026-12-01 08:00:00', '2026-12-01 08:00:00')
    ");
}, 'el esquema exige empresa_clave');
lanza_error_bd(function () use ($pdoBarreras) {
    $pdoBarreras->exec("
        INSERT INTO empresas_about
            (empresa_clave, empresa_texto, puesto, alcance, profundidad, prioridad,
             version, estado)
        VALUES ('acme-dos', 'ACME DOS', '', 'empresa', 'rapida', 'Alta', 9, 'en_curso')
    ");
}, 'el esquema exige las fechas de creación y actualización');

// Borrar la postulación no borra el about: lo deja sin postulación.
$pdoBarreras->exec('DELETE FROM postulaciones WHERE id = 1');
igual(1, contar_abouts($pdoBarreras), 'borrar la postulación no borra el about');
igual(null, $pdoBarreras->query('SELECT postulacion_id FROM empresas_about WHERE version = 1')->fetchColumn(), 'borrar la postulación deja el about sin postulación');

// ─── Migración idempotente y paridad con schema.sql ─────────────────────
$pdoViejo = pdo_temporal(ruta_temporal('migracion'));
$pdoViejo->exec('CREATE TABLE postulaciones (id INTEGER PRIMARY KEY, empresa TEXT)');
$pdoViejo->exec("INSERT INTO postulaciones (empresa) VALUES ('Entidad intacta')");
$pdoViejo->exec("INSERT INTO postulaciones (empresa) VALUES ('Otra entidad')");

igual(true, migrar_about($pdoViejo), 'la primera migración crea la tabla empresas_about');
igual(false, migrar_about($pdoViejo), 'la segunda migración no hace nada');
igual(false, migrar_about($pdoViejo), 'la tercera migración tampoco hace nada');
igual(2, (int) $pdoViejo->query('SELECT COUNT(*) FROM postulaciones')->fetchColumn(), 'la migración no toca las postulaciones');

$pdoEsquema = pdo_desde_esquema(ruta_temporal('paridad'));
igual(
    columnas_bd($pdoEsquema, 'empresas_about'),
    columnas_bd($pdoViejo, 'empresas_about'),
    'la tabla migrada tiene las mismas columnas que el esquema'
);
igual(
    ['id', 'postulacion_id', 'empresa_clave', 'empresa_texto', 'puesto', 'alcance',
     'profundidad', 'prioridad', 'version', 'estado', 'contenido_md', 'datos_json',
     'fuentes_json', 'modelo', 'error', 'creada', 'actualizada', 'finalizada'],
    array_column($pdoViejo->query('PRAGMA table_info(empresas_about)')->fetchAll(), 'name'),
    'empresas_about trae todas las columnas acordadas'
);
igual(
    1,
    (int) $pdoViejo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'index' AND name = 'idx_empresas_about_clave'")->fetchColumn(),
    'la migración crea el índice de búsqueda por empresa y puesto'
);
igual(
    1,
    (int) $pdoEsquema->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'index' AND name = 'idx_empresas_about_clave'")->fetchColumn(),
    'el esquema trae el mismo índice'
);

// La tabla migrada conserva los CHECK y funciona con el modelo.
lanza_error_bd(function () use ($pdoViejo) {
    $pdoViejo->exec("
        INSERT INTO empresas_about
            (empresa_clave, empresa_texto, puesto, alcance, profundidad, prioridad,
             version, estado, creada, actualizada)
        VALUES ('acme', 'ACME', '', 'empresa', 'media', 'Alta', 1, 'en_curso',
                '2026-12-01 08:00:00', '2026-12-01 08:00:00')
    ");
}, 'la tabla migrada conserva el CHECK de profundidad');
$idMigrado = crear_about_empresa(['empresa' => 'Entidad intacta', 'prioridad' => 'Alta'], $pdoViejo);
igual('en_curso', obtener_about_por_id($idMigrado, $pdoViejo)['estado'], 'el about migrado nace en curso');

// ─── Cierre ─────────────────────────────────────────────────────────────
unset($pdo, $pdoBarreras, $pdoViejo, $pdoEsquema, $antesPostulacion, $despuesPostulacion);

foreach ($rutas_temporales as $ruta) {
    @unlink($ruta);
}

if ($fallos === 0) {
    echo "OK: {$total} comprobaciones\n";
    exit(0);
}

echo "FALLARON {$fallos} de {$total} comprobaciones\n";
exit(1);
