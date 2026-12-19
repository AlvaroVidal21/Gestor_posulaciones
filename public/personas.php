<?php
/**
 * public/personas.php
 * Personas de interés (DEC-015 en docs/05_decisiones.md).
 *
 * Para qué sirve: anotar los contactos del sector que pueden orientar,
 * recomendar o acompañar la búsqueda, con su LinkedIn y lo que sabés de
 * ellos. No son empresas, no son postulaciones y no son reclutadores con
 * poder de decisión: lo que se busca es un consejo o una referencia.
 *
 * Diseño (principio del usuario, 2026-12-16): grilla compacta de tarjetas y
 * el detalle en un drawer lateral flotante. Nada de paneles a ancho completo
 * apilados; el scroll queda solo para listas largas.
 *
 * Acciones POST: crear · actualizar · cambiar estado · eliminar.
 * Filtros GET: estado, prioridad y área.
 */

require_once __DIR__ . '/../app/persona_interes.php';

$errores = [];
$mensaje = is_string($_GET['mensaje'] ?? null) ? $_GET['mensaje'] : '';

// Filtros. Un valor fuera de catálogo se ignora (lista completa).
$estado_filtro = is_string($_GET['estado'] ?? null) ? (string) $_GET['estado'] : '';
if (!in_array($estado_filtro, PERSONA_ESTADOS, true)) {
    $estado_filtro = '';
}
$prioridad_filtro = is_string($_GET['prioridad'] ?? null) ? (string) $_GET['prioridad'] : '';
if (!in_array($prioridad_filtro, PERSONA_PRIORIDADES, true)) {
    $prioridad_filtro = '';
}
$area_filtro = is_string($_GET['area'] ?? null) ? trim((string) $_GET['area']) : '';

$filtros = [];
if ($estado_filtro !== '') {
    $filtros['estado'] = $estado_filtro;
}
if ($prioridad_filtro !== '') {
    $filtros['prioridad'] = $prioridad_filtro;
}
if ($area_filtro !== '') {
    $filtros['area'] = $area_filtro;
}

$destino = 'personas.php' . ($filtros === [] ? '' : '?' . http_build_query($filtros));

// --- Acciones ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = is_string($_POST['accion'] ?? null) ? $_POST['accion'] : 'crear';
    $id_valor = $_POST['id'] ?? 0;
    $id = (is_int($id_valor) || is_string($id_valor)) ? (int) $id_valor : 0;

    try {
        switch ($accion) {
            case 'estado':
                $nuevo = is_string($_POST['estado'] ?? null) ? (string) $_POST['estado'] : '';
                cambiar_estado_persona_interes($id, $nuevo);
                $texto = 'Estado actualizado a ' . etiqueta_estado_persona_interes($nuevo) . '.';
                break;
            case 'eliminar':
                eliminar_persona_interes($id);
                $texto = 'Persona de interés eliminada.';
                break;
            case 'actualizar':
                actualizar_persona_interes($id, $_POST);
                $texto = 'Persona de interés actualizada.';
                break;
            default:
                crear_persona_interes($_POST);
                $texto = 'Persona de interés registrada.';
        }
        $separador = strpos($destino, '?') === false ? '?' : '&';
        header('Location: ' . $destino . $separador . 'mensaje=' . urlencode($texto));
        exit;
    } catch (InvalidArgumentException $e) {
        $errores[] = $e->getMessage();
    } catch (PDOException $e) {
        $errores[] = 'No se pudo guardar: ' . $e->getMessage();
    }
}

// Edición: ?editar=<id> abre el drawer del formulario ya precargado.
$en_edicion = isset($_GET['editar']) ? obtener_persona_interes_por_id((int) $_GET['editar']) : null;

$personas = obtener_personas_interes(null, $filtros);
$todas = obtener_personas_interes();
$areas = obtener_areas_personas_interes();

$conteo_por_estado = array_fill_keys(PERSONA_ESTADOS, 0);
foreach ($todas as $p) {
    if (isset($conteo_por_estado[$p['estado']])) {
        $conteo_por_estado[$p['estado']]++;
    }
}

