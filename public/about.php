<?php
/**
 * public/about.php
 * About de empresa de una postulación (T4 de odd/tasks/about-empresas.md;
 * S1, S7 y S8; diseño en DEC-031).
 *
 * Para qué sirve:
 * Es la chuleta para llegar preparado a una entrevista. Al frente va lo que se
 * usa en la conversación (qué conviene saber y qué preguntar) y al lado, la
 * empresa en secciones cortas, todo a la vista. Fuentes, versiones y la
 * generación están en ventanas flotantes. Ideal pide una investigación
 * ampliada; Alta, una breve.
 *
 * Decisiones de implementación:
 * - GET: se muestra el about vigente (`about_para_postulacion`), sus fuentes y
 *   el historial de versiones. Si la tabla todavía no existe, la página lo
 *   explica y dice qué migración correr, en vez de romperse.
 * - POST `accion=generar`: valida el token CSRF con hash_equals, vuelve a
 *   comprobar la prioridad y revisa el historial para no duplicar una
 *   generación en curso. Crea la versión con el modelo fijo, prepara
 *   `runtime/tmp`, valida python3 y nohup, y lanza el generador con nohup en
 *   segundo plano. Redirige en vez de esperar, porque la investigación tarda
 *   minutos y puede fallar (S7).
 * - Si el lanzamiento falla después de crear la versión, esa versión se cierra
 *   en estado `error` con las funciones del modelo: así nunca queda una fila
 *   `en_curso` que bloquee el reintento, y la versión anterior se conserva.
 * - El about es informativo (S6): esta página no cambia estado, prioridad,
 *   vencimiento ni la fecha de última actualización de la postulación; no
 *   postula y no contacta a nadie. Toda lectura y escritura pasa por app/,
 *   nunca por SQL escrito aquí.
 */

require_once __DIR__ . '/../app/postulacion.php';
require_once __DIR__ . '/../app/empresa_about.php';

// ─── Ayudas de la vista ─────────────────────────────────────────────────
// Sólo formatean y escapan texto; no leen la base ni escriben nada.

/**
 * '2026-11-28 20:05:00' o '2026-11-28' → '28 nov 2026'. Texto inválido se
 * devuelve tal cual: la política es no inventar datos.
 */
function about_fecha_legible(string $fecha): string {
    $fecha = trim($fecha);
    if ($fecha === '') {
        return '';
    }
    $fecha_corta = substr($fecha, 0, 10);
    $marca = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha_corta);
    if ($marca === false || $marca->format('Y-m-d') !== $fecha_corta) {
        return $fecha;
    }
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    return $marca->format('j') . ' ' . $meses[(int) $marca->format('n') - 1] . ' ' . $marca->format('Y');
}

/**
 * Etiqueta visible de un estado de about. Los estados finales se nombran tal
 * como los entiende el usuario, no como los guarda la base.
 */
function about_etiqueta_estado(string $estado): string {
    return match (trim($estado)) {
        'en_curso' => 'En curso',
        'completo' => 'Completo',
        'parcial'  => 'Parcial',
        'error'    => 'Error',
        default    => trim($estado) === '' ? 'Sin estado' : trim($estado),
    };
}

/**
 * Clase del badge de estado. Reutiliza los estados que ya define el sitio
 * (`.estado-badge--en_curso`, `--completo`, `--parcial`, `--error`), así el
 * about hereda el mismo lenguaje de color en tema claro y oscuro.
 */
function about_clase_estado(string $estado): string {
    $estado = trim($estado);
    return in_array($estado, ABOUT_ESTADOS, true) ? 'estado-badge--' . $estado : 'estado-badge--parcial';
}

/**
 * Etiqueta visible de la profundidad: 'profunda' y 'rapida' son claves de la
 * base, no texto para leer.
 */
function about_etiqueta_profundidad(string $profundidad): string {
    return match (trim($profundidad)) {
        'profunda' => 'Entrevista ampliada',
        'rapida'   => 'Entrevista breve',
        default    => 'Profundidad sin dato',
    };
}

/**
 * URL de fuente sólo si es http o https; cualquier otra cosa devuelve ''.
 *
 * El about pide fuentes públicas con URL (S5), pero una fuente guardada puede
 * venir con el campo vacío (por ejemplo `base_local`). Nunca se enlaza algo
 * que no sea http/https.
 */
