<?php
/**
 * public/asistente.php
 * Bandeja de postulaciones asistidas por IA (DEC-019 en docs/05_decisiones.md;
 * Regla 13 en docs/02_reglas_negocio.md).
 *
 * Para qué sirve:
 * Es el puente entre la aplicación y la IA que maneja el navegador del
 * usuario. Acá quedan las órdenes que crea el botón "Preparar con IA" de la
 * página de vacantes y acá se registra el resultado. La IA abre la oferta,
 * completa el formulario y se detiene antes de enviar: el envío lo confirma
 * el humano con "Marcar enviada".
 *
 * Decisiones de implementación:
 * - Acciones POST: enviada · descartar · reabrir. Todas validan el token
 *   propio de la página y redirigen con un mensaje, para que recargar no
 *   repita la acción.
 * - Sólo "Marcar enviada" crea una postulación, y la creación ocurre dentro de
 *   marcar_enviada_asistida(), en una transacción. Si se confirma dos veces no
 *   se duplica nada.
 * - Si la tabla todavía no existe se muestra un aviso con el comando de la
 *   migración, igual que public/briefing.php, en vez de una página en error.
 * - Nada de JavaScript: el protocolo de la IA se explica con <details>.
 */

require_once __DIR__ . '/../app/asistente.php';

session_start();

if (empty($_SESSION['token_asistente'])) {
    $_SESSION['token_asistente'] = bin2hex(random_bytes(32));
}

/**
 * Escapa un valor para imprimirlo en HTML.
 *
 * @param mixed $valor Valor a escapar
 * @return string Texto seguro para HTML
 */
function e_asistente($valor): string {
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

/**
 * Nombre legible de cada estado de la orden.
 *
 * @param string $estado Estado guardado en la tabla
 * @return string Etiqueta para mostrar
 */
function etiqueta_estado_asistente(string $estado): string {
    $etiquetas = [
        'pendiente'  => 'Pendiente',
        'en_curso'   => 'En curso',
        'enviada'    => 'Enviada',
        'fallida'    => 'Fallida',
        'descartada' => 'Descartada',
    ];

    return $etiquetas[$estado] ?? $estado;
}

/** Estados que todavía admiten un intento de envío. */
$estados_con_envio = ['pendiente', 'en_curso', 'fallida'];

$mensaje = trim((string) ($_GET['mensaje'] ?? ''));
$errores = [];
$tabla_falta = false;
$ordenes = [];
$pendientes = 0;

// ─── Acciones POST ──────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string) $_SESSION['token_asistente'], (string) ($_POST['token'] ?? ''))) {
        http_response_code(403);
        exit('Solicitud no válida.');
    }

    $id = (int) ($_POST['id'] ?? 0);
    $accion = (string) ($_POST['accion'] ?? '');
    $destino = '';

    try {
        switch ($accion) {
            case 'enviada':
                marcar_enviada_asistida($id);
                $destino = 'Postulación registrada';
                break;
            case 'descartar':
                cambiar_estado_asistida($id, 'descartada');
                $destino = 'Orden descartada';
                break;
            case 'reabrir':
                cambiar_estado_asistida($id, 'pendiente');
                $destino = 'Orden reabierta';
                break;
            default:
                $errores[] = 'Acción no reconocida.';
        }
    } catch (InvalidArgumentException $e) {
        $errores[] = $e->getMessage();
    } catch (PDOException $e) {
        $tabla_falta = true;
    }

    if ($destino !== '') {
        header('Location: /asistente.php?mensaje=' . urlencode($destino));
        exit;
    }
}

// ─── Lectura de las órdenes ─────────────────────────────────────────────
try {
    $ordenes = obtener_ordenes_asistidas();
    $pendientes = contar_ordenes_pendientes();
} catch (PDOException $e) {
    $tabla_falta = true;
}

$titulo = 'Postulaciones asistidas';
require_once __DIR__ . '/_header.php';
?>

<header class="page-header">
    <div>
        <h1 class="page-header__titulo">Postulaciones asistidas</h1>
        <p class="page-header__subtitulo">
            La IA abre la vacante en tu navegador, completa el formulario con tus datos y se detiene antes de enviar; vos confirmás el envío y acá queda registrado.
        </p>
    </div>
</header>

<?php if ($tabla_falta): ?>
    <div class="alert alert-warning" role="alert">
        La bandeja de órdenes todavía no existe. Ejecutá <code>php database/migrar_asistente.php</code> y recargá esta página.
    </div>
<?php endif; ?>

