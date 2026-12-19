<?php
/**
 * public/chequeo.php
 * Chequeo rápido de empresa con cinco señales (T3 de
 * odd/tasks/chequeo-empresa.md; S1, S2, S3 y S5).
 *
 * Para qué sirve:
 * Verificar una empresa ANTES de priorizar o postular. No es un about de
 * entrevista: son cinco señales verificables, cada una con tres valores, y un
 * veredicto que se calcula al leer.
 *
 * Decisiones de implementación:
 * - GET con `id`: muestra la postulación, el formulario de las cinco señales,
 *   el veredicto vigente y el listado completo de chequeos.
 * - GET sin `id`: muestra sólo el resumen y el listado.
 * - POST: valida el token CSRF con hash_equals y guarda con el modelo. Hay un
 *   solo chequeo por postulación (S4): guardar de nuevo actualiza el mismo.
 *   Después redirige (PRG) para que recargar no reenvíe el formulario.
 * - El veredicto nunca se guarda ni se edita: lo calcula el modelo (S2).
 * - Esta página no toca la postulación (S5): no cambia estado, ni prioridad,
 *   ni fechas, y no escribe SQL. Toda lectura y escritura pasa por app/.
 * - Cualquier prioridad puede chequearse (S3): no hay prioridad mínima.
 */

require_once __DIR__ . '/../app/postulacion.php';
require_once __DIR__ . '/../app/chequeo.php';

// ─── Ayudas de la vista ─────────────────────────────────────────────────
// Sólo formatean, traducen y escapan texto; no leen la base ni escriben nada.

/**
 * Pregunta y ayuda de cada señal, en el orden de la spec (S1).
 */
function chequeo_preguntas(): array {
    return [
        'planilla' => [
            'pregunta' => '¿El aviso ofrece planilla, o es recibo por honorarios?',
            'ayuda' => 'Sí = planilla. No = recibo por honorarios. No dice = el aviso no lo menciona.',
        ],
        'modalidad_real' => [
            'pregunta' => '¿La modalidad que anuncia coincide con la que exige?',
            'ayuda' => 'Sí = coincide. No = se contradice (título remoto, cuerpo presencial).',
        ],
        'sede_viable' => [
            'pregunta' => '¿La sede cae dentro del radio (Lurigancho-Chosica, Chaclacayo, Ate, Santa Anita) o es 100 % remoto?',
            'ayuda' => 'Sí = dentro del radio o remoto. No = fuera del radio y presencial.',
        ],
        'reputacion' => [
            'pregunta' => '¿La reputación de la razón social exacta es aceptable?',
            'ayuda' => 'Sí = 3.5 o más. No = menos de 3.5 o quejas de plata repetidas. No dice = sin datos suficientes.',
        ],
        'sin_quejas_plata' => [
            'pregunta' => '¿No hay quejas verificables por capacitación no pagada, liquidación impaga o gratificaciones tardías?',
            'ayuda' => 'Sí = no hay quejas. No = hay quejas. No dice = no se encontró información.',
        ],
    ];
}

/**
 * Etiqueta visible del valor de una señal.
 */
function chequeo_etiqueta_senal(string $valor): string {
    return match (trim($valor)) {
        'si' => 'Sí',
        'no' => 'No',
        'no_dice' => 'No dice',
        default => 'Sin dato',
    };
}

/**
 * Clase Bootstrap del valor de una señal: verde, rojo o gris.
 */
function chequeo_clase_senal(string $valor): string {
    return match (trim($valor)) {
        'si' => 'text-bg-success',
        'no' => 'text-bg-danger',
        'no_dice' => 'text-bg-secondary',
        default => 'text-bg-light',
    };
}

/**
 * Etiqueta visible del veredicto (S2).
 */
function chequeo_etiqueta_veredicto(string $veredicto): string {
    return match (trim($veredicto)) {
        'postular'  => 'Postular',
        'dudar'     => 'Dudar',
        'puente'    => 'Puente',
        'descartar' => 'Descartar',
        default     => 'Sin veredicto',
    };
}

/**
 * Clase Bootstrap del veredicto, para que se lea de un vistazo.
 */
function chequeo_clase_veredicto(string $veredicto): string {
    return match (trim($veredicto)) {
        'postular'  => 'text-bg-success',
        'dudar'     => 'text-bg-warning',
        'puente'    => 'text-bg-info',
        'descartar' => 'text-bg-danger',
        default     => 'text-bg-secondary',
    };
}

