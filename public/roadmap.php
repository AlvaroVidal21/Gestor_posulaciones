<?php
/**
 * public/roadmap.php
 * Ruta única de aprendizaje: Fraude, Riesgos y Cumplimiento + bonus TI
 * (DEC-021; diseño en DEC-030).
 *
 * Para qué sirve: saber en qué parada vas, estudiar lo que sigue y marcarlo.
 * A la izquierda, la parada actual con el tema que toca ya explicado; a la
 * derecha, el mapa completo de la ruta por etapas. Las ventanas profundizan:
 * una parada, la explicación de un tema encima de ella, la estrategia y las
 * ideas de contenido.
 *
 * GET: `?abierto=clave` abre la ventana de esa parada; `?tab=contenido`, la de
 * ideas de contenido (lo enlaza Marca personal).
 */

require_once __DIR__ . '/../app/roadmap.php';

function h_roadmap(?string $texto): string {
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

function md_roadmap(?string $texto): string {
    $seguro = h_roadmap($texto);
    $seguro = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $seguro);
    $seguro = preg_replace('/`([^`]+)`/', '<code>$1</code>', $seguro);
    return $seguro;
}

function url_roadmap(array $params = []): string {
    return '/roadmap.php' . ($params === [] ? '' : '?' . http_build_query($params));
}

/** Campos ocultos comunes: qué se hace, en qué parada y si fue desde su ventana. */
function campos_parada(string $accion, string $clave, bool $en_ventana): string {
    return '<input type="hidden" name="accion" value="' . h_roadmap($accion) . '">'
        . '<input type="hidden" name="hito_clave" value="' . h_roadmap($clave) . '">'
        . ($en_ventana ? '<input type="hidden" name="en_ventana" value="1">' : '');
}

/**
 * Lista de temas de una parada. Cada uno se marca de un clic y su «?» abre la
 * explicación en una ventana. Con `$explicar_siguiente`, el primer tema sin
 * marcar muestra su explicación ahí mismo.
 */
function temas_html(array $parada, bool $en_ventana, bool $explicar_siguiente = false): string {
    $html = '<ul class="ruta-temas">';
    $siguiente_visto = false;
    foreach ($parada['hito']['subpuntos'] ?? [] as $sub) {
        $hecho = in_array($sub['clave'], $parada['marcados'], true);
        $es_siguiente = !$hecho && !$siguiente_visto;
        $siguiente_visto = $siguiente_visto || $es_siguiente;
        $explicacion = roadmap_explicacion_subpunto($parada['clave'], $sub['clave']);
        $explicar_aqui = $explicar_siguiente && $es_siguiente && $explicacion !== '';

        $html .= '<li class="ruta-tema' . ($hecho ? ' ruta-tema--hecho' : '') . ($es_siguiente ? ' ruta-tema--siguiente' : '') . '">'
            . '<div class="ruta-tema__linea"><form method="post" action="/roadmap.php">'
            . campos_parada('toggle_subpunto', $parada['clave'], $en_ventana)
            . '<input type="hidden" name="subpunto_clave" value="' . h_roadmap($sub['clave']) . '">'
            . '<button type="submit" class="ruta-tema__marcar" aria-pressed="' . ($hecho ? 'true' : 'false') . '">'
            . '<span class="ruta-tema__caja" aria-hidden="true">' . ($hecho ? '✓' : '') . '</span>'
            . '<span>' . md_roadmap($sub['texto']) . '</span></button></form>';
        if ($explicacion !== '' && !$explicar_aqui) {
            $html .= '<button type="button" class="ruta-tema__ayuda" aria-label="Ver explicación" title="Ver explicación"'
                . ' data-ventana-plantilla="tema-' . h_roadmap($parada['clave'] . '-' . $sub['clave']) . '"'
                . ' data-ventana-en="ventana-tema" data-ventana-titulo="Explicación">?</button>';
        }
        $html .= '</div>' . ($explicar_aqui ? '<p class="ruta-tema__explicacion">' . md_roadmap($explicacion) . '</p>' : '') . '</li>';
    }
    return $html . '</ul>';
}

