<?php
/**
 * public/acciones.php
 * Acciones estratégicas (DEC-013; diseño en DEC-028, docs/05_decisiones.md).
 *
 * Para qué sirve: es el plan de trabajo de lo que suma al perfil y no es una
 * postulación. La pantalla responde tres preguntas de un vistazo: qué hago
 * ahora (foco), qué tiene fecha y qué sigue (carriles por prioridad).
 *
 * Las ventanas flotantes profundizan: detalle → editar o eliminar, apiladas.
 *
 * Acciones POST: crear · actualizar · estado · eliminar.
 */

require_once __DIR__ . '/../app/accion_estrategica.php';
require_once __DIR__ . '/../app/postulacion.php'; // formatear_fecha_corta()

/**
 * Devuelve un texto corto y humano para la fecha objetivo de una acción abierta.
 *
 * @return array{texto:string, clase:string}
 */
function describir_fecha_objetivo(string $fecha, bool $abierta): array {
    $hoy = new DateTimeImmutable(date('Y-m-d'));
    $objetivo = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    if ($objetivo === false) {
        return ['texto' => $fecha, 'clase' => ''];
    }
    if (!$abierta) {
        return ['texto' => $fecha, 'clase' => ''];
    }

    $dias = (int) $hoy->diff($objetivo)->format('%r%a');
    if ($dias < 0) {
        $atraso = abs($dias);
        $label = $atraso === 1 ? 'Vencida ayer' : "Vencida hace {$atraso} días";
        return ['texto' => $label, 'clase' => 'accion-fecha--vencida'];
    }
    if ($dias === 0) {
        return ['texto' => 'Vence hoy', 'clase' => 'accion-fecha--pronta'];
    }
    if ($dias === 1) {
        return ['texto' => 'Vence mañana', 'clase' => 'accion-fecha--pronta'];
    }
    if ($dias <= ACCION_RESUMEN_DIAS) {
        return ['texto' => "En {$dias} días", 'clase' => 'accion-fecha--pronta'];
    }
    return ['texto' => formatear_fecha_corta($fecha), 'clase' => ''];
}

