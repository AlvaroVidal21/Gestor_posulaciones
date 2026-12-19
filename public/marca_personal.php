<?php
/**
 * public/marca_personal.php
 * Mesa de escritura de la marca personal (DEC-015; diseño en DEC-035).
 *
 * Para qué sirve: pasar de una idea suelta a un texto publicado. La idea se
 * escribe a la izquierda, los textos por publicar se leen enteros al centro y
 * lo publicado queda a la derecha. Editar, publicar y ver una idea se hace en
 * ventanas flotantes.
 *
 * GET: `?idea=N` abre la ventana de esa idea.
 */
require_once __DIR__ . '/../app/libreta_marca.php';

function h(?string $texto): string {
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

/** Campos ocultos y destino comunes a todos los formularios. */
function form_marca(string $accion, int $idea = 0, ?array $pieza = null, string $extra = ''): string {
    return '<form method="post" action="/marca_personal.php' . ($idea ? '?idea=' . $idea : '') . '" ' . $extra . '>'
        . '<input type="hidden" name="token" value="' . h($_SESSION['token_marca']) . '">'
        . '<input type="hidden" name="accion" value="' . h($accion) . '">'
        . ($pieza ? '<input type="hidden" name="id" value="' . (int) $pieza['id'] . '">'
            . '<input type="hidden" name="huella" value="' . huella_version($pieza) . '">' : '');
}

function selector_marca(string $nombre, string $rotulo, array $opciones, string $valor, callable $etiqueta): string {
    $html = '<label><span class="form-label">' . h($rotulo) . '</span><select class="form-select" name="' . h($nombre) . '">';
    foreach ($opciones as $clave) {
        $html .= '<option value="' . h($clave) . '"' . ($clave === $valor ? ' selected' : '') . '>' . h($etiqueta($clave)) . '</option>';
    }
    return $html . '</select></label>';
}

/** Botón que abre una plantilla en una ventana. */
function boton_ventana(string $plantilla, string $ventana, string $titulo, string $texto, string $clase = 'btn btn-sm btn-app-ghost'): string {
    return '<button type="button" class="' . $clase . '" data-ventana-plantilla="' . h($plantilla) . '" data-ventana-en="' . $ventana
        . '" data-ventana-titulo="' . h($titulo) . '">' . $texto . '</button>';
}

function boton_copiar(string $texto, string $rotulo = 'Copiar texto'): string {
    return '<button type="button" class="btn btn-sm btn-app-ghost" data-copiar="' . h($texto) . '">' . h($rotulo) . '</button>';
}

/** Formulario de un solo botón para una operación sobre una versión. */
function boton_operacion(array $p, string $operacion, string $texto, string $clase, string $confirmar = ''): string {
    return form_marca('version', (int) $p['tema_id'], $p, $confirmar !== '' ? 'onsubmit="return confirm(\'' . h($confirmar) . '\')"' : '')
        . '<button class="btn btn-sm ' . $clase . '" name="operacion" value="' . $operacion . '">' . h($texto) . '</button></form>';
}

/** Red, formato y, en X, cuánto ocupa del límite. */
function rotulo_version(array $p): string {
    $rotulo = etiqueta_red_marca($p['red']) . ($p['formato'] !== 'post' ? ' · ' . etiqueta_formato_marca($p['formato']) : '');
    if ($p['red'] !== 'x' || $p['formato'] !== 'post') {
        return h($rotulo);
    }
    $largo = contar_caracteres_utf8($p['borrador']);
    return h($rotulo) . ' <span class="' . ($largo > MARCA_X_LIMITE ? 'mesa__excede' : 'mesa__conteo') . '">' . $largo . '/' . MARCA_X_LIMITE . '</span>';
}

/** Imagen prevista y notas privadas, solo si existen. */
function extras_version_html(array $p): string {
    $html = '';
    if ($p['imagen_tipo'] !== 'ninguna' || $p['imagen_ref']) {
        $ref = (string) $p['imagen_ref'];
        $html .= '<p class="mesa__nota">Imagen: ' . h(etiqueta_imagen_tipo($p['imagen_tipo'])) . ' '
            . (preg_match('~^https?://~i', $ref) ? '<a href="' . h($ref) . '" target="_blank" rel="noopener">Ver ↗</a>' : h($ref)) . '</p>';
    }
    return $html . ($p['notas'] ? '<p class="mesa__nota">Nota tuya: ' . h($p['notas']) . '</p>' : '');
}

function editar_idea_html(array $n): string {
    return form_marca('editar', (int) $n['id'], null, 'class="cuenta-form"')
        . '<label><span class="form-label">Título</span><input class="form-control" name="titulo" value="' . h($n['titulo']) . '" required></label>'
        . '<label><span class="form-label">Idea</span><textarea name="idea" rows="7" class="form-control" data-ventana-foco>' . h($n['idea']) . '</textarea></label>'
        . '<label><span class="form-label">Indicaciones para la IA</span><textarea name="angulo" rows="3" class="form-control" placeholder="Qué transmitir, qué evitar">' . h($n['angulo']) . '</textarea></label>'
        . '<div class="neg-par">' . selector_marca('storytelling', 'Tema', MARCA_STORYTELLINGS, $n['storytelling'], 'etiqueta_storytelling')
        . selector_marca('estado', 'Estado', MARCA_TEMA_ESTADOS, $n['estado'], 'etiqueta_estado_tema') . '</div>'
        . '<button class="btn btn-app-primary">Guardar cambios</button></form>';
}

function escribir_a_mano_html(int $idea, array $v = []): string {
    return form_marca('manual', $idea, null, 'class="cuenta-form"')
        . '<label><span class="form-label">Texto</span><textarea class="form-control" name="borrador" required rows="10" data-ventana-foco>' . h($v['borrador'] ?? '') . '</textarea></label>'
        . '<div class="neg-par">' . selector_marca('red', 'Red', MARCA_REDES, $v['red'] ?? 'linkedin', 'etiqueta_red_marca')
        . selector_marca('formato', 'Formato', MARCA_FORMATOS, $v['formato'] ?? 'post', 'etiqueta_formato_marca') . '</div>'
        . '<button class="btn btn-app-primary">Guardar borrador</button></form>';
}

function editar_version_html(array $p, array $v = []): string {
    $d = array_merge($p, array_intersect_key($v, array_flip(['borrador', 'red', 'formato', 'imagen_tipo', 'imagen_ref', 'notas'])));
    return form_marca('version', (int) $p['tema_id'], $p, 'class="cuenta-form"')
        . '<label><span class="form-label">Texto</span><textarea name="borrador" rows="12" class="form-control" data-ventana-foco>' . h($d['borrador']) . '</textarea></label>'
        . '<div class="neg-par">' . selector_marca('red', 'Red', MARCA_REDES, $d['red'], 'etiqueta_red_marca')
        . selector_marca('formato', 'Formato', MARCA_FORMATOS, $d['formato'], 'etiqueta_formato_marca')
        . selector_marca('imagen_tipo', 'Imagen', MARCA_IMAGEN_TIPOS, $d['imagen_tipo'], 'etiqueta_imagen_tipo')
        . '<label><span class="form-label">Ruta o enlace de imagen</span><input name="imagen_ref" class="form-control" value="' . h($d['imagen_ref']) . '"></label></div>'
        . '<label><span class="form-label">Notas privadas</span><input name="notas" class="form-control" value="' . h($d['notas']) . '"></label>'
        . '<button class="btn btn-app-primary" name="operacion" value="guardar">Guardar texto</button></form>'
        . '<div class="plan-acciones mesa__final">' . boton_operacion($p, 'descartar', 'Descartar', 'btn-app-ghost')
        . boton_operacion($p, 'eliminar', 'Eliminar', 'btn-outline-danger', '¿Eliminar este texto definitivamente?') . '</div>';
}

/** Publicar por cuenta propia o encargárselo a Codex, y registrar el enlace. */
function publicar_html(array $p, string $url = ''): string {
    $publicada = $p['estado'] === 'publicado';
    $red = etiqueta_red_marca($p['red']);
    $destino = ['linkedin' => 'https://www.linkedin.com/feed/', 'x' => 'https://x.com/compose/post', 'tiktok' => 'https://www.tiktok.com/upload'][$p['red']];
    $html = '';
    if (!$publicada) {
        $html .= '<h3 class="mesa__paso">1. Publícalo en ' . h($red) . '</h3><div class="plan-acciones">'
            . boton_copiar((string) $p['borrador'])
            . '<a class="btn btn-sm btn-app-primary" href="' . h($destino) . '" target="_blank" rel="noopener noreferrer">Abrir ' . h($red) . ' ↗</a>'
            . ($p['estado'] === 'aprobado' ? boton_copiar(orden_publicacion($p), 'Copiar orden para Codex') : '') . '</div>'
            . ($p['estado'] === 'aprobado' ? '<p class="mesa__nota">Con la orden, Codex lo publica y registra el enlace por ti.</p>' : '')
            . '<h3 class="mesa__paso">2. Regístralo aquí</h3>';
    }
    return $html . form_marca('version', (int) $p['tema_id'], $p, 'class="cuenta-form"')
        . '<label><span class="form-label">Enlace de la publicación' . ($publicada ? '' : ' (opcional)') . '</span>'
        . '<input type="url" class="form-control" name="url_publicada" placeholder="https://…" value="' . h($url !== '' ? $url : $p['url_publicada']) . '"' . ($publicada ? ' required data-ventana-foco' : '') . '></label>'
        . '<button class="btn btn-app-primary" name="operacion" value="registrar">' . ($publicada ? 'Guardar enlace' : 'Ya lo publiqué') . '</button></form>';
}

/** Un texto completo con lo que se puede hacer según su estado. */
function version_html(array $p, bool $archivada): string {
    $id = (int) $p['id'];
    $acciones = boton_copiar((string) $p['borrador']);
    if (!$archivada) {
        $publicar = static fn(string $clase): string => boton_ventana('publicar-' . $id, 'ventana-forma', 'Publicar', 'Publicar', 'btn btn-sm ' . $clase);
        $acciones = match ($p['estado']) {
            'borrador' => boton_operacion($p, 'aprobar', 'Aprobar', 'btn-app-primary')
                . boton_ventana('editar-version-' . $id, 'ventana-forma', 'Editar texto', 'Editar') . $publicar('btn-app-ghost') . $acciones,
            'aprobado' => $publicar('btn-app-primary') . $acciones . boton_operacion($p, 'reabrir', 'Volver a borrador', 'btn-app-ghost'),
            'publicado' => $acciones . boton_ventana('publicar-' . $id, 'ventana-forma', 'Enlace', $p['url_publicada'] ? 'Cambiar enlace' : 'Añadir enlace')
                . boton_operacion($p, 'reabrir', 'Volver a borrador', 'btn-app-ghost', '¿Reabrir y quitar la fecha de publicación del historial?')
                . boton_operacion($p, 'eliminar', 'Eliminar', 'btn-outline-danger', '¿Eliminar este texto definitivamente?'),
            default => boton_operacion($p, 'reabrir', 'Volver a borrador', 'btn-app-primary')
                . boton_operacion($p, 'eliminar', 'Eliminar', 'btn-outline-danger', '¿Eliminar este texto definitivamente?'),
        };
    }
    $enlace = $p['estado'] === 'publicado' && preg_match('~^https?://~i', (string) $p['url_publicada'])
        ? '<a class="btn btn-sm btn-app-primary" href="' . h($p['url_publicada']) . '" target="_blank" rel="noopener">Ver publicación ↗</a>' : '';
    return '<div class="mesa__cabeza"><span class="mesa__red">' . rotulo_version($p) . '</span>'
        . '<span class="marca-badge marca-badge--' . h($p['estado']) . '">' . h(etiqueta_estado_pieza($p['estado'])) . '</span></div>'
        . '<p class="mesa__texto">' . h($p['borrador']) . '</p>' . extras_version_html($p)
        . '<div class="plan-acciones">' . $enlace . $acciones . '</div>';
}

/** La idea original, sus textos y lo que se puede hacer con ella. */
function idea_html(array $n, array $versiones): string {
    $id = (int) $n['id'];
    $archivada = $n['estado'] === 'archivado';
    $html = '<p class="mesa__texto">' . h($n['idea'] ?: $n['titulo']) . '</p>'
        . ($n['angulo'] ? '<p class="mesa__nota">Para la IA: ' . h($n['angulo']) . '</p>' : '');
    if (!$archivada) {
        $html .= form_marca('redactar', $id, null, 'class="mesa__redactar" data-redaccion') . selector_red_html()
            . '<button class="btn btn-sm btn-app-primary" name="preparar" value="1">Redactar con IA</button></form>'
            . '<div class="plan-acciones">' . boton_ventana('mano-' . $id, 'ventana-forma', 'Escribir a mano', 'Escribir a mano')
            . boton_ventana('editar-idea-' . $id, 'ventana-forma', 'Editar idea', 'Editar idea') . '</div>';
    }
    if ($versiones !== []) {
        $html .= '<h3 class="mesa__paso">Textos</h3>';
        foreach ($versiones as $p) {
            $html .= boton_ventana('version-ver-' . $p['id'], 'ventana-version', $n['titulo'],
                '<span class="mini-item__linea"><span class="mini-item__principal">' . h(etiqueta_red_marca($p['red'])) . '</span>'
                . '<span class="marca-badge marca-badge--' . h($p['estado']) . '">' . h(etiqueta_estado_pieza($p['estado'])) . '</span></span>'
                . '<span class="mini-item__secundaria">' . h($p['borrador']) . '</span>', 'mini-item');
        }
    }
    return $html . '<div class="plan-acciones mesa__final">'
        . form_marca('archivar', $id) . '<button class="btn btn-sm btn-app-ghost">' . ($archivada ? 'Recuperar' : 'Archivar') . ' idea</button></form>'
        . form_marca('eliminar_idea', $id, null, 'onsubmit="return confirm(\'¿Eliminar la idea y todos sus textos definitivamente?\')"')
        . '<button class="btn btn-sm btn-outline-danger">Eliminar idea</button></form></div>';
}

function selector_red_html(): string {
    return '<select class="form-select form-select-sm" name="red" aria-label="Red para el borrador"><option value="linkedin">LinkedIn</option><option value="x">X</option></select>';
}

/** Fila de una idea; dice qué textos tiene. */
function fila_idea_html(array $n, array $versiones): string {
    $vivas = array_filter($versiones, fn($p) => $p['estado'] !== 'descartado');
    $resumen = implode(' · ', array_map(fn($p) => etiqueta_red_marca($p['red']) . ' ' . strtolower(etiqueta_estado_pieza($p['estado'])), $vivas));
    return boton_ventana('idea-' . $n['id'], 'ventana-idea', 'Idea',
        '<span class="mini-item__principal">' . h($n['titulo']) . '</span><span class="mini-item__secundaria">'
        . h($resumen ?: 'Sin texto todavía') . '</span>', 'mini-item' . ($resumen === '' ? ' mini-item--actual' : ''));
}

session_start();
$_SESSION['token_marca'] ??= bin2hex(random_bytes(24));
$aviso = $_SESSION['aviso_marca'] ?? '';
unset($_SESSION['aviso_marca']);
$error = '';
$bd = conexion_marca();
$actual = (int) ($_GET['idea'] ?? $_GET['editar_tema'] ?? 0);
$nota = $actual ? obtener_tema_marca($actual, $bd) : null;
$reabrir = null; // Ventana que se devuelve abierta si algo no se pudo guardar.
if ($actual && !$nota) {
    $error = 'No se encontró esa idea.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $ancla = '';
    try {
        if (!hash_equals($_SESSION['token_marca'], (string) ($_POST['token'] ?? ''))) {
            throw new InvalidArgumentException('La sesión cambió. Revisa tu texto e inténtalo de nuevo.');
        }
        if ($accion === 'crear') {
            $idea = trim($_POST['idea'] ?? '');
            $actual = crear_tema_marca([
                'titulo' => titulo_de_idea($idea), 'idea' => $idea, 'storytelling' => 'transversal',
            ], $bd);
            $nota = obtener_tema_marca($actual, $bd);
            $aviso = 'Idea guardada.';
            if (isset($_POST['preparar'])) {
                $accion = 'redactar';
            }
        } elseif (!$nota && $accion !== 'voz') {
            throw new InvalidArgumentException('Abre una idea para modificarla.');
        }

        switch ($accion) {
            case 'crear':
                break;
            case 'voz':
                if (file_put_contents(ARCHIVO_VOZ, trim($_POST['voz'] ?? ''), LOCK_EX) === false) {
                    throw new RuntimeException('No se pudieron guardar tus preferencias.');
                }
                $aviso = 'Preferencias guardadas para tus próximos borradores.';
                break;
            case 'redactar':
                $red = $_POST['red'] ?? 'linkedin';
                $encargo = encargo_borrador($nota, $red, $bd, leer_mi_voz());
                $resultado = redactar_con_codex($encargo);
                $ancla = '#version-' . guardar_version_ia($nota, $red, $resultado, $bd);
                $aviso = 'Borrador listo para revisar. Tu idea original sigue intacta.';
                break;
            case 'editar':
                actualizar_tema_marca($actual, array_intersect_key($_POST, array_flip(['titulo','idea','storytelling','angulo','estado'])), $bd);
                $aviso = 'Idea actualizada. Las versiones existentes se conservan.';
                break;
            case 'archivar':
                $archivar = $nota['estado'] !== 'archivado';
                cambiar_estado_tema_marca($actual, $archivar ? 'archivado' : 'idea', $bd);
                $aviso = $archivar ? 'Idea archivada.' : 'Idea recuperada.';
                break;
            case 'eliminar_idea':
                eliminar_tema_marca($actual, $bd);
                $aviso = 'Idea eliminada con sus versiones.';
                break;
            case 'manual':
                $ancla = '#version-' . crear_pieza_marca([
                    'tema_id' => $actual, 'red' => $_POST['red'], 'formato' => $_POST['formato'],
                    'borrador' => $_POST['borrador'],
                ], $bd);
                $aviso = 'Borrador guardado.';
                break;
            case 'version':
                $pieza = obtener_pieza_marca($id, $bd);
                if (!$pieza || (int) $pieza['tema_id'] !== $actual || huella_version($pieza) !== ($_POST['huella'] ?? '')) {
                    throw new InvalidArgumentException('La versión cambió. Revísala antes de continuar.');
                }
                $operacion = $_POST['operacion'] ?? '';
                $ancla = in_array($operacion, ['guardar', 'aprobar', 'reabrir'], true) ? '#version-' . $id : '';
                if ($operacion === 'guardar' && $pieza['estado'] === 'borrador') {
                    $datos = array_intersect_key($_POST, array_flip(['borrador','imagen_tipo','imagen_ref','notas','formato','red']));
                    actualizar_pieza_marca($id, $datos, $bd);
                    $aviso = 'Cambios guardados.';
                } elseif ($operacion === 'aprobar' && $pieza['estado'] === 'borrador') {
                    cambiar_estado_pieza_marca($id, 'aprobado', null, $bd);
                    $aviso = 'Texto aprobado. Todavía no se ha publicado.';
                } elseif ($operacion === 'registrar' && in_array($pieza['estado'], ['borrador','aprobado','publicado'], true)) {
                    $url = trim($_POST['url_publicada'] ?? '');
                    if (($url === '' && $pieza['estado'] === 'publicado') ||
                        ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $url)))) {
                        throw new InvalidArgumentException('Revisa el enlace de la publicación.');
                    }
                    cambiar_estado_pieza_marca($id, 'publicado', $url, $bd);
                    $aviso = $pieza['estado'] === 'publicado' ? 'Enlace actualizado.' : 'Publicación registrada.';
                } elseif ($operacion === 'descartar' && $pieza['estado'] === 'borrador') {
                    cambiar_estado_pieza_marca($id, 'descartado', null, $bd);
                    $aviso = 'Borrador descartado.';
                } elseif ($operacion === 'reabrir') {
                    cambiar_estado_pieza_marca($id, 'borrador', null, $bd);
                    $aviso = 'Versión devuelta a borradores.';
                } elseif ($operacion === 'eliminar') {
                    eliminar_pieza_marca($id, $bd);
                    $aviso = 'Versión eliminada.';
                } else {
                    throw new InvalidArgumentException('Acción no disponible para esta versión.');
                }
                break;
            default:
                throw new InvalidArgumentException('Acción desconocida.');
        }
        $_SESSION['aviso_marca'] = $aviso;
        // Editar vuelve a la ventana de la idea; lo demás, a la mesa.
        header('Location: /marca_personal.php' . ($accion === 'editar' ? '?idea=' . $actual : '') . $ancla, true, 303);
        exit;
    } catch (InvalidArgumentException|RuntimeException $e) {
        $error = $e instanceof PDOException ? 'No se pudieron guardar los cambios.' : $e->getMessage();
        if ($accion === 'redactar' && $nota) {
            $_SESSION['error_marca'] = $error;
            header('Location: /marca_personal.php', true, 303);
            exit;
        }
        $textos = array_filter($_POST, 'is_string');
        $pieza = $accion === 'version' ? obtener_pieza_marca($id, $bd) : null;
        $operacion = $textos['operacion'] ?? '';
        if ($nota && $accion === 'editar') {
            $reabrir = ['Editar idea', editar_idea_html(array_merge($nota, array_intersect_key($textos, $nota), ['id' => $actual]))];
        } elseif ($nota && $accion === 'manual') {
            $reabrir = ['Escribir a mano', escribir_a_mano_html($actual, $textos)];
        } elseif ($pieza && $operacion === 'guardar' && $pieza['estado'] === 'borrador') {
            $reabrir = ['Editar texto', editar_version_html($pieza, $textos)];
        } elseif ($pieza && $operacion === 'registrar') {
            $reabrir = ['Publicar', publicar_html($pieza, $textos['url_publicada'] ?? '')];
        }
        $actual = 0;
    }
}
$error = $_SESSION['error_marca'] ?? $error;
unset($_SESSION['error_marca']);
session_write_close();

