<?php
/**
 * public/cuentas.php
 * Cuentas de portales públicos y cursos (DEC-033).
 *
 * Para qué sirve: entrar rápido a un portal. Cada cuenta se ve en una fila con
 * tres gestos: abrir el portal, copiar el usuario y copiar la clave. Editar y
 * agregar están en una ventana flotante. Sin frase maestra ni bloqueos: todo es
 * local, y los datos viven en job-search/credenciales-portales.md.
 */

require_once __DIR__ . '/../app/cuentas.php';

session_start();
if (empty($_SESSION['token_cuentas'])) {
    $_SESSION['token_cuentas'] = bin2hex(random_bytes(32));
}
// Las claves van en la página: que el navegador no guarde una copia en caché.
header('Cache-Control: no-store');

function e_cuentas($valor): string {
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

/** Formulario de alta o edición; se usa en la ventana y al volver con un error. */
function formulario_cuenta_html(array $cuenta, string $token): string {
    $id = (string) ($cuenta['id'] ?? '');
    ob_start(); ?>
    <form method="post" action="/cuentas.php" class="cuenta-form" autocomplete="off">
        <input type="hidden" name="token" value="<?= e_cuentas($token) ?>">
        <input type="hidden" name="accion" value="guardar">
        <input type="hidden" name="id" value="<?= e_cuentas($id) ?>">
        <label><span class="form-label">Portal o entidad</span>
            <input class="form-control" name="portal" required placeholder="ENAP, SERVIR, Migraciones" value="<?= e_cuentas($cuenta['portal'] ?? '') ?>" data-ventana-foco></label>
        <label><span class="form-label">Para</span>
            <select class="form-select" name="tipo">
                <?php foreach (CUENTAS_TIPOS as $tipo): ?>
                    <option <?= ($cuenta['tipo'] ?? '') === $tipo ? 'selected' : '' ?>><?= e_cuentas($tipo) ?></option>
                <?php endforeach; ?>
            </select></label>
        <label><span class="form-label">Enlace para entrar</span>
            <input class="form-control" type="url" name="url" placeholder="https://" value="<?= e_cuentas($cuenta['url'] ?? '') ?>"></label>
        <label><span class="form-label">Usuario</span>
            <input class="form-control" name="usuario" placeholder="DNI o correo" value="<?= e_cuentas($cuenta['usuario'] ?? '') ?>"></label>
        <label><span class="form-label">Clave</span>
            <input class="form-control cuenta-form__clave" name="clave" spellcheck="false" value="<?= e_cuentas($cuenta['clave'] ?? '') ?>"></label>
        <label><span class="form-label">Notas</span>
            <textarea class="form-control" name="notas" rows="3"><?= e_cuentas($cuenta['notas'] ?? '') ?></textarea></label>
        <button type="submit" class="btn btn-app-primary">Guardar cuenta</button>
    </form>
    <?php if ($id !== ''): ?>
        <form method="post" action="/cuentas.php" class="cuenta-form__eliminar"
              onsubmit="return confirm('¿Eliminar esta cuenta? No se puede deshacer.')">
            <input type="hidden" name="token" value="<?= e_cuentas($token) ?>">
            <input type="hidden" name="accion" value="eliminar">
            <input type="hidden" name="id" value="<?= e_cuentas($id) ?>">
            <button type="submit" class="btn btn-sm btn-outline-danger">Eliminar cuenta</button>
        </form>
    <?php endif;
    return (string) ob_get_clean();
}

$texto_post = static fn(string $campo): string => is_string($_POST[$campo] ?? null) ? $_POST[$campo] : '';
$mensaje = is_string($_GET['mensaje'] ?? null) ? $_GET['mensaje'] : '';
$error = '';
$borrador = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['token_cuentas'], $texto_post('token'))) {
        http_response_code(403);
        exit('Solicitud no válida.');
    }
    $id = $texto_post('id');
    try {
        if ($texto_post('accion') === 'guardar') {
            $borrador = ['id' => $id];
            foreach (CUENTAS_CAMPOS as $campo) {
                $borrador[$campo] = $texto_post($campo);
            }
            cuentas_guardar($borrador, $id);
            $aviso = 'Cuenta guardada.';
        } elseif ($texto_post('accion') === 'eliminar') {
            $aviso = cuentas_eliminar($id) ? 'Cuenta eliminada.' : 'Esa cuenta ya no estaba.';
        } else {
            throw new InvalidArgumentException('Acción no reconocida.');
        }
        header('Location: /cuentas.php?mensaje=' . urlencode($aviso));
        exit;
    } catch (InvalidArgumentException | RuntimeException $e) {
        $error = $e->getMessage();
    }
}

$por_tipo = array_fill_keys(CUENTAS_TIPOS, []);
try {
    foreach (cuentas_listar() as $cuenta) {
        $por_tipo[$cuenta['tipo']][] = $cuenta;
    }
} catch (RuntimeException $e) {
    $error = $e->getMessage();
}

$titulo = 'Cuentas';
$clase_cuerpo = 'pagina-cabina';
require_once __DIR__ . '/_header.php';
?>

