<?php
/**
 * public/editar.php
 * Formulario de edición de una postulación existente.
 *
 * CU-005: Actualizar Postulación (docs/04_casos_uso.md)
 *
 * Si se envía por POST, valida y actualiza los datos en la BD.
 * Cada actualización modifica fecha y hora de última actualización, lo que
 * no reinicia el plazo de vencimiento: eso lo hace un movimiento (DEC-041).
 */

require_once __DIR__ . '/../app/postulacion.php';

// Obtener ID de la postulación a editar
$id = (int) ($_GET['id'] ?? 0);
$postulacion = obtener_por_id($id);

// Si no existe la postulación, redirigir al dashboard
if (!$postulacion) {
    header('Location: index.php?mensaje=Postulación+no+encontrada&tipo=danger');
    exit;
}

$errores = [];

// --- Procesar formulario si se envió por POST ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = [
        'empresa' => trim($_POST['empresa'] ?? ''),
        'puesto' => trim($_POST['puesto'] ?? ''),
        'plataforma' => normalizar_plataforma($_POST['plataforma'] ?? ''),
        'url_oferta' => trim($_POST['url_oferta'] ?? ''),
        'fecha_postulacion' => normalizar_fecha_hora($_POST['fecha_postulacion'] ?? ''),
        'estado' => $_POST['estado'] ?? '',
        'prioridad' => normalizar_prioridad($_POST['prioridad'] ?? 'Normal'),
        'es_practica' => normalizar_bandera($_POST['es_practica'] ?? 0),
        'es_ti' => normalizar_bandera($_POST['es_ti'] ?? 0),
        'notas' => trim($_POST['notas'] ?? ''),
    ];

    // Validar campos obligatorios
    if ($datos['empresa'] === '') {
        $errores[] = 'El campo "Empresa" es obligatorio.';
    }
    if ($datos['puesto'] === '') {
        $errores[] = 'El campo "Puesto" es obligatorio.';
    }
    if ($datos['plataforma'] === '') {
        $errores[] = 'El campo "Plataforma" es obligatorio.';
    }
    if ($datos['fecha_postulacion'] === '') {
        $errores[] = 'La fecha y hora de postulación es obligatoria y debe ser válida.';
    }
    if (!in_array($datos['estado'], ['Postulado', 'Rechazado'], true)) {
        $errores[] = 'El estado seleccionado no es válido.';
    }

    if (empty($errores)) {
        try {
            actualizar_postulacion($id, $datos);
            header('Location: index.php?mensaje=Postulación+actualizada+correctamente&tipo=success');
            exit;
        } catch (PDOException $e) {
            $errores[] = 'Error al actualizar: ' . $e->getMessage();
        }
    }
} else {
    // En GET, usar datos existentes como valores por defecto
    $datos = $postulacion;
}

$plataformas = obtener_plataformas();
$titulo = 'Editar Postulación';
require_once __DIR__ . '/_header.php';
?>

<header class="page-header">
    <div>
        <h1 class="page-header__titulo"><?= $titulo ?></h1>
        <p class="page-header__subtitulo">
            Estado actual: <strong><?= htmlspecialchars($postulacion['estado_real']) ?></strong>.
            Editar no cambia cuándo vence; para eso <a href="negociaciones.php?registrar=<?= (int) $id ?>">registra un movimiento</a>.
        </p>
    </div>
</header>