$abiertas = array_values(array_filter(
    $personas,
    fn($p) => in_array($p['estado'], PERSONA_ESTADOS_ABIERTOS, true)
));
$descartadas = array_values(array_filter(
    $personas,
    fn($p) => !in_array($p['estado'], PERSONA_ESTADOS_ABIERTOS, true)
));

$titulo = 'Personas de interés';
require_once __DIR__ . '/_header.php';

/** Enlace a esta misma vista conservando los filtros activos. */
$con_filtros = fn(array $extra): string => 'personas.php' . ($extra === [] ? '' : '?' . http_build_query($extra));
?>

<header class="page-header">
    <div>
        <h1 class="page-header__titulo">Personas de interés</h1>
        <p class="page-header__subtitulo">
            Contactos del sector a los que les podés pedir un consejo o una referencia.
            Tocá una tarjeta para abrir su ficha.
        </p>
    </div>
</header>

<?php if ($mensaje !== ''): ?>
    <div class="alert alert-success py-2"><?= htmlspecialchars($mensaje) ?></div>
<?php endif; ?>
<?php if (!empty($errores)): ?>
    <div class="alert alert-danger py-2">
        <ul class="mb-0"><?php foreach ($errores as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<!-- Barra de filtros fija: no se va con el scroll -->
<div class="personas-toolbar">
    <div class="personas-toolbar__chips">
        <a class="chip <?= $estado_filtro === '' ? 'chip--activo' : '' ?>"
           href="<?= htmlspecialchars($con_filtros(array_filter(['area' => $area_filtro, 'prioridad' => $prioridad_filtro]))) ?>">
            Todas (<?= count($todas) ?>)
        </a>
        <?php foreach (PERSONA_ESTADOS as $estado): ?>
            <a class="chip <?= $estado_filtro === $estado ? 'chip--activo' : '' ?>"
               href="<?= htmlspecialchars($con_filtros(array_filter([
                   'estado'    => $estado === $estado_filtro ? '' : $estado,
                   'prioridad' => $prioridad_filtro,
                   'area'      => $area_filtro,
               ]))) ?>">
                <?= htmlspecialchars(etiqueta_estado_persona_interes($estado)) ?> (<?= (int) $conteo_por_estado[$estado] ?>)
            </a>
        <?php endforeach; ?>
    </div>

    <form method="GET" class="personas-toolbar__filtros">
        <?php if ($estado_filtro !== ''): ?>
            <input type="hidden" name="estado" value="<?= htmlspecialchars($estado_filtro) ?>">
        <?php endif; ?>
        <select class="form-select form-select-sm" name="area" aria-label="Área">
            <option value="">Todas las áreas</option>
            <?php foreach ($areas as $area): ?>
                <option value="<?= htmlspecialchars($area) ?>" <?= $area === $area_filtro ? 'selected' : '' ?>><?= htmlspecialchars($area) ?></option>
            <?php endforeach; ?>
        </select>
        <select class="form-select form-select-sm" name="prioridad" aria-label="Prioridad">
            <option value="">Toda prioridad</option>
            <?php foreach (PERSONA_PRIORIDADES as $prioridad): ?>
                <option value="<?= htmlspecialchars($prioridad) ?>" <?= $prioridad === $prioridad_filtro ? 'selected' : '' ?>><?= htmlspecialchars($prioridad) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-sm btn-app-ghost">Filtrar</button>
        <?php if ($filtros !== []): ?>
            <a class="btn btn-sm btn-app-ghost" href="personas.php">Limpiar</a>
        <?php endif; ?>
    </form>

    <button type="button" class="btn btn-sm btn-app-primary" id="abrir-nueva-persona" data-ventana-abrir="drawer-formulario">+ Nueva persona</button>
</div>