/** Contenido completo de una parada, para su ventana. */
function parada_html(array $parada): string {
    $clave = $parada['clave'];
    $hito = $parada['hito'];
    $ficha = roadmap_ficha_empleabilidad($clave);
    $bloques = [
        'Objetivo'                  => $ficha['objetivo'] ?? $hito['que_dominar'] ?? '',
        'Entregable verificable'    => $ficha['entregable'] ?? '',
        'Práctica sugerida'         => $hito['practica'] ?? '',
        'Guía paso a paso'          => roadmap_guia_inicio_hito($clave),
        'Cómo te vende'             => $ficha['venta_mercado'] ?? '',
        'Dónde se usa'              => $hito['sustento'] ?? '',
    ];

    ob_start(); ?>
    <p class="ruta-ficha__meta">
        Parada <?= (int) $parada['numero'] ?> · <?= h_roadmap($parada['etiqueta']) ?> ·
        <strong><?= h_roadmap(etiqueta_estado_roadmap($parada['estado'])) ?></strong>
    </p>
    <?= temas_html($parada, true) ?>
    <dl class="ruta-ficha">
        <?php foreach ($bloques as $nombre => $texto): if (trim((string) $texto) === '') { continue; } ?>
            <dt><?= h_roadmap($nombre) ?></dt><dd><?= md_roadmap($texto) ?></dd>
        <?php endforeach; ?>
    </dl>
    <form method="post" action="/roadmap.php" class="ruta-apuntes">
        <?= campos_parada('notas_hito', $clave, true) ?>
        <label class="form-label" for="apuntes-<?= h_roadmap($clave) ?>">Tus apuntes</label>
        <textarea class="form-control form-control-sm" id="apuntes-<?= h_roadmap($clave) ?>" name="notas" rows="3"
                  placeholder="Enlace a tu repo, resumen o duda pendiente"><?= h_roadmap($parada['notas']) ?></textarea>
        <button type="submit" class="btn btn-sm btn-app-primary">Guardar apuntes</button>
    </form>
    <div class="plan-acciones ruta-estado">
        <?php foreach (ROADMAP_ESTADOS as $estado): if ($estado === $parada['estado']) { continue; } ?>
            <form method="post" action="/roadmap.php">
                <?= campos_parada('estado_hito', $clave, true) ?>
                <input type="hidden" name="estado" value="<?= h_roadmap($estado) ?>">
                <button type="submit" class="btn btn-sm btn-app-ghost">Pasar a <?= h_roadmap(strtolower(etiqueta_estado_roadmap($estado))) ?></button>
            </form>
        <?php endforeach; ?>
        <form method="post" action="/roadmap.php">
            <?= campos_parada('enviar_hito_marca', $clave, true) ?>
            <button type="submit" class="btn btn-sm btn-app-ghost" title="<?= h_roadmap($hito['idea_contenido'] ?? '') ?>">Enviar a Marca personal</button>
        </form>
    </div>
    <?php
    return (string) ob_get_clean();
}

// ─── Acciones ────────────────────────────────────────────────────────────────

$errores = [];
$mensaje = is_string($_GET['mensaje'] ?? null) ? $_GET['mensaje'] : '';
$tema_creado = (int) ($_GET['tema_creado'] ?? 0) > 0;
$abierto = is_string($_GET['abierto'] ?? null) ? $_GET['abierto'] : '';
$contenido_abierto = ($_GET['tab'] ?? '') === 'contenido';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = (string) ($_POST['accion'] ?? '');
    $clave = (string) ($_POST['hito_clave'] ?? '');
    // Lo hecho desde la ventana de una parada vuelve a esa ventana.
    $volver = isset($_POST['en_ventana']) ? ['abierto' => $clave] : [];

    try {
        switch ($accion) {
            case 'estado_hito':
                $estado = (string) ($_POST['estado'] ?? '');
                guardar_progreso_hito($clave, $estado);
                $volver['mensaje'] = 'Parada actualizada a ' . strtolower(etiqueta_estado_roadmap($estado)) . '.';
                break;

            case 'toggle_subpunto':
                toggle_subpunto_hito($clave, (string) ($_POST['subpunto_clave'] ?? ''));
                if ((obtener_progreso_roadmap()[$clave]['estado'] ?? '') === 'dominado') {
                    $volver['mensaje'] = 'Parada dominada: completaste todos sus temas.';
                }
                break;

            case 'notas_hito':
                guardar_notas_hito($clave, (string) ($_POST['notas'] ?? ''));
                $volver['mensaje'] = 'Apuntes guardados.';
                break;

            case 'enviar_hito_marca':
                $volver['tema_creado'] = enviar_hito_a_marca_personal($clave);
                $volver['mensaje'] = 'Parada enviada a Marca personal.';
                break;

            case 'enviar_contenido_marca':
                $volver = ['tab' => 'contenido'];
                $volver['tema_creado'] = enviar_idea_contenido_a_marca(
                    (string) ($_POST['titulo'] ?? ''),
                    (string) ($_POST['storytelling'] ?? 'estado_a_privado'),
                    (string) ($_POST['idea'] ?? ''),
                    (string) ($_POST['angulo'] ?? '')
                );
                $volver['mensaje'] = 'Idea enviada a Marca personal.';
                break;

            default:
                throw new InvalidArgumentException('Acción no reconocida.');
        }
        header('Location: ' . url_roadmap($volver));
        exit;
    } catch (Throwable $e) {
        $errores[] = $e->getMessage();
    }
}

