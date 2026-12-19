<?php
/**
 * tests/prueba_chequeo.php
 * Pruebas del chequeo rápido de empresa (T1 y T2 de
 * odd/tasks/chequeo-empresa.md; S1, S2, S3, S4 y S5).
 *
 * Uso: php tests/prueba_chequeo.php
 *
 * Trabaja sobre bases temporales creadas desde database/schema.sql o desde
 * migrar_chequeo(), nunca sobre database/gestor_postulaciones.sqlite. Todas
 * las funciones del modelo aceptan un PDO explícito justamente para esto.
 */

require_once __DIR__ . '/../app/chequeo.php';
require_once __DIR__ . '/../database/migrar_chequeo.php';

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
    $ruta = sys_get_temp_dir() . '/prueba_chequeo_' . getmypid() . '_' . $nombre . '.sqlite';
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
 * Siembra cuatro postulaciones con las cuatro prioridades posibles (S3).
 */
function sembrar_postulaciones(PDO $pdo): void {
    $pdo->exec("
        INSERT INTO postulaciones
            (id, empresa, puesto, plataforma, url_oferta, fecha_postulacion,
             fecha_ultima_actualizacion, estado, prioridad, notas)
        VALUES
            (1, 'Grupo Recupera', 'Gestor de cobranzas', 'Computrabajo',
             'https://example.com/recupera', '2026-12-01 09:00',
             '2026-12-02 10:30', 'Postulado', 'Normal', 'Remoto según el aviso.'),
            (2, 'Interbank', 'Analista de riesgos', 'LinkedIn',
             NULL, '2026-11-10 08:00', '2026-11-10 08:00', 'Postulado', 'Ideal', NULL),
            (3, 'Caja Arequipa', 'Analista MIS', 'Bumeran',
             NULL, '2026-11-20 12:00', '2026-12-05 18:45', 'Postulado', 'Alta', NULL),
            (4, 'Mapfre', 'Practicante de fraude', 'Portal',
             NULL, '2026-10-01 07:00', '2026-10-01 07:00', 'Rechazado', 'Media', NULL)
    ");
}

function contar_chequeos(PDO $pdo): int {
    return (int) $pdo->query('SELECT COUNT(*) FROM chequeos_empresa')->fetchColumn();
}

function nombres_columnas(PDO $pdo, string $tabla): array {
    $filas = $pdo->query('PRAGMA table_info(' . $tabla . ')')->fetchAll();
    return array_map(fn(array $f) => $f['name'], $filas);
}

/**
 * Cinco señales con el veredicto esperado, para no repetir el arreglo.
 */
function senales(array $cambios = []): array {
    $base = [
        'planilla'          => 'si',
        'modalidad_real'    => 'si',
        'sede_viable'       => 'si',
        'reputacion'        => 'si',
        'sin_quejas_plata'  => 'si',
    ];
    return array_merge($base, $cambios);
}

$pdo = pdo_desde_esquema(ruta_temporal('general'));
sembrar_postulaciones($pdo);

// ─── Catálogos (S1) ─────────────────────────────────────────────────────
igual(
    'planilla, modalidad_real, sede_viable, reputacion, sin_quejas_plata',
    implode(', ', CHEQUEO_SENALES),
    'las cinco señales son exactamente las de la spec'
);
igual('si, no, no_dice', implode(', ', CHEQUEO_ESTADOS_SENAL), 'cada señal acepta si, no o no_dice');
igual('postular, dudar, puente, descartar', implode(', ', CHEQUEO_VEREDICTOS), 'los veredictos son cuatro');
igual(3, CHEQUEO_NO_DICE_LIMITE, 'con tres o más no_dice el veredicto es dudar');

// ─── Validación de cada señal (S1) ──────────────────────────────────────
igual('si', normalizar_estado_senal('  si  ', 'planilla'), 'el valor de la señal se recorta');
igual('no', normalizar_estado_senal('no', 'planilla'), 'no es un valor válido');
igual('no_dice', normalizar_estado_senal('no_dice', 'planilla'), 'no_dice es un valor válido');
lanza_excepcion_con_mensaje(
    fn() => normalizar_estado_senal('quizas', 'planilla'),
    'La señal "planilla" sólo acepta si, no o no_dice.',
    'un valor fuera del catálogo se rechaza'
);
lanza_excepcion_con_mensaje(
    fn() => normalizar_estado_senal('', 'modalidad_real'),
    'La señal "modalidad_real" sólo acepta si, no o no_dice.',
    'una señal vacía se rechaza'
);
lanza_excepcion_con_mensaje(
    fn() => normalizar_estado_senal('SI', 'sede_viable'),
    'La señal "sede_viable" sólo acepta si, no o no_dice.',
    'las mayúsculas no son un valor válido'
);

// Las cinco señales rechazan un valor inventado, cada una con su nombre.
foreach (CHEQUEO_SENALES as $senal) {
    lanza_excepcion_con_mensaje(
        fn() => normalizar_estado_senal('tal_vez', $senal),
        'La señal "' . $senal . '" sólo acepta si, no o no_dice.',
        'la señal ' . $senal . ' rechaza texto libre'
    );
}

// ─── Veredicto calculado (S2) ───────────────────────────────────────────
igual('postular', calcular_veredicto(senales()), 'sin ninguna señal en no el veredicto es postular');
igual(
    'dudar',
    calcular_veredicto(senales(['modalidad_real' => 'no'])),
    'una sola señal en no deja el veredicto en dudar'
);
igual(
    'descartar',
    calcular_veredicto(senales(['modalidad_real' => 'no', 'reputacion' => 'no'])),
    'dos señales en no descartan'
);
igual(
    'descartar',
    calcular_veredicto(senales([
        'planilla' => 'no', 'modalidad_real' => 'no', 'sede_viable' => 'no',
        'reputacion' => 'no', 'sin_quejas_plata' => 'no',
    ])),
    'cinco señales en no descartan'
);
igual(
    'puente',
    calcular_veredicto(senales(['planilla' => 'no', 'sede_viable' => 'si'])),
    'sin planilla y con sede viable el veredicto es puente'
);
igual(
    'puente',
    calcular_veredicto(senales(['planilla' => 'no', 'sede_viable' => 'si', 'sin_quejas_plata' => 'no_dice'])),
    'puente no necesita las otras señales en si'
);
igual(
    'dudar',
    calcular_veredicto(senales(['planilla' => 'no', 'sede_viable' => 'no_dice'])),
    'sin planilla y sin dato de sede no es puente: una sola señal en no deja dudar'
);
igual(
    'descartar',
    calcular_veredicto(senales(['planilla' => 'no', 'sede_viable' => 'no'])),
    'sin planilla y con sede inviable no es puente: dos señales en no descartan'
);
igual(
    'descartar',
    calcular_veredicto(senales(['planilla' => 'no', 'sede_viable' => 'no', 'reputacion' => 'no'])),
    'sin planilla, sede inviable y mala reputación descartan'
);
igual(
    'puente',
    calcular_veredicto(senales(['planilla' => 'no', 'sede_viable' => 'si', 'modalidad_real' => 'no'])),
    'puente manda antes que el conteo de no, en el orden de la spec'
);
igual(
    'postular',
    calcular_veredicto(senales(['reputacion' => 'no_dice', 'sin_quejas_plata' => 'no_dice'])),
    'dos no_dice no alcanzan para dudar'
);
igual(
    'dudar',
    calcular_veredicto(senales([
        'planilla' => 'no_dice', 'reputacion' => 'no_dice', 'sin_quejas_plata' => 'no_dice',
    ])),
    'tres no_dice sin ningún no dejan el veredicto en dudar'
);
igual(
    'dudar',
    calcular_veredicto(senales([
        'planilla' => 'no_dice', 'modalidad_real' => 'no_dice', 'sede_viable' => 'no_dice',
        'reputacion' => 'no_dice', 'sin_quejas_plata' => 'no_dice',
    ])),
    'cinco no_dice dejan el veredicto en dudar'
);
igual(
    'dudar',
    calcular_veredicto(senales(['modalidad_real' => 'no', 'planilla' => 'no_dice',
        'sede_viable' => 'no_dice', 'reputacion' => 'no_dice'])),
    'un no con tres no_dice sigue siendo una sola señal en no: dudar'
);

// Un veredicto inválido como señal se rechaza antes de calcular nada.
lanza_excepcion(
    fn() => calcular_veredicto(senales(['planilla' => 'a_veces'])),
    'calcular_veredicto valida las señales que recibe'
);

// ─── Migración (T1) ─────────────────────────────────────────────────────
cierto(!existe_tabla_chequeo($pdo, 'chequeos_empresa'), 'la base de partida no tiene la tabla del chequeo');
cierto(migrar_chequeo($pdo), 'la migración crea la tabla y lo informa');
cierto(existe_tabla_chequeo($pdo, 'chequeos_empresa'), 'la tabla existe después de migrar');
cierto(!migrar_chequeo($pdo), 'la segunda migración no hace nada: es idempotente');
igual(
    ['id', 'postulacion_id', 'planilla', 'modalidad_real', 'sede_viable', 'reputacion',
     'sin_quejas_plata', 'creada', 'actualizada'],
    nombres_columnas($pdo, 'chequeos_empresa'),
    'la tabla guarda las cinco señales y sus marcas de tiempo, sin veredicto guardado'
);
igual(0, contar_chequeos($pdo), 'la tabla nueva arranca vacía');

// Restricciones de la base: señales válidas y un único chequeo por postulación.
lanza_error_bd(
    fn() => $pdo->exec("INSERT INTO chequeos_empresa
        (postulacion_id, planilla, modalidad_real, sede_viable, reputacion, sin_quejas_plata, creada, actualizada)
        VALUES (1, 'tal_vez', 'si', 'si', 'si', 'si', '2026-12-10 10:00:00', '2026-12-10 10:00:00')"),
    'la base rechaza un valor de señal fuera del catálogo'
);
cierto(contar_chequeos($pdo) === 0, 'la señal inválida no deja filas');
$pdo->exec("INSERT INTO chequeos_empresa
    (postulacion_id, planilla, modalidad_real, sede_viable, reputacion, sin_quejas_plata, creada, actualizada)
    VALUES (1, 'no', 'no', 'si', 'no_dice', 'no', '2026-12-10 10:00:00', '2026-12-10 10:00:00')");
lanza_error_bd(
    fn() => $pdo->exec("INSERT INTO chequeos_empresa
        (postulacion_id, planilla, modalidad_real, sede_viable, reputacion, sin_quejas_plata, creada, actualizada)
        VALUES (1, 'si', 'si', 'si', 'si', 'si', '2026-12-10 11:00:00', '2026-12-10 11:00:00')"),
    'la base no acepta dos chequeos de la misma postulación (S4)'
);
igual(1, contar_chequeos($pdo), 'el duplicado rechazado no deja filas');
$pdo->exec('DELETE FROM chequeos_empresa');

// ─── Alta de un chequeo con prioridad Normal (S3) ───────────────────────
$antes = $pdo->query('SELECT * FROM postulaciones WHERE id = 1')->fetch();
$idChequeo = guardar_chequeo([
    'postulacion_id'   => 1,
    'planilla'         => 'no',
    'modalidad_real'   => 'no',
    'sede_viable'      => 'si',
    'reputacion'       => 'no_dice',
    'sin_quejas_plata' => 'no',
], $pdo);

cierto($idChequeo > 0, 'guardar_chequeo devuelve un id');
igual(1, contar_chequeos($pdo), 'el chequeo queda guardado');

$fila = $pdo->query('SELECT * FROM chequeos_empresa WHERE id = ' . (int) $idChequeo)->fetch();
igual(1, (int) $fila['postulacion_id'], 'se guardó la postulación');
igual('no', $fila['planilla'], 'se guardó planilla');
igual('no', $fila['modalidad_real'], 'se guardó modalidad_real');
igual('si', $fila['sede_viable'], 'se guardó sede_viable');
igual('no_dice', $fila['reputacion'], 'se guardó reputacion');
igual('no', $fila['sin_quejas_plata'], 'se guardó sin_quejas_plata');
cierto_marca_tiempo($fila['creada'], 'creada trae marca de tiempo');
cierto_marca_tiempo($fila['actualizada'], 'actualizada trae marca de tiempo');

// S3: la prioridad Normal no bloquea el chequeo y el chequeo no la cambia.
$despues = $pdo->query('SELECT * FROM postulaciones WHERE id = 1')->fetch();
igual('Normal', $despues['prioridad'], 'un chequeo se crea para una postulación con prioridad Normal');
igual($antes['prioridad'], $despues['prioridad'], 'guardar el chequeo no cambia la prioridad (S5)');
igual($antes['estado'], $despues['estado'], 'guardar el chequeo no cambia el estado (S5)');
igual(
    $antes['fecha_ultima_actualizacion'],
    $despues['fecha_ultima_actualizacion'],
    'guardar el chequeo no renueva fecha_ultima_actualizacion (S5)'
);

$leido = obtener_chequeo_por_postulacion(1, $pdo);
cierto($leido !== null, 'el chequeo se puede leer por postulación');
igual('puente', $leido['veredicto'] ?? null, 'la lectura calcula el veredicto, no lo lee de la base');
igual('no', $leido['planilla'], 'la lectura trae las señales guardadas');
igual(null, obtener_chequeo_por_postulacion(2, $pdo), 'una postulación sin chequeo devuelve null');

// ─── Un chequeo por postulación y refresco de actualizada (S4) ──────────
$pdo->exec("UPDATE chequeos_empresa SET actualizada = '2000-01-01 00:00:00' WHERE id = " . (int) $idChequeo);
$idSegundo = guardar_chequeo([
    'postulacion_id'   => 1,
    'planilla'         => 'si',
    'modalidad_real'   => 'si',
    'sede_viable'      => 'si',
    'reputacion'       => 'si',
    'sin_quejas_plata' => 'no_dice',
], $pdo);

igual($idChequeo, $idSegundo, 'guardar otra vez actualiza el chequeo existente, no crea otro');
igual(1, contar_chequeos($pdo), 'sigue habiendo un solo chequeo para la postulación (S4)');
$refrescado = $pdo->query('SELECT * FROM chequeos_empresa WHERE id = ' . (int) $idChequeo)->fetch();
igual('si', $refrescado['planilla'], 'el segundo guardado reemplaza las señales');
igual('no_dice', $refrescado['sin_quejas_plata'], 'el segundo guardado guarda las cinco señales nuevas');
cierto(
    $refrescado['actualizada'] !== '2000-01-01 00:00:00',
    'guardar de nuevo refresca actualizada'
);
cierto_marca_tiempo($refrescado['actualizada'], 'actualizada sigue en formato de marca de tiempo');

// Una señal inválida no toca lo guardado.
lanza_excepcion_con_mensaje(
    fn() => guardar_chequeo(['postulacion_id' => 1] + senales(['reputacion' => 'regular']), $pdo),
    'La señal "reputacion" sólo acepta si, no o no_dice.',
    'un guardado con señal inválida se rechaza'
);
$intacto = $pdo->query('SELECT * FROM chequeos_empresa WHERE id = ' . (int) $idChequeo)->fetch();
igual('si', $intacto['reputacion'], 'el rechazo no modifica el chequeo guardado');
igual('si', $intacto['planilla'], 'el rechazo conserva las demás señales');
igual(1, contar_chequeos($pdo), 'el rechazo no crea filas');

lanza_excepcion_con_mensaje(
    fn() => guardar_chequeo([
        'postulacion_id' => 1,
        'planilla'       => 'si',
    ], $pdo),
    'El chequeo necesita las cinco señales.',
    'un chequeo incompleto se rechaza'
);

lanza_excepcion_con_mensaje(
    fn() => guardar_chequeo(senales(), $pdo),
    'El chequeo necesita una postulación válida.',
    'un chequeo sin postulación se rechaza'
);
lanza_excepcion_con_mensaje(
    fn() => guardar_chequeo(['postulacion_id' => 0] + senales(), $pdo),
    'El chequeo necesita una postulación válida.',
    'un id de postulación no positivo se rechaza'
);
lanza_excepcion_con_mensaje(
    fn() => guardar_chequeo(['postulacion_id' => 999] + senales(), $pdo),
    'La postulación indicada no existe.',
    'una postulación inexistente se rechaza'
);
igual(1, contar_chequeos($pdo), 'los rechazos no dejan filas nuevas');

// ─── Listado y resumen ──────────────────────────────────────────────────
guardar_chequeo(['postulacion_id' => 2] + senales(['reputacion' => 'no', 'sin_quejas_plata' => 'no']), $pdo);
guardar_chequeo(['postulacion_id' => 4] + senales(['modalidad_real' => 'no']), $pdo);

$listado = listar_chequeos($pdo);
igual(3, count($listado), 'el listado trae los chequeos guardados');
cierto(
    in_array('Grupo Recupera', array_column($listado, 'empresa'), true),
    'el listado trae la empresa de la postulación'
);
cierto(
    in_array('Analista de riesgos', array_column($listado, 'puesto'), true),
    'el listado trae el puesto de la postulación'
);
cierto(
    in_array('Normal', array_column($listado, 'prioridad'), true),
    'el listado trae la prioridad de la postulación'
);
$porEmpresa = [];
foreach ($listado as $filaListado) {
    $porEmpresa[$filaListado['empresa']] = $filaListado;
}
igual('postular', $porEmpresa['Grupo Recupera']['veredicto'], 'el listado calcula el veredicto de cada chequeo');
igual('descartar', $porEmpresa['Interbank']['veredicto'], 'el veredicto del listado sigue la regla de S2');
igual('dudar', $porEmpresa['Mapfre']['veredicto'], 'una sola señal en no deja dudar en el listado');

$resumen = resumen_chequeos($pdo);
igual(3, $resumen['total'], 'el resumen cuenta los chequeos');
igual(1, $resumen['postular'], 'el resumen cuenta los postular');
igual(1, $resumen['dudar'], 'el resumen cuenta los dudar');
igual(0, $resumen['puente'], 'el resumen cuenta los puente');
igual(1, $resumen['descartar'], 'el resumen cuenta los descartar');

// ─── Borrar la postulación se lleva el chequeo ──────────────────────────
$pdo->exec('DELETE FROM postulaciones WHERE id = 4');
igual(2, contar_chequeos($pdo), 'el chequeo se borra junto con su postulación');

// ─── Resumen ────────────────────────────────────────────────────────────
foreach ($rutas_temporales as $ruta) {
    @unlink($ruta);
}

if ($fallos === 0) {
    echo "OK: {$total} comprobaciones\n";
    exit(0);
}

echo "FALLARON {$fallos} de {$total} comprobaciones\n";
exit(1);