<?php if (empty($personas)): ?>
    <div class="estado-vacio">
        <div class="estado-vacio__icono">◎</div>
        <?php if ($filtros === []): ?>
            <p class="estado-vacio__titulo">Todavía no hay personas de interés</p>
            <p class="estado-vacio__texto">
                Anotá acá a la gente del sector que puede darte un consejo o una referencia:
                su nombre, dónde trabaja, su LinkedIn y qué conversación querés tener.
            </p>
        <?php else: ?>
            <p class="estado-vacio__titulo">Sin personas con ese filtro</p>
            <p class="estado-vacio__texto">Probá con «Todas» o limpiá los filtros para ver el resto.</p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if (!empty($abiertas)): ?>
    <div class="personas-grid" id="personas-grid">
        <?php foreach ($abiertas as $p): ?>
            <button type="button" class="persona-card" data-persona-id="<?= (int) $p['id'] ?>" data-ventana-plantilla="detalle-<?= (int) $p['id'] ?>" data-ventana-en="drawer-persona" data-ventana-titulo="<?= htmlspecialchars((string) $p['nombre'], ENT_QUOTES, 'UTF-8') ?>">
                <span class="persona-card__nombre"><?= htmlspecialchars($p['nombre']) ?></span>
                <span class="persona-card__cargo"><?= htmlspecialchars(($p['cargo'] ?? '') !== '' ? $p['cargo'] : 'Sin cargo') ?></span>
                <?php if (($p['empresa'] ?? '') !== ''): ?>
                    <span class="persona-card__empresa"><?= htmlspecialchars($p['empresa']) ?></span>
                <?php endif; ?>
                <span class="persona-card__pie">
                    <span class="estado-badge <?= clase_estado_persona_interes($p['estado']) ?>">
                        <?= htmlspecialchars(etiqueta_estado_persona_interes($p['estado'])) ?>
                    </span>
                    <?php if ($p['prioridad'] !== 'Normal'): ?>
                        <span class="prioridad-badge prioridad-badge--<?= $p['prioridad'] === 'Alta' ? 'alta' : 'media' ?>">
                            <?= htmlspecialchars($p['prioridad']) ?>
                        </span>
                    <?php endif; ?>
                    <?php if (($p['area'] ?? '') !== ''): ?>
                        <span class="persona-card__area"><?= htmlspecialchars($p['area']) ?></span>
                    <?php endif; ?>
                </span>
            </button>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (!empty($descartadas)): ?>
    <details class="personas-descartadas mt-3">
        <summary>Descartadas (<?= count($descartadas) ?>)</summary>
        <div class="personas-grid personas-grid--compacta mt-2">
            <?php foreach ($descartadas as $p): ?>
                <button type="button" class="persona-card persona-card--descartada" data-persona-id="<?= (int) $p['id'] ?>" data-ventana-plantilla="detalle-<?= (int) $p['id'] ?>" data-ventana-en="drawer-persona" data-ventana-titulo="<?= htmlspecialchars((string) $p['nombre'], ENT_QUOTES, 'UTF-8') ?>">
                    <span class="persona-card__nombre"><?= htmlspecialchars($p['nombre']) ?></span>
                    <span class="persona-card__pie">
                        <span class="estado-badge <?= clase_estado_persona_interes($p['estado']) ?>">
                            <?= htmlspecialchars(etiqueta_estado_persona_interes($p['estado'])) ?>
                        </span>
                        <?php if (($p['area'] ?? '') !== ''): ?>
                            <span class="persona-card__area"><?= htmlspecialchars($p['area']) ?></span>
                        <?php endif; ?>
                    </span>
                </button>
            <?php endforeach; ?>
        </div>
    </details>
<?php endif; ?>

