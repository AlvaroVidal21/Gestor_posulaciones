<?php
/**
 * public/acciones.php
 * Acciones estratégicas (DEC-013 en docs/05_decisiones.md).
 *
 * Para qué sirve: registrar acá las movidas que suman al perfil y no son
 * postulaciones —certificaciones, cursos, trámites, red de contactos,
 * documentos— para que no se olviden. El listado pone primero lo abierto y lo
 * urgente; lo hecho y lo descartado se va al final.
 *
 * Acciones POST: crear · cambiar estado · eliminar.
 */

require_once __DIR__ . '/../app/accion_estrategica.php';

$errores = [];
$mensaje = $_GET['mensaje'] ?? '';

// Filtro por frente. Un valor fuera del catálogo se ignora (lista completa).
$frente_filtro = (string) ($_GET['frente'] ?? '');
if (!in_array($frente_filtro, ACCION_FRENTES, true)) {
    $frente_filtro = '';
}

$destino = 'acciones.php' . ($frente_filtro === '' ? '' : '?frente=' . urlencode($frente_filtro));

// --- Acciones ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? 'crear';
    $id = (int) ($_POST['id'] ?? 0);
    $volver = (string) ($_POST['volver'] ?? '');
    if (in_array($volver, ACCION_FRENTES, true)) {
        $destino = 'acciones.php?frente=' . urlencode($volver);
    }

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
        $separador = strpos($destino, '?') === false ? '?' : '&';
        header('Location: ' . $destino . $separador . 'mensaje=' . urlencode($texto));
        exit;
    } catch (InvalidArgumentException $e) {
        $errores[] = $e->getMessage();
    } catch (PDOException $e) {
        $errores[] = 'No se pudo guardar: ' . $e->getMessage();
    }
}

// Edición en la misma página: ?editar=<id> precarga el formulario de abajo.
$en_edicion = isset($_GET['editar']) ? obtener_accion_por_id((int) $_GET['editar']) : null;

$acciones = obtener_acciones();
$resumen = resumen_acciones();

$conteo_por_frente = array_fill_keys(ACCION_FRENTES, 0);
foreach ($acciones as $a) {
    if (isset($conteo_por_frente[$a['frente']])) {
        $conteo_por_frente[$a['frente']]++;
    }
}

$visibles = $frente_filtro === ''
    ? $acciones
    : array_values(array_filter($acciones, fn($a) => $a['frente'] === $frente_filtro));

$abiertas = array_values(array_filter(
    $visibles,
    fn($a) => in_array($a['estado'], ACCION_ESTADOS_ABIERTOS, true)
));
$cerradas = array_values(array_filter(
    $visibles,
    fn($a) => !in_array($a['estado'], ACCION_ESTADOS_ABIERTOS, true)
));

$titulo = 'Acciones estratégicas';
require_once __DIR__ . '/_header.php';
?>

<header class="page-header">
    <div>
        <h1 class="page-header__titulo">Acciones estratégicas</h1>
        <p class="page-header__subtitulo">
            Movidas que suman al perfil y no son postulaciones: certificaciones, cursos,
            trámites, contactos y documentos. Están acá para no olvidarlas.
        </p>
    </div>
</header>

<?php if ($mensaje !== ''): ?>
    <div class="alert alert-success"><?= htmlspecialchars($mensaje) ?></div>