function about_url_segura($valor): string {
    if (!is_string($valor)) {
        return '';
    }
    $url = trim($valor);
    return preg_match('#^https?://\S+$#i', $url) === 1 ? $url : '';
}

/**
 * Texto de un campo escalar de una fuente o del payload, recortado.
 */
function about_texto_campo($valor): string {
    return is_string($valor) ? trim($valor) : '';
}

/**
 * Parte el markdown en secciones por sus títulos `#` o `##`: lista de
 * ['titulo' => ..., 'md' => ...]. Devuelve [] si el texto no trae títulos.
 */
function about_secciones(string $md): array {
    $partes = preg_split('/^#{1,2}\s+(.+)$/m', $md, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
    $secciones = [];
    for ($i = 1; $i + 1 < count($partes); $i += 2) {
        if (trim($partes[$i + 1]) !== '') {
            $secciones[] = ['titulo' => trim($partes[$i], " *\t\r"), 'md' => $partes[$i + 1]];
        }
    }
    // Un texto suelto antes del primer título no se pierde.
    if ($secciones !== [] && trim($partes[0]) !== '') {
        array_unshift($secciones, ['titulo' => 'Introducción', 'md' => $partes[0]]);
    }
    return $secciones;
}

/** Secciones que se usan durante la entrevista; van al frente. */
function about_es_de_entrevista(string $titulo): bool {
    return preg_match('/entrevista/i', $titulo) === 1;
}

// ─── Sesión y token ─────────────────────────────────────────────────────
session_start();
if (empty($_SESSION['token_about'])) {
    $_SESSION['token_about'] = bin2hex(random_bytes(32));
}

$errores = [];
$mensaje = is_string($_GET['mensaje'] ?? null) ? trim($_GET['mensaje']) : '';
$mensaje_migracion = 'La base todavía no tiene la tabla del about. '
    . 'Ejecuta php database/migrar_about.php y recarga esta página.';
$modelo_about = 'opencode-go/deepseek-v4.1-flash';

// --- Postulación pedida por GET ---
$id = (int) ($_GET['id'] ?? 0);
$postulacion = $id > 0 ? obtener_por_id($id) : null;

if (!$postulacion) {
    header('Location: index.php?mensaje=Postulación+no+encontrada&tipo=danger');
    exit;
}

$empresa = (string) ($postulacion['empresa'] ?? '');
$puesto = (string) ($postulacion['puesto'] ?? '');
$prioridad = normalizar_prioridad((string) ($postulacion['prioridad'] ?? 'Normal'));
$puede_generar = in_array($prioridad, ABOUT_PRIORIDADES, true);

// --- Acción: generar el about (en segundo plano) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = is_string($_POST['token'] ?? null) ? $_POST['token'] : '';
    if (!hash_equals($_SESSION['token_about'], $token)) {
        http_response_code(403);
        exit('Solicitud no válida.');
    }

    $accion = is_string($_POST['accion'] ?? null) ? trim($_POST['accion']) : '';

    if ($accion !== 'generar') {
        $errores[] = 'La acción solicitada no es válida.';
    } elseif (!$puede_generar) {
        $errores[] = 'Esta postulación no tiene nivel para generar about. Cambia la prioridad a Alta o Ideal.';
    } else {
        try {
            // Nunca dos generaciones en curso para la misma empresa y puesto.
            $en_curso = null;
            foreach (historial_about_empresa($empresa, $puesto) as $version) {
                if (($version['estado'] ?? '') === 'en_curso') {
                    $en_curso = $version;
                    break;
                }
            }

            if ($en_curso !== null) {
                $errores[] = 'Ya hay una generación de about en curso para esta empresa y puesto. '
                    . 'Espera a que termine y recarga la página.';
            } else {
                // El entorno se valida antes de crear la versión: si falta
                // python3 o nohup, no queda una fila en_curso sin generador.
                $directorio_registros = dirname(__DIR__) . '/runtime/tmp';
                $python = '/usr/bin/python3';
                $nohup = '/usr/bin/nohup';

                if (!is_dir($directorio_registros)
                    && !mkdir($directorio_registros, 0775, true)
                    && !is_dir($directorio_registros)) {
                    $errores[] = 'No se pudo preparar la carpeta de registros del about.';
                } elseif (!is_executable($python) || !is_executable($nohup)) {
                    $errores[] = 'No se encontraron python3 o nohup para lanzar el about.';
                } else {
                    $id_about = crear_about_empresa([
                        'postulacion_id' => (int) $postulacion['id'],
                        'empresa'        => $empresa,
                        'puesto'         => $puesto,
                        'prioridad'      => $prioridad,
                        'modelo'         => $modelo_about,
                    ]);

                    $registro = $directorio_registros . '/about-' . $id_about . '-'
                        . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.log';
                    $comando = $nohup . ' ' . escapeshellarg($python) . ' '
                        . escapeshellarg(dirname(__DIR__) . '/scripts/generar_about.py')
                        . ' ' . escapeshellarg((string) $id_about)
                        . ' > ' . escapeshellarg($registro) . ' 2>&1 & echo $!';
                    $salida = [];
                    $codigo = 0;
                    exec($comando, $salida, $codigo);
                    $pid = trim((string) ($salida[0] ?? ''));

                    if ($codigo !== 0 || $pid === '') {
                        // La versión ya existe: se cierra en error para no
                        // dejar un en_curso que bloquee el reintento (S7).
                        try {
                            finalizar_about_empresa($id_about, 'error', [
                                'error' => 'No se pudo lanzar el generador del about.',
                            ]);
                        } catch (Throwable $e) {
                            // Si tampoco se puede cerrar, el error visible de
                            // abajo sigue explicando qué pasó.
                        }
                        $errores[] = 'No se pudo lanzar la generación del about. '
                            . 'Revisa el registro del servidor y vuelve a intentar.';
                    } else {
                        $texto = 'Generación del about en curso (versión nueva). '
                            . 'Recarga en unos minutos para ver el resultado.';
                        header('Location: about.php?id=' . (int) $postulacion['id']
                            . '&mensaje=' . urlencode($texto));
                        exit;
                    }
                }
            }
        } catch (PDOException $e) {
            $errores[] = $mensaje_migracion;
        } catch (InvalidArgumentException $e) {
            $errores[] = $e->getMessage();
        }
    }
}