<div class="cabina">
    <header class="cabina__barra">
        <h1 class="cabina__titulo">Cuentas</h1>
        <div class="plan-filtros">
            <button type="button" class="btn btn-sm btn-app-primary" data-ventana-plantilla="cuenta-nueva"
                    data-ventana-en="ventana-cuenta" data-ventana-titulo="Nueva cuenta">+ Agregar cuenta</button>
        </div>
    </header>

    <?php if ($mensaje !== ''): ?><div class="alert alert-success cabina__aviso" role="status"><?= e_cuentas($mensaje) ?></div><?php endif; ?>
    <?php if ($error !== '' && $borrador === null): ?><div class="alert alert-danger cabina__aviso" role="alert"><?= e_cuentas($error) ?></div><?php endif; ?>

    <div class="cuentas">
        <?php foreach ($por_tipo as $tipo => $cuentas): ?>
            <section class="modulo" aria-label="<?= e_cuentas($tipo) ?>">
                <header class="modulo__cabeza">
                    <h2 class="modulo__titulo"><?= e_cuentas($tipo) ?></h2>
                    <span class="modulo__nota"><?= count($cuentas) ?></span>
                </header>
                <div class="modulo__cuerpo">
                    <?php if ($cuentas === []): ?><p class="modulo__vacio">Sin cuentas de este tipo. Agrégalas con «+ Agregar cuenta».</p><?php endif; ?>
                    <?php foreach ($cuentas as $cuenta): $con_enlace = preg_match('#^https?://#i', $cuenta['url']) === 1; ?>
                        <article class="cuenta">
                            <div class="cuenta__datos">
                                <h3 class="cuenta__portal"><?= e_cuentas($cuenta['portal']) ?></h3>
                                <p class="cuenta__usuario"><?= $cuenta['usuario'] !== '' ? e_cuentas($cuenta['usuario']) : 'Sin usuario' ?></p>
                                <?php if ($cuenta['notas'] !== ''): ?><p class="cuenta__notas"><?= e_cuentas($cuenta['notas']) ?></p><?php endif; ?>
                            </div>
                            <div class="cuenta__acciones">
                                <?php if ($cuenta['usuario'] !== ''): ?><button type="button" class="btn btn-sm btn-app-ghost" data-copiar="<?= e_cuentas($cuenta['usuario']) ?>">Copiar usuario</button><?php endif; ?>
                                <?php if ($cuenta['clave'] !== ''): ?><button type="button" class="btn btn-sm btn-app-ghost" data-copiar="<?= e_cuentas($cuenta['clave']) ?>">Copiar clave</button><?php endif; ?>
                                <button type="button" class="btn btn-sm btn-app-ghost" data-ventana-plantilla="cuenta-<?= e_cuentas($cuenta['id']) ?>"
                                        data-ventana-en="ventana-cuenta" data-ventana-titulo="<?= e_cuentas($cuenta['portal']) ?>">Ver y editar</button>
                                <?php if ($con_enlace): ?><a class="btn btn-sm btn-app-primary" href="<?= e_cuentas($cuenta['url']) ?>" target="_blank" rel="noopener noreferrer">Abrir ↗</a><?php endif; ?>
                            </div>
                            <template id="cuenta-<?= e_cuentas($cuenta['id']) ?>"><?= formulario_cuenta_html($cuenta, $_SESSION['token_cuentas']) ?></template>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
</div>

<template id="cuenta-nueva"><?= formulario_cuenta_html([], $_SESSION['token_cuentas']) ?></template>

<!-- Ventana: ver, editar o agregar una cuenta. Vuelve abierta si hubo un error. -->
<aside class="drawer<?= $borrador !== null ? ' drawer--abierto' : '' ?>" id="ventana-cuenta" aria-hidden="<?= $borrador !== null ? 'false' : 'true' ?>">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel" role="dialog" aria-modal="true" aria-labelledby="ventana-cuenta-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-cuenta-titulo" data-ventana-titulo>Cuenta</h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo" data-ventana-cuerpo>
            <?php if ($borrador !== null): ?>
                <div class="alert alert-danger" role="alert"><?= e_cuentas($error) ?></div>
                <?= formulario_cuenta_html($borrador, $_SESSION['token_cuentas']) ?>
            <?php endif; ?>
        </div>
    </section>
</aside>

<script>
// Copiar con un clic; el botón confirma y vuelve a su texto.
document.addEventListener('click', function (evento) {
    var boton = evento.target.closest('[data-copiar]');
    if (!boton || boton.dataset.texto) { return; }
    boton.dataset.texto = boton.textContent;
    var avisar = function (texto) {
        boton.textContent = texto;
        setTimeout(function () { boton.textContent = boton.dataset.texto; delete boton.dataset.texto; }, 1500);
    };
    var valor = boton.dataset.copiar;
    var respaldo = function () { avisar(copiarClasico(valor) ? 'Copiado' : 'No se pudo copiar'); };
    if (!navigator.clipboard) { respaldo(); return; }
    navigator.clipboard.writeText(valor).then(function () { avisar('Copiado'); }, respaldo);
});

// Respaldo para navegadores que bloquean navigator.clipboard.
function copiarClasico(valor) {
    var campo = document.createElement('textarea');
    campo.value = valor;
    campo.style.position = 'fixed';
    campo.style.opacity = '0';
    document.body.appendChild(campo);
    campo.select();
    var listo = document.execCommand('copy');
    campo.remove();
    return listo;
}
</script>

<?php require_once __DIR__ . '/_footer.php'; ?>