$ideas = $archivo = $por_publicar = $publicadas = $versiones = $titulos = [];
foreach (listar_piezas_marca([], $bd) as $p) {
    if (trim((string) $p['borrador']) !== '') $versiones[(int) $p['tema_id']][] = $p;
}
foreach (listar_temas_marca([], $bd) as $t) {
    if ($t['estado'] === 'archivado') { $archivo[] = $t; continue; }
    $ideas[] = $t;
    $titulos[(int) $t['id']] = $t['titulo']; // Aparte: añadirlo a $p cambiaría su huella.
    foreach ($versiones[(int) $t['id']] ?? [] as $p) {
        if ($p['estado'] === 'publicado') $publicadas[] = $p;
        elseif ($p['estado'] !== 'descartado') $por_publicar[] = $p;
    }
}
// Lo aprobado está más cerca de salir: va primero.
usort($por_publicar, fn($a, $b) => [$a['estado'] !== 'aprobado', $b['actualizada'], $b['id']] <=> [$b['estado'] !== 'aprobado', $a['actualizada'], $a['id']]);
usort($publicadas, fn($a, $b) => strcmp((string) $b['publicada_en'], (string) $a['publicada_en']));
$abierta = $actual && $nota ? $nota : null;

$titulo = 'Marca personal';
$clase_cuerpo = 'pagina-cabina';
require __DIR__ . '/_header.php';
?>
<link rel="stylesheet" href="/assets/css/libreta.css?v=<?= h($asset_version) ?>">
<div class="cabina">
    <header class="cabina__barra">
        <h1 class="cabina__titulo">Marca personal</h1>
        <div class="plan-filtros">
            <a class="btn btn-sm btn-app-ghost" href="/roadmap.php?tab=contenido">Ideas del Roadmap</a>
            <?php if ($archivo): ?><button type="button" class="btn btn-sm btn-app-ghost" data-ventana-abrir="ventana-archivo">Archivo (<?= count($archivo) ?>)</button><?php endif ?>
            <?= boton_ventana('mi-voz', 'ventana-forma', 'Mi voz', 'Mi voz') ?>
        </div>
    </header>
    <?php if ($aviso): ?><p role="status" class="alert alert-success cabina__aviso"><?= h($aviso) ?></p><?php endif ?>
    <?php if ($error && !$reabrir): ?><p role="alert" class="alert alert-danger cabina__aviso"><?= h($error) ?></p><?php endif ?>

    <div class="mesa">
        <div class="mesa__lado">
            <section class="modulo mesa__escribir" aria-labelledby="t-escribir">
                <header class="modulo__cabeza"><h2 class="modulo__titulo" id="t-escribir">¿Qué tienes en mente?</h2></header>
                <?= form_marca('crear', 0, null, 'class="mesa__captura" data-redaccion') ?>
                    <textarea class="form-control" name="idea" required aria-labelledby="t-escribir" placeholder="Escribe como te salga. Una anécdota, una duda, algo que aprendiste…"><?= h(is_string($_POST['idea'] ?? null) && ($_POST['accion'] ?? '') === 'crear' ? $_POST['idea'] : '') ?></textarea>
                    <div class="mesa__redactar">
                        <button class="btn btn-sm btn-app-ghost">Solo guardar</button>
                        <?= selector_red_html() ?>
                        <button class="btn btn-sm btn-app-primary" name="preparar" value="1">Redactar con IA</button>
                    </div>
                </form>
            </section>
            <section class="modulo mesa__ideas" aria-labelledby="t-ideas">
                <header class="modulo__cabeza"><h2 class="modulo__titulo" id="t-ideas">Ideas</h2><span class="modulo__nota"><?= count($ideas) ?></span></header>
                <div class="modulo__cuerpo">
                    <?php foreach ($ideas as $t) echo fila_idea_html($t, $versiones[(int) $t['id']] ?? []) ?>
                    <?php if (!$ideas): ?><p class="modulo__vacio">Tu primera idea aparecerá aquí.</p><?php endif ?>
                </div>
            </section>
        </div>

        <section class="modulo modulo--foco" aria-labelledby="t-publicar">
            <header class="modulo__cabeza"><h2 class="modulo__titulo" id="t-publicar">Por publicar</h2><span class="modulo__nota"><?= count($por_publicar) ?></span></header>
            <div class="modulo__cuerpo">
                <?php foreach ($por_publicar as $p): ?>
                    <article class="mesa__version" id="version-<?= (int) $p['id'] ?>"><?= version_html($p, false) ?></article>
                <?php endforeach ?>
                <?php if (!$por_publicar): ?><p class="modulo__vacio">Nada pendiente. Escribe una idea o abre una de la lista para convertirla en texto.</p><?php endif ?>
            </div>
        </section>

        <section class="modulo" aria-labelledby="t-publicadas">
            <header class="modulo__cabeza"><h2 class="modulo__titulo" id="t-publicadas">Publicadas</h2><span class="modulo__nota"><?= count($publicadas) ?></span></header>
            <div class="modulo__cuerpo">
                <?php foreach ($publicadas as $p) echo boton_ventana('version-ver-' . $p['id'], 'ventana-version', $titulos[(int) $p['tema_id']],
                    '<span class="mini-item__linea"><span class="mini-item__principal">' . h(etiqueta_red_marca($p['red'])) . '</span><span class="mini-item__fecha">'
                    . h($p['publicada_en'] ? date('d/m/Y', strtotime($p['publicada_en'])) : '') . '</span></span><span class="mesa__extracto">' . h($p['borrador']) . '</span>', 'mini-item') ?>
                <?php if (!$publicadas): ?><p class="modulo__vacio">Aquí quedará lo que publiques.</p><?php endif ?>
            </div>
        </section>
    </div>