// --- Lectura: about vigente e historial de versiones ---
$about = null;
$historial = [];
$error_lectura = '';
try {
    $historial = historial_about_empresa($empresa, $puesto);
    $about = about_para_postulacion($postulacion);
} catch (PDOException $e) {
    $error_lectura = $mensaje_migracion;
}

// Versión en curso más reciente, si hay una: bloquea el botón duplicado.
$about_en_curso = null;
foreach ($historial as $version) {
    if (($version['estado'] ?? '') === 'en_curso') {
        $about_en_curso = $version;
        break;
    }
}

// Última versión cerrada en error: su motivo se muestra aunque no sea la
// vigente, porque un about en error nunca es "vigente" (S7).
$error_ultimo = '';
$ultima_version = $historial[0] ?? null;
if ($ultima_version !== null && ($ultima_version['estado'] ?? '') === 'error') {
    $error_ultimo = about_texto_campo($ultima_version['error'] ?? null);
}

// --- Derivados del about vigente ---
$datos_about = [];
$resumen_about = '';
$fuentes_about = [];
$about_viejo = false;
$fecha_about = '';
$error_vigente = '';

if ($about !== null) {
    $datos_about = json_decode((string) ($about['datos_json'] ?? ''), true);
    if (!is_array($datos_about)) {
        $datos_about = [];
    }
    $resumen_about = about_texto_campo($datos_about['resumen'] ?? null);

    $fuentes_about = json_decode((string) ($about['fuentes_json'] ?? ''), true);
    if (!is_array($fuentes_about)) {
        $fuentes_about = [];
    }

    $error_vigente = about_texto_campo($about['error'] ?? null);
    $about_viejo = about_esta_vencido($about);
    $fecha_about = about_fecha_legible((string) ($about['finalizada'] ?? $about['actualizada'] ?? $about['creada'] ?? ''));
}

