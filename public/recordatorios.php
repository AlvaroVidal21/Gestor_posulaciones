<?php
/**
 * public/recordatorios.php
 * Recordatorios con fecha (DEC-008 en docs/05_decisiones.md).
 *
 * Para qué sirve: cargar aquí las convocatorias que abren o cierran, los
 * trámites y cualquier fecha que no quieras olvidar. El estado (vencido, hoy,
 * próximo) se calcula al leer; no se guarda.
 *
 * Acciones POST: crear · completar · cancelar · reabrir · eliminar.
 */

require_once __DIR__ . '/../app/postulacion.php';
require_once __DIR__ . '/../app/recordatorio.php';

$errores = [];
$mensaje = $_GET['mensaje'] ?? '';

// --- Acciones ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? 'crear';
    $id = (int) ($_POST['id'] ?? 0);

    // Si la acción vino del aviso flotante, volvemos a la página donde estaba
    // el usuario. Sólo se acepta una ruta local a un .php de primer nivel.
    $destino = 'recordatorios.php';
    $volver = (string) ($_POST['volver'] ?? '');
    if (preg_match('#^/[a-z0-9_]+\.php$#i', $volver) === 1) {
        $destino = $volver;
    }

    try {
        switch ($accion) {
            case 'completar':
                marcar_recordatorio($id, true);
                $texto = 'Recordatorio marcado como cumplido.';
                break;
            case 'cancelar':
                cancelar_recordatorio($id, (string) ($_POST['motivo'] ?? ''));
                $texto = 'Recordatorio cancelado.';
                break;
            case 'reabrir':
                marcar_recordatorio($id, false);
                $texto = 'Recordatorio vuelto a pendiente.';
                break;
            case 'eliminar':
                eliminar_recordatorio($id);
                $texto = 'Recordatorio eliminado.';
                break;
            default:
                crear_recordatorio($_POST);
                $texto = 'Recordatorio creado.';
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

$recordatorios = obtener_recordatorios();
$pendientes = array_values(array_filter($recordatorios, fn($r) => (int) $r['hecho'] === 0));
$cumplidos = array_values(array_filter($recordatorios, fn($r) => (int) $r['hecho'] === 1));
$atencion = contar_recordatorios_atencion();
$postulaciones = obtener_todas();

$titulo = 'Recordatorios';
require_once __DIR__ . '/_header.php';
?>

<header class="page-header">
    <div>
        <h1 class="page-header__titulo">Recordatorios</h1>
        <p class="page-header__subtitulo">
            Fechas que no querés olvidar: convocatorias que abren o cierran, trámites y seguimientos.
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

<?php if ($atencion > 0): ?>
    <div class="alert alert-warning">
        <?= (int) $atencion ?> recordatorio(s) vencido(s) o dentro de los próximos
        <?= (int) RECORDATORIO_HORIZONTE_DIAS ?> días.
    </div>
<?php endif; ?>

<?php if (empty($pendientes)): ?>
    <div class="panel"><div class="panel__cuerpo py-5 text-center text-muted">
        No hay recordatorios pendientes. Cargá el primero con el formulario de abajo.
    </div></div>
<?php endif; ?>

<?php foreach ($pendientes as $r): ?>
    <?php $estado = estado_recordatorio($r); ?>
    <div class="panel mb-3">
        <div class="panel__cuerpo">
            <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                <div>
                    <h2 class="h6 mb-1"><?= htmlspecialchars($r['titulo']) ?></h2>
                    <div class="text-muted small">
                        <?= htmlspecialchars($r['fecha']) ?><?php if (!empty($r['hora'])): ?><span class="recordatorio-hora"> · <?= htmlspecialchars($r['hora']) ?></span><?php endif; ?>
                        <?php if (!empty($r['entidad'])): ?> · <?= htmlspecialchars($r['entidad']) ?><?php endif; ?>
                        <?php if (!empty($r['puesto'])): ?> · <?= htmlspecialchars($r['puesto']) ?><?php endif; ?>
                    </div>
                    <?php if (!empty($r['notas'])): ?>
                        <div class="small mt-2"><?= nl2br(htmlspecialchars($r['notas'])) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($r['url'])): ?>
                        <div class="small mt-2">
                            <a href="<?= htmlspecialchars($r['url']) ?>" target="_blank" rel="noopener">Abrir enlace</a>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($r['postulacion_id'])): ?>
                        <div class="small mt-2">
                            <a href="/editar.php?id=<?= (int) $r['postulacion_id'] ?>">Ver postulación #<?= (int) $r['postulacion_id'] ?></a>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="text-end">
                    <span class="badge <?= clase_badge_recordatorio($r) ?>">
                        <?= htmlspecialchars(texto_dias_recordatorio($r)) ?>
                    </span>
                    <div class="d-flex gap-2 mt-2 justify-content-end">
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="accion" value="completar">
                            <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-app-primary">Cumplido</button>
                        </form>
                        <form method="POST" class="d-flex gap-2">
                            <input type="hidden" name="accion" value="cancelar">
                            <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                            <?php foreach (RECORDATORIO_MOTIVOS_CANCELACION as $motivo => $texto_motivo): ?>
                                <button type="submit" class="btn btn-sm btn-app-ghost" name="motivo" value="<?= $motivo ?>"><?= htmlspecialchars($texto_motivo) ?></button>
                            <?php endforeach; ?>
                        </form>
                        <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar este recordatorio?');">
                            <input type="hidden" name="accion" value="eliminar">
                            <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-app-ghost">Eliminar</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<?php if (!empty($cumplidos)): ?>
    <h2 class="h6 text-muted mt-4 mb-3">Cerrados (<?= count($cumplidos) ?>)</h2>
    <?php foreach ($cumplidos as $r): ?>
        <div class="panel mb-2">
            <div class="panel__cuerpo py-2">
                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                    <span class="text-muted">
                        <span class="badge text-bg-secondary"><?= htmlspecialchars(texto_dias_recordatorio($r)) ?></span>
                        <?= htmlspecialchars($r['titulo']) ?> · <?= htmlspecialchars($r['fecha']) ?><?php if (!empty($r['hora'])): ?><span class="recordatorio-hora"> · <?= htmlspecialchars($r['hora']) ?></span><?php endif; ?>
                        <?php if (!empty($r['motivo_cancelacion'])): ?> · <?= htmlspecialchars(RECORDATORIO_MOTIVOS_CANCELACION[$r['motivo_cancelacion']] ?? '') ?><?php endif; ?>
                    </span>
                    <form method="POST" class="d-inline">
                        <input type="hidden" name="accion" value="reabrir">
                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-app-ghost">Volver a pendiente</button>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<div class="panel panel-formulario mt-4">
    <div class="panel__cuerpo">
        <h2 class="h6 mb-3">Nuevo recordatorio</h2>
        <form method="POST" class="row g-3">
            <input type="hidden" name="accion" value="crear">

            <div class="col-md-4">
                <label class="form-label" for="titulo">Título <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="titulo" name="titulo" required
                       placeholder="Postular a 095-OGRH-2026">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="fecha">Fecha <span class="text-danger">*</span></label>
                <input type="date" class="form-control" id="fecha" name="fecha" required>
                <div class="form-text">Se guarda como AAAA-MM-DD.</div>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="hora">Hora</label>
                <input type="time" class="form-control" id="hora" name="hora">
                <div class="form-text">Opcional. Si la dejás vacía, el recordatorio es de todo el día.</div>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="postulacion_id">Postulación (opcional)</label>
                <select class="form-select" id="postulacion_id" name="postulacion_id">
                    <option value="">— Sin vínculo —</option>
                    <?php foreach ($postulaciones as $p): ?>
                        <option value="<?= (int) $p['id'] ?>">
                            #<?= (int) $p['id'] ?> · <?= htmlspecialchars($p['empresa']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4">
                <label class="form-label" for="entidad">Entidad</label>
                <input type="text" class="form-control" id="entidad" name="entidad" placeholder="MININTER">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="puesto">Puesto</label>
                <input type="text" class="form-control" id="puesto" name="puesto" placeholder="Operador (A) de Atención">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="url">Enlace</label>
                <input type="url" class="form-control" id="url" name="url" placeholder="https://...">
            </div>

            <div class="col-12">
                <label class="form-label" for="notas">Notas</label>
                <textarea class="form-control" id="notas" name="notas" rows="2"
                          placeholder="Qué hay que hacer ese día, qué documentos llevar."></textarea>
            </div>

            <div class="col-12 form-actions">
                <button type="submit" class="btn btn-app-primary">Guardar recordatorio</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