/**
 * Explicación del veredicto en lenguaje del usuario.
 */
function chequeo_explicacion_veredicto(string $veredicto): string {
    return match (trim($veredicto)) {
        'postular' => 'Ninguna señal quedó en «No». Es la mejor situación del chequeo.',
        'dudar' => 'Hay una sola señal en «No», o falta de información (tres o más «No dice»). '
            . 'Conviene averiguar más antes de priorizar.',
        'puente' => 'Sin planilla pero con sede viable: sirve como ingreso temporal, no como estabilidad.',
        'descartar' => 'Dos o más señales en «No». No conviene priorizar esta postulación.',
        default => 'Todavía no hay veredicto.',
    };
}

/**
 * '2026-12-10 21:05:00' → '10 dic 2026'. Texto inválido se devuelve tal cual.
 */
function chequeo_fecha_legible(string $fecha): string {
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

// ─── Sesión y token ─────────────────────────────────────────────────────
session_start();
if (empty($_SESSION['token_chequeo'])) {
    $_SESSION['token_chequeo'] = bin2hex(random_bytes(32));
}

$errores = [];
$mensaje = is_string($_GET['mensaje'] ?? null) ? trim($_GET['mensaje']) : '';
$mensaje_migracion = 'La base todavía no tiene la tabla del chequeo. '
    . 'Ejecutá php database/migrar_chequeo.php y recargá esta página.';

// --- Postulación pedida por GET ---
$id = (int) ($_GET['id'] ?? 0);
$postulacion = $id > 0 ? obtener_por_id($id) : null;

if ($id > 0 && !$postulacion) {
    header('Location: index.php?mensaje=Postulación+no+encontrada&tipo=danger');
    exit;
}

// --- Acción: guardar el chequeo ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $postulacion !== null) {
    $token = is_string($_POST['token'] ?? null) ? $_POST['token'] : '';
    if (!hash_equals($_SESSION['token_chequeo'], $token)) {
        http_response_code(403);
        exit('Solicitud no válida.');
    }

    // Sólo viajan las cinco señales del catálogo: nada de texto libre.
    $datos_chequeo = ['postulacion_id' => (int) $postulacion['id']];
    foreach (CHEQUEO_SENALES as $senal) {
        if (is_string($_POST[$senal] ?? null)) {
            $datos_chequeo[$senal] = $_POST[$senal];
        }
    }

    try {
        guardar_chequeo($datos_chequeo);
        $texto = 'Chequeo guardado.';
        header('Location: chequeo.php?id=' . (int) $postulacion['id'] . '&mensaje=' . urlencode($texto));
        exit;
    } catch (PDOException $e) {
        $errores[] = $mensaje_migracion;
    } catch (InvalidArgumentException $e) {
        $errores[] = $e->getMessage();
    }
}

// --- Lectura: chequeo de la postulación y listado ---
$chequeo = null;
$listado = [];
$resumen = ['total' => 0];
$error_lectura = '';

try {
    $listado = listar_chequeos();
    $resumen = resumen_chequeos();
    if ($postulacion !== null) {
        $chequeo = obtener_chequeo_por_postulacion((int) $postulacion['id']);
    }
} catch (PDOException $e) {
    $error_lectura = $mensaje_migracion;
    $listado = [];
    $resumen = ['total' => 0];
    $chequeo = null;
}

// Valor de cada señal en el formulario: lo guardado o la opción más prudente.
$senales_formulario = [];
foreach (CHEQUEO_SENALES as $senal) {
    $valor = $chequeo[$senal] ?? 'no_dice';
    $senales_formulario[$senal] = is_string($valor) ? $valor : 'no_dice';
}

$preguntas = chequeo_preguntas();
$postulaciones = obtener_todas();

$titulo = 'Chequeo de empresa';
require_once __DIR__ . '/_header.php';
?>

<header class="page-header">
    <div>
        <h1 class="page-header__titulo">Chequeo rápido de empresa</h1>
        <p class="page-header__subtitulo">
            Cinco señales verificables antes de priorizar o postular. El veredicto se calcula
            solo: no se edita a mano y no cambia la postulación.
        </p>
    </div>
</header>

<?php if ($mensaje !== ''): ?>
    <div class="alert alert-success"><?= htmlspecialchars($mensaje) ?></div>