// Lo de la entrevista al frente; el resto describe a la empresa.
$secciones_entrevista = [];
$secciones_empresa = [];
foreach (about_secciones((string) ($about['contenido_md'] ?? '')) as $seccion) {
    if (about_es_de_entrevista($seccion['titulo'])) {
        $secciones_entrevista[] = $seccion;
    } else {
        $secciones_empresa[] = $seccion;
    }
}

$etiqueta_boton = $about !== null || $historial !== [] ? 'Actualizar about' : 'Generar about';
$puede_pedir = $puede_generar && $error_lectura === '' && $about_en_curso === null;

$titulo = 'About · ' . $empresa;
$clase_cuerpo = 'pagina-cabina';
require_once __DIR__ . '/_header.php';
?>

<div class="cabina">
    <header class="cabina__barra">
        <h1 class="cabina__titulo">About</h1>
        <p class="about-quien">
            <strong><?= htmlspecialchars($empresa) ?></strong>
            <?= prioridad_badge_html($prioridad) ?>
            <?php if (trim($puesto) !== ''): ?><span><?= htmlspecialchars($puesto) ?></span><?php endif; ?>
        </p>
        <div class="plan-filtros">
            <?php if ($about !== null): ?>
                <button type="button" class="btn btn-sm btn-app-ghost" data-ventana-abrir="ventana-fuentes">Fuentes (<?= count($fuentes_about) ?>)</button>
            <?php endif; ?>
            <?php if ($historial !== []): ?>
                <button type="button" class="btn btn-sm btn-app-ghost" data-ventana-abrir="ventana-versiones">Versiones (<?= count($historial) ?>)</button>
            <?php endif; ?>
            <?php if ($puede_pedir && $about !== null): ?>
                <button type="button" class="btn btn-sm btn-app-ghost" data-ventana-abrir="ventana-generar"><?= htmlspecialchars($etiqueta_boton) ?></button>
            <?php endif; ?>
            <a href="editar.php?id=<?= (int) $postulacion['id'] ?>" class="btn btn-sm btn-app-ghost">Abrir postulación</a>
        </div>
    </header>

    <?php if ($mensaje !== '' && $about_en_curso === null): ?>
        <div class="alert alert-success cabina__aviso"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>
    <?php if ($error_lectura !== ''): ?>
        <div class="alert alert-warning cabina__aviso"><?= htmlspecialchars($error_lectura) ?></div>
    <?php endif; ?>
    <?php if (!empty($errores)): ?>
        <div class="alert alert-danger cabina__aviso"><?= htmlspecialchars(implode(' ', $errores)) ?></div>
    <?php endif; ?>
    <?php if ($error_ultimo !== ''): ?>
        <div class="alert alert-danger cabina__aviso">
            <strong>La última generación falló.</strong> <?= nl2br(htmlspecialchars($error_ultimo)) ?>
        </div>
    <?php endif; ?>
    <?php if ($about_en_curso !== null): ?>
        <div class="alert alert-warning cabina__aviso">
            Investigando la empresa desde el <?= htmlspecialchars(about_fecha_legible((string) ($about_en_curso['creada'] ?? ''))) ?>
            a las <?= htmlspecialchars(substr((string) ($about_en_curso['creada'] ?? ''), 11, 5)) ?>.
            No se puede pedir otra mientras esa termine. Recarga en unos minutos.
        </div>
    <?php endif; ?>

    <?php if ($about === null): ?>
        <div class="about-vacio">
            <p class="about-vacio__titulo">Todavía no hay about de <?= htmlspecialchars($empresa) ?></p>
            <?php if (!$puede_generar): ?>
                <p class="about-vacio__texto">Esta postulación no tiene nivel para generar about. Cambia la prioridad a Alta o Ideal.</p>
                <a href="editar.php?id=<?= (int) $postulacion['id'] ?>" class="btn btn-app-ghost mt-3">Cambiar prioridad</a>
            <?php elseif ($puede_pedir): ?>
                <p class="about-vacio__texto">Pide la investigación para llegar preparado a la entrevista.</p>
                <button type="button" class="btn btn-app-primary mt-3" data-ventana-abrir="ventana-generar"><?= htmlspecialchars($etiqueta_boton) ?></button>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <section class="about-portada">
            <?php if ($resumen_about !== ''): ?><p class="about-portada__resumen"><?= nl2br(htmlspecialchars($resumen_about)) ?></p><?php endif; ?>
            <p class="brief-portada__meta">
                <?php if ($about_viejo): ?>
                    <span class="brief-portada__alerta">Investigado el <?= htmlspecialchars($fecha_about) ?>, hace más de <?= (int) ABOUT_DIAS_VIGENCIA ?> días: actualízalo antes de una entrevista.</span>
                <?php elseif ($fecha_about !== ''): ?>
                    <span>Investigado el <?= htmlspecialchars($fecha_about) ?></span>
                <?php endif; ?>
                <?php if (($about['estado'] ?? '') !== 'completo'): ?>
                    <span class="estado-badge <?= htmlspecialchars(about_clase_estado((string) ($about['estado'] ?? ''))) ?>"><?= htmlspecialchars(about_etiqueta_estado((string) ($about['estado'] ?? ''))) ?></span>
                <?php endif; ?>
                <?php if ($error_vigente !== ''): ?><span class="brief-portada__alerta"><?= htmlspecialchars($error_vigente) ?></span><?php endif; ?>
            </p>
        </section>

        <div class="about-hoja<?= $secciones_entrevista === [] ? ' about-hoja--entera' : '' ?>">
            <?php if ($secciones_entrevista !== []): ?>
                <section class="modulo modulo--foco" aria-labelledby="about-entrevista">
                    <header class="modulo__cabeza"><h2 class="modulo__titulo" id="about-entrevista">Para la entrevista</h2></header>
                    <div class="modulo__cuerpo about-lectura">
                        <?php foreach ($secciones_entrevista as $seccion): ?>
                            <article class="about-seccion">
                                <h3><?= htmlspecialchars($seccion['titulo']) ?></h3>
                                <?= renderizar_about_md($seccion['md']) ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
            <section class="modulo" aria-labelledby="about-empresa">
                <header class="modulo__cabeza"><h2 class="modulo__titulo" id="about-empresa">La empresa</h2></header>
                <div class="modulo__cuerpo about-lectura">
                    <div<?= $secciones_empresa !== [] ? ' class="about-columnas"' : '' ?>>
                    <?php foreach ($secciones_empresa as $seccion): ?>
                        <article class="about-seccion">
                            <h3><?= htmlspecialchars($seccion['titulo']) ?></h3>
                            <?= renderizar_about_md($seccion['md']) ?>
                        </article>
                    <?php endforeach; ?>
                    <?php if ($secciones_empresa === [] && $secciones_entrevista === []): ?>
                        <?php $contenido_html = renderizar_about_md((string) ($about['contenido_md'] ?? '')); ?>
                        <?= $contenido_html !== '' ? $contenido_html : '<p class="modulo__vacio">Este about todavía no tiene contenido.</p>' ?>
                    <?php endif; ?>
                    </div>
                </div>
            </section>
        </div>
    <?php endif; ?>