/** Escapa texto para HTML. */
function e_accion(?string $texto): string {
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

/**
 * Botón que mueve una acción a otro estado (un formulario POST mínimo).
 */
function boton_estado_accion(int $id, string $estado, string $texto, string $clase, string $titulo = ''): string {
    return '<form method="POST">'
        . '<input type="hidden" name="accion" value="estado">'
        . '<input type="hidden" name="estado" value="' . e_accion($estado) . '">'
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<button type="submit" class="' . e_accion($clase) . '"'
        . ($titulo !== '' ? ' title="' . e_accion($titulo) . '" aria-label="' . e_accion($titulo) . '"' : '') . '>'
        . e_accion($texto) . '</button></form>';
}

/**
 * Señales cortas de una acción: estado (si está en curso o cerrada), sector,
 * categoría y fecha.
 */
function senales_accion_html(array $a): string {
    $sector = sector_accion($a['frente']);
    $html = '';
    if ($a['estado'] !== 'pendiente') {
        $html .= '<span class="estado-badge ' . clase_estado_accion($a['estado']) . '">' . e_accion(etiqueta_estado_accion($a['estado'])) . '</span>';
    }
    $html .= '<span class="accion-tag ' . clase_sector_accion($sector) . '">' . e_accion(etiqueta_sector_accion($sector)) . '</span>'
        . '<span class="plan-item__tipo">' . e_accion(etiqueta_categoria_accion($a['categoria'])) . '</span>';
    if (!empty($a['fecha_objetivo'])) {
        $fecha = describir_fecha_objetivo($a['fecha_objetivo'], in_array($a['estado'], ACCION_ESTADOS_ABIERTOS, true));
        $html .= '<span class="accion-fecha ' . $fecha['clase'] . '">' . e_accion($fecha['texto']) . '</span>';
    }
    return $html;
}

/**
 * Atributos que abren la ventana de detalle de una acción.
 */
function atributos_detalle_accion(array $a): string {
    return 'data-ventana-plantilla="detalle-accion-' . (int) $a['id'] . '" data-ventana-en="ventana-detalle"'
        . ' data-ventana-titulo="Acción"';
}

/**
 * Formulario de alta o edición. Se usa dentro de una plantilla (al abrir la
 * ventana) o ya abierto cuando el servidor devuelve errores.
 *
 * @param array $datos  valores iniciales
 * @param int|null $id  null para una acción nueva
 */
function formulario_accion_html(array $datos, ?int $id, array $errores = []): string {
    $valor = fn(string $campo, string $defecto = ''): string => (string) ($datos[$campo] ?? $defecto);
    $opciones = function (array $catalogo, string $actual, ?callable $etiqueta = null): string {
        $html = '';
        foreach ($catalogo as $opcion) {
            $html .= '<option value="' . e_accion($opcion) . '"' . ($opcion === $actual ? ' selected' : '') . '>'
                . e_accion($etiqueta ? $etiqueta($opcion) : $opcion) . '</option>';
        }
        return $html;
    };
    ob_start(); ?>
    <?php if (!empty($errores)): ?>
        <div class="alert alert-danger py-2 px-3 small" role="alert">
            <?php foreach ($errores as $error): ?><div><?= e_accion($error) ?></div><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <form method="POST" action="/acciones.php" class="row g-2">
        <input type="hidden" name="accion" value="<?= $id === null ? 'crear' : 'actualizar' ?>">
        <?php if ($id !== null): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
        <div class="col-12">
            <label class="form-label" for="titulo">Título <span class="text-danger">*</span></label>
            <input type="text" class="form-control form-control-sm" id="titulo" name="titulo" required data-ventana-foco
                   value="<?= e_accion($valor('titulo')) ?>" placeholder="Ej. Obtener el certificado PLAFT del SBS">
        </div>
        <div class="col-sm-4">
            <label class="form-label" for="categoria">Categoría</label>
            <select class="form-select form-select-sm" id="categoria" name="categoria"><?= $opciones(ACCION_CATEGORIAS, $valor('categoria', 'certificacion'), 'etiqueta_categoria_accion') ?></select>
        </div>
        <div class="col-sm-4">
            <label class="form-label" for="frente">Frente</label>
            <select class="form-select form-select-sm" id="frente" name="frente"><?= $opciones(ACCION_FRENTES, $valor('frente', 'transversal'), 'etiqueta_frente_accion') ?></select>
        </div>
        <div class="col-sm-4">
            <label class="form-label" for="prioridad">Prioridad</label>
            <select class="form-select form-select-sm" id="prioridad" name="prioridad"><?= $opciones(ACCION_PRIORIDADES, $valor('prioridad', 'Media')) ?></select>
        </div>
        <div class="col-sm-5">
            <label class="form-label" for="fecha_objetivo">Fecha objetivo (opcional)</label>
            <input type="date" class="form-control form-control-sm" id="fecha_objetivo" name="fecha_objetivo" value="<?= e_accion($valor('fecha_objetivo')) ?>">
        </div>
        <div class="col-sm-7">
            <label class="form-label" for="enlace">Enlace de referencia</label>
            <input type="url" class="form-control form-control-sm" id="enlace" name="enlace" placeholder="https://..." value="<?= e_accion($valor('enlace')) ?>">
        </div>
        <div class="col-12">
            <label class="form-label" for="detalle">Detalle</label>
            <textarea class="form-control form-control-sm" id="detalle" name="detalle" rows="6" placeholder="Qué hay que hacer, con quién, qué documento presentar."><?= e_accion($valor('detalle')) ?></textarea>
        </div>
        <div class="col-12">
            <label class="form-label" for="notas">Notas</label>
            <textarea class="form-control form-control-sm" id="notas" name="notas" rows="4" placeholder="Requisitos, costos, fechas de inscripción."><?= e_accion($valor('notas')) ?></textarea>
        </div>
        <div class="col-12 d-flex justify-content-end gap-2 pt-2">
            <button type="button" class="btn btn-sm btn-app-ghost" data-drawer-cerrar>Cancelar</button>
            <button type="submit" class="btn btn-sm btn-app-primary"><?= $id === null ? 'Guardar acción' : 'Guardar cambios' ?></button>
        </div>
    </form>
    <?php
    return (string) ob_get_clean();
}

$errores = [];
$mensaje = is_string($_GET['mensaje'] ?? null) ? $_GET['mensaje'] : '';
$formulario_abierto = null; // ['id' => ?int, 'datos' => array] cuando debe cargar ya abierto

// --- Acciones POST ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = is_string($_POST['accion'] ?? null) ? $_POST['accion'] : 'crear';
    $id = (int) ($_POST['id'] ?? 0);

    try {
        switch ($accion) {
            case 'estado':
                $nuevo = (string) ($_POST['estado'] ?? '');
                cambiar_estado_accion($id, $nuevo);
                $texto = 'Estado actualizado a ' . etiqueta_estado_accion($nuevo) . '.';
                break;
            case 'eliminar':
                eliminar_accion($id);
                $texto = 'Acción estratégica eliminada.';
                break;
            case 'actualizar':
                actualizar_accion($id, $_POST);
                $texto = 'Acción estratégica actualizada.';
                break;
            default:
                crear_accion($_POST);
                $texto = 'Acción estratégica registrada.';
        }
        header('Location: /acciones.php?mensaje=' . urlencode($texto));
        exit;
    } catch (InvalidArgumentException $e) {
        $errores[] = $e->getMessage();
    } catch (PDOException $e) {
        $errores[] = 'No se pudo guardar: ' . $e->getMessage();
    }
    // Un alta o edición con errores vuelve con la ventana abierta y lo escrito.
    if (in_array($accion, ['crear', 'actualizar'], true)) {
        $formulario_abierto = ['id' => $accion === 'actualizar' ? $id : null, 'datos' => $_POST];
    }
}