</div>

<div hidden>
    <template id="mi-voz">
        <?= form_marca('voz', 0, null, 'class="cuenta-form"') ?>
            <label><span class="form-label">¿Qué debe recordar la IA al escribir contigo?</span>
                <textarea class="form-control" name="voz" rows="12" data-ventana-foco placeholder="Expresiones que uso, valores que me importan, cosas que nunca diría…"><?= h(leer_mi_voz()) ?></textarea></label>
            <p class="mesa__nota">Al redactar se envía a Codex junto con tu idea y hasta seis textos aprobados o publicados.</p>
            <button class="btn btn-app-primary">Guardar</button>
        </form>
    </template>
    <?php foreach ([...$ideas, ...$archivo] as $t): $tid = (int) $t['id']; $viva = $t['estado'] !== 'archivado'; ?>
        <template id="idea-<?= $tid ?>"><?= idea_html($t, $versiones[$tid] ?? []) ?></template>
        <?php if ($viva): ?>
            <template id="editar-idea-<?= $tid ?>"><?= editar_idea_html($t) ?></template>
            <template id="mano-<?= $tid ?>"><?= escribir_a_mano_html($tid) ?></template>
        <?php endif ?>
        <?php foreach ($versiones[$tid] ?? [] as $p): $pid = (int) $p['id']; ?>
            <template id="version-ver-<?= $pid ?>"><?= version_html($p, !$viva) ?></template>
            <?php if ($viva && $p['estado'] !== 'descartado'): ?><template id="publicar-<?= $pid ?>"><?= publicar_html($p) ?></template><?php endif ?>
            <?php if ($viva && $p['estado'] === 'borrador'): ?><template id="editar-version-<?= $pid ?>"><?= editar_version_html($p) ?></template><?php endif ?>
        <?php endforeach ?>
    <?php endforeach ?>