<?php endif; ?>
<?php if (!empty($errores)): ?>
    <div class="alert alert-danger">
        <ul class="mb-0"><?php foreach ($errores as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<?php if ($resumen['total'] > 0 && $resumen['proximas_30'] > 0): ?>
    <div class="alert alert-warning">
        <?= (int) $resumen['proximas_30'] ?> acción(es) abierta(s) con fecha objetivo en los próximos
        <?= (int) ACCION_RESUMEN_DIAS ?> días.
    </div>
<?php endif; ?>

<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <a class="btn btn-sm <?= $frente_filtro === '' ? 'btn-app-primary' : 'btn-app-ghost' ?>"
       href="/acciones.php">Todos (<?= count($acciones) ?>)</a>
    <?php foreach (ACCION_FRENTES as $frente): ?>
        <a class="btn btn-sm <?= $frente_filtro === $frente ? 'btn-app-primary' : 'btn-app-ghost' ?>"
           href="/acciones.php?frente=<?= urlencode($frente) ?>">
            <?= htmlspecialchars(etiqueta_frente_accion($frente)) ?> (<?= (int) $conteo_por_frente[$frente] ?>)
        </a>
    <?php endforeach; ?>
</div>

<?php if (empty($visibles)): ?>
    <div class="estado-vacio">
        <div class="estado-vacio__icono">◎</div>
        <?php if ($frente_filtro === ''): ?>
            <p class="estado-vacio__titulo">Todavía no hay acciones estratégicas</p>
            <p class="estado-vacio__texto">
                Acá van las movidas que no son postulaciones y que no querés olvidar:
                una certificación, un curso, un trámite de licenciatura, una red de contactos.
                Por ejemplo: obtener el certificado PLAFT del SBS.
            </p>
        <?php else: ?>
            <p class="estado-vacio__titulo">Sin acciones en <?= htmlspecialchars(etiqueta_frente_accion($frente_filtro)) ?></p>
            <p class="estado-vacio__texto">
                Probá con «Todos» para ver el resto, o cargá una acción nueva en este frente.
            </p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php foreach ($abiertas as $a): ?>
    <?php $vencida = accion_esta_vencida($a); ?>
    <div class="panel mb-3">
        <div class="panel__cuerpo">
            <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                <div>
                    <h2 class="h6 mb-1">
                        <?= htmlspecialchars($a['titulo']) ?>
                        <?php if ($a['prioridad'] !== 'Normal'): ?>
                            <span class="prioridad-badge prioridad-badge--<?= $a['prioridad'] === 'Alta' ? 'alta' : 'media' ?>">
                                <?= htmlspecialchars($a['prioridad']) ?>
                            </span>
                        <?php endif; ?>
                    </h2>
                    <div class="text-muted small">
                        <span class="estado-badge <?= clase_estado_accion($a['estado']) ?>">
                            <?= htmlspecialchars(etiqueta_estado_accion($a['estado'])) ?>
                        </span>
                        <span class="empresa-badge"><?= htmlspecialchars(etiqueta_categoria_accion($a['categoria'])) ?></span>
                        <span class="empresa-badge"><?= htmlspecialchars(etiqueta_frente_accion($a['frente'])) ?></span>
                        <?php if (!empty($a['fecha_objetivo'])): ?>
                            <span class="fecha-chip">Objetivo: <?= htmlspecialchars($a['fecha_objetivo']) ?></span>
                        <?php endif; ?>
                        <?php if ($vencida): ?>
                            <span class="estado-badge estado-badge--vencido">Vencida</span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($a['detalle'])): ?>
                        <div class="small mt-2"><?= nl2br(htmlspecialchars($a['detalle'])) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($a['notas'])): ?>
                        <div class="small mt-2 text-muted"><?= nl2br(htmlspecialchars($a['notas'])) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($a['enlace'])): ?>
                        <div class="small mt-2">
                            <a href="<?= htmlspecialchars($a['enlace']) ?>" target="_blank" rel="noopener">Abrir enlace</a>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="text-end">
                    <div class="d-flex gap-2 mt-2 justify-content-end flex-wrap">
                        <?php if ($a['estado'] === 'pendiente'): ?>
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="accion" value="estado">
                                <input type="hidden" name="estado" value="en_curso">
                                <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                <input type="hidden" name="volver" value="<?= htmlspecialchars($frente_filtro) ?>">
                                <button type="submit" class="btn btn-sm btn-app-ghost">Empezar</button>
                            </form>
                        <?php endif; ?>
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="accion" value="estado">
                            <input type="hidden" name="estado" value="hecha">
                            <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                            <input type="hidden" name="volver" value="<?= htmlspecialchars($frente_filtro) ?>">
                            <button type="submit" class="btn btn-sm btn-app-primary">Marcar hecha</button>
                        </form>
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="accion" value="estado">
                            <input type="hidden" name="estado" value="descartada">
                            <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                            <input type="hidden" name="volver" value="<?= htmlspecialchars($frente_filtro) ?>">
                            <button type="submit" class="btn btn-sm btn-app-ghost">Descartar</button>
                        </form>
                        <a class="btn btn-sm btn-app-ghost"
                           href="acciones.php?editar=<?= (int) $a['id'] ?><?= $frente_filtro === '' ? '' : '&frente=' . urlencode($frente_filtro) ?>#formulario-accion">Editar</a>
                        <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar esta acción estratégica? No se puede deshacer.');">
                            <input type="hidden" name="accion" value="eliminar">
                            <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                            <input type="hidden" name="volver" value="<?= htmlspecialchars($frente_filtro) ?>">
                            <button type="submit" class="btn btn-sm btn-app-ghost">Eliminar</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<?php if (!empty($cerradas)): ?>
    <h2 class="h6 text-muted mt-4 mb-3">Hechas y descartadas (<?= count($cerradas) ?>)</h2>
    <?php foreach ($cerradas as $a): ?>
        <div class="panel mb-2">
            <div class="panel__cuerpo py-2">
                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                    <span class="text-muted">
                        <span class="estado-badge <?= clase_estado_accion($a['estado']) ?>">
                            <?= htmlspecialchars(etiqueta_estado_accion($a['estado'])) ?>
                        </span>
                        <?= htmlspecialchars($a['titulo']) ?>
                        · <?= htmlspecialchars(etiqueta_categoria_accion($a['categoria'])) ?>
                        <?php if (!empty($a['completada'])): ?>
                            · completada el <?= htmlspecialchars(substr($a['completada'], 0, 10)) ?>
                        <?php endif; ?>
                    </span>
                    <div class="d-flex gap-2 flex-wrap">
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="accion" value="estado">
                            <input type="hidden" name="estado" value="pendiente">
                            <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                            <input type="hidden" name="volver" value="<?= htmlspecialchars($frente_filtro) ?>">
                            <button type="submit" class="btn btn-sm btn-app-ghost">Reabrir</button>
                        </form>
                        <a class="btn btn-sm btn-app-ghost"
                           href="acciones.php?editar=<?= (int) $a['id'] ?><?= $frente_filtro === '' ? '' : '&frente=' . urlencode($frente_filtro) ?>#formulario-accion">Editar</a>
                        <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar esta acción estratégica? No se puede deshacer.');">
                            <input type="hidden" name="accion" value="eliminar">
                            <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                            <input type="hidden" name="volver" value="<?= htmlspecialchars($frente_filtro) ?>">
                            <button type="submit" class="btn btn-sm btn-app-ghost">Eliminar</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<div class="panel panel-formulario mt-4" id="formulario-accion">
    <div class="panel__cuerpo">
        <h2 class="h6 mb-3"><?= $en_edicion ? 'Editar acción estratégica' : 'Nueva acción estratégica' ?></h2>
        <form method="POST" class="row g-3">
            <input type="hidden" name="accion" value="<?= $en_edicion ? 'actualizar' : 'crear' ?>">
            <?php if ($en_edicion): ?>
                <input type="hidden" name="id" value="<?= (int) $en_edicion['id'] ?>">
            <?php endif; ?>
            <input type="hidden" name="volver" value="<?= htmlspecialchars($frente_filtro) ?>">

            <div class="col-md-8">
                <label class="form-label" for="titulo">Título <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="titulo" name="titulo" required
                       value="<?= htmlspecialchars((string) ($en_edicion['titulo'] ?? '')) ?>"
                       placeholder="Obtener el certificado PLAFT del SBS">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="categoria">Categoría</label>
                <select class="form-select" id="categoria" name="categoria">
                    <?php foreach (ACCION_CATEGORIAS as $categoria): ?>
                        <?php
                        $cat_actual = $en_edicion['categoria'] ?? 'certificacion';
                        ?>
                        <option value="<?= htmlspecialchars($categoria) ?>"
                            <?= $categoria === $cat_actual ? 'selected' : '' ?>>
                            <?= htmlspecialchars(etiqueta_categoria_accion($categoria)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="frente">Frente</label>
                <select class="form-select" id="frente" name="frente">
                    <?php foreach (ACCION_FRENTES as $frente): ?>
                        <?php
                        $frente_actual = $en_edicion['frente']
                            ?? ($frente_filtro === '' ? 'transversal' : $frente_filtro);
                        ?>
                        <option value="<?= htmlspecialchars($frente) ?>"
                            <?= $frente === $frente_actual ? 'selected' : '' ?>>
                            <?= htmlspecialchars(etiqueta_frente_accion($frente)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label" for="prioridad">Prioridad</label>
                <select class="form-select" id="prioridad" name="prioridad">
                    <?php foreach (ACCION_PRIORIDADES as $prioridad): ?>
                        <?php $prioridad_actual = $en_edicion['prioridad'] ?? 'Media'; ?>
                        <option value="<?= htmlspecialchars($prioridad) ?>"
                            <?= $prioridad === $prioridad_actual ? 'selected' : '' ?>>
                            <?= htmlspecialchars($prioridad) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="fecha_objetivo">Fecha objetivo</label>
                <input type="date" class="form-control" id="fecha_objetivo" name="fecha_objetivo"
                       value="<?= htmlspecialchars((string) ($en_edicion['fecha_objetivo'] ?? '')) ?>">
                <div class="form-text">Opcional. Se guarda como AAAA-MM-DD.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="enlace">Enlace</label>
                <input type="url" class="form-control" id="enlace" name="enlace" placeholder="https://..."
                       value="<?= htmlspecialchars((string) ($en_edicion['enlace'] ?? '')) ?>">
            </div>

            <div class="col-12">
                <label class="form-label" for="detalle">Detalle</label>
                <textarea class="form-control" id="detalle" name="detalle" rows="2"
                          placeholder="Qué hay que hacer, con quién, qué documento presentar."><?= htmlspecialchars((string) ($en_edicion['detalle'] ?? '')) ?></textarea>
            </div>
            <div class="col-12">
                <label class="form-label" for="notas">Notas</label>
                <textarea class="form-control" id="notas" name="notas" rows="2"
                          placeholder="Requisitos, costos, fechas de inscripción."><?= htmlspecialchars((string) ($en_edicion['notas'] ?? '')) ?></textarea>
            </div>

            <div class="col-12 form-actions">
                <button type="submit" class="btn btn-app-primary"><?= $en_edicion ? 'Guardar cambios' : 'Guardar acción' ?></button>
                <?php if ($en_edicion): ?>
                    <a class="btn btn-app-ghost"
                       href="acciones.php<?= $frente_filtro === '' ? '' : '?frente=' . urlencode($frente_filtro) ?>">Cancelar</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
