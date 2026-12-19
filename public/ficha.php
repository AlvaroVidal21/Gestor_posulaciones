<?php
/**
 * public/ficha.php
 * Ficha conceptual del puesto / Chuleta de llamada (DEC-020).
 *
 * Pensada para abrirla en segundos cuando llama un reclutador y repasar:
 * qué hace el puesto, conceptos clave del rubro, qué se debe hacer y
 * preguntas típicas. No modifica el estado ni `fecha_ultima_actualizacion`
 * de la postulación.
 */

require_once __DIR__ . '/../app/postulacion.php';
require_once __DIR__ . '/../app/ficha_puesto.php';

function h_ficha(?string $texto): string {
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

$postulacion_id = (int) ($_GET['id'] ?? $_POST['postulacion_id'] ?? 0);
$postulacion = obtener_por_id($postulacion_id);

if (!$postulacion) {
    header('Location: /index.php?mensaje=' . urlencode('Postulación no encontrada.') . '&tipo=danger');
    exit;
}

$errores = [];
$mensaje = (string) ($_GET['mensaje'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = (string) ($_POST['accion'] ?? 'guardar');
    $destino = '/ficha.php?id=' . $postulacion_id;

    try {
        switch ($accion) {
            case 'generar':
                $generada = generar_ficha_con_opencode($postulacion);
                guardar_ficha_puesto($postulacion_id, $generada);
                $texto = 'Ficha generada con OpenCode Go (' . FICHA_MODELO_IA . '). Puedes editarla abajo.';
                break;

            case 'copiar':
                $origen_id = (int) ($_POST['origen_postulacion_id'] ?? 0);
                copiar_ficha_puesto($origen_id, $postulacion_id);
                $texto = 'Ficha copiada. Ajusta lo que necesites para esta empresa.';
                break;

            case 'eliminar':
                eliminar_ficha_puesto($postulacion_id);
                $texto = 'Ficha eliminada.';
                break;

            case 'guardar':
            default:
                guardar_ficha_puesto($postulacion_id, [
                    'resumen_rol'     => $_POST['resumen_rol'] ?? '',
                    'conceptos_clave' => $_POST['conceptos_clave'] ?? '',
                    'que_hacer'       => $_POST['que_hacer'] ?? '',
                    'preguntas_clave' => $_POST['preguntas_clave'] ?? '',
                    'generada_por'    => 'manual',
                ]);
                $texto = 'Ficha guardada.';
                break;
        }

        header('Location: ' . $destino . '&mensaje=' . urlencode($texto));
        exit;
    } catch (Throwable $e) {
        $errores[] = $e->getMessage();
    }
}

$ficha = obtener_ficha_por_postulacion($postulacion_id);
$otras_fichas = listar_fichas_para_copiar($postulacion_id);

$titulo = 'Ficha · ' . $postulacion['empresa'];
require_once __DIR__ . '/_header.php';
?>

<header class="page-header">
    <div>
        <div class="mb-1">
            <a href="/index.php" class="small text-decoration-none">← Volver al Dashboard</a>
        </div>
        <h1 class="page-header__titulo"><?= h_ficha($postulacion['puesto']) ?></h1>
        <p class="page-header__subtitulo mb-0">
            <strong><?= h_ficha($postulacion['empresa']) ?></strong>
            · <?= h_ficha($postulacion['plataforma']) ?>
            · Estado: <strong><?= h_ficha($postulacion['estado_real']) ?></strong>
            <?php if (!empty($postulacion['url_oferta'])): ?>
                · <a href="<?= h_ficha($postulacion['url_oferta']) ?>" target="_blank" rel="noopener noreferrer">Ver oferta</a>
            <?php endif; ?>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-start">
        <form method="post" action="/ficha.php?id=<?= $postulacion_id ?>" id="form-generar-ficha">
            <input type="hidden" name="accion" value="generar">
            <input type="hidden" name="postulacion_id" value="<?= $postulacion_id ?>">
            <button type="submit" class="btn btn-app-primary" id="btn-generar-ficha">
                <?= $ficha ? 'Regenerar con OpenCode Go' : 'Generar con OpenCode Go' ?>
            </button>
        </form>
        <?php if ($ficha): ?>
            <button type="button" class="btn btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#editor-ficha">
                Editar
            </button>
        <?php endif; ?>
    </div>
</header>

<?php if ($mensaje !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?= h_ficha($mensaje) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar aviso"></button>
    </div>
<?php endif; ?>

<?php if (!empty($errores)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <ul class="mb-0"><?php foreach ($errores as $e): ?><li><?= h_ficha($e) ?></li><?php endforeach; ?></ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar error"></button>
    </div>
<?php endif; ?>

<?php if (!empty($postulacion['notas'])): ?>
    <section class="panel p-3 mb-3">
        <div class="small text-secondary fw-semibold mb-1">Notas de tu postulación</div>
        <div class="ficha-texto"><?= h_ficha($postulacion['notas']) ?></div>
    </section>
<?php endif; ?>

<?php if (!empty($otras_fichas)): ?>
    <section class="panel p-3 mb-3">
        <form method="post" action="/ficha.php?id=<?= $postulacion_id ?>" class="d-flex flex-wrap gap-2 align-items-center">
            <input type="hidden" name="accion" value="copiar">
            <input type="hidden" name="postulacion_id" value="<?= $postulacion_id ?>">
            <label for="origen-ficha" class="small fw-semibold mb-0">Copiar ficha de un puesto parecido:</label>
            <select id="origen-ficha" name="origen_postulacion_id" class="form-select form-select-sm" style="max-width: 24rem;">
                <?php foreach ($otras_fichas as $otra): ?>
                    <option value="<?= (int) $otra['postulacion_id'] ?>">
                        <?= h_ficha($otra['puesto'] . ' — ' . $otra['empresa']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-sm btn-outline-primary">Copiar aquí</button>
        </form>
    </section>
<?php endif; ?>

<!-- Vista de lectura rápida para llamada -->
<?php if ($ficha): ?>
    <div class="row g-3 mb-4">
        <?php if ($ficha['resumen_rol'] !== null): ?>
            <div class="col-12">
                <section class="panel p-3 p-md-4 ficha-bloque ficha-bloque--resumen">
                    <h2 class="h6 text-uppercase text-secondary mb-2">1. Qué hace el puesto</h2>
                    <div class="ficha-texto"><?= h_ficha($ficha['resumen_rol']) ?></div>
                </section>
            </div>
        <?php endif; ?>

        <?php if ($ficha['conceptos_clave'] !== null): ?>
            <div class="col-md-6">
                <section class="panel p-3 p-md-4 h-100 ficha-bloque">
                    <h2 class="h6 text-uppercase text-secondary mb-2">2. Conceptos clave del rubro</h2>
                    <div class="ficha-texto"><?= h_ficha($ficha['conceptos_clave']) ?></div>
                </section>
            </div>
        <?php endif; ?>

        <?php if ($ficha['que_hacer'] !== null): ?>
            <div class="col-md-6">
                <section class="panel p-3 p-md-4 h-100 ficha-bloque">
                    <h2 class="h6 text-uppercase text-secondary mb-2">3. Qué se hace y se debe hacer</h2>
                    <div class="ficha-texto"><?= h_ficha($ficha['que_hacer']) ?></div>
                </section>
            </div>
        <?php endif; ?>

        <?php if ($ficha['preguntas_clave'] !== null): ?>
            <div class="col-12">
                <section class="panel p-3 p-md-4 ficha-bloque">
                    <h2 class="h6 text-uppercase text-secondary mb-2">4. Preguntas típicas de llamada y notas</h2>
                    <div class="ficha-texto"><?= h_ficha($ficha['preguntas_clave']) ?></div>
                </section>
            </div>
        <?php endif; ?>
    </div>

    <p class="small text-secondary mb-3">
        Origen: <code><?= h_ficha($ficha['generada_por'] ?? 'manual') ?></code>
        · Actualizada: <?= h_ficha($ficha['actualizada']) ?>
        · Guardar o editar esta ficha no cambia el estado ni la fecha de vencimiento de tu postulación.
    </p>
<?php endif; ?>

<!-- Editor manual / ajuste -->
<div class="collapse <?= $ficha === null ? 'show' : '' ?>" id="editor-ficha">
    <section class="panel p-3 p-md-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 mb-0"><?= $ficha ? 'Editar ficha conceptual' : 'Crear ficha conceptual' ?></h2>
            <?php if ($ficha): ?>
                <form method="post" action="/ficha.php?id=<?= $postulacion_id ?>"
                      onsubmit="return confirm('¿Eliminar la ficha de esta postulación?');">
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="postulacion_id" value="<?= $postulacion_id ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger">Eliminar ficha</button>
                </form>
            <?php endif; ?>
        </div>

        <form method="post" action="/ficha.php?id=<?= $postulacion_id ?>">
            <input type="hidden" name="accion" value="guardar">
            <input type="hidden" name="postulacion_id" value="<?= $postulacion_id ?>">

            <div class="row g-3">
                <div class="col-12">
                    <label for="resumen_rol" class="form-label fw-semibold">1. Qué hace el puesto (resumen rápido)</label>
                    <textarea id="resumen_rol" name="resumen_rol" rows="3" class="form-control"
                              placeholder="En 2–3 líneas: cuál es el objetivo real de este puesto."><?= h_ficha($ficha['resumen_rol'] ?? '') ?></textarea>
                </div>
                <div class="col-md-6">
                    <label for="conceptos_clave" class="form-label fw-semibold">2. Conceptos clave del rubro</label>
                    <textarea id="conceptos_clave" name="conceptos_clave" rows="7" class="form-control"
                              placeholder="Ej. en cobranzas:&#10;- Preventiva: antes del vencimiento&#10;- Temprana: 1 a 30 días de atraso&#10;- Tardía / morosa: >30 días&#10;- Castigada: cartera vencida larga&#10;- KPIs: contactabilidad, promesas de pago, recupero"><?= h_ficha($ficha['conceptos_clave'] ?? '') ?></textarea>
                </div>
                <div class="col-md-6">
                    <label for="que_hacer" class="form-label fw-semibold">3. Qué se hace y se debe hacer</label>
                    <textarea id="que_hacer" name="que_hacer" rows="7" class="form-control"
                              placeholder="- Flujo del día a día&#10;- Buenas prácticas que esperan escuchar&#10;- Herramientas o métricas que conviene mencionar"><?= h_ficha($ficha['que_hacer'] ?? '') ?></textarea>
                </div>
                <div class="col-12">
                    <label for="preguntas_clave" class="form-label fw-semibold">4. Preguntas típicas de llamada filtro (opcional)</label>
                    <textarea id="preguntas_clave" name="preguntas_clave" rows="4" class="form-control"
                              placeholder="- Qué suelen preguntar en el primer filtro y cómo responder desde tu perfil."><?= h_ficha($ficha['preguntas_clave'] ?? '') ?></textarea>
                </div>
            </div>

            <div class="mt-3 d-flex gap-2">
                <button type="submit" class="btn btn-app-primary">Guardar ficha</button>
            </div>
        </form>
    </section>
</div>

<script>
(function () {
    var form = document.getElementById('form-generar-ficha');
    var btn = document.getElementById('btn-generar-ficha');
    if (!form || !btn) return;
    form.addEventListener('submit', function () {
        btn.disabled = true;
        btn.textContent = 'Generando con OpenCode Go...';
    });
})();
</script>

<?php require_once __DIR__ . '/_footer.php'; ?>