// ?editar=<id> abre directamente el formulario de esa acción.
if ($formulario_abierto === null && isset($_GET['editar'])) {
    $en_edicion = obtener_accion_por_id((int) $_GET['editar']);
    if ($en_edicion !== null) {
        $formulario_abierto = ['id' => (int) $en_edicion['id'], 'datos' => $en_edicion];
    }
}

$acciones = obtener_acciones(); // ya viene ordenado: abiertas por prioridad y fecha, cerradas al final
$resumen = resumen_acciones();
$abiertas = array_values(array_filter($acciones, fn($a) => in_array($a['estado'], ACCION_ESTADOS_ABIERTOS, true)));
$cerradas = array_values(array_filter($acciones, fn($a) => !in_array($a['estado'], ACCION_ESTADOS_ABIERTOS, true)));
$vencidas = count(array_filter($abiertas, fn($a) => accion_esta_vencida($a)));

// Foco: lo que está en curso; si no hay nada, la primera de la lista como sugerencia.
$en_curso = array_values(array_filter($abiertas, fn($a) => $a['estado'] === 'en_curso'));
$foco = $en_curso !== [] ? $en_curso : array_slice($abiertas, 0, 1);

$con_fecha = array_values(array_filter($abiertas, fn($a) => !empty($a['fecha_objetivo'])));
usort($con_fecha, fn($a, $b) => strcmp((string) $a['fecha_objetivo'], (string) $b['fecha_objetivo']));

$titulo = 'Acciones estratégicas';
$clase_cuerpo = 'pagina-cabina';
require_once __DIR__ . '/_header.php';
?>