// ─── Lectura ─────────────────────────────────────────────────────────────────

$progreso = obtener_progreso_roadmap();
$catalogo = roadmap_catalogo_hitos();
$siguiente = roadmap_siguiente_parada($progreso);

// Paradas con su avance, agrupadas por etapa y también por clave.
$etapas = [];
$paradas = [];
$dominadas = 0;
$temas_total = 0;
$temas_hechos = 0;
foreach (roadmap_autopista_unica() as $etapa) {
    $etapa['dominadas'] = 0;
    $lista = [];
    foreach ($etapa['paradas'] as $parada) {
        $clave = $parada['clave'];
        if (!isset($catalogo[$clave])) {
            continue;
        }
        $parada['hito'] = $catalogo[$clave];
        $parada['estado'] = $progreso[$clave]['estado'] ?? 'pendiente';
        $parada['marcados'] = $progreso[$clave]['marcados'] ?? [];
        $parada['notas'] = (string) ($progreso[$clave]['notas'] ?? '');
        $parada['etiqueta'] = str_replace('Bonus TI · ', '', $parada['etiqueta']);
        $parada['total_temas'] = count($parada['hito']['subpuntos'] ?? []);
        $temas_total += $parada['total_temas'];
        $temas_hechos += count($parada['marcados']);
        $etapa['dominadas'] += $parada['estado'] === 'dominado' ? 1 : 0;
        $lista[] = $parada;
        $paradas[$clave] = $parada;
    }
    $dominadas += $etapa['dominadas'];
    $etapa['paradas'] = $lista;
    $etapas[] = $etapa;
}
$actual = $siguiente !== null ? ($paradas[$siguiente['clave']] ?? null) : null;
$parada_abierta = $paradas[$abierto] ?? null;
$guia_contenido = roadmap_guia_contenido();

$titulo = 'Roadmap';
$clase_cuerpo = 'pagina-cabina';
require_once __DIR__ . '/_header.php';
?>

