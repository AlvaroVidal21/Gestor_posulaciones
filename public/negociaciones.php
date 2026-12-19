<?php
/**
 * public/negociaciones.php
 * Tablero de negociaciones por etapa (DEC-006; diseño en DEC-034).
 *
 * Para qué sirve: ver en qué etapa está cada conversación viva y cuál está por
 * vencer. Las etapas van de izquierda a derecha, como avanza un proceso, y en
 * cada una va primero la que vence antes. Las vencidas y las cerradas salen del
 * tablero y se abren desde la barra (DEC-038). El historial y el registro de un
 * avance se abren en ventanas flotantes.
 *
 * La etapa no se guarda: es la situación que calcula resolver_situacion() con
 * el último movimiento (DEC-009). Nada aquí modifica el estado de la
 * postulación (docs/02_reglas_negocio.md).
 *
 * GET: `?abrir=neg-…` abre el historial de esa negociación; `?registrar=ID` abre
 * el formulario con esa postulación elegida.
 */

require_once __DIR__ . '/../app/postulacion.php';
require_once __DIR__ . '/../app/seguimiento.php';

session_start();
if (empty($_SESSION['token_negociaciones'])) {
    $_SESSION['token_negociaciones'] = bin2hex(random_bytes(32));
}

/** Etapas vivas del tablero, en el orden en que avanza un proceso. */
const ETAPAS_NEGOCIACION = [
    'sin_respuesta'  => 'Sin respuesta',
    'respondio'      => 'Respondió',
    'entrevista'     => 'Entrevista',
    'en_negociacion' => 'En negociación',
];