<div class="cabina">
    <header class="cabina__barra">
        <h1 class="cabina__titulo">Acciones</h1>
        <p class="plan-resumen">
            <span><strong><?= (int) $resumen['abiertas'] ?></strong> abiertas</span>
            <span><strong><?= (int) $resumen['en_curso'] ?></strong> en curso</span>
            <?php if ($vencidas > 0): ?><span class="plan-resumen__alerta"><strong><?= $vencidas ?></strong> con fecha vencida</span><?php endif; ?>
        </p>
        <div class="plan-filtros">
            <label class="visually-hidden" for="filtro-buscar">Buscar acción</label>
            <input type="search" id="filtro-buscar" class="form-control form-control-sm" placeholder="Buscar…" autocomplete="off">
            <label class="visually-hidden" for="filtro-sector">Sector</label>
            <select id="filtro-sector" class="form-select form-select-sm">
                <option value="">Sector: todos</option>
                <?php foreach (ACCION_SECTORES as $sector): ?>
                    <option value="<?= e_accion($sector) ?>"><?= e_accion(etiqueta_sector_accion($sector)) ?></option>
                <?php endforeach; ?>
            </select>
            <label class="visually-hidden" for="filtro-categoria">Tipo</label>
            <select id="filtro-categoria" class="form-select form-select-sm">
                <option value="">Tipo: todos</option>
                <?php foreach (ACCION_CATEGORIAS as $categoria): ?>
                    <option value="<?= e_accion($categoria) ?>"><?= e_accion(etiqueta_categoria_accion($categoria)) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($cerradas !== []): ?>
                <button type="button" class="btn btn-sm btn-app-ghost" data-ventana-abrir="ventana-cerradas">Cerradas (<?= count($cerradas) ?>)</button>
            <?php endif; ?>
            <button type="button" class="btn btn-sm btn-app-primary" data-ventana-plantilla="form-accion-nueva"
                    data-ventana-en="ventana-formulario" data-ventana-titulo="Nueva acción">+ Acción</button>
        </div>
    </header>

    <?php if ($mensaje !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show cabina__aviso" role="alert">
            <?= e_accion($mensaje) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar aviso"></button>
        </div>
    <?php endif; ?>
    <?php if (!empty($errores) && $formulario_abierto === null): ?>
        <div class="alert alert-danger cabina__aviso" role="alert"><?= e_accion(implode(' ', $errores)) ?></div>
    <?php endif; ?>

    <div class="plan">
        <div class="plan__foco">
            <section class="modulo modulo--foco" aria-labelledby="plan-foco">
                <header class="modulo__cabeza">
                    <h2 class="modulo__titulo" id="plan-foco"><?= $en_curso !== [] ? 'Ahora' : 'Empieza por aquí' ?></h2>
                </header>
                <div class="modulo__cuerpo">
                    <?php if ($foco === []): ?>
                        <p class="modulo__vacio">No hay acciones abiertas. Agrega una con «+ Acción».</p>
                    <?php endif; ?>
                    <?php foreach ($foco as $a): ?>
                        <article class="plan-foco">
                            <h3 class="plan-foco__titulo"><?= e_accion($a['titulo']) ?></h3>
                            <div class="plan-item__senales"><?= senales_accion_html($a) ?></div>
                            <?php if (trim((string) $a['detalle']) !== ''): ?>
                                <p class="plan-foco__detalle"><?= nl2br(e_accion(trim((string) $a['detalle']))) ?></p>
                            <?php endif; ?>
                            <div class="plan-acciones">
                                <?= $a['estado'] === 'en_curso'
                                    ? boton_estado_accion((int) $a['id'], 'hecha', '✓ Hecha', 'btn btn-sm btn-app-primary')
                                    : boton_estado_accion((int) $a['id'], 'en_curso', '▶ Empezar', 'btn btn-sm btn-app-primary') ?>
                                <?php if (!empty($a['enlace'])): ?>
                                    <a class="btn btn-sm btn-app-ghost" href="<?= e_accion($a['enlace']) ?>" target="_blank" rel="noopener">Abrir enlace ↗</a>
                                <?php endif; ?>
                                <button type="button" class="btn btn-sm btn-app-ghost" <?= atributos_detalle_accion($a) ?>>Ver todo</button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="modulo<?= $vencidas > 0 ? ' modulo--alerta' : '' ?>" aria-labelledby="plan-fechas">
                <header class="modulo__cabeza"><h2 class="modulo__titulo" id="plan-fechas">Con fecha</h2></header>
                <div class="modulo__cuerpo plan__fechas">
                    <?php if ($con_fecha === []): ?>
                        <p class="modulo__vacio">Ninguna acción abierta tiene fecha</p>
                    <?php endif; ?>
                    <?php foreach ($con_fecha as $a): $fecha = describir_fecha_objetivo($a['fecha_objetivo'], true); ?>
                        <button type="button" class="mini-item" <?= atributos_detalle_accion($a) ?>>
                            <span class="mini-item__linea">
                                <span class="mini-item__principal" title="<?= e_accion($a['titulo']) ?>"><?= e_accion($a['titulo']) ?></span>
                                <span class="accion-fecha <?= $fecha['clase'] ?>"><?= e_accion($fecha['texto']) ?></span>
                            </span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>

        <?php foreach (ACCION_PRIORIDADES as $prioridad):
            $carril = array_values(array_filter($abiertas, fn($a) => $a['prioridad'] === $prioridad));
        ?>
            <section class="modulo plan__carril plan__carril--<?= strtolower($prioridad) ?>" data-carril aria-label="Prioridad <?= e_accion($prioridad) ?>">
                <header class="modulo__cabeza">
                    <h2 class="modulo__titulo"><?= e_accion($prioridad) ?></h2>
                    <span class="modulo__nota" data-carril-conteo><?= count($carril) ?></span>
                </header>
                <div class="modulo__cuerpo">
                    <?php foreach ($carril as $a): ?>
                        <div class="plan-item<?= $a['estado'] === 'en_curso' ? ' plan-item--en-curso' : '' ?>" data-accion-item
                             data-texto="<?= e_accion($a['titulo'] . ' ' . $a['detalle'] . ' ' . $a['notas'] . ' ' . etiqueta_frente_accion($a['frente'])) ?>"
                             data-sector="<?= e_accion(sector_accion($a['frente'])) ?>"
                             data-categoria="<?= e_accion($a['categoria']) ?>">
                            <button type="button" class="plan-item__abrir" <?= atributos_detalle_accion($a) ?>>
                                <span class="plan-item__titulo" title="<?= e_accion($a['titulo']) ?>"><?= e_accion($a['titulo']) ?></span>
                                <span class="plan-item__senales"><?= senales_accion_html($a) ?></span>
                            </button>
                            <?= $a['estado'] === 'en_curso'
                                ? boton_estado_accion((int) $a['id'], 'hecha', '✓', 'plan-item__mover', 'Marcar hecha')
                                : boton_estado_accion((int) $a['id'], 'en_curso', '▶', 'plan-item__mover', 'Empezar') ?>
                        </div>
                    <?php endforeach; ?>
                    <p class="modulo__vacio" data-carril-vacio <?= $carril !== [] ? 'hidden' : '' ?>>Nada aquí</p>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
</div>

<?php // Plantillas: la ventana las clona al abrir; no ocupan espacio en la página. ?>
<div hidden>
    <template id="form-accion-nueva"><?= formulario_accion_html([], null) ?></template>
    <?php foreach ($acciones as $a):
        $id = (int) $a['id'];
        $abierta = in_array($a['estado'], ACCION_ESTADOS_ABIERTOS, true);
    ?>
        <template id="detalle-accion-<?= $id ?>">
            <h3 class="plan-foco__titulo"><?= e_accion($a['titulo']) ?></h3>
            <div class="plan-item__senales mb-3"><?= senales_accion_html($a) ?></div>
            <div class="plan-acciones mb-3">
                <?php if ($a['estado'] === 'pendiente'): ?>
                    <?= boton_estado_accion($id, 'en_curso', '▶ Empezar', 'btn btn-sm btn-app-primary') ?>
                <?php endif; ?>
                <?php if ($abierta): ?>
                    <?= boton_estado_accion($id, 'hecha', '✓ Hecha', 'btn btn-sm ' . ($a['estado'] === 'en_curso' ? 'btn-app-primary' : 'btn-app-ghost')) ?>
                    <?= boton_estado_accion($id, 'descartada', 'Descartar', 'btn btn-sm btn-app-ghost') ?>
                <?php else: ?>
                    <?= boton_estado_accion($id, 'pendiente', '↺ Reabrir', 'btn btn-sm btn-app-primary') ?>
                <?php endif; ?>
                <button type="button" class="btn btn-sm btn-app-ghost" data-ventana-plantilla="form-accion-<?= $id ?>"
                        data-ventana-en="ventana-formulario" data-ventana-titulo="Editar acción">✎ Editar</button>
                <button type="button" class="btn btn-sm btn-app-danger-ghost" data-ventana-plantilla="eliminar-accion-<?= $id ?>"
                        data-ventana-en="ventana-eliminar">Eliminar</button>
            </div>
            <dl class="plan-detalle">
                <dt>Frente</dt><dd><?= e_accion(etiqueta_frente_accion($a['frente'])) ?> · prioridad <?= e_accion($a['prioridad']) ?></dd>
                <?php if (!empty($a['fecha_objetivo'])): ?><dt>Fecha objetivo</dt><dd><?= e_accion(formatear_fecha_corta($a['fecha_objetivo'])) ?></dd><?php endif; ?>
                <?php if (!empty($a['completada'])): ?><dt>Completada</dt><dd><?= e_accion(formatear_fecha_corta(substr($a['completada'], 0, 10))) ?></dd><?php endif; ?>
                <?php if (!empty($a['enlace'])): ?><dt>Enlace</dt><dd><a href="<?= e_accion($a['enlace']) ?>" target="_blank" rel="noopener"><?= e_accion($a['enlace']) ?> ↗</a></dd><?php endif; ?>
                <?php if (trim((string) $a['detalle']) !== ''): ?><dt>Detalle</dt><dd><?= nl2br(e_accion(trim($a['detalle']))) ?></dd><?php endif; ?>
                <?php if (trim((string) $a['notas']) !== ''): ?><dt>Notas</dt><dd class="plan-detalle__notas"><?= nl2br(e_accion(trim($a['notas']))) ?></dd><?php endif; ?>
            </dl>
        </template>
        <template id="form-accion-<?= $id ?>"><?= formulario_accion_html($a, $id) ?></template>
        <template id="eliminar-accion-<?= $id ?>">
            <p>Vas a eliminar <strong><?= e_accion($a['titulo']) ?></strong>. No se puede deshacer.</p>
            <form method="POST" class="d-flex justify-content-end gap-2">
                <input type="hidden" name="accion" value="eliminar">
                <input type="hidden" name="id" value="<?= $id ?>">
                <button type="button" class="btn btn-sm btn-app-ghost" data-drawer-cerrar data-ventana-foco>Cancelar</button>
                <button type="submit" class="btn btn-sm btn-app-danger">Sí, eliminar</button>
            </form>
        </template>
    <?php endforeach; ?>
</div>

<?php
// Ventanas: cerradas → detalle → formulario o confirmación, una sobre otra.
$ventanas = [
    ['ventana-cerradas', 'Hechas y descartadas', ''],
    ['ventana-detalle', 'Acción', 'drawer__panel--form'],
    ['ventana-formulario', ($formulario_abierto['id'] ?? null) !== null ? 'Editar acción' : 'Nueva acción', 'drawer__panel--form'],
    ['ventana-eliminar', 'Eliminar acción', ''],
];
foreach ($ventanas as [$id_ventana, $titulo_ventana, $clase_panel]):
    $abierta = $id_ventana === 'ventana-formulario' && $formulario_abierto !== null;
?>
<aside class="drawer<?= $abierta ? ' drawer--abierto' : '' ?>" id="<?= $id_ventana ?>" aria-hidden="<?= $abierta ? 'false' : 'true' ?>">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel <?= $clase_panel ?>" role="dialog" aria-modal="true" aria-labelledby="<?= $id_ventana ?>-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="<?= $id_ventana ?>-titulo" data-ventana-titulo><?= e_accion($titulo_ventana) ?></h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo" data-ventana-cuerpo>
            <?php if ($abierta): ?>
                <?= formulario_accion_html($formulario_abierto['datos'], $formulario_abierto['id'], $errores) ?>
            <?php elseif ($id_ventana === 'ventana-cerradas'): ?>
                <?php foreach ($cerradas as $a): ?>
                    <div class="plan-item">
                        <button type="button" class="plan-item__abrir" <?= atributos_detalle_accion($a) ?>>
                            <span class="plan-item__titulo"><?= e_accion($a['titulo']) ?></span>
                            <span class="plan-item__senales"><?= senales_accion_html($a) ?></span>
                        </button>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
</aside>
<?php endforeach; ?>

<script>
// Filtro instantáneo de los carriles: texto, sector y tipo, sin recargar.
(function () {
    var buscar = document.getElementById('filtro-buscar');
    var sector = document.getElementById('filtro-sector');
    var categoria = document.getElementById('filtro-categoria');

    // Sin tildes ni mayúsculas, para que "titulo" encuentre "Título".
    function simple(texto) {
        return texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    }

    function filtrar() {
        var texto = simple(buscar.value.trim());
        document.querySelectorAll('[data-carril]').forEach(function (carril) {
            var visibles = 0;
            carril.querySelectorAll('[data-accion-item]').forEach(function (item) {
                var ok = simple(item.dataset.texto).indexOf(texto) !== -1
                    && (sector.value === '' || item.dataset.sector === sector.value)
                    && (categoria.value === '' || item.dataset.categoria === categoria.value);
                item.hidden = !ok;
                if (ok) { visibles++; }
            });
            carril.querySelector('[data-carril-conteo]').textContent = visibles;
            carril.querySelector('[data-carril-vacio]').hidden = visibles > 0;
        });
    }

    [buscar, sector, categoria].forEach(function (control) {
        control.addEventListener('input', filtrar);
    });
})();
</script>

<?php require_once __DIR__ . '/_footer.php'; ?>