<div class="cabina">
    <header class="cabina__barra">
        <h1 class="cabina__titulo">Roadmap</h1>
        <p class="plan-resumen">
            <span><strong><?= $dominadas ?>/<?= count($paradas) ?></strong> paradas</span>
            <span><strong><?= $temas_hechos ?>/<?= $temas_total ?></strong> temas</span>
        </p>
        <progress class="ruta-avance" max="<?= max(1, $temas_total) ?>" value="<?= $temas_hechos ?>" aria-label="Avance de la ruta"></progress>
        <div class="plan-filtros">
            <button type="button" class="btn btn-sm btn-app-ghost" data-ventana-abrir="ventana-estrategia">Por qué esta ruta</button>
            <button type="button" class="btn btn-sm btn-app-ghost" data-ventana-abrir="ventana-contenido">Ideas de contenido</button>
        </div>
    </header>

    <?php if ($mensaje !== ''): ?>
        <div class="alert alert-success cabina__aviso" role="status">
            <?= h_roadmap($mensaje) ?>
            <?php if ($tema_creado): ?><a href="/marca_personal.php" class="alert-link">Abrir Marca personal</a><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($errores !== []): ?><div class="alert alert-danger cabina__aviso" role="alert"><?= h_roadmap(implode(' ', $errores)) ?></div><?php endif; ?>

    <div class="ruta">
        <section class="modulo modulo--foco" aria-labelledby="ruta-actual">
            <header class="modulo__cabeza">
                <h2 class="modulo__titulo"><?= $actual === null ? 'Ruta completa' : ($actual['estado'] === 'en_curso' ? 'Continúa aquí' : 'Empieza aquí') ?></h2>
                <?php if ($actual !== null): ?><span class="modulo__nota">Parada <?= (int) $actual['numero'] ?> de <?= count($paradas) ?></span><?php endif; ?>
            </header>
            <div class="modulo__cuerpo ruta-actual">
                <?php if ($actual === null): ?>
                    <p class="ruta-actual__titulo" id="ruta-actual">Dominaste todas las paradas.</p>
                <?php else: ?>
                    <p class="ruta-actual__titulo" id="ruta-actual"><?= h_roadmap($actual['hito']['titulo']) ?></p>
                    <?= temas_html($actual, false, true) ?>
                    <?php if (!empty($siguiente['ficha']['entregable'])): ?>
                        <p class="ruta-actual__entregable"><strong>Al terminar tendrás:</strong> <?= md_roadmap($siguiente['ficha']['entregable']) ?></p>
                    <?php endif; ?>
                    <button type="button" class="btn btn-sm btn-app-primary" data-ventana-plantilla="parada-<?= h_roadmap($actual['clave']) ?>"
                            data-ventana-en="ventana-parada" data-ventana-titulo="<?= h_roadmap($actual['hito']['titulo']) ?>">Guía, práctica y apuntes</button>
                <?php endif; ?>
            </div>
        </section>

        <section class="modulo" aria-label="Mapa de la ruta">
            <div class="ruta-mapa">
                <?php foreach ($etapas as $etapa): ?>
                    <div class="ruta-etapa">
                        <header class="ruta-etapa__cabeza" title="<?= h_roadmap($etapa['subtitulo']) ?>">
                            <span class="ruta-etapa__km"><?= h_roadmap($etapa['km']) ?> · <?= $etapa['dominadas'] ?>/<?= count($etapa['paradas']) ?></span>
                            <h2 class="ruta-etapa__titulo"><?= h_roadmap($etapa['titulo']) ?></h2>
                        </header>
                        <ol class="ruta-linea">
                            <?php foreach ($etapa['paradas'] as $parada):
                                $es_actual = $actual !== null && $parada['clave'] === $actual['clave'];
                            ?>
                                <li class="ruta-parada ruta-parada--<?= h_roadmap($parada['estado']) ?><?= $es_actual ? ' ruta-parada--actual' : '' ?><?= $parada['tipo'] === 'bonus_ti' ? ' ruta-parada--bonus' : '' ?>">
                                    <button type="button" data-ventana-plantilla="parada-<?= h_roadmap($parada['clave']) ?>"
                                            data-ventana-en="ventana-parada" data-ventana-titulo="<?= h_roadmap($parada['hito']['titulo']) ?>"
                                            <?= $es_actual ? 'aria-current="step"' : '' ?>>
                                        <span class="ruta-parada__nodo" aria-hidden="true"><?= $parada['estado'] === 'dominado' ? '✓' : (int) $parada['numero'] ?></span>
                                        <span class="ruta-parada__texto">
                                            <span class="ruta-parada__titulo"><?= h_roadmap($parada['hito']['titulo']) ?></span>
                                            <span class="ruta-parada__meta"><span class="ruta-parada__etiqueta"><?= h_roadmap($parada['etiqueta']) ?> · </span><?= count($parada['marcados']) ?>/<?= $parada['total_temas'] ?></span>
                                        </span>
                                    </button>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
</div>

<div hidden>
    <?php foreach ($paradas as $clave => $parada): ?>
        <template id="parada-<?= h_roadmap($clave) ?>"><?= parada_html($parada) ?></template>
        <?php foreach ($parada['hito']['subpuntos'] ?? [] as $sub): ?>
            <template id="tema-<?= h_roadmap($clave . '-' . $sub['clave']) ?>">
                <p class="ruta-explicacion__tema"><?= md_roadmap($sub['texto']) ?></p>
                <p class="ruta-explicacion"><?= md_roadmap(roadmap_explicacion_subpunto($clave, $sub['clave'])) ?></p>
            </template>
        <?php endforeach; ?>
    <?php endforeach; ?>
    <?php foreach ($guia_contenido as $i => $red): foreach ($red['ideas'] as $j => $idea): ?>
        <template id="idea-<?= h_roadmap($i . '-' . $j) ?>">
            <p class="ruta-ficha__meta"><?= h_roadmap($red['nombre']) ?> · <?= h_roadmap(etiqueta_storytelling($idea['storytelling'])) ?></p>
            <p class="ruta-explicacion"><?= h_roadmap($idea['idea']) ?></p>
            <p class="ruta-explicacion"><strong>Ángulo:</strong> <?= h_roadmap($idea['angulo']) ?></p>
            <form method="post" action="/roadmap.php">
                <input type="hidden" name="accion" value="enviar_contenido_marca">
                <input type="hidden" name="titulo" value="<?= h_roadmap($idea['titulo']) ?>">
                <input type="hidden" name="storytelling" value="<?= h_roadmap($idea['storytelling']) ?>">
                <input type="hidden" name="idea" value="<?= h_roadmap($idea['idea']) ?>">
                <input type="hidden" name="angulo" value="<?= h_roadmap($red['nombre'] . ' · ' . $idea['angulo']) ?>">
                <button type="submit" class="btn btn-sm btn-app-primary">Enviar a Marca personal</button>
            </form>
        </template>
    <?php endforeach; endforeach; ?>