<?php // Fichas completas: el drawer las clona al abrir. Nada de esto ocupa espacio en la página. ?>
<?php foreach ($personas as $p): ?>
    <template id="detalle-<?= (int) $p['id'] ?>">
        <div class="persona-detalle">
            <div class="persona-detalle__fila persona-detalle__fila--badges">
                <span class="estado-badge <?= clase_estado_persona_interes($p['estado']) ?>">
                    <?= htmlspecialchars(etiqueta_estado_persona_interes($p['estado'])) ?>
                </span>
                <?php if ($p['prioridad'] !== 'Normal'): ?>
                    <span class="prioridad-badge prioridad-badge--<?= $p['prioridad'] === 'Alta' ? 'alta' : 'media' ?>">
                        <?= htmlspecialchars($p['prioridad']) ?>
                    </span>
                <?php endif; ?>
            </div>

            <?php if (($p['cargo'] ?? '') !== ''): ?>
                <div class="persona-detalle__fila">
                    <span class="persona-detalle__etq">Cargo</span>
                    <span><?= htmlspecialchars($p['cargo']) ?></span>
                </div>
            <?php endif; ?>
            <?php if (($p['empresa'] ?? '') !== ''): ?>
                <div class="persona-detalle__fila">
                    <span class="persona-detalle__etq">Empresa</span>
                    <span><?= htmlspecialchars($p['empresa']) ?></span>
                </div>
            <?php endif; ?>
            <?php if (($p['area'] ?? '') !== ''): ?>
                <div class="persona-detalle__fila">
                    <span class="persona-detalle__etq">Área</span>
                    <span><?= htmlspecialchars($p['area']) ?></span>
                </div>
            <?php endif; ?>

            <?php if (!empty($p['linkedin_url'])): ?>
                <a class="btn btn-sm btn-app-ghost mb-3" href="<?= htmlspecialchars($p['linkedin_url']) ?>" target="_blank" rel="noopener">
                    Ver LinkedIn ↗
                </a>
            <?php endif; ?>

            <?php if (!empty($p['notas'])): ?>
                <div class="persona-detalle__notas"><?= nl2br(htmlspecialchars($p['notas'])) ?></div>
            <?php endif; ?>

            <?php $mensajes_persona = array_reverse(obtener_mensajes_persona_interes((int) $p['id'])); ?>
            <?php if (!empty($mensajes_persona)): ?>
                <div class="persona-detalle__conversacion">
                    <h3 class="persona-detalle__subtitulo">Conversación</h3>
                    <?php foreach ($mensajes_persona as $m): ?>
                        <div class="mensaje <?= $m['direccion'] === 'recibido' ? 'mensaje--recibido' : 'mensaje--enviado' ?>">
                            <div class="mensaje__meta"><?= $m['direccion'] === 'recibido' ? 'Recibido' : 'Enviado' ?> · <?= htmlspecialchars(substr((string) $m['fecha'], 0, 16)) ?></div>
                            <div class="mensaje__texto"><?= nl2br(htmlspecialchars((string) $m['resumen'])) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="persona-detalle__acciones">
                <?php if ($p['estado'] === 'pendiente'): ?>
                    <form method="POST" class="d-inline">
                        <input type="hidden" name="accion" value="estado">
                        <input type="hidden" name="estado" value="contactada">
                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-app-primary">Ya la contacté</button>
                    </form>
                <?php endif; ?>
                <?php foreach ([
                    'contactada' => 'Contacté',
                    'respondio'  => 'Respondió',
                    'recomendo'  => 'Recomendó',
                    'descartada' => 'Descartar',
                    'pendiente'  => 'Reabrir',
                ] as $estado_destino => $rotulo): ?>
                    <?php if ($estado_destino !== $p['estado']): ?>
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="accion" value="estado">
                            <input type="hidden" name="estado" value="<?= htmlspecialchars($estado_destino) ?>">
                            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-app-ghost"><?= htmlspecialchars($rotulo) ?></button>
                        </form>
                    <?php endif; ?>
                <?php endforeach; ?>
                <a class="btn btn-sm btn-app-ghost"
                   href="<?= htmlspecialchars($destino) ?><?= strpos($destino, '?') === false ? '?' : '&' ?>editar=<?= (int) $p['id'] ?>">Editar</a>
                <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar esta persona de interés? No se puede deshacer.');">
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-app-ghost">Eliminar</button>
                </form>
            </div>
        </div>
    </template>
<?php endforeach; ?>

<!-- Drawer de la ficha -->
<aside class="drawer" id="drawer-persona" aria-hidden="true">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel" role="dialog" aria-modal="true" aria-labelledby="drawer-persona-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="drawer-persona-titulo" data-ventana-titulo>Persona de interés</h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo" id="drawer-persona-cuerpo" data-ventana-cuerpo></div>
    </section>
</aside>