</div>

<div hidden>
    <?php foreach ($historial as $version): if (trim((string) ($version['contenido_md'] ?? '')) === '') { continue; } ?>
        <template id="version-<?= (int) $version['id'] ?>"><div class="about-contenido"><?= renderizar_about_md((string) $version['contenido_md']) ?></div></template>
    <?php endforeach; ?>
</div>

<!-- Ventana: fuentes -->
<aside class="drawer" id="ventana-fuentes" aria-hidden="true">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel drawer__panel--form" role="dialog" aria-modal="true" aria-labelledby="ventana-fuentes-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-fuentes-titulo">Fuentes consultadas</h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo">
            <?php if ($fuentes_about === []): ?><p class="about-nota">Sin fuentes registradas.</p><?php endif; ?>
            <ul class="brief-registros">
                <?php foreach ($fuentes_about as $fuente):
                    if (!is_array($fuente)) {
                        continue;
                    }
                    $titulo_fuente = about_texto_campo($fuente['titulo'] ?? null);
                    $url_fuente = about_url_segura($fuente['url'] ?? null);
                    $fecha_fuente = about_fecha_legible(about_texto_campo($fuente['fecha'] ?? null));
                ?>
                    <li>
                        <p class="brief-registros__titulo">
                            <?php if ($url_fuente !== ''): ?>
                                <a href="<?= htmlspecialchars($url_fuente) ?>" target="_blank" rel="noopener"><?= htmlspecialchars($titulo_fuente !== '' ? $titulo_fuente : $url_fuente) ?></a>
                            <?php else: ?>
                                <?= htmlspecialchars($titulo_fuente !== '' ? $titulo_fuente : 'Fuente sin título') ?>
                            <?php endif; ?>
                        </p>
                        <?php if ($fecha_fuente !== ''): ?><p class="brief-registros__meta">Publicada el <?= htmlspecialchars($fecha_fuente) ?></p><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>