<?php endif; ?>
<?php if ($error_lectura !== ''): ?>
    <div class="alert alert-warning"><?= htmlspecialchars($error_lectura) ?></div>
<?php endif; ?>
<?php if (!empty($errores)): ?>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <?php foreach ($errores as $error): ?>
                <li><?= htmlspecialchars($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if ($postulacion !== null): ?>
    <section class="panel" aria-labelledby="chequeo-postulacion-titulo">
        <div class="panel__encabezado">
            <p class="panel__titulo" id="chequeo-postulacion-titulo">Postulación</p>
        </div>
        <div class="panel__cuerpo">
            <h2 class="h5 mb-1"><?= htmlspecialchars($postulacion['empresa']) ?></h2>
            <p class="mb-2 text-muted"><?= htmlspecialchars($postulacion['puesto']) ?></p>
            <p class="mb-0">
                <?= prioridad_badge_html(normalizar_prioridad((string) ($postulacion['prioridad'] ?? 'Normal'))) ?>
                <a class="ms-2" href="editar.php?id=<?= (int) $postulacion['id'] ?>">Volver a la postulación</a>
            </p>
        </div>
    </section>

    <section class="panel" aria-labelledby="chequeo-formulario-titulo">
        <div class="panel__encabezado">
            <p class="panel__titulo" id="chequeo-formulario-titulo">Las cinco señales</p>
        </div>
        <div class="panel__cuerpo">
            <?php if ($error_lectura !== ''): ?>
                <p class="mb-0 text-muted">
                    Primero aplicá la migración del chequeo. Después vas a poder guardarlo desde acá.
                </p>
            <?php else: ?>
                <form method="POST" action="chequeo.php?id=<?= (int) $postulacion['id'] ?>">
                    <input type="hidden" name="token" value="<?= htmlspecialchars((string) $_SESSION['token_chequeo']) ?>">
                    <?php foreach (CHEQUEO_SENALES as $senal): ?>
                        <?php $valor_actual = $senales_formulario[$senal]; ?>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="senal-<?= htmlspecialchars($senal) ?>">
                                <?= htmlspecialchars($preguntas[$senal]['pregunta'] ?? $senal) ?>
                            </label>
                            <select class="form-select" id="senal-<?= htmlspecialchars($senal) ?>"
                                    name="<?= htmlspecialchars($senal) ?>">
                                <?php foreach (CHEQUEO_ESTADOS_SENAL as $estado_senal): ?>
                                    <option value="<?= htmlspecialchars($estado_senal) ?>"
                                        <?= $estado_senal === $valor_actual ? 'selected' : '' ?>>
                                        <?= htmlspecialchars(chequeo_etiqueta_senal($estado_senal)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">
                                <?= htmlspecialchars($preguntas[$senal]['ayuda'] ?? '') ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <button type="submit" class="btn btn-app-primary">
                        <?= $chequeo === null ? 'Guardar chequeo' : 'Actualizar chequeo' ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </section>

    <section class="panel" aria-labelledby="chequeo-veredicto-titulo">
        <div class="panel__encabezado">
            <p class="panel__titulo" id="chequeo-veredicto-titulo">Veredicto</p>
        </div>
        <div class="panel__cuerpo">
            <?php if ($chequeo === null): ?>
                <p class="mb-1 fw-semibold">Todavía no hay chequeo para esta postulación.</p>
                <p class="mb-0 text-muted">
                    Completá las cinco señales y guardá: el veredicto se calcula al instante.
                </p>
            <?php else: ?>
                <?php $veredicto = (string) $chequeo['veredicto']; ?>
                <p class="mb-2">
                    <span class="badge <?= htmlspecialchars(chequeo_clase_veredicto($veredicto)) ?> fs-6">
                        <?= htmlspecialchars(chequeo_etiqueta_veredicto($veredicto)) ?>
                    </span>
                </p>
                <p class="mb-3"><?= htmlspecialchars(chequeo_explicacion_veredicto($veredicto)) ?></p>
                <p class="mb-0">
                    <?php foreach (CHEQUEO_SENALES as $senal): ?>
                        <span class="badge <?= htmlspecialchars(chequeo_clase_senal((string) ($chequeo[$senal] ?? ''))) ?> me-1">
                            <?= htmlspecialchars(str_replace('_', ' ', $senal)) ?>:
                            <?= htmlspecialchars(chequeo_etiqueta_senal((string) ($chequeo[$senal] ?? ''))) ?>
                        </span>
                    <?php endforeach; ?>
                </p>
                <p class="mt-2 mb-0 small text-muted">
                    Actualizado el <?= htmlspecialchars(chequeo_fecha_legible((string) ($chequeo['actualizada'] ?? ''))) ?>
                </p>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<section class="panel" aria-labelledby="chequeo-listado-titulo">
    <div class="panel__encabezado">
        <p class="panel__titulo" id="chequeo-listado-titulo">Chequeos guardados</p>
    </div>
    <div class="panel__cuerpo">
        <?php if ($error_lectura === ''): ?>
            <p class="mb-3">
                <span class="badge text-bg-light me-1">Total: <?= (int) ($resumen['total'] ?? 0) ?></span>
                <span class="badge <?= htmlspecialchars(chequeo_clase_veredicto('postular')) ?> me-1">
                    Postular: <?= (int) ($resumen['postular'] ?? 0) ?>
                </span>
                <span class="badge <?= htmlspecialchars(chequeo_clase_veredicto('dudar')) ?> me-1">
                    Dudar: <?= (int) ($resumen['dudar'] ?? 0) ?>
                </span>
                <span class="badge <?= htmlspecialchars(chequeo_clase_veredicto('puente')) ?> me-1">
                    Puente: <?= (int) ($resumen['puente'] ?? 0) ?>
                </span>
                <span class="badge <?= htmlspecialchars(chequeo_clase_veredicto('descartar')) ?> me-1">
                    Descartar: <?= (int) ($resumen['descartar'] ?? 0) ?>
                </span>
            </p>

            <form method="GET" action="chequeo.php" class="row g-2 align-items-end mb-4">
                <div class="col-sm-8 col-lg-6">
                    <label class="form-label" for="chequeo-postulacion">Elegir postulación</label>
                    <select class="form-select" id="chequeo-postulacion" name="id">
                        <?php foreach ($postulaciones as $opcion): ?>
                            <option value="<?= (int) $opcion['id'] ?>"
                                <?= $postulacion !== null && (int) $opcion['id'] === (int) $postulacion['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($opcion['empresa'] . ' · ' . $opcion['puesto']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-app-ghost">Hacer chequeo</button>
                </div>
            </form>

            <?php if ($listado === []): ?>
                <p class="mb-0 fw-semibold">Todavía no hay chequeos guardados.</p>
                <p class="mb-0 text-muted">
                    Elegí una postulación y completá las cinco señales: primero se chequea, después se prioriza.
                </p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Empresa y puesto</th>
                                <th>Prioridad</th>
                                <th>Señales</th>
                                <th>Veredicto</th>
                                <th>Actualizado</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($listado as $fila): ?>
                                <tr>
                                    <td>
                                        <a href="chequeo.php?id=<?= (int) $fila['postulacion_id'] ?>">
                                            <?= htmlspecialchars($fila['empresa']) ?>
                                        </a>
                                        <div class="small text-muted"><?= htmlspecialchars($fila['puesto']) ?></div>
                                    </td>
                                    <td><?= prioridad_badge_html(normalizar_prioridad((string) ($fila['prioridad'] ?? 'Normal'))) ?></td>
                                    <td>
                                        <?php foreach (CHEQUEO_SENALES as $senal): ?>
                                            <span class="badge <?= htmlspecialchars(chequeo_clase_senal((string) ($fila[$senal] ?? ''))) ?> me-1 mb-1">
                                                <?= htmlspecialchars(str_replace('_', ' ', $senal)) ?>:
                                                <?= htmlspecialchars(chequeo_etiqueta_senal((string) ($fila[$senal] ?? ''))) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= htmlspecialchars(chequeo_clase_veredicto((string) $fila['veredicto'])) ?>">
                                            <?= htmlspecialchars(chequeo_etiqueta_veredicto((string) $fila['veredicto'])) ?>
                                        </span>
                                    </td>
                                    <td class="small text-muted"><?= htmlspecialchars(chequeo_fecha_legible((string) ($fila['actualizada'] ?? ''))) ?></td>
                                    <td>
                                        <a class="btn btn-sm btn-app-ghost" href="chequeo.php?id=<?= (int) $fila['postulacion_id'] ?>">Revisar</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/_footer.php'; ?>