<!-- Drawer del formulario: alta o edición -->
<aside class="drawer<?= ($en_edicion || !empty($errores)) ? ' drawer--abierto' : '' ?>" id="drawer-formulario" aria-hidden="<?= ($en_edicion || !empty($errores)) ? 'false' : 'true' ?>">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel drawer__panel--form" role="dialog" aria-modal="true" aria-labelledby="drawer-formulario-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="drawer-formulario-titulo"><?= $en_edicion ? 'Editar persona de interés' : 'Nueva persona de interés' ?></h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo">
            <form method="POST" class="row g-3">
                <input type="hidden" name="accion" value="<?= $en_edicion ? 'actualizar' : 'crear' ?>">
                <?php if ($en_edicion): ?>
                    <input type="hidden" name="id" value="<?= (int) $en_edicion['id'] ?>">
                <?php endif; ?>

                <div class="col-12">
                    <label class="form-label" for="nombre">Nombre <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="nombre" name="nombre" data-ventana-foco required
                           value="<?= htmlspecialchars((string) ($en_edicion['nombre'] ?? '')) ?>"
                           placeholder="Mario Ejemplo Rojas">
                </div>

                <div class="col-12">
                    <label class="form-label" for="linkedin_url">LinkedIn</label>
                    <input type="url" class="form-control" id="linkedin_url" name="linkedin_url"
                           placeholder="https://www.linkedin.com/in/..."
                           value="<?= htmlspecialchars((string) ($en_edicion['linkedin_url'] ?? '')) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="cargo">Cargo</label>
                    <input type="text" class="form-control" id="cargo" name="cargo"
                           placeholder="Analista de Prevención de Fraude"
                           value="<?= htmlspecialchars((string) ($en_edicion['cargo'] ?? '')) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="empresa">Empresa</label>
                    <input type="text" class="form-control" id="empresa" name="empresa"
                           placeholder="Opcional. Sólo si la sabés con certeza."
                           value="<?= htmlspecialchars((string) ($en_edicion['empresa'] ?? '')) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="area">Área</label>
                    <input type="text" class="form-control" id="area" name="area" list="areas-personas"
                           placeholder="Fraude y riesgo"
                           value="<?= htmlspecialchars((string) ($en_edicion['area'] ?? '')) ?>">
                    <datalist id="areas-personas">
                        <?php foreach ($areas as $area): ?>
                            <option value="<?= htmlspecialchars($area) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="prioridad">Prioridad</label>
                    <select class="form-select" id="prioridad" name="prioridad">
                        <?php foreach (PERSONA_PRIORIDADES as $prioridad): ?>
                            <?php $prioridad_actual = $en_edicion['prioridad'] ?? 'Normal'; ?>
                            <option value="<?= htmlspecialchars($prioridad) ?>"
                                <?= $prioridad === $prioridad_actual ? 'selected' : '' ?>>
                                <?= htmlspecialchars($prioridad) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="estado">Estado</label>
                    <?php if ($en_edicion): ?>
                        <input type="text" class="form-control" id="estado" disabled
                               value="<?= htmlspecialchars(etiqueta_estado_persona_interes($en_edicion['estado'])) ?>">
                    <?php else: ?>
                        <select class="form-select" id="estado" name="estado">
                            <?php foreach (PERSONA_ESTADOS as $estado): ?>
                                <option value="<?= htmlspecialchars($estado) ?>" <?= $estado === 'pendiente' ? 'selected' : '' ?>>
                                    <?= htmlspecialchars(etiqueta_estado_persona_interes($estado)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>

                <div class="col-12">
                    <label class="form-label" for="notas">Notas</label>
                    <textarea class="form-control" id="notas" name="notas" rows="4"
                              placeholder="Qué querés preguntarle, qué herramientas usa, qué te contó, qué referencia le podés pedir."><?= htmlspecialchars((string) ($en_edicion['notas'] ?? '')) ?></textarea>
                </div>

                <div class="col-12 form-actions">
                    <button type="submit" class="btn btn-app-primary"><?= $en_edicion ? 'Guardar cambios' : 'Guardar persona' ?></button>
                    <a class="btn btn-app-ghost" href="<?= htmlspecialchars($destino) ?>">Cancelar</a>
                </div>
            </form>
        </div>
    </section>
</aside>

<?php require_once __DIR__ . '/_footer.php'; ?>