</aside>

<!-- Ventana: versiones; cada una abre su texto en otra encima -->
<aside class="drawer" id="ventana-versiones" aria-hidden="true">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel" role="dialog" aria-modal="true" aria-labelledby="ventana-versiones-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-versiones-titulo">Historial de versiones</h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo">
            <ul class="mini-lista">
                <?php foreach ($historial as $version):
                    $fecha_version = about_fecha_legible((string) ($version['finalizada'] ?? $version['actualizada'] ?? $version['creada'] ?? ''));
                    $es_vigente = $about !== null && (int) $version['id'] === (int) $about['id'];
                    $con_texto = trim((string) ($version['contenido_md'] ?? '')) !== '';
                ?>
                    <li>
                        <button type="button" class="mini-item ruta-idea<?= $es_vigente ? ' mini-item--actual' : '' ?>"
                                <?php if ($con_texto): ?>data-ventana-plantilla="version-<?= (int) $version['id'] ?>" data-ventana-en="ventana-version"
                                data-ventana-titulo="Versión <?= (int) ($version['version'] ?? 0) ?>"<?php else: ?>disabled<?php endif; ?>>
                            <span class="mini-item__linea">
                                <span class="mini-item__principal">Versión <?= (int) ($version['version'] ?? 0) ?><?= $es_vigente ? ' · en pantalla' : '' ?></span>
                                <span class="estado-badge <?= htmlspecialchars(about_clase_estado((string) ($version['estado'] ?? ''))) ?>"><?= htmlspecialchars(about_etiqueta_estado((string) ($version['estado'] ?? ''))) ?></span>
                            </span>
                            <span class="mini-item__secundaria"><?= htmlspecialchars($fecha_version) ?> · <?= htmlspecialchars(about_etiqueta_profundidad((string) ($version['profundidad'] ?? ''))) ?></span>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>
</aside>

<aside class="drawer" id="ventana-version" aria-hidden="true">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel drawer__panel--ancha" role="dialog" aria-modal="true" aria-labelledby="ventana-version-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-version-titulo" data-ventana-titulo>Versión</h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo" data-ventana-cuerpo></div>
    </section>
</aside>

<?php if ($puede_pedir): ?>
<!-- Ventana: generar -->
<aside class="drawer" id="ventana-generar" aria-hidden="true">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel" role="dialog" aria-modal="true" aria-labelledby="ventana-generar-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-generar-titulo"><?= htmlspecialchars($etiqueta_boton) ?></h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo">
            <p>
                <?php if ($prioridad === 'Ideal'): ?>
                    Por ser prioridad Ideal, pide un <strong>resumen ampliado para la entrevista</strong>: suma la situación reciente y tres preguntas para hacer.
                <?php else: ?>
                    Por ser prioridad Alta, pide un <strong>resumen para la entrevista</strong>: negocio, tamaño, cultura, proceso de selección y qué conviene saber.
                <?php endif; ?>
            </p>
            <p class="about-nota mb-3">Tarda unos minutos en segundo plano. <?= $about !== null ? 'La versión actual se conserva, y no' : 'No' ?> cambia la postulación ni escribe a nadie.</p>
            <form method="POST" action="about.php?id=<?= (int) $postulacion['id'] ?>">
                <input type="hidden" name="token" value="<?= htmlspecialchars((string) $_SESSION['token_about']) ?>">
                <input type="hidden" name="accion" value="generar">
                <button type="submit" class="btn btn-app-primary" data-ventana-foco>Investigar ahora</button>
            </form>
        </div>
    </section>
</aside>
<?php endif; ?>

<?php require_once __DIR__ . '/_footer.php'; ?>