</div>

<?php
$ventanas = [
    'ventana-archivo' => ['Archivo', implode('', array_map(fn($t) => fila_idea_html($t, $versiones[(int) $t['id']] ?? []), $archivo)), '', false],
    'ventana-idea'    => ['Idea', $abierta ? idea_html($abierta, $versiones[(int) $abierta['id']] ?? []) : '', ' drawer__panel--form', (bool) $abierta],
    'ventana-version' => ['Texto', '', ' drawer__panel--form', false],
    'ventana-forma'   => [$reabrir[0] ?? 'Editar', $reabrir ? '<div class="alert alert-danger" role="alert">' . h($error) . '</div>' . $reabrir[1] : '', '', (bool) $reabrir],
];
foreach ($ventanas as $vid => [$v_titulo, $v_cuerpo, $v_ancho, $v_abierta]): ?>
<aside class="drawer<?= $v_abierta ? ' drawer--abierto' : '' ?>" id="<?= $vid ?>" aria-hidden="<?= $v_abierta ? 'false' : 'true' ?>">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel<?= $v_ancho ?>" role="dialog" aria-modal="true" aria-labelledby="<?= $vid ?>-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="<?= $vid ?>-titulo" data-ventana-titulo><?= h($v_titulo) ?></h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo" data-ventana-cuerpo><?= $v_cuerpo ?></div>
    </section>
