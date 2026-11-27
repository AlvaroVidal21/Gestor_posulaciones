<?php
/**
 * public/registrar.php
 * Formulario para registrar una nueva postulación.
 *
 * Si se envía por POST, valida los datos y los guarda en la BD.
 * Si se envía por GET, muestra el formulario vacío.
 *
 * El estado inicial siempre es "Postulado". Los estados "Vencido" y "Rechazado"
 * se asignan automáticamente o mediante edición posterior.
 *
 * Por qué validación del lado del servidor:
 * La validación HTML (required) es útil pero insuficiente.
 * Un usuario puede desactivar JS o enviar datos maliciosos.
 * La validación en PHP garantiza integridad de datos en la BD.
 */

require_once __DIR__ . '/../app/postulacion.php';

// --- Procesar formulario si se envió por POST ---
$errores = [];
$datos = array_intersect_key($_GET, array_flip(['empresa', 'puesto', 'plataforma', 'url_oferta']));
$desde_vacante = ($_GET['desde_vacante'] ?? $_POST['desde_vacante'] ?? '') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Recolectar y limpiar entradas
    $datos['empresa'] = trim($_POST['empresa'] ?? '');
    $datos['puesto'] = trim($_POST['puesto'] ?? '');
    $datos['plataforma'] = normalizar_plataforma($_POST['plataforma'] ?? '');
    $datos['url_oferta'] = trim($_POST['url_oferta'] ?? '');
    $datos['fecha_postulacion'] = normalizar_fecha_hora($_POST['fecha_postulacion'] ?? '');
    $datos['prioridad'] = normalizar_prioridad($_POST['prioridad'] ?? 'Normal');
    // Marcas de lectura rápida (DEC-014): checkbox desmarcado no envía nada.
    $datos['es_practica'] = normalizar_bandera($_POST['es_practica'] ?? 0);
    $datos['es_ti'] = normalizar_bandera($_POST['es_ti'] ?? 0);
    $datos['notas'] = trim($_POST['notas'] ?? '');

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

    // Si no hay errores, guardar en BD
    if (empty($errores)) {
        try {
            $pdo = obtener_conexion();
            $stmt = $pdo->prepare('
                INSERT INTO postulaciones (empresa, puesto, plataforma, url_oferta, fecha_postulacion, fecha_ultima_actualizacion, estado, prioridad, es_practica, es_ti, notas)
                VALUES (:empresa, :puesto, :plataforma, :url_oferta, :fecha_postulacion, :fecha_ultima_actualizacion, :estado, :prioridad, :es_practica, :es_ti, :notas)
            ');
            $stmt->execute([
                ':empresa' => $datos['empresa'],
                ':puesto' => $datos['puesto'],
                ':plataforma' => normalizar_plataforma($datos['plataforma']),
                ':url_oferta' => $datos['url_oferta'] ?: null, // guarda null si está vacío
                ':fecha_postulacion' => $datos['fecha_postulacion'],
                ':fecha_ultima_actualizacion' => $datos['fecha_postulacion'], // inicialmente igual que fecha de postulación
                ':estado' => 'Postulado', // siempre se registra como Postulado
                ':prioridad' => $datos['prioridad'],
                ':es_practica' => $datos['es_practica'],
                ':es_ti' => $datos['es_ti'],
                ':notas' => $datos['notas'] ?: null,
            ]);

            // Redirigir al dashboard con mensaje de éxito
            header('Location: index.php?mensaje=Postulación+registrada+correctamente&tipo=success');
            exit;
        } catch (PDOException $e) {
            $errores[] = 'Error al guardar: ' . $e->getMessage();
        }
    }
}

// --- Mostrar formulario ---
$plataformas = obtener_plataformas();
$titulo = 'Nueva Postulación';
require_once __DIR__ . '/_header.php';
?>

<header class="page-header">
    <div>
        <h1 class="page-header__titulo"><?= $titulo ?></h1>
        <p class="page-header__subtitulo"><?= $desde_vacante ? 'Registra una postulación que ya realizaste. Revisa los datos, la fecha y la hora antes de guardar.' : 'Registra una postulación laboral para hacer seguimiento.' ?></p>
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
    <?php if ($desde_vacante): ?><input type="hidden" name="desde_vacante" value="1"><?php endif; ?>
    <div class="col-md-6">
        <label for="empresa" class="form-label">Empresa <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="empresa" name="empresa"
               value="<?= htmlspecialchars($datos['empresa'] ?? '') ?>" required>
    </div>

    <div class="col-md-6">
        <label for="puesto" class="form-label">Puesto <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="puesto" name="puesto"
               value="<?= htmlspecialchars($datos['puesto'] ?? '') ?>" required>
    </div>

    <div class="col-md-4">
        <label for="plataforma" class="form-label">Plataforma <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="plataforma" name="plataforma"
               value="<?= htmlspecialchars($datos['plataforma'] ?? '') ?>"
               list="lista-plataformas" required>
        <datalist id="lista-plataformas">
            <?php foreach ($plataformas as $plataforma): ?>
                <option value="<?= htmlspecialchars($plataforma) ?>"></option>
            <?php endforeach; ?>
        </datalist>
    </div>

    <div class="col-md-4">
        <label for="url_oferta" class="form-label">URL de la oferta</label>
        <input type="url" class="form-control" id="url_oferta" name="url_oferta"
               value="<?= htmlspecialchars($datos['url_oferta'] ?? '') ?>"
               placeholder="https://ejemplo.com/oferta">
    </div>

    <div class="col-md-4">
        <label for="fecha_postulacion" class="form-label">Fecha y hora de postulación <span class="text-danger">*</span></label>
        <input type="datetime-local" class="form-control" id="fecha_postulacion" name="fecha_postulacion"
               value="<?= htmlspecialchars(valor_para_input_fecha_hora($datos['fecha_postulacion'] ?? '') ?: date('Y-m-d\TH:i')) ?>" required>
    </div>

    <div class="col-md-4">
        <label for="prioridad" class="form-label">Prioridad</label>
        <select class="form-select" id="prioridad" name="prioridad">
            <?php foreach (obtener_prioridades() as $prioridad): ?>
                <option value="<?= htmlspecialchars($prioridad) ?>" <?= ($datos['prioridad'] ?? 'Normal') === $prioridad ? 'selected' : '' ?>><?= htmlspecialchars($prioridad) ?></option>
            <?php endforeach; ?>
        </select>
        <div class="form-text">Marca las postulaciones que más te interesan. Solo cambia cómo se ven en el dashboard.</div>
    </div>

    <div class="col-md-4">
        <label class="form-label d-block">Marcas</label>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="es_practica" name="es_practica" value="1" <?= (int) ($datos['es_practica'] ?? 0) === 1 ? 'checked' : '' ?>>
            <label class="form-check-label" for="es_practica">Es práctica</label>
        </div>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="es_ti" name="es_ti" value="1" <?= (int) ($datos['es_ti'] ?? 0) === 1 ? 'checked' : '' ?>>
            <label class="form-check-label" for="es_ti">Es de TI</label>
        </div>
        <div class="form-text">Se pueden marcar las dos: una práctica de desarrollo es ambas cosas.</div>
    </div>

    <div class="col-12">
        <label for="notas" class="form-label">Notas</label>
        <textarea class="form-control" id="notas" name="notas" rows="3"><?= htmlspecialchars($datos['notas'] ?? '') ?></textarea>
    </div>

    <div class="col-12 form-actions">
        <button type="submit" class="btn btn-app-primary">Guardar postulación</button>
        <a href="index.php" class="btn btn-app-ghost">Cancelar</a>
    </div>
</form>
    </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