<?php if ($mensaje !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?= e_asistente($mensaje) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar aviso"></button>
    </div>
<?php endif; ?>

<?php if ($errores !== []): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <ul class="mb-0">
            <?php foreach ($errores as $error): ?>
                <li><?= e_asistente($error) ?></li>
            <?php endforeach; ?>
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar error"></button>
    </div>
<?php endif; ?>

<?php if (!$tabla_falta): ?>
    <p class="asistente-contador">
        <?= $pendientes === 1 ? '1 orden pendiente' : (int) $pendientes . ' órdenes pendientes' ?>
    </p>

    <?php if ($ordenes === []): ?>
        <div class="estado-vacio">
            <div class="estado-vacio__icono">⧗</div>
            <p class="estado-vacio__titulo">Ninguna orden todavía</p>
            <p class="estado-vacio__texto">
                En la página de vacantes, usá «Preparar con IA» en la que te interese. La orden aparece acá y la IA la toma desde esta bandeja.
            </p>
            <a href="/vacantes.php" class="btn btn-app-primary">Ver vacantes</a>
        </div>
    <?php else: ?>
        <div class="tabla-envoltorio mb-4">
            <table class="table table-hover align-middle">
                <thead class="table-dark">
                    <tr>
                        <th>Empresa</th>
                        <th>Puesto</th>
                        <th>Plataforma</th>
                        <th>URL</th>
                        <th>Estado</th>
                        <th>Creada</th>
                        <th class="asistente-acciones-col">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ordenes as $orden): ?>
                        <?php
                            $estado = (string) $orden['estado'];
                            $url = (string) $orden['url'];
                            $postulacion_id = $orden['postulacion_id'] === null ? null : (int) $orden['postulacion_id'];
                            // «Marcar enviada» también aparece si la orden figura enviada pero
                            // perdió su postulación (por ejemplo, si se borró después).
                            $puede_marcar_enviada = in_array($estado, $estados_con_envio, true)
                                || ($estado === 'enviada' && $postulacion_id === null);
                        ?>
                        <tr>
                            <td><?= e_asistente($orden['empresa']) ?></td>
                            <td><?= e_asistente($orden['puesto']) ?></td>
                            <td><?= e_asistente($orden['plataforma'] ?? '') === '' ? '<span class="text-muted">Sin plataforma</span>' : e_asistente($orden['plataforma']) ?></td>
                            <td class="asistente-url">
                                <?php if (es_url_http($url)): ?>
                                    <a class="enlace-oferta" href="<?= e_asistente($url) ?>" target="_blank" rel="noopener noreferrer">Ver oferta</a>
                                <?php else: ?>
                                    <?= e_asistente($url) ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="estado-badge estado-badge--<?= e_asistente($estado) ?>"><?= e_asistente(etiqueta_estado_asistente($estado)) ?></span>
                                <?php if (trim((string) ($orden['notas'] ?? '')) !== ''): ?>
                                    <details class="asistente-nota">
                                        <summary>Nota</summary>
                                        <p class="mb-0"><?= e_asistente($orden['notas']) ?></p>
                                    </details>
                                <?php endif; ?>
                            </td>
                            <td><span class="fecha-chip"><?= e_asistente(formatear_fecha_hora((string) $orden['creada'])) ?></span></td>
                            <td>
                                <div class="asistente-acciones">
                                    <?php if ($postulacion_id !== null): ?>
                                        <a class="btn btn-outline-success btn-sm" href="/editar.php?id=<?= $postulacion_id ?>">Ver mi postulación</a>
                                    <?php endif; ?>

                                    <?php if ($puede_marcar_enviada): ?>
                                        <form method="post">
                                            <input type="hidden" name="token" value="<?= e_asistente($_SESSION['token_asistente']) ?>">
                                            <input type="hidden" name="accion" value="enviada">
                                            <input type="hidden" name="id" value="<?= (int) $orden['id'] ?>">
                                            <button class="btn btn-outline-success btn-sm">Marcar enviada</button>
                                        </form>
                                        <?php if ($estado !== 'enviada'): ?>
                                            <form method="post">
                                                <input type="hidden" name="token" value="<?= e_asistente($_SESSION['token_asistente']) ?>">
                                                <input type="hidden" name="accion" value="descartar">
                                                <input type="hidden" name="id" value="<?= (int) $orden['id'] ?>">
                                                <button class="btn btn-outline-secondary btn-sm">Descartar</button>
                                            </form>
                                        <?php endif; ?>
                                    <?php elseif ($estado === 'descartada'): ?>
                                        <form method="post">
                                            <input type="hidden" name="token" value="<?= e_asistente($_SESSION['token_asistente']) ?>">
                                            <input type="hidden" name="accion" value="reabrir">
                                            <input type="hidden" name="id" value="<?= (int) $orden['id'] ?>">
                                            <button class="btn btn-outline-secondary btn-sm">Reabrir</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <details class="asistente-protocolo">
        <summary>Cómo la ejecuta la IA</summary>
        <div class="asistente-protocolo__cuerpo">
            <ol class="mb-3">
                <li>Toma las órdenes en estado <strong>Pendiente</strong>, de la más actualizada a la más vieja.</li>
                <li>Abre la URL de la oferta en <strong>tu navegador</strong>, con la sesión que ya tenés iniciada.</li>
                <li>Completa el formulario con tus datos y <strong>se detiene antes de enviar</strong>. No escribe contraseñas: usa la sesión abierta.</li>
                <li>Mientras trabaja, deja la orden en <strong>En curso</strong>.</li>
                <li>Al terminar deja la orden en <strong>Enviada</strong> si el envío se confirmó, o en <strong>Fallida</strong> con una nota que explica qué pasó.</li>
            </ol>
            <p class="mb-0">
                El envío final siempre lo confirmás vos: la aplicación no envía postulaciones por su cuenta, no guarda credenciales y no automatiza el botón de enviar de ninguna plataforma.
            </p>
        </div>
    </details>
<?php endif; ?>

<?php require_once __DIR__ . '/_footer.php'; ?>
