<?php
/**
 * tests/prueba_briefing.php
 * Pruebas del Brief diario (T1 de odd/tasks/brief-diario.md; S1, S5, S9, S11).
 *
 * Uso: php tests/prueba_briefing.php
 *
 * Trabaja sobre bases temporales creadas desde database/schema.sql o desde
 * migrar_briefing(), nunca sobre database/gestor_postulaciones.sqlite.
 * Todas las funciones del modelo aceptan un PDO explícito justamente para
 * esto, y la migración expone migrar_briefing() para correrla sobre una base
 * temporal.
 */

require_once __DIR__ . '/../app/briefing.php';
require_once __DIR__ . '/../app/persona_interes.php';
require_once __DIR__ . '/../database/migrar_briefing.php';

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

// ─── Bases temporales ───────────────────────────────────────────────────
$rutas_temporales = [];

function ruta_temporal(string $nombre): string {
    global $rutas_temporales;
    $ruta = sys_get_temp_dir() . '/prueba_briefing_' . getmypid() . '_' . $nombre . '.sqlite';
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

function contar_briefings(PDO $pdo): int {
    return (int) $pdo->query('SELECT COUNT(*) FROM briefings')->fetchColumn();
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

// ─── Catálogos ──────────────────────────────────────────────────────────
igual('manana, noche', implode(', ', BRIEFING_PERIODOS), 'el catálogo de períodos es el acordado');
igual(
    'pendiente, en_curso, completo, parcial, error',
    implode(', ', BRIEFING_ESTADOS),
    'el catálogo de estados es el acordado'
);
igual('completo, parcial, error', implode(', ', BRIEFING_ESTADOS_FINALES), 'los estados finales son los acordados');
cierto(estado_briefing_es_final('completo'), 'completo es un estado final');
cierto(estado_briefing_es_final('parcial'), 'parcial es un estado final');
cierto(estado_briefing_es_final('error'), 'error es un estado final');
cierto(!estado_briefing_es_final('pendiente'), 'pendiente no es final');
cierto(!estado_briefing_es_final('en_curso'), 'en_curso no es final');

// ─── Validación de fecha y período ──────────────────────────────────────
igual('2026-12-01', normalizar_fecha_briefing('  2026-12-01  '), 'la fecha se recorta y se acepta');
lanza_excepcion_con_mensaje(
    fn() => normalizar_fecha_briefing(''),
    'La fecha del brief debe ser una fecha válida (AAAA-MM-DD).',
    'una fecha vacía se rechaza'
);
lanza_excepcion(fn() => normalizar_fecha_briefing('2026-13-01'), 'un mes fuera de rango se rechaza');
lanza_excepcion(fn() => normalizar_fecha_briefing('2026-02-30'), 'un día imposible se rechaza');
lanza_excepcion(fn() => normalizar_fecha_briefing('01/12/2026'), 'el formato d/m/Y se rechaza');
lanza_excepcion(fn() => normalizar_fecha_briefing('2026-12-1'), 'una fecha sin cero a la izquierda se rechaza');
lanza_excepcion(fn() => normalizar_fecha_briefing('2026-12-01 08:00:00'), 'la fecha con hora se rechaza');

igual('manana', normalizar_periodo_briefing('manana'), 'manana es un período válido');
igual('noche', normalizar_periodo_briefing(' noche '), 'noche se recorta y se acepta');
lanza_excepcion_con_mensaje(
    fn() => normalizar_periodo_briefing('tarde'),
    'El período del brief no es válido: usá manana o noche.',
    'un período fuera del catálogo se rechaza'
);
lanza_excepcion(fn() => normalizar_periodo_briefing('Mañana'), 'el período distingue mayúsculas y acentos');
lanza_excepcion_con_mensaje(
    fn() => normalizar_estado_briefing('listo'),
    'El estado del brief no es válido.',
    'un estado fuera del catálogo se rechaza'
);

// ─── Validación de JSON ─────────────────────────────────────────────────
igual(null, normalizar_json_briefing(null, 'datos_json'), 'un JSON nulo se guarda como null');
igual(null, normalizar_json_briefing('', 'datos_json'), 'un JSON vacío se guarda como null');
igual(null, normalizar_json_briefing('   ', 'datos_json'), 'un JSON en blanco se guarda como null');
igual('{"a":1}', normalizar_json_briefing(['a' => 1], 'datos_json'), 'un arreglo se guarda como JSON');
igual('["x","y"]', normalizar_json_briefing(['x', 'y'], 'datos_json'), 'una lista se guarda como JSON');
igual(
    '{"mensaje":"Café ñandú"}',
    normalizar_json_briefing(['mensaje' => 'Café ñandú'], 'datos_json'),
    'el JSON conserva los acentos sin escaparlos'
);
igual(
    '{"a":1}',
    normalizar_json_briefing('{ "a" : 1 }', 'datos_json'),
    'un JSON en texto se valida y se guarda canónico'
);
igual(
    '[{"postulacion":1}]',
    normalizar_json_briefing('[{"postulacion":1}]', 'datos_json'),
    'una lista en texto se acepta'
);
lanza_excepcion_con_mensaje(
    fn() => normalizar_json_briefing('{"a":', 'datos_json'),
    'El campo datos_json del brief debe ser un arreglo JSON válido.',
    'un JSON mal formado se rechaza'
);
lanza_excepcion(
    fn() => normalizar_json_briefing('"solo texto"', 'datos_json'),
    'un JSON escalar de texto se rechaza: debe ser arreglo'
);
lanza_excepcion(
    fn() => normalizar_json_briefing('42', 'datos_json'),
    'un JSON numérico se rechaza: debe ser arreglo'
);
lanza_excepcion(
    fn() => normalizar_json_briefing(42, 'datos_json'),
    'un número recibido como dato se rechaza'
);
lanza_excepcion(
    fn() => normalizar_json_briefing(true, 'fuentes_json'),
    'un booleano recibido como dato se rechaza'
);

// ─── Alta de un brief ───────────────────────────────────────────────────
$id = guardar_briefing([
    'fecha'        => '2026-12-01',
    'periodo'      => 'manana',
    'resumen'      => 'Dos postulaciones nuevas, un mensaje de LinkedIn.',
    'datos_json'   => ['postulaciones' => 2, 'mensajes' => 1],
    'fuentes_json' => [['nombre' => 'job-search/jobs.json', 'estado' => 'ok']],
], $pdo);

cierto($id > 0, 'guardar_briefing devuelve un id');
$guardado = obtener_briefing_por_id($id, $pdo);
igual('2026-12-01', $guardado['fecha'], 'se guardó la fecha');
igual('manana', $guardado['periodo'], 'se guardó el período');
igual('pendiente', $guardado['estado'], 'un brief nuevo nace pendiente');
igual('Dos postulaciones nuevas, un mensaje de LinkedIn.', $guardado['resumen'], 'se guardó el resumen');
igual('{"postulaciones":2,"mensajes":1}', $guardado['datos_json'], 'los datos se guardaron como JSON');
igual(
    '[{"nombre":"job-search/jobs.json","estado":"ok"}]',
    $guardado['fuentes_json'],
    'las fuentes se guardaron como JSON'
);
igual(null, $guardado['error'], 'sin error queda en null');
igual(null, $guardado['finalizada'], 'un brief pendiente no tiene finalizada');
cierto_marca_tiempo($guardado['creada'], 'creada trae marca de tiempo');
cierto_marca_tiempo($guardado['actualizada'], 'actualizada trae marca de tiempo');

// Brief mínimo: opcionales en null y estado por defecto.
$idMinimo = guardar_briefing(['fecha' => '2026-12-02', 'periodo' => 'noche'], $pdo);
$minimo = obtener_briefing_por_id($idMinimo, $pdo);
igual('pendiente', $minimo['estado'], 'el estado por defecto es pendiente');
igual(null, $minimo['resumen'], 'sin resumen queda en null');
igual(null, $minimo['datos_json'], 'sin datos queda en null');
igual(null, $minimo['fuentes_json'], 'sin fuentes queda en null');
igual(null, $minimo['error'], 'sin error queda en null');

// ─── Upsert sobre la misma fecha y período ──────────────────────────────
$pdo->exec("UPDATE briefings SET actualizada = '2026-01-01 08:00:00' WHERE id = {$id}");
$idRepetido = guardar_briefing([
    'fecha'      => '2026-12-01',
    'periodo'    => 'manana',
    'resumen'    => 'Resumen corregido.',
    'datos_json' => ['postulaciones' => 3],
], $pdo);

igual($id, $idRepetido, 'guardar de nuevo la misma fecha y período devuelve el mismo id');
igual(2, contar_briefings($pdo), 'la segunda escritura no crea otra fila');
$repetido = obtener_briefing_por_id($id, $pdo);
igual('Resumen corregido.', $repetido['resumen'], 'la segunda escritura actualiza el resumen');
igual('{"postulaciones":3}', $repetido['datos_json'], 'la segunda escritura actualiza los datos');
igual($guardado['creada'], $repetido['creada'], 'el upsert no toca creada');
cierto($repetido['actualizada'] > '2026-01-01 08:00:00', 'el upsert refresca actualizada');

// El mismo día con el otro período sí es otro brief.
$idMismoDia = guardar_briefing(['fecha' => '2026-12-01', 'periodo' => 'noche'], $pdo);
cierto($idMismoDia !== $id, 'el mismo día en otro período es otro brief');
igual(3, contar_briefings($pdo), 'el brief de la noche se guardó aparte');

// Un estado explícito inválido no llega a la base.
$filas_antes = contar_briefings($pdo);
lanza_excepcion(
    fn() => guardar_briefing(['fecha' => '2026-12-09', 'periodo' => 'manana', 'estado' => 'listo'], $pdo),
    'un estado inválido se rechaza antes de escribir'
);
lanza_excepcion(
    fn() => guardar_briefing(['fecha' => '2026-12-09', 'periodo' => 'tarde'], $pdo),
    'un período inválido se rechaza antes de escribir'
);
lanza_excepcion(
    fn() => guardar_briefing(['fecha' => '09/12/2026', 'periodo' => 'manana'], $pdo),
    'una fecha inválida se rechaza antes de escribir'
);
lanza_excepcion(
    fn() => guardar_briefing(['fecha' => '2026-12-09', 'periodo' => 'manana', 'datos_json' => '{"a":'], $pdo),
    'un JSON inválido se rechaza antes de escribir'
);
lanza_excepcion(
    fn() => guardar_briefing(['fecha' => ['2026-12-09'], 'periodo' => 'manana'], $pdo),
    'una fecha recibida como array se rechaza'
);
igual($filas_antes, contar_briefings($pdo), 'las escrituras rechazadas no dejan filas');

// ─── Lectura por fecha y período ────────────────────────────────────────
$porClave = obtener_briefing_por_fecha_periodo('2026-12-01', 'noche', $pdo);
igual($idMismoDia, (int) $porClave['id'], 'se lee el brief por fecha y período');
igual(null, obtener_briefing_por_fecha_periodo('2026-12-31', 'manana', $pdo), 'sin brief devuelve null');
igual(null, obtener_briefing_por_id(999999, $pdo), 'un id inexistente devuelve null');
lanza_excepcion(
    fn() => obtener_briefing_por_fecha_periodo('2026-12-01', 'tarde', $pdo),
    'leer con un período inválido se rechaza'
);
lanza_excepcion(
    fn() => obtener_briefing_por_fecha_periodo('01/12/2026', 'manana', $pdo),
    'leer con una fecha inválida se rechaza'
);

// ─── Orden y filtros del historial ──────────────────────────────────────
$pdoOrden = pdo_desde_esquema(ruta_temporal('orden'));
foreach ([
    ['2026-11-30', 'noche'],
    ['2026-12-01', 'manana'],
    ['2026-12-01', 'noche'],
    ['2026-11-29', 'manana'],
] as [$fecha, $periodo]) {
    guardar_briefing(['fecha' => $fecha, 'periodo' => $periodo], $pdoOrden);
}

igual(
    ['2026-12-01 noche', '2026-12-01 manana', '2026-11-30 noche', '2026-11-29 manana'],
    array_map(fn(array $b) => $b['fecha'] . ' ' . $b['periodo'], obtener_briefings([], $pdoOrden)),
    'el historial va de más reciente a más antiguo, con la noche antes que la mañana'
);
igual(
    ['2026-12-01 noche'],
    array_map(
        fn(array $b) => $b['fecha'] . ' ' . $b['periodo'],
        obtener_briefings(['periodo' => 'noche', 'limite' => 1], $pdoOrden)
    ),
    'el historial acepta filtro de período y límite'
);
igual(4, count(obtener_briefings(['periodo' => 'tarde'], $pdoOrden)), 'un período fuera del catálogo se ignora');
igual(4, count(obtener_briefings(['estado' => 'inventado'], $pdoOrden)), 'un estado fuera del catálogo se ignora');
igual(4, count(obtener_briefings(['limite' => 0], $pdoOrden)), 'un límite en cero se ignora');
igual(4, count(obtener_briefings(['limite' => -3], $pdoOrden)), 'un límite negativo no rompe el listado');

$pdo->exec("UPDATE briefings SET estado = 'completo' WHERE id = {$id}");
igual(
    [$id],
    array_map(fn(array $b) => (int) $b['id'], obtener_briefings(['estado' => 'completo'], $pdo)),
    'el historial filtra por estado'
);

// último brief
$pdoUltimo = pdo_desde_esquema(ruta_temporal('ultimo'));
igual(null, obtener_ultimo_briefing($pdoUltimo), 'sin briefs, el último es null');
guardar_briefing(['fecha' => '2026-12-01', 'periodo' => 'manana'], $pdoUltimo);
guardar_briefing(['fecha' => '2026-12-02', 'periodo' => 'manana'], $pdoUltimo);
$ultimo = obtener_ultimo_briefing($pdoUltimo);
igual('2026-12-02 manana', $ultimo['fecha'] . ' ' . $ultimo['periodo'], 'el último brief es el más reciente');
guardar_briefing(['fecha' => '2026-12-02', 'periodo' => 'noche'], $pdoUltimo);
$ultimo = obtener_ultimo_briefing($pdoUltimo);
igual('2026-12-02 noche', $ultimo['fecha'] . ' ' . $ultimo['periodo'], 'la noche del mismo día es el último');

// ─── Transiciones de estado y finalización ──────────────────────────────
$pdoEstado = pdo_desde_esquema(ruta_temporal('estado'));
$idEstado = guardar_briefing(['fecha' => '2026-12-03', 'periodo' => 'manana'], $pdoEstado);
$pdoEstado->exec("UPDATE briefings SET actualizada = '2026-01-01 08:00:00' WHERE id = {$idEstado}");

marcar_briefing_en_curso($idEstado, $pdoEstado);
$enCurso = obtener_briefing_por_id($idEstado, $pdoEstado);
igual('en_curso', $enCurso['estado'], 'el brief pasa a en_curso');
igual(null, $enCurso['finalizada'], 'un brief en curso no tiene finalizada');
igual(null, $enCurso['error'], 'un brief en curso no arrastra error');
cierto($enCurso['actualizada'] > '2026-01-01 08:00:00', 'pasar a en_curso refresca actualizada');

finalizar_briefing($idEstado, 'completo', ['resumen' => 'Todo consultado.'], $pdoEstado);
$completo = obtener_briefing_por_id($idEstado, $pdoEstado);
igual('completo', $completo['estado'], 'el brief se finaliza como completo');
igual('Todo consultado.', $completo['resumen'], 'finalizar guarda el resumen');
igual(null, $completo['error'], 'un brief completo no tiene error');
cierto_marca_tiempo($completo['finalizada'], 'finalizar sella finalizada');

finalizar_briefing($idEstado, 'parcial', [
    'resumen' => 'Gmail no respondió; el resto se consultó.',
    'error'   => 'Gmail no disponible (IMAP timeout).',
], $pdoEstado);
$parcial = obtener_briefing_por_id($idEstado, $pdoEstado);
igual('parcial', $parcial['estado'], 'el brief se finaliza como parcial');
igual('Gmail no disponible (IMAP timeout).', $parcial['error'], 'el brief parcial deja el error visible');
cierto_marca_tiempo($parcial['finalizada'], 'el brief parcial también sella finalizada');

finalizar_briefing($idEstado, 'error', ['error' => 'Codex no respondió.'], $pdoEstado);
$conError = obtener_briefing_por_id($idEstado, $pdoEstado);
igual('error', $conError['estado'], 'el brief se finaliza como error');
igual('Codex no respondió.', $conError['error'], 'el estado de error guarda el motivo');
cierto_marca_tiempo($conError['finalizada'], 'el estado de error sella finalizada');

// Reintento: volver a en_curso limpia la finalización y el error anteriores.
marcar_briefing_en_curso($idEstado, $pdoEstado);
$reintento = obtener_briefing_por_id($idEstado, $pdoEstado);
igual('en_curso', $reintento['estado'], 'un brief finalizado puede volver a en_curso');
igual(null, $reintento['finalizada'], 'volver a en_curso limpia finalizada');
igual(null, $reintento['error'], 'volver a en_curso limpia el error anterior');

$antesRechazo = obtener_briefing_por_id($idEstado, $pdoEstado);
lanza_excepcion(
    fn() => finalizar_briefing($idEstado, 'pendiente', [], $pdoEstado),
    'finalizar en un estado no final se rechaza'
);
lanza_excepcion(
    fn() => finalizar_briefing($idEstado, 'en_curso', [], $pdoEstado),
    'finalizar en en_curso se rechaza'
);
igual($antesRechazo, obtener_briefing_por_id($idEstado, $pdoEstado), 'una finalización rechazada no altera la fila');

$idRechazos = guardar_briefing(['fecha' => '2026-12-08', 'periodo' => 'noche'], $pdoEstado);
lanza_excepcion_con_mensaje(
    fn() => finalizar_briefing($idRechazos, 'parcial', [], $pdoEstado),
    'Un brief parcial necesita un resumen.',
    'finalizar en parcial sin resumen se rechaza'
);
lanza_excepcion_con_mensaje(
    fn() => finalizar_briefing($idRechazos, 'error', [], $pdoEstado),
    'Un brief en error necesita un mensaje de error.',
    'finalizar en error sin motivo se rechaza'
);
lanza_excepcion_con_mensaje(
    fn() => finalizar_briefing(999999, 'completo', [], $pdoEstado),
    'El brief indicado no existe.',
    'finalizar un id inexistente se rechaza'
);
lanza_excepcion(
    fn() => marcar_briefing_en_curso(999999, $pdoEstado),
    'pasar a en_curso un id inexistente se rechaza'
);
$sinFinalizar = obtener_briefing_por_id($idRechazos, $pdoEstado);
igual('pendiente', $sinFinalizar['estado'], 'una finalización rechazada deja el brief como estaba');
igual(null, $sinFinalizar['finalizada'], 'una finalización rechazada no sella finalizada');

// ─── CHECK y UNIQUE del esquema como segunda barrera ────────────────────
$pdoBarreras = pdo_desde_esquema(ruta_temporal('barreras'));

lanza_error_bd(function () use ($pdoBarreras) {
    $pdoBarreras->exec("
        INSERT INTO briefings (fecha, periodo, estado, creada, actualizada)
        VALUES ('2026-12-04', 'tarde', 'pendiente', '2026-12-04 08:00:00', '2026-12-04 08:00:00')
    ");
}, 'el esquema rechaza un período fuera del catálogo');

lanza_error_bd(function () use ($pdoBarreras) {
    $pdoBarreras->exec("
        INSERT INTO briefings (fecha, periodo, estado, creada, actualizada)
        VALUES ('2026-12-04', 'manana', 'listo', '2026-12-04 08:00:00', '2026-12-04 08:00:00')
    ");
}, 'el esquema rechaza un estado fuera del catálogo');

lanza_error_bd(function () use ($pdoBarreras) {
    $pdoBarreras->exec("
        INSERT INTO briefings (fecha, estado, creada, actualizada)
        VALUES ('2026-12-04', 'pendiente', '2026-12-04 08:00:00', '2026-12-04 08:00:00')
    ");
}, 'el esquema exige el período');

guardar_briefing(['fecha' => '2026-12-05', 'periodo' => 'manana'], $pdoBarreras);
lanza_error_bd(function () use ($pdoBarreras) {
    $pdoBarreras->exec("
        INSERT INTO briefings (fecha, periodo, estado, creada, actualizada)
        VALUES ('2026-12-05', 'manana', 'pendiente', '2026-12-05 08:00:00', '2026-12-05 08:00:00')
    ");
}, 'el esquema impide dos briefs con la misma fecha y período');

// ─── Migración idempotente y paridad con schema.sql ─────────────────────
$pdoViejo = pdo_temporal(ruta_temporal('migracion'));
$pdoViejo->exec('CREATE TABLE postulaciones (id INTEGER PRIMARY KEY, empresa TEXT)');
$pdoViejo->exec("INSERT INTO postulaciones (empresa) VALUES ('Entidad intacta')");

$primera = migrar_briefing($pdoViejo);
igual(true, $primera['briefings'], 'la primera migración crea la tabla briefings');
igual(true, $primera['personas_interes_mensajes'], 'la primera migración crea la tabla de mensajes');
igual(true, $primera['personas_interes'], 'la primera migración crea personas_interes si faltaba');
$segunda = migrar_briefing($pdoViejo);
igual(false, $segunda['briefings'], 'la segunda migración no toca briefings');
igual(false, $segunda['personas_interes_mensajes'], 'la segunda migración no toca los mensajes');
igual(false, $segunda['personas_interes'], 'la segunda migración no toca personas_interes');
$tercera = migrar_briefing($pdoViejo);
igual(false, $tercera['briefings'], 'la tercera migración tampoco hace nada');
igual(
    1,
    (int) $pdoViejo->query('SELECT COUNT(*) FROM postulaciones')->fetchColumn(),
    'la migración no toca otras tablas'
);

$pdoEsquema = pdo_desde_esquema(ruta_temporal('paridad'));
igual(
    columnas_bd($pdoEsquema, 'briefings'),
    columnas_bd($pdoViejo, 'briefings'),
    'la tabla briefings migrada tiene las mismas columnas que el esquema'
);
igual(
    columnas_bd($pdoEsquema, 'personas_interes_mensajes'),
    columnas_bd($pdoViejo, 'personas_interes_mensajes'),
    'la tabla de mensajes migrada tiene las mismas columnas que el esquema'
);
igual(
    ['id', 'fecha', 'periodo', 'estado', 'resumen', 'datos_json', 'fuentes_json', 'error',
     'creada', 'actualizada', 'finalizada'],
    array_column($pdoViejo->query('PRAGMA table_info(briefings)')->fetchAll(), 'name'),
    'briefings trae todas las columnas acordadas'
);
igual(
    ['id', 'persona_id', 'fecha', 'direccion', 'resumen', 'url_hilo', 'sincronizado_en', 'creada', 'clave'],
    array_column($pdoViejo->query('PRAGMA table_info(personas_interes_mensajes)')->fetchAll(), 'name'),
    'personas_interes_mensajes trae todas las columnas acordadas'
);

// La migración deja funcionando el catálogo, las barreras y la FK en cascada.
$idMigrado = guardar_briefing(['fecha' => '2026-12-06', 'periodo' => 'noche'], $pdoViejo);
igual('pendiente', obtener_briefing_por_id($idMigrado, $pdoViejo)['estado'], 'el brief migrado nace pendiente');

lanza_error_bd(function () use ($pdoViejo) {
    $pdoViejo->exec("
        INSERT INTO briefings (fecha, periodo, estado, creada, actualizada)
        VALUES ('2026-12-07', 'madrugada', 'pendiente', '2026-12-07 08:00:00', '2026-12-07 08:00:00')
    ");
}, 'la tabla migrada conserva el CHECK de período');

lanza_error_bd(function () use ($pdoViejo) {
    $pdoViejo->exec("
        INSERT INTO personas_interes_mensajes
            (persona_id, fecha, direccion, resumen, sincronizado_en, creada, clave)
        VALUES (1, '2026-12-07 09:00:00', 'otro', 'Resumen', '2026-12-07 09:00:00', '2026-12-07 09:00:00', 'clave-barrera')
    ");
}, 'la tabla migrada conserva el CHECK de dirección');

// La migración también sirve sobre una base vieja sin personas_interes.
$idPersona = crear_persona_interes(['nombre' => 'Contacto migrado'], $pdoViejo);
$idMensaje = crear_mensaje_persona_interes([
    'persona_id' => $idPersona,
    'fecha'      => '2026-12-07 09:00:00',
    'direccion'  => 'enviado',
    'resumen'    => 'Le escribí para pedir consejo.',
], $pdoViejo);
cierto($idMensaje > 0, 'la migración deja crear mensajes sobre la base temporal');
eliminar_persona_interes($idPersona, $pdoViejo);
igual(
    0,
    (int) $pdoViejo->query('SELECT COUNT(*) FROM personas_interes_mensajes')->fetchColumn(),
    'la tabla migrada borra los mensajes en cascada'
);

$pdoViejoSinPersonas = pdo_temporal(ruta_temporal('migracion_personas'));
$resultadoSinPersonas = migrar_briefing($pdoViejoSinPersonas);
igual(true, $resultadoSinPersonas['personas_interes'], 'la migración crea personas_interes si faltaba');
igual(true, $resultadoSinPersonas['briefings'], 'la migración crea briefings');
igual(true, $resultadoSinPersonas['personas_interes_mensajes'], 'la migración crea los mensajes');
$pdoViejoSinPersonas->exec("
    INSERT INTO personas_interes (nombre, creada, actualizada)
    VALUES ('Contacto de base vieja', '2026-12-07 09:00:00', '2026-12-07 09:00:00')
");
cierto(
    crear_mensaje_persona_interes([
        'persona_id' => 1,
        'fecha'      => '2026-12-07 09:00:00',
        'direccion'  => 'recibido',
        'resumen'    => 'Me respondió.',
    ], $pdoViejoSinPersonas) > 0,
    'la FK de mensajes funciona en una base vieja migrada'
);

// ─── Etiquetas para la vista ────────────────────────────────────────────
igual('Mañana', etiqueta_periodo_briefing('manana'), 'manana tiene etiqueta legible');
igual('Noche', etiqueta_periodo_briefing('noche'), 'noche tiene etiqueta legible');
igual('Pendiente', etiqueta_estado_briefing('pendiente'), 'pendiente tiene etiqueta legible');
igual('En curso', etiqueta_estado_briefing('en_curso'), 'en_curso tiene etiqueta legible');
igual('Completo', etiqueta_estado_briefing('completo'), 'completo tiene etiqueta legible');
igual('Parcial', etiqueta_estado_briefing('parcial'), 'parcial tiene etiqueta legible');
igual('Error', etiqueta_estado_briefing('error'), 'error tiene etiqueta legible');
igual('estado-badge--pendiente', clase_estado_briefing('pendiente'), 'pendiente tiene clase de píldora');
igual('estado-badge--en_curso', clase_estado_briefing('en_curso'), 'en_curso tiene clase de píldora');
igual('estado-badge--completo', clase_estado_briefing('completo'), 'completo tiene clase de píldora');
igual('estado-badge--parcial', clase_estado_briefing('parcial'), 'parcial tiene clase de píldora');
igual('estado-badge--error', clase_estado_briefing('error'), 'error tiene clase de píldora');

// ─── Cierre ─────────────────────────────────────────────────────────────
$pdo = null;
$pdoOrden = null;
$pdoUltimo = null;
$pdoEstado = null;
$pdoBarreras = null;
$pdoViejo = null;
$pdoEsquema = null;
$pdoViejoSinPersonas = null;

foreach ($rutas_temporales as $ruta) {
    @unlink($ruta);
}

if ($fallos === 0) {
    echo "OK: {$total} comprobaciones\n";
    exit(0);
}

echo "FALLARON {$fallos} de {$total} comprobaciones\n";
exit(1);