<?php if (!empty($errores)): ?>
    <div class="alert alert-danger mb-4">
        <ul class="mb-0">
            <?php foreach ($errores as $error): ?>
                <li><?= htmlspecialchars($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="panel panel-formulario">
    <div class="panel__cuerpo">
<form method="POST" class="row g-3">
    <div class="col-md-6">
        <label for="empresa" class="form-label">Empresa <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="empresa" name="empresa"
               value="<?= htmlspecialchars($datos['empresa']) ?>" required>
    </div>

    <div class="col-md-6">
        <label for="puesto" class="form-label">Puesto <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="puesto" name="puesto"
               value="<?= htmlspecialchars($datos['puesto']) ?>" required>
    </div>

    <div class="col-md-4">
        <label for="plataforma" class="form-label">Plataforma <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="plataforma" name="plataforma"
               value="<?= htmlspecialchars($datos['plataforma']) ?>"
               list="lista-plataformas" required>
        <datalist id="lista-plataformas">
            <?php foreach ($plataformas as $plataforma): ?>
                <option value="<?= htmlspecialchars($plataforma) ?>"></option>
            <?php endforeach; ?>
        </datalist>
    </div>

    <div class="col-md-3">
        <label for="url_oferta" class="form-label">URL de la oferta</label>
        <input type="url" class="form-control" id="url_oferta" name="url_oferta"
               value="<?= htmlspecialchars($datos['url_oferta'] ?? '') ?>"
               placeholder="https://ejemplo.com/oferta">
    </div>

    <div class="col-md-3">
        <label for="fecha_postulacion" class="form-label">Fecha y hora de postulación <span class="text-danger">*</span></label>
        <input type="datetime-local" class="form-control" id="fecha_postulacion" name="fecha_postulacion"
               value="<?= htmlspecialchars(valor_para_input_fecha_hora($datos['fecha_postulacion'] ?? '')) ?>" required>
    </div>

    <div class="col-md-2">
        <label for="estado" class="form-label">Estado <span class="text-danger">*</span></label>
        <select class="form-select" id="estado" name="estado" required>
            <option value="Postulado" <?= $datos['estado'] === 'Postulado' ? 'selected' : '' ?>>Postulado</option>
            <option value="Rechazado" <?= $datos['estado'] === 'Rechazado' ? 'selected' : '' ?>>Rechazado</option>
        </select>
    </div>

    <div class="col-md-2">
        <label for="prioridad" class="form-label">Prioridad</label>
        <select class="form-select" id="prioridad" name="prioridad">
            <?php foreach (obtener_prioridades() as $prioridad): ?>
                <option value="<?= htmlspecialchars($prioridad) ?>" <?= normalizar_prioridad($datos['prioridad'] ?? 'Normal') === $prioridad ? 'selected' : '' ?>><?= htmlspecialchars($prioridad) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="col-md-3">
        <label class="form-label d-block">Marcas</label>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="es_practica" name="es_practica" value="1" <?= (int) ($datos['es_practica'] ?? 0) === 1 ? 'checked' : '' ?>>
            <label class="form-check-label" for="es_practica">Es práctica</label>
        </div>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="es_ti" name="es_ti" value="1" <?= (int) ($datos['es_ti'] ?? 0) === 1 ? 'checked' : '' ?>>
            <label class="form-check-label" for="es_ti">Es de TI</label>
        </div>
    </div>

    <div class="col-12">
        <label for="notas" class="form-label">Notas</label>
        <textarea class="form-control" id="notas" name="notas" rows="3"><?= htmlspecialchars($datos['notas'] ?? '') ?></textarea>
    </div>

    <div class="col-12 form-actions">
        <button type="submit" class="btn btn-app-primary">Guardar cambios</button>
        <a href="index.php" class="btn btn-app-ghost">Cancelar</a>
    </div>
</form>
    </div>
</div>

<?php
// ─── About de empresa (T4 de odd/tasks/about-empresas.md; S1) ───────────
// Panel informativo: no envía nada y vive fuera del formulario de arriba
// para no anidar formularios. Si la prioridad guardada genera about, deja el
// acceso directo; si no, explica cómo activarlo.
$prioridad_guardada = normalizar_prioridad((string) ($postulacion['prioridad'] ?? 'Normal'));
$about_habilitado = in_array($prioridad_guardada, ['Alta', 'Ideal'], true);
$about_profundidad = $prioridad_guardada === 'Ideal'
    ? 'se investiga con profundidad: negocio, finanzas, dueños, regulación, reputación y competencia'
    : 'se investiga de forma breve: negocio, sector, cultura y riesgos';
?>
<div class="panel panel-about" aria-labelledby="about-panel-titulo">
    <div class="panel__encabezado">
        <p class="panel__titulo" id="about-panel-titulo">About de empresa</p>
    </div>
    <div class="panel__cuerpo">
        <?php if ($about_habilitado): ?>
            <p class="about-nota mb-3">
                Esta postulación es <?= htmlspecialchars($prioridad_guardada) ?>: <?= htmlspecialchars($about_profundidad) ?>.
            </p>
            <a href="about.php?id=<?= (int) $postulacion['id'] ?>" class="btn btn-app-ghost">Ver about</a>
        <?php else: ?>
            <p class="about-nota mb-0">
                El about de empresa se activa cuando la prioridad es Alta o Ideal.
                Cambiá la prioridad y guardá para poder generarlo y consultarlo.
            </p>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
