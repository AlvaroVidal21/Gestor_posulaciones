<?php
/**
 * public/negociaciones.php
 * Historial de negociaciones: en qué quedó cada conversación con un reclutador.
 *
 * Muestra una tarjeta por negociación con su línea de tiempo completa y
 * permite registrar una nueva entrada (contacto, entrevista, condiciones,
 * oferta o cierre). No modifica el estado de la postulación: eso sigue
 * las reglas de docs/02_reglas_negocio.md.
 */

require_once __DIR__ . '/../app/postulacion.php';
require_once __DIR__ . '/../app/seguimiento.php';

/**
 * Recorta un texto sin partir caracteres multibyte (mbstring no está instalado).
 */
function recortar_texto(string $texto, int $largo): string {
    if (preg_match('/^.{0,' . $largo . '}/us', $texto, $m)) {
        return $m[0] . (strlen($m[0]) < strlen($texto) ? '…' : '');
    }
    return $texto;
}

$errores = [];
$mensaje = $_GET['mensaje'] ?? '';

// --- Registrar una entrada nueva ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        crear_seguimiento($_POST);
        header('Location: negociaciones.php?mensaje=' . urlencode('Seguimiento registrado.'));
        exit;
    } catch (InvalidArgumentException $e) {
        $errores[] = $e->getMessage();
    } catch (PDOException $e) {
        $errores[] = 'No se pudo guardar: ' . $e->getMessage();
    }
}

$negociaciones = obtener_negociaciones();
$resumen = resumen_negociaciones($negociaciones);
$filtro = $_GET['resultado'] ?? '';
if ($filtro !== '' && in_array($filtro, SEGUIMIENTO_RESULTADOS, true)) {
    $negociaciones = array_values(array_filter($negociaciones, fn($n) => ($n['resultado_actual'] ?? '') === $filtro));
}
$postulaciones = obtener_todas();

$titulo = 'Negociaciones';
require_once __DIR__ . '/_header.php';
?>

<header class="page-header">
    <div>
        <h1 class="page-header__titulo">Negociaciones</h1>
        <p class="page-header__subtitulo">En qué quedó cada conversación: contacto, entrevista, condiciones y cierre.</p>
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

<div class="d-flex flex-wrap gap-2 mb-4">
    <a class="btn btn-sm <?= $filtro === '' ? 'btn-app-primary' : 'btn-app-ghost' ?>" href="negociaciones.php">
        Todas (<?= count(obtener_negociaciones()) ?>)
    </a>
    <?php foreach (SEGUIMIENTO_RESULTADOS as $r): ?>
        <a class="btn btn-sm <?= $filtro === $r ? 'btn-app-primary' : 'btn-app-ghost' ?>"
           href="negociaciones.php?resultado=<?= urlencode($r) ?>">
            <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $r))) ?> (<?= $resumen[$r] ?? 0 ?>)
        </a>
    <?php endforeach; ?>
</div>

<?php if (empty($negociaciones)): ?>
    <div class="panel"><div class="panel__cuerpo py-5 text-center text-muted">
        Todavía no hay negociaciones registradas. Usá el formulario de abajo para cargar la primera.
    </div></div>
<?php endif; ?>

<?php foreach ($negociaciones as $n): ?>
    <div class="panel mb-3">
        <div class="panel__cuerpo">
            <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-2">
                <div>
                    <h2 class="h6 mb-1"><?= htmlspecialchars($n['empresa']) ?></h2>
                    <div class="text-muted small"><?= htmlspecialchars($n['puesto']) ?></div>
                </div>
                <div class="text-end">
                    <span class="badge <?= badge_resultado($n['resultado_actual']) ?>">
                        <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $n['resultado_actual']))) ?>
                    </span>
                    <div class="small text-muted mt-1"><?= count($n['entradas']) ?> gestión(es)</div>
                    <?php if ($n['postulacion_id']): ?>
                        <a class="small" href="/editar.php?id=<?= (int) $n['postulacion_id'] ?>">Ver postulación</a>
                    <?php endif; ?>
                </div>
            </div>

            <ul class="list-unstyled mb-0">
                <?php foreach ($n['entradas'] as $e): ?>
                    <li class="d-flex gap-2 py-2 border-top">
                        <span class="badge text-bg-<?= color_tipo($e['tipo']) ?> align-self-start"><?= htmlspecialchars($e['tipo']) ?></span>
                        <div class="flex-grow-1">
                            <div class="small text-muted">
                                <?= htmlspecialchars(fecha_seguimiento($e['fecha'])) ?>
                                · <?= htmlspecialchars($e['medio']) ?>
                                <?php if (!empty($e['contacto'])): ?>· <?= htmlspecialchars($e['contacto']) ?><?php endif; ?>
                                · resultado: <?= htmlspecialchars(str_replace('_', ' ', $e['resultado'])) ?>
                            </div>
                            <?php if (!empty($e['detalle'])): ?>
                                <div><?= nl2br(htmlspecialchars($e['detalle'])) ?></div>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endforeach; ?>

<div class="panel panel-formulario">
    <div class="panel__cuerpo">
        <h2 class="h6 mb-3">Registrar una gestión</h2>
        <form method="POST" class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="postulacion_id">Postulación</label>
                <select class="form-select" id="postulacion_id" name="postulacion_id">
                    <option value="">— Contacto sin postulación —</option>
                    <?php foreach ($postulaciones as $p): ?>
                        <option value="<?= (int) $p['id'] ?>">#<?= (int) $p['id'] ?> · <?= htmlspecialchars($p['empresa']) ?> — <?= htmlspecialchars(recortar_texto($p['puesto'], 40)) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Si es un contacto entrante, dejalo vacío y completá empresa y puesto.</div>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="empresa">Empresa (contacto entrante)</label>
                <input type="text" class="form-control" id="empresa" name="empresa">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="puesto">Puesto</label>
                <input type="text" class="form-control" id="puesto" name="puesto">
            </div>

            <div class="col-md-3">
                <label class="form-label" for="medio">Medio</label>
                <select class="form-select" id="medio" name="medio" required>
                    <?php foreach (SEGUIMIENTO_MEDIOS as $m): ?>
                        <option value="<?= $m ?>"><?= ucfirst($m) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="tipo">Tipo</label>
                <select class="form-select" id="tipo" name="tipo" required>
                    <?php foreach (SEGUIMIENTO_TIPOS as $t): ?>
                        <option value="<?= $t ?>"><?= ucfirst($t) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="resultado">Resultado</label>
                <select class="form-select" id="resultado" name="resultado" required>
                    <?php foreach (SEGUIMIENTO_RESULTADOS as $r): ?>
                        <option value="<?= $r ?>"><?= ucfirst(str_replace('_', ' ', $r)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="contacto">Contacto</label>
                <input type="text" class="form-control" id="contacto" name="contacto" placeholder="Nombre del reclutador">
            </div>

            <div class="col-12">
                <label class="form-label" for="detalle">Detalle</label>
                <textarea class="form-control" id="detalle" name="detalle" rows="3" placeholder="Qué se dijo, qué condiciones ofrecieron, por qué se cerró."></textarea>
            </div>
            <div class="col-12 form-actions">
                <button type="submit" class="btn btn-app-primary">Guardar gestión</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