</aside>
<?php endforeach ?>

<script>
// Delegado en el documento: las ventanas copian su contenido al abrirse.
document.addEventListener('click', function (evento) {
    var boton = evento.target.closest('[data-copiar]');
    if (!boton) return;
    boton.dataset.rotulo = boton.dataset.rotulo || boton.textContent;
    var avisar = function (listo) {
        boton.textContent = listo ? 'Copiado' : 'No se pudo copiar';
        setTimeout(function () { boton.textContent = boton.dataset.rotulo; }, 1500);
    };
    var clasico = function () {
        var campo = document.createElement('textarea');
        campo.value = boton.dataset.copiar;
        campo.style.position = 'fixed';
        campo.style.opacity = '0';
        document.body.appendChild(campo);
        campo.select();
        var listo = document.execCommand('copy');
        campo.remove();
        avisar(listo);
    };
    if (!navigator.clipboard) { clasico(); return; }
    navigator.clipboard.writeText(boton.dataset.copiar).then(function () { avisar(true); }, clasico);
});
document.addEventListener('submit', function (evento) {
    var formulario = evento.target;
    if (!formulario.matches('[data-redaccion]')) return;
    if (formulario.ariaBusy === 'true') { evento.preventDefault(); return; }
    if (!evento.submitter || evento.submitter.name !== 'preparar') return;
    formulario.ariaBusy = 'true';
    evento.submitter.textContent = 'Redactando, hasta 2 min…';
});
</script>
<?php require __DIR__ . '/_footer.php'; ?>