function e_neg($valor): string {
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

/** Días de calendario desde el último movimiento. */
function dias_desde(string $fecha): int {
    $dia = DateTimeImmutable::createFromFormat('!Y-m-d', substr($fecha, 0, 10));
    return $dia === false ? 0 : max(0, (int) $dia->diff(new DateTimeImmutable('today'))->days);
}

function texto_dias(int $dias): string {
    return match ($dias) {
        0 => 'hoy',
        1 => 'ayer',
        default => 'hace ' . $dias . ' días',
    };
}

/** Tarjeta de una negociación: abre su historial. */
function tarjeta_negociacion_html(array $n): string {
    $vence = $n['vence'];
    $por_vencer = $vence !== null && por_vencer($vence);
    $movimientos = count($n['entradas']);
    return '<button type="button" class="neg' . ($vence === null ? ' neg--fuera' : '') . '" data-ventana-plantilla="'
        . id_plantilla_negociacion((string) $n['clave']) . '" data-ventana-en="ventana-historial" data-ventana-titulo="' . e_neg($n['empresa']) . '">'
        . '<span class="neg__empresa">' . e_neg($n['empresa']) . '</span>'
        . (trim((string) $n['puesto']) !== '' ? '<span class="neg__puesto">' . e_neg($n['puesto']) . '</span>' : '')
        . '<span class="neg__meta">' . ($vence === null ? 'último movimiento ' : '') . texto_dias($n['dias']) . ' · ' . e_neg($n['ultimo']['medio'])
        . ($movimientos > 1 ? ' · ' . $movimientos . ' movimientos' : '') . '</span>'
        . ($vence !== null ? '<span class="neg__vence' . ($por_vencer ? ' neg__vence--ya' : '') . '" title="' . $vence->format('d/m/Y H:i') . '">'
            . texto_vence($vence) . '</span>' : '')
        . '</button>';
}

/**
 * Formulario para registrar un movimiento. Con `$negociacion` queda atado a
 * ella; sin ella, permite elegir una postulación o escribir la empresa.
 */
function formulario_gestion_html(?array $negociacion, array $postulaciones, string $token, array $valores = []): string {
    $v = static fn(string $campo, string $defecto = ''): string => e_neg(is_string($valores[$campo] ?? null) ? $valores[$campo] : $defecto);
    $opciones = static function (array $lista, string $campo, string $defecto) use ($valores): string {
        $actual = is_string($valores[$campo] ?? null) ? $valores[$campo] : $defecto;
        return implode('', array_map(static fn(string $o): string => '<option value="' . $o . '"' . ($o === $actual ? ' selected' : '') . '>'
            . e_neg(ucfirst(str_replace('_', ' ', $o))) . '</option>', $lista));
    };
    $ultimo = $negociacion['ultimo'] ?? [];
    ob_start(); ?>
    <form method="post" action="/negociaciones.php" class="cuenta-form">
        <input type="hidden" name="token" value="<?= e_neg($token) ?>">
        <?php if ($negociacion !== null): ?>
            <input type="hidden" name="negociacion" value="<?= e_neg(id_plantilla_negociacion((string) $negociacion['clave'])) ?>">
            <?php if ($negociacion['postulacion_id'] !== null): ?>
                <input type="hidden" name="postulacion_id" value="<?= (int) $negociacion['postulacion_id'] ?>">
            <?php else: ?>
                <input type="hidden" name="empresa" value="<?= e_neg($negociacion['empresa']) ?>">
                <input type="hidden" name="puesto" value="<?= e_neg($negociacion['puesto']) ?>">
            <?php endif; ?>
            <p class="ruta-ficha__meta"><?= e_neg($negociacion['puesto']) ?></p>
        <?php else: ?>
            <label><span class="form-label">Postulación</span>
                <select class="form-select" name="postulacion_id" data-ventana-foco>
                    <option value="">Me contactaron sin haber postulado</option>
                    <?php foreach ($postulaciones as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= ($valores['postulacion_id'] ?? '') === (string) $p['id'] ? 'selected' : '' ?>><?= e_neg($p['empresa'] . ' — ' . $p['puesto']) ?></option>
                    <?php endforeach; ?>
                </select></label>
            <div class="neg-par">
                <label><span class="form-label">Empresa, si no postulaste</span><input class="form-control" name="empresa" value="<?= $v('empresa') ?>"></label>
                <label><span class="form-label">Puesto</span><input class="form-control" name="puesto" value="<?= $v('puesto') ?>"></label>
            </div>
        <?php endif; ?>
        <div class="neg-par">
            <label><span class="form-label">Qué pasó</span>
                <select class="form-select" name="tipo" <?= $negociacion !== null ? 'data-ventana-foco' : '' ?>><?= $opciones(SEGUIMIENTO_TIPOS, 'tipo', 'contacto') ?></select></label>
            <label><span class="form-label">Cómo quedó</span>
                <select class="form-select" name="resultado"><?= $opciones(SEGUIMIENTO_RESULTADOS, 'resultado', 'pendiente') ?></select></label>
            <label><span class="form-label">Medio</span>
                <select class="form-select" name="medio"><?= $opciones(SEGUIMIENTO_MEDIOS, 'medio', (string) ($ultimo['medio'] ?? 'whatsapp')) ?></select></label>
            <label><span class="form-label">Cuándo, si no fue ahora</span>
                <input class="form-control" type="datetime-local" name="fecha" value="<?= $v('fecha') ?>"></label>
        </div>
        <label><span class="form-label">Contacto</span>
            <input class="form-control" name="contacto" placeholder="Nombre del reclutador" value="<?= $v('contacto', (string) ($ultimo['contacto'] ?? '')) ?>"></label>
        <label><span class="form-label">Detalle</span>
            <textarea class="form-control" name="detalle" rows="4" placeholder="Qué se dijo, qué ofrecieron, por qué se cerró"><?= $v('detalle') ?></textarea></label>
        <button type="submit" class="btn btn-app-primary">Guardar</button>
    </form>
    <?php
    return (string) ob_get_clean();
}

/** Historial de una negociación con sus acciones, para la ventana. */
function historial_negociacion_html(array $n): string {
    $id = id_plantilla_negociacion((string) $n['clave']);
    return '<p class="detalle-negociacion__puesto">' . e_neg($n['puesto']) . '</p>'
        . '<div class="plan-acciones neg-acciones">'
        . '<button type="button" class="btn btn-sm btn-app-primary" data-ventana-plantilla="avance-' . $id . '"'
        . ' data-ventana-en="ventana-gestion" data-ventana-titulo="Registrar avance">Registrar avance</button>'
        . ($n['postulacion_id'] !== null
            ? '<a class="btn btn-sm btn-app-ghost" href="/editar.php?id=' . (int) $n['postulacion_id'] . '">Abrir postulación</a>' : '')
        . '</div>'
        . linea_tiempo_negociacion_html($n['entradas']);
}

$mensaje = is_string($_GET['mensaje'] ?? null) ? $_GET['mensaje'] : '';
$abrir = is_string($_GET['abrir'] ?? null) ? $_GET['abrir'] : '';
$error = '';
$valores = [];
$registrar = is_string($_GET['registrar'] ?? null) && ctype_digit($_GET['registrar']);
if ($registrar) {
    $valores['postulacion_id'] = $_GET['registrar'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['token_negociaciones'], is_string($_POST['token'] ?? null) ? $_POST['token'] : '')) {
        http_response_code(403);
        exit('Solicitud no válida.');
    }
    $valores = array_filter($_POST, 'is_string');
    $abrir = $valores['negociacion'] ?? '';
    try {
        $datos = $valores;
        if (trim($datos['fecha'] ?? '') !== '') {
            $fecha = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', trim($datos['fecha']));
            if ($fecha === false || $fecha->format('Y-m-d\TH:i') !== trim($datos['fecha'])) {
                throw new InvalidArgumentException('La fecha no es válida.');
            }
            $datos['fecha'] = $fecha->format('Y-m-d H:i:s');
        }
        crear_seguimiento($datos);
        header('Location: /negociaciones.php?' . http_build_query(array_filter(['abrir' => $abrir, 'mensaje' => 'Avance registrado.'])));
        exit;
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (PDOException $e) {
        $error = 'No se pudo guardar el avance.';
    }
}

$etapas = array_fill_keys(array_keys(ETAPAS_NEGOCIACION), []);
$negociaciones = obtener_negociaciones();
$postulaciones = obtener_todas();
$por_id = array_column($postulaciones, null, 'id');
$estados = array_column($postulaciones, 'estado_real', 'id');
$abierta = null;
$vencidas = [];
$cerradas = [];
foreach ($negociaciones as $n) {
    $etapa = resolver_situacion($n['entradas'])['situacion'];
    $n['dias'] = dias_desde((string) $n['ultimo']['fecha']);
    $n['vence'] = null;
    if ($etapa === 'cerrado' || ($estados[$n['postulacion_id']] ?? '') === 'Rechazado') {
        $cerradas[] = $n;
    } elseif (negociacion_vencida($n, $estados)) {
        $vencidas[] = $n;
    } else {
        $n['vence'] = fecha_vencimiento($por_id[$n['postulacion_id']] ?? contacto_como_postulacion($n));
        $etapas[$etapa][] = $n;
    }
    if ($abrir !== '' && id_plantilla_negociacion((string) $n['clave']) === $abrir) {
        $abierta = $n;
    }
}
foreach ($etapas as &$lista) {
    usort($lista, static fn(array $a, array $b): int => $a['vence'] <=> $b['vence']);
}
unset($lista);
$fuera = ['vencidas' => $vencidas, 'cerradas' => $cerradas];
$token = $_SESSION['token_negociaciones'];

$titulo = 'Negociaciones';
$clase_cuerpo = 'pagina-cabina';
require_once __DIR__ . '/_header.php';
?>

<div class="cabina">
    <header class="cabina__barra">
        <h1 class="cabina__titulo">Negociaciones</h1>
        <p class="plan-resumen">
            <span><strong><?= array_sum(array_map('count', $etapas)) ?></strong> vivas</span>
        </p>
        <div class="plan-filtros">
            <?php foreach ($fuera as $nombre => $lista): if ($lista !== []): ?>
                <button type="button" class="btn btn-sm btn-app-ghost" data-ventana-plantilla="lista-<?= $nombre ?>"
                        data-ventana-en="ventana-fuera" data-ventana-titulo="<?= ucfirst($nombre) ?>"><?= ucfirst($nombre) ?> (<?= count($lista) ?>)</button>
            <?php endif; endforeach; ?>
            <button type="button" class="btn btn-sm btn-app-primary" data-ventana-plantilla="gestion-nueva"
                    data-ventana-en="ventana-gestion" data-ventana-titulo="Registrar conversación">+ Registrar conversación</button>
        </div>
    </header>

    <?php if ($mensaje !== ''): ?><div class="alert alert-success cabina__aviso" role="status"><?= e_neg($mensaje) ?></div><?php endif; ?>

    <div class="tablero">
        <?php foreach (ETAPAS_NEGOCIACION as $etapa => $nombre): ?>
            <section class="modulo tablero__etapa tablero__etapa--<?= $etapa ?>" aria-label="<?= e_neg($nombre) ?>">
                <header class="modulo__cabeza">
                    <h2 class="modulo__titulo"><?= e_neg($nombre) ?></h2>
                    <span class="modulo__nota"><?= count($etapas[$etapa]) ?></span>
                </header>
                <div class="modulo__cuerpo">
                    <?php if ($etapas[$etapa] === []): ?><p class="modulo__vacio">Ninguna.</p><?php endif; ?>
                    <?php foreach ($etapas[$etapa] as $n): ?><?= tarjeta_negociacion_html($n) ?><?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
</div>

<div hidden>
    <?php foreach ($fuera as $nombre => $lista): ?>
        <template id="lista-<?= $nombre ?>">
            <?php if ($nombre === 'vencidas'): ?><p class="ruta-ficha__meta">Si alguna responde, registra el avance y vuelve al tablero.</p><?php endif; ?>
            <?= implode('', array_map('tarjeta_negociacion_html', $lista)) ?>
        </template>
    <?php endforeach; ?>
    <template id="gestion-nueva"><?= formulario_gestion_html(null, $postulaciones, $token) ?></template>
    <?php foreach ($negociaciones as $n): $id = id_plantilla_negociacion((string) $n['clave']); ?>
        <template id="<?= $id ?>"><?= historial_negociacion_html($n) ?></template>
        <template id="avance-<?= $id ?>"><?= formulario_gestion_html($n, [], $token) ?></template>
    <?php endforeach; ?>
</div>

<!-- Ventana: negociaciones fuera del tablero -->
<aside class="drawer" id="ventana-fuera" aria-hidden="true">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel drawer__panel--form" role="dialog" aria-modal="true" aria-labelledby="ventana-fuera-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-fuera-titulo" data-ventana-titulo>Vencidas</h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo" data-ventana-cuerpo></div>
    </section>
</aside>

<!-- Ventana: historial de una negociación -->
<aside class="drawer<?= $abierta !== null ? ' drawer--abierto' : '' ?>" id="ventana-historial" aria-hidden="<?= $abierta !== null ? 'false' : 'true' ?>">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel drawer__panel--form" role="dialog" aria-modal="true" aria-labelledby="ventana-historial-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-historial-titulo" data-ventana-titulo><?= e_neg($abierta['empresa'] ?? 'Historial') ?></h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo" data-ventana-cuerpo><?= $abierta !== null ? historial_negociacion_html($abierta) : '' ?></div>
    </section>
</aside>

<!-- Ventana: registrar un avance (se apila encima del historial) -->
<?php $gestion_abierta = $error !== '' || $registrar; ?>
<aside class="drawer<?= $gestion_abierta ? ' drawer--abierto' : '' ?>" id="ventana-gestion" aria-hidden="<?= $gestion_abierta ? 'false' : 'true' ?>">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel" role="dialog" aria-modal="true" aria-labelledby="ventana-gestion-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-gestion-titulo" data-ventana-titulo>Registrar avance</h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo" data-ventana-cuerpo>
            <?php if ($gestion_abierta): ?>
                <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= e_neg($error) ?></div><?php endif; ?>
                <?= formulario_gestion_html($abierta, $postulaciones, $token, $valores) ?>
            <?php endif; ?>
        </div>
    </section>
</aside>

<?php require_once __DIR__ . '/_footer.php'; ?>