</div>

<!-- Ventana: estrategia de la ruta -->
<aside class="drawer" id="ventana-estrategia" aria-hidden="true">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel" role="dialog" aria-modal="true" aria-labelledby="ventana-estrategia-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-estrategia-titulo">Por qué esta ruta</h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo">
            <dl class="ruta-ficha">
                <dt>Tu ventaja real</dt>
                <dd>Combinas <strong>Ciencia Política (UNMSM)</strong>, cobranzas y calidad (15–25 asesores), conciliación (S/ 3M y S/ 80k) y Estados Financieros (220 h) con un <strong>bonus TI/IA</strong>: SQL, Python, Power BI, Excel y automatización. No compites como programador.</dd>
                <dt>Puertas de entrada</dt>
                <dd>1. Monitoreo de fraude o disputas en fintechs y banca.</dd>
                <dd>2. Asistente de Cumplimiento (SPLAFT), Riesgos o Control Interno. CV: <code>AV-CV-RIESGO</code>.</dd>
                <dd>3. Piso de estabilidad: back office o call center de cobranzas financieras, remoto o hasta Santa Anita. CV: <code>AV-CV-BACKOFFICE</code>.</dd>
                <dt>Horizonte</dt>
                <dd>Fraude digital y GRC (gobierno, riesgo y cumplimiento).</dd>
            </dl>
        </div>
    </section>
</aside>

<!-- Ventana: ideas de contenido por red -->
<aside class="drawer<?= $contenido_abierto ? ' drawer--abierto' : '' ?>" id="ventana-contenido" aria-hidden="<?= $contenido_abierto ? 'false' : 'true' ?>">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel drawer__panel--form" role="dialog" aria-modal="true" aria-labelledby="ventana-contenido-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-contenido-titulo">Ideas de contenido</h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo">
            <p class="ruta-ficha__meta">Graba un solo video vertical de 45 a 60 s y publícalo en TikTok, Reels y Shorts. Usa LinkedIn y X para tu bitácora.</p>
            <?php foreach ($guia_contenido as $i => $red): ?>
                <h3 class="ruta-red" title="<?= h_roadmap($red['rol'] . ' ' . $red['formato']) ?>"><?= h_roadmap($red['nombre']) ?> <span><?= h_roadmap($red['frecuencia']) ?></span></h3>
                <ul class="mini-lista">
                    <?php foreach ($red['ideas'] as $j => $idea): ?>
                        <li><button type="button" class="mini-item ruta-idea" data-ventana-plantilla="idea-<?= h_roadmap($i . '-' . $j) ?>"
                                    data-ventana-en="ventana-tema" data-ventana-titulo="<?= h_roadmap($idea['titulo']) ?>"><?= h_roadmap($idea['titulo']) ?></button></li>
                    <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>
        </div>
    </section>
</aside>

<!-- Ventana: una parada -->
<aside class="drawer<?= $parada_abierta !== null ? ' drawer--abierto' : '' ?>" id="ventana-parada" aria-hidden="<?= $parada_abierta !== null ? 'false' : 'true' ?>">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel drawer__panel--form" role="dialog" aria-modal="true" aria-labelledby="ventana-parada-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-parada-titulo" data-ventana-titulo><?= h_roadmap($parada_abierta['hito']['titulo'] ?? 'Parada') ?></h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo" data-ventana-cuerpo><?= $parada_abierta !== null ? parada_html($parada_abierta) : '' ?></div>
    </section>
</aside>

<!-- Ventana: explicación de un tema o detalle de una idea (se apila encima) -->
<aside class="drawer" id="ventana-tema" aria-hidden="true">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel" role="dialog" aria-modal="true" aria-labelledby="ventana-tema-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-tema-titulo" data-ventana-titulo>Explicación</h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo" data-ventana-cuerpo></div>
    </section>
</aside>

<?php require_once __DIR__ . '/_footer.php'; ?>
