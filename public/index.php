<?php
/**
 * public/index.php
 * Dashboard principal del Gestor de Postulaciones.
 *
 * CU-002: Visualizar Dashboard
 * CU-003: Buscar postulaciones
 * CU-004: Filtrar postulaciones
 *
 * (docs/04_casos_uso.md)
 *
 * Soporta peticiones AJAX para búsqueda sin recargar la página:
 *   ?ajax=1&busqueda=...&estado=...&plataforma=...
 *   Devuelve solo el HTML de la tabla, sin el resto de la página.
 *
 * ¿Por qué AJAX?
 * Al escribir en el buscador, antes la página se recargaba completa,
 * lo que hacía perder el foco del input. Con fetch() solo se actualiza
 * el contenedor #resultados, manteniendo el cursor donde el usuario
 * está escribiendo.
 */

require_once __DIR__ . '/../app/postulacion.php';
require_once __DIR__ . '/../app/seguimiento.php';
require_once __DIR__ . '/../app/ficha_puesto.php';
require_once __DIR__ . '/../app/chequeo.php';

$criterios = [
    'busqueda' => $_GET['busqueda'] ?? '',
    // Sin parámetro "estado" en la URL → filtro por defecto "Postulado"
    'estado' => array_key_exists('estado', $_GET) ? ($_GET['estado'] ?? '') : 'Postulado',
    'empresa' => $_GET['empresa'] ?? '',
    'plataforma' => $_GET['plataforma'] ?? '',
    'prioridad' => $_GET['prioridad'] ?? '',
    'marca' => $_GET['marca'] ?? '',
];

$metricas = obtener_metricas();
$postulaciones = buscar_postulaciones($criterios);
$por_plataforma_filtrado = contar_por_plataforma($postulaciones);
$plataformas = obtener_plataformas();

// ─── Modo AJAX ─────────────────────────────────────────────────────────
// Si la petición incluye ?ajax=1, significa que vino de JavaScript (fetch).
// En ese caso solo devolvemos el HTML de la tabla de resultados,
// sin _header.php, _footer.php, métricas, ni formulario.
// Esto permite que el JS reemplace solo el contenido del <div id="resultados">
// sin perder el foco del input.
if (!empty($_GET['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');
    ob_start();
    resultados_html($postulaciones, $criterios);
    $html_resultados = ob_get_clean();
    ob_start();
    plataforma_html($por_plataforma_filtrado);
    $html_plataforma = ob_get_clean();
    echo json_encode([
        'resultados' => $html_resultados,
        'plataforma' => $html_plataforma,
    ]);
    return; // ← importante: detener la ejecución aquí, no renderizar el resto
}

// ─── Modo normal: página completa ──────────────────────────────────────
require_once __DIR__ . '/../app/recordatorio.php';

// Aviso de recordatorios: vencidos sin marcar y los que caen dentro del horizonte.
// Se calcula al leer; no hay columna de estado (DEC-008).
$recordatorios_atencion = obtener_recordatorios_proximos();

// ─── Panel de foco: prioridades y actividad reciente ───────────────────
// Se arma solo en la página completa, nunca en modo AJAX (ese bloque sale
// antes). "Prioritarias" son las de prioridad Ideal o Alta, ordenadas por la última
// actualización (obtener_todas() ya ordena así) y recortadas a cinco para que
// el panel no crezca sin control. "Con actividad" muestra el último
// movimiento de cada empresa + puesto con historial (DEC-009).
$prioritarias_foco = array_values(array_filter(
    buscar_postulaciones(['estado' => 'Postulado']), // Sin vencidas (DEC-037).
    fn($p) => in_array(($p['prioridad'] ?? 'Normal'), ['Ideal', 'Alta'], true)
));
// Las cerradas no son prioridad: ya no requieren acción (DEC-011).
$situaciones_foco = situaciones_postulaciones($prioritarias_foco);
$prioritarias_foco = array_values(array_filter(
    $prioritarias_foco,
    fn($p) => !postulacion_cerrada($p, $situaciones_foco[$p['id']]['situacion'] ?? '')
));
$prioritarias_foco = array_slice(ordenar_por_importancia($prioritarias_foco, $situaciones_foco), 0, 5);
$estados_foco = array_column(obtener_todas(), 'estado_real', 'id');
$actividad_foco = array_slice(array_values(array_filter(
    ultimos_seguimientos_por_origen(PHP_INT_MAX),
    fn($n) => !negociacion_vencida($n, $estados_foco)
)), 0, 5);
// Todas las negociaciones: cada una tiene su ventana de historial, que se abre
// desde "Con actividad" o encima del detalle de una postulación (DEC-027).
$negociaciones_todas = obtener_negociaciones();
$con_ficha_foco = ids_postulaciones_con_ficha();

$mensaje = $_GET['mensaje'] ?? null;
$tipo_mensaje = $_GET['tipo'] ?? 'success';

$titulo = 'Dashboard';
$clase_cuerpo = 'pagina-cabina';
require_once __DIR__ . '/_header.php';
?>

<?php
// Cabina (DEC-027). Un dashboard es para ver el estado de la búsqueda de un
// vistazo: métricas, prioridades, actividad, recordatorios y plataformas están
// TODOS a la vista a la vez, sin scroll de página. Debajo, las postulaciones con
// sus filtros; solo esa lista se desplaza dentro de su marco. Las ventanas
// flotantes se usan para profundizar en un elemento (detalle, historial), nunca
// para esconder lo que justifica la página.
$cantidad_atencion = count($recordatorios_atencion);
?>
<div class="cabina">
    <header class="cabina__barra">
        <h1 class="cabina__titulo">Dashboard</h1>
        <nav class="cabina__metricas" aria-label="Atajos por estado">
            <a href="/index.php?estado=" class="metrica-card metrica-card--total <?= $criterios['estado'] === '' ? 'metrica-card--activa' : '' ?>">
                <span class="metrica-card__valor"><?= $metricas['total'] ?></span>
                <span class="metrica-card__etiqueta">Total</span>
            </a>
            <a href="/index.php" class="metrica-card metrica-card--activas <?= $criterios['estado'] === 'Postulado' && ($criterios['prioridad'] ?? '') === '' ? 'metrica-card--activa' : '' ?>">
                <span class="metrica-card__valor"><?= $metricas['activas'] ?></span>
                <span class="metrica-card__etiqueta">Activas</span>
            </a>
            <a href="/index.php?estado=Vencido" class="metrica-card metrica-card--vencidas <?= $criterios['estado'] === 'Vencido' ? 'metrica-card--activa' : '' ?>">
                <span class="metrica-card__valor"><?= $metricas['vencidas'] ?></span>
                <span class="metrica-card__etiqueta">Vencidas</span>
            </a>
            <a href="/index.php?estado=Rechazado" class="metrica-card metrica-card--rechazadas <?= $criterios['estado'] === 'Rechazado' ? 'metrica-card--activa' : '' ?>">
                <span class="metrica-card__valor"><?= $metricas['rechazadas'] ?></span>
                <span class="metrica-card__etiqueta">Rechazadas</span>
            </a>
            <a href="/index.php?estado=Postulado&prioridad=Prioritarias" class="metrica-card metrica-card--prioritarias <?= in_array($criterios['prioridad'], ['Prioritarias', 'Ideal', 'Alta'], true) ? 'metrica-card--activa' : '' ?>">
                <span class="metrica-card__valor"><?= $metricas['prioritarias'] ?></span>
                <span class="metrica-card__etiqueta">Prioritarias</span>
            </a>
        </nav>
    </header>

    <?php if ($mensaje): ?>
        <div class="alert alert-<?= htmlspecialchars($tipo_mensaje) ?> alert-dismissible fade show cabina__aviso" role="alert">
            <?= htmlspecialchars($mensaje) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Módulos de vista rápida: siempre visibles -->
    <div class="cabina__modulos">
        <section class="modulo" aria-labelledby="mod-prioritarias">
            <header class="modulo__cabeza">
                <h2 class="modulo__titulo" id="mod-prioritarias">Prioritarias</h2>
                <a class="modulo__enlace" href="/index.php?estado=Postulado&prioridad=Prioritarias">Ver todas</a>
            </header>
            <div class="modulo__cuerpo">
                <?php if (empty($prioritarias_foco)): ?>
                    <p class="modulo__vacio">Sin prioridades abiertas</p>
                <?php else: ?>
                    <ul class="mini-lista">
                        <?php foreach ($prioritarias_foco as $p): ?>
                            <li>
                                <button type="button" class="mini-item mini-item--<?= strtolower((string) ($p['prioridad'] ?? 'normal')) ?>"
                                        data-ventana-plantilla="detalle-foco-<?= (int) $p['id'] ?>"
                                        data-ventana-en="ventana-postulacion"
                                        data-ventana-titulo="<?= htmlspecialchars((string) $p['empresa'], ENT_QUOTES, 'UTF-8') ?>">
                                    <span class="mini-item__linea">
                                        <span class="mini-item__principal"><?= htmlspecialchars((string) $p['empresa']) ?></span>
                                        <?= vigencia_badge_html($p) ?>
                                    </span>
                                    <span class="mini-item__secundaria"><?= htmlspecialchars((string) $p['puesto']) ?></span>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>

        <section class="modulo" aria-labelledby="mod-actividad">
            <header class="modulo__cabeza">
                <h2 class="modulo__titulo" id="mod-actividad">Con actividad</h2>
                <a class="modulo__enlace" href="/negociaciones.php">Negociaciones</a>
            </header>
            <div class="modulo__cuerpo">
                <?php if (empty($actividad_foco)): ?>
                    <p class="modulo__vacio">Sin actividad registrada</p>
                <?php else: ?>
                    <ul class="mini-lista">
                        <?php foreach ($actividad_foco as $negociacion): $ultimo = $negociacion['ultimo']; ?>
                            <li>
                                <button type="button" class="mini-item"
                                        data-ventana-plantilla="<?= id_plantilla_negociacion((string) $negociacion['clave']) ?>"
                                        data-ventana-en="ventana-negociacion"
                                        data-ventana-titulo="<?= htmlspecialchars((string) $negociacion['empresa'], ENT_QUOTES, 'UTF-8') ?>">
                                    <span class="mini-item__linea">
                                        <span class="mini-item__principal"><?= htmlspecialchars((string) $negociacion['empresa']) ?></span>
                                        <span class="mini-item__fecha"><?= htmlspecialchars(fecha_seguimiento((string) $ultimo['fecha'])) ?></span>
                                    </span>
                                    <span class="mini-item__linea">
                                        <?= badge_foco_html((string) $ultimo['tipo']) ?>
                                        <?= badge_foco_html((string) $ultimo['resultado']) ?>
                                    </span>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>

        <section class="modulo<?= $cantidad_atencion > 0 ? ' modulo--alerta' : '' ?>" aria-labelledby="mod-recordatorios">
            <header class="modulo__cabeza">
                <h2 class="modulo__titulo" id="mod-recordatorios">Recordatorios<?php if ($cantidad_atencion > 0): ?> <span class="modulo__cuenta"><?= $cantidad_atencion ?></span><?php endif; ?></h2>
                <a class="modulo__enlace" href="/recordatorios.php">Gestionar</a>
            </header>
            <div class="modulo__cuerpo">
                <?php if ($cantidad_atencion === 0): ?>
                    <p class="modulo__vacio">Nada pendiente en los próximos <?= (int) RECORDATORIO_HORIZONTE_DIAS ?> días</p>
                <?php else: ?>
                    <ul class="mini-lista">
                        <?php foreach ($recordatorios_atencion as $recordatorio):
                            // Sin el año cuando es el actual: "27 nov · 11:00" entra mejor.
                            $fecha_chip = formatear_fecha_corta((string) $recordatorio['fecha']);
                            $sufijo_anio = ' ' . date('Y');
                            if (str_ends_with($fecha_chip, $sufijo_anio)) {
                                $fecha_chip = rtrim(substr($fecha_chip, 0, -strlen($sufijo_anio)));
                            }
                            $vencido = (string) $recordatorio['fecha'] < date('Y-m-d');
                        ?>
                            <li class="mini-recordatorio<?= $vencido ? ' mini-recordatorio--vencido' : '' ?>">
                                <span class="mini-recordatorio__fecha"><?= htmlspecialchars($fecha_chip) ?><?php if (!empty($recordatorio['hora'])): ?> · <?= htmlspecialchars(substr((string) $recordatorio['hora'], 0, 5)) ?><?php endif; ?></span>
                                <span class="mini-recordatorio__texto"><?= htmlspecialchars($recordatorio['titulo']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>

        <section class="modulo" aria-labelledby="mod-plataformas">
            <header class="modulo__cabeza">
                <h2 class="modulo__titulo" id="mod-plataformas">Por plataforma</h2>
                <span class="modulo__nota">según el filtro</span>
            </header>
            <div class="modulo__cuerpo" id="por-plataforma">
                <?php plataforma_html($por_plataforma_filtrado); ?>
            </div>
        </section>
    </div>

    <!-- Postulaciones: filtros + lista. Lo único que se desplaza. -->
    <section class="modulo cabina__postulaciones" aria-label="Postulaciones">
        <form method="GET" class="cabina__filtros" id="filtros">
            <h2 class="modulo__titulo">Postulaciones</h2>
            <label for="busqueda" class="visually-hidden">Buscar</label>
            <input type="text" class="form-control form-control-sm cabina__buscar" id="busqueda" name="busqueda"
                   value="<?= htmlspecialchars($criterios['busqueda']) ?>"
                   placeholder="Buscar empresa, puesto o plataforma…" autocomplete="off">

            <label for="estado" class="visually-hidden">Estado</label>
            <select class="form-select form-select-sm" id="estado" name="estado">
                <option value="" <?= $criterios['estado'] === '' ? 'selected' : '' ?>>Estado: todos</option>
                <option value="Postulado" <?= $criterios['estado'] === 'Postulado' ? 'selected' : '' ?>>Postulado</option>
                <option value="Vencido" <?= $criterios['estado'] === 'Vencido' ? 'selected' : '' ?>>Vencido</option>
                <option value="Rechazado" <?= $criterios['estado'] === 'Rechazado' ? 'selected' : '' ?>>Rechazado</option>
            </select>

            <label for="plataforma" class="visually-hidden">Plataforma</label>
            <select class="form-select form-select-sm" id="plataforma" name="plataforma">
                <option value="">Plataforma: todas</option>
                <?php foreach ($plataformas as $p): ?>
                    <option value="<?= htmlspecialchars($p) ?>" <?= $criterios['plataforma'] === $p ? 'selected' : '' ?>><?= htmlspecialchars($p) ?></option>
                <?php endforeach; ?>
            </select>

            <label for="prioridad" class="visually-hidden">Prioridad</label>
            <select class="form-select form-select-sm" id="prioridad" name="prioridad">
                <option value="">Prioridad: todas</option>
                <option value="Prioritarias" <?= $criterios['prioridad'] === 'Prioritarias' ? 'selected' : '' ?>>Prioritarias (Ideal + Alta)</option>
                <?php foreach (obtener_prioridades() as $prioridad): ?>
                    <option value="<?= htmlspecialchars($prioridad) ?>" <?= $criterios['prioridad'] === $prioridad ? 'selected' : '' ?>><?= htmlspecialchars($prioridad) ?></option>
                <?php endforeach; ?>
            </select>

            <label for="marca" class="visually-hidden">Marca</label>
            <select class="form-select form-select-sm" id="marca" name="marca">
                <option value="">Marca: todas</option>
                <?php foreach (obtener_marcas_ti() as $clave => $etiqueta): ?>
                    <option value="<?= htmlspecialchars($clave) ?>" <?= $criterios['marca'] === $clave ? 'selected' : '' ?>><?= htmlspecialchars($etiqueta) ?></option>
                <?php endforeach; ?>
            </select>

            <a href="/index.php" class="btn btn-sm btn-app-ghost">Limpiar</a>
            <div class="filtros-activos" id="filtros-activos" aria-live="polite"></div>
        </form>

        <div id="resultados" class="cabina__lista resultados-panel" aria-live="polite">
            <?php resultados_html($postulaciones, $criterios); ?>
        </div>
    </section>
</div>

<?php // Plantillas de profundización: no ocupan espacio; la ventana las clona al abrir. ?>
<div hidden>
    <?php foreach ($prioritarias_foco as $p): ?>
        <?= plantilla_postulacion_html($p, $situaciones_foco[$p['id']] ?? null, !empty($con_ficha_foco[(int) $p['id']]), 'detalle-foco-' . (int) $p['id'], ids_con_negociacion($negociaciones_todas)) ?>
    <?php endforeach; ?>
    <?php foreach ($negociaciones_todas as $negociacion): ?>
        <?= plantilla_negociacion_html($negociacion) ?>
    <?php endforeach; ?>
</div>

<!-- Ventana: detalle de una postulación -->
<aside class="drawer" id="ventana-postulacion" aria-hidden="true">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel" role="dialog" aria-modal="true" aria-labelledby="ventana-postulacion-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-postulacion-titulo" data-ventana-titulo>Postulación</h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo" data-ventana-cuerpo></div>
    </section>
</aside>

<!-- Ventana: historial de una negociación (puede abrirse encima de la anterior) -->
<aside class="drawer" id="ventana-negociacion" aria-hidden="true">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel" role="dialog" aria-modal="true" aria-labelledby="ventana-negociacion-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-negociacion-titulo" data-ventana-titulo>Negociación</h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo" data-ventana-cuerpo></div>
    </section>
</aside>

<script>
/**
 * Búsqueda dinámica con AJAX (fetch).
 *
 * ¿Por qué no usar el <form> directamente?
 * Si usáramos form.submit(), el navegador recargaría la página
 * y el input perdería el foco. Con fetch() obtenemos los datos
 * en segundo plano y solo reemplazamos la tabla.
 *
 * ¿Por qué separar el JS del HTML?
 * Antes los eventos estaban como onclick/oninput en las etiquetas HTML.
 * Al separarlos en un bloque <script>, el código es más fácil de
 * mantener y de entender.
 */
document.addEventListener('DOMContentLoaded', function () {
    const busqueda = document.getElementById('busqueda');
    const estado   = document.getElementById('estado');
    const plataforma = document.getElementById('plataforma');
    const prioridad = document.getElementById('prioridad');
    const marca = document.getElementById('marca');
    const filtrosActivos = document.getElementById('filtros-activos');

    function actualizarChips() {
        if (!filtrosActivos) return;
        filtrosActivos.innerHTML = '';

        if (busqueda.value.trim()) {
            filtrosActivos.appendChild(crearChip('Búsqueda: ' + busqueda.value.trim(), function () {
                busqueda.value = '';
                filtrar();
            }));
        }
        if (estado.value) {
            filtrosActivos.appendChild(crearChip('Estado: ' + estado.value, function () {
                estado.value = '';
                filtrar();
            }));
        }
        if (plataforma.value) {
            filtrosActivos.appendChild(crearChip('Plataforma: ' + plataforma.value, function () {
                plataforma.value = '';
                filtrar();
            }));
        }
        if (prioridad.value) {
            filtrosActivos.appendChild(crearChip('Prioridad: ' + prioridad.value, function () {
                prioridad.value = '';
                filtrar();
            }));
        }
        if (marca.value) {
            const etiquetaMarca = marca.options[marca.selectedIndex].text.trim();
            filtrosActivos.appendChild(crearChip(etiquetaMarca, function () {
                marca.value = '';
                filtrar();
            }));
        }
    }

    function crearChip(texto, alQuitar) {
        const chip = document.createElement('span');
        chip.className = 'filtro-chip';
        chip.textContent = texto + ' ';

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.setAttribute('aria-label', 'Quitar filtro');
        btn.textContent = '×';
        btn.addEventListener('click', alQuitar);
        chip.appendChild(btn);

        return chip;
    }

    function filtrar() {
        const params = new URLSearchParams();
        params.set('ajax', '1');
        if (busqueda.value) params.set('busqueda', busqueda.value);
        params.set('estado', estado.value);
        if (plataforma.value) params.set('plataforma', plataforma.value);
        if (prioridad.value) params.set('prioridad', prioridad.value);
        if (marca.value) params.set('marca', marca.value);

        const url = 'index.php?' + params.toString();
        const resultados = document.getElementById('resultados');
        const porPlataforma = document.getElementById('por-plataforma');
        const contenedorPorPlataforma = document.getElementById('contenedor-por-plataforma');

        resultados.classList.add('resultados-panel--cargando');
        actualizarChips();

        fetch(url)
            .then(r => r.json())
            .then(data => {
                resultados.innerHTML = data.resultados;
                if (porPlataforma) {
                    porPlataforma.innerHTML = data.plataforma;
                }
                if (contenedorPorPlataforma) {
                    contenedorPorPlataforma.style.display = data.plataforma.trim() ? '' : 'none';
                }
            })
            .finally(function () {
                resultados.classList.remove('resultados-panel--cargando');
            });
    }

    actualizarChips();

    // ─── Buscador: debounce de 400ms ──────────────────────────────────
    // ¿Por qué debounce?
    // Si ejecutáramos filtrar() en cada tecla, haríamos una petición
    // por cada carácter escrito (ej: "Micro" → 5 peticiones).
    // Con debounce esperamos 400ms después de que el usuario deje de
    // escribir para hacer una sola petición con el término completo.
    // clearTimeout() cancela el timer anterior si el usuario sigue
    // escribiendo, reiniciando la espera.
    busqueda.addEventListener('input', function () {
        clearTimeout(this._timer);
        const input = this;
        input._timer = setTimeout(function () {
            filtrar();
        }, 400);
    });

    // ─── Filtros: actualizar al cambiar la selección ──────────────────
    // A diferencia del input, los <select> solo cambian cuando el
    // usuario elige una opción, así que no necesitan debounce.
    estado.addEventListener('change', filtrar);
    if (marca) marca.addEventListener('change', filtrar);
    plataforma.addEventListener('change', filtrar);
    prioridad.addEventListener('change', filtrar);
});
</script>

<?php require_once __DIR__ . '/_footer.php'; ?>


<?php
// ─── Función auxiliar ───────────────────────────────────────────────────

/**
 * Renderiza el HTML de la lista de resultados (tabla o mensaje vacío).
 *
 * Separada como función para reutilizarla en dos contextos:
 *   1. Carga normal de la página (se llama al inicio, línea ~147)
 *   2. Respuesta AJAX (se llama desde el bloque "Modo AJAX", línea ~33)
 *
 * Esto evita duplicar el código de la tabla en dos lugares.
 *
 * @param array $postulaciones Lista de postulaciones (ya filtradas)
 * @param array $criterios     Filtros aplicados (para mostrar mensaje adecuado)
 */
function resultados_html(array $postulaciones, array $criterios): void {
    // Situación de respuesta calculada desde `seguimientos` (DEC-009) y orden por
    // importancia: abiertas primero por prioridad, cerradas al final (DEC-011).
    $situaciones = situaciones_postulaciones($postulaciones);
    $postulaciones = ordenar_por_importancia($postulaciones, $situaciones);
    $con_ficha = ids_postulaciones_con_ficha();
    $con_negociacion = ids_con_negociacion(obtener_negociaciones());

    if (empty($postulaciones)): ?>
        <div class="estado-vacio">
            <div class="estado-vacio__icono">◎</div>
            <?php if (!empty(array_filter($criterios))): ?>
                <p class="estado-vacio__titulo">Sin coincidencias</p>
                <p class="estado-vacio__texto">No se encontraron postulaciones con los filtros seleccionados.</p>
                <a href="index.php" class="btn btn-app-ghost">Limpiar filtros</a>
            <?php else: ?>
                <p class="estado-vacio__titulo">Aún no hay postulaciones</p>
                <p class="estado-vacio__texto">Registra tu primera postulación para empezar el seguimiento.</p>
                <a href="registrar.php" class="btn btn-app-primary">Registrar la primera</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="resultados-encabezado">
            <p class="resultados-encabezado__titulo">Resultados</p>
            <span class="resultados-encabezado__conteo"><?= count($postulaciones) ?> <?= count($postulaciones) === 1 ? 'postulación' : 'postulaciones' ?></span>
        </div>
        <div class="d-none d-md-block tabla-envoltorio">
            <table class="table table-hover tabla-postulaciones">
                <!-- Los anchos se declaran con <colgroup> (y no con nth-child)
                     para que afecten solo a esta tabla: vencidas.php comparte
                     .tabla-envoltorio con otras columnas. -->
                <colgroup>
                    <col class="columna-empresa">
                    <col class="columna-puesto">
                    <col class="columna-plataforma">
                    <col class="columna-fecha">
                    <col class="columna-estado">
                </colgroup>
                <thead class="table-dark">
                    <tr>
                        <th>Empresa</th>
                        <th>Puesto</th>
                        <th>Plataforma</th>
                        <th>Postulé el</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($postulaciones as $p): ?>
                        <?php
                            $situacion_fila = $situaciones[$p['id']]['situacion'] ?? '';
                            $fila_cerrada = postulacion_cerrada($p, $situacion_fila);
                        ?>
                        <?php /* La fila entera abre la ventana de detalle (DEC-027). */ ?>
                        <tr class="fila-ventana <?= $fila_cerrada ? 'fila-cerrada' : (($p['prioridad'] ?? 'Normal') === 'Ideal' ? 'fila-ideal' : (($p['prioridad'] ?? 'Normal') === 'Alta' ? 'fila-prioritaria' : '')) ?>"
                            tabindex="0" role="button"
                            data-ventana-plantilla="detalle-post-<?= (int) $p['id'] ?>"
                            data-ventana-en="ventana-postulacion"
                            data-ventana-titulo="<?= htmlspecialchars((string) $p['empresa'], ENT_QUOTES, 'UTF-8') ?>">
                            <td class="celda-prioridad"><?= prioridad_badge_html($p['prioridad'] ?? 'Normal') ?><?= badge_empresa_html($p['empresa']) ?></td>
                            <td><span class="celda-puesto" title="<?= htmlspecialchars($p['puesto']) ?>"><?= marcas_ti_badge_html($p) ?><?= htmlspecialchars($p['puesto']) ?></span></td>
                            <td><?= badge_plataforma_html($p['plataforma']) ?></td>
                            <td><span class="fecha-chip"><?= htmlspecialchars(formatear_fecha_hora($p['fecha_postulacion'])) ?></span></td>
                            <td>
                                <div class="estado-celda">
                                    <?= vigencia_badge_html($p) ?>
                                    <?php if (isset($situaciones[$p['id']])): ?>
                                        <?= situacion_badge_html($situaciones[$p['id']]) ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php // Detalle de cada fila: la ventana lo clona al abrir; no ocupa espacio en la página. ?>
        <div hidden>
            <?php foreach ($postulaciones as $p): ?>
                <?= plantilla_postulacion_html($p, $situaciones[$p['id']] ?? null, !empty($con_ficha[(int) $p['id']]), 'detalle-post-' . (int) $p['id'], $con_negociacion) ?>
            <?php endforeach; ?>
        </div>

        <div class="resultados-tarjetas d-md-none">
            <?php foreach ($postulaciones as $p): ?>
                <?php
                    $situacion_tarjeta = $situaciones[$p['id']]['situacion'] ?? '';
                    $tarjeta_cerrada = postulacion_cerrada($p, $situacion_tarjeta);
                ?>
                <article class="postulacion-card <?= $tarjeta_cerrada ? 'postulacion-card--cerrada' : (($p['prioridad'] ?? 'Normal') === 'Ideal' ? 'postulacion-card--ideal' : (($p['prioridad'] ?? 'Normal') === 'Alta' ? 'postulacion-card--prioritaria' : '')) ?>">
                    <div class="postulacion-card__encabezado">
                        <div class="postulacion-card__empresa"><?= badge_empresa_html($p['empresa']) ?><?= prioridad_badge_html($p['prioridad'] ?? 'Normal') ?></div>
                        <p class="postulacion-card__puesto"><?= marcas_ti_badge_html($p) ?><?= htmlspecialchars($p['puesto']) ?></p>
                    </div>

                    <div class="postulacion-card__datos">
                        <div class="postulacion-card__fila">
                            <span class="postulacion-card__etiqueta">Plataforma</span>
                            <span class="postulacion-card__valor"><?= badge_plataforma_html($p['plataforma']) ?></span>
                        </div>
                        <div class="postulacion-card__fila">
                            <span class="postulacion-card__etiqueta">URL</span>
                            <span class="postulacion-card__valor"><?= url_oferta_html($p['url_oferta'] ?? '') ?></span>
                        </div>
                        <div class="postulacion-card__fila">
                            <span class="postulacion-card__etiqueta">Postulé el</span>
                            <span class="postulacion-card__valor"><span class="fecha-chip"><?= htmlspecialchars(formatear_fecha_hora($p['fecha_postulacion'])) ?></span></span>
                        </div>
                        <div class="postulacion-card__fila">
                            <span class="postulacion-card__etiqueta">Estado</span>
                            <span class="postulacion-card__valor"><?= vigencia_badge_html($p) ?></span>
                        </div>
                        <?php if (isset($situaciones[$p['id']])): ?>
                            <div class="postulacion-card__fila">
                                <span class="postulacion-card__etiqueta">Respuesta</span>
                                <span class="postulacion-card__valor"><?= situacion_badge_html($situaciones[$p['id']]) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="postulacion-card__acciones">
                        <?php $tiene_ficha = !empty($con_ficha[(int) $p['id']]); ?>
                        <a href="ficha.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-action btn-action-ficha btn-action-text w-100 <?= $tiene_ficha ? 'btn-action-ficha--lista' : '' ?>">
                            <span aria-hidden="true">☰</span>
                            <span><?= $tiene_ficha ? 'Ficha lista' : 'Ficha' ?></span>
                        </a>
                        <a href="editar.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-action btn-action-edit btn-action-text w-100">
                            <span aria-hidden="true">✎</span>
                            <span>Editar</span>
                        </a>
                        <a href="eliminar.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-action btn-action-delete btn-action-text w-100">
                            <span aria-hidden="true">×</span>
                            <span>Eliminar</span>
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif;
}

/**
 * Mapa postulacion_id => clave de su negociación, para ofrecer el historial
 * encima del detalle de la postulación.
 */
function ids_con_negociacion(array $negociaciones): array {
    $mapa = [];
    foreach ($negociaciones as $n) {
        if ($n['postulacion_id'] !== null) {
            $mapa[(int) $n['postulacion_id']] = (string) $n['clave'];
        }
    }
    return $mapa;
}

/**
 * Veredicto del chequeo de empresa de una postulación, con las señales que
 * fallaron (DEC-032). Devuelve '' si no tiene chequeo: lo registran los agentes
 * y solo se muestra cuando aporta algo.
 */
function chequeo_detalle_html(int $postulacion_id): string {
    static $por_postulacion = null;
    if ($por_postulacion === null) {
        try {
            $por_postulacion = array_column(listar_chequeos(), null, 'postulacion_id');
        } catch (PDOException $e) {
            $por_postulacion = []; // La tabla es opcional: sin migrar, no hay chequeos.
        }
    }
    $chequeo = $por_postulacion[$postulacion_id] ?? null;
    if ($chequeo === null) {
        return '';
    }

    $veredictos = [
        'postular'  => ['Postular', 'completo'],
        'dudar'     => ['Dudar', 'parcial'],
        'puente'    => ['Solo como puente', 'parcial'],
        'descartar' => ['Descartar', 'error'],
    ];
    $fallas = [
        'planilla'         => 'no es planilla',
        'modalidad_real'   => 'la modalidad no es la anunciada',
        'sede_viable'      => 'la sede no te queda viable',
        'reputacion'       => 'mala reputación',
        'sin_quejas_plata' => 'quejas por pagos',
    ];
    [$texto, $clase] = $veredictos[$chequeo['veredicto']] ?? ['Sin veredicto', 'parcial'];
    $motivos = array_values(array_filter($fallas, fn($senal) => ($chequeo[$senal] ?? '') === 'no', ARRAY_FILTER_USE_KEY));

    return '<div><dt>Empresa</dt><dd><span class="estado-badge estado-badge--' . $clase . '">' . htmlspecialchars($texto) . '</span>'
        . ($motivos !== [] ? ' <span class="detalle-chequeo">' . htmlspecialchars(ucfirst(implode(', ', $motivos))) . '.</span>' : '')
        . '</dd></div>';
}

/**
 * Plantilla del detalle de una postulación (DEC-027): lo que no cabe en la fila
 * del dashboard. Se clona dentro de la ventana flotante al abrirla.
 */
function plantilla_postulacion_html(array $p, ?array $situacion, bool $tiene_ficha, string $id_plantilla, array $con_negociacion): string {
    $id = (int) $p['id'];
    ob_start(); ?>
    <template id="<?= htmlspecialchars($id_plantilla) ?>">
        <dl class="detalle-postulacion">
            <div><dt>Puesto</dt><dd><?= marcas_ti_badge_html($p) ?><?= htmlspecialchars((string) $p['puesto']) ?></dd></div>
            <div><dt>Prioridad</dt><dd><?= prioridad_badge_html($p['prioridad'] ?? 'Normal') ?></dd></div>
            <div><dt>Estado</dt><dd><div class="estado-celda"><?= estado_badge_html((string) $p['estado_real']) ?><?php if ($situacion !== null): ?><?= situacion_badge_html($situacion) ?><?php endif; ?></div></dd></div>
            <?php $vence = fecha_vencimiento($p); if ($vence !== null && $p['estado'] === 'Postulado'): ?>
                <div><dt><?= $p['estado_real'] === 'Vencido' ? 'Venció el' : 'Vence el' ?></dt><dd><span class="fecha-chip"><?= htmlspecialchars(formatear_fecha_hora($vence->format('Y-m-d H:i'))) ?></span></dd></div>
            <?php endif; ?>
            <div><dt>Plataforma</dt><dd><?= badge_plataforma_html((string) $p['plataforma']) ?></dd></div>
            <div><dt>Oferta</dt><dd><?= url_oferta_html($p['url_oferta'] ?? '') ?></dd></div>
            <div><dt>Postulé el</dt><dd><span class="fecha-chip"><?= htmlspecialchars(formatear_fecha_hora((string) $p['fecha_postulacion'])) ?></span></dd></div>
            <?= chequeo_detalle_html($id) ?>
        </dl>
        <div class="detalle-postulacion__acciones">
            <?php if (isset($con_negociacion[$id])): ?>
                <button type="button" class="btn btn-sm btn-app-ghost"
                        data-ventana-plantilla="<?= id_plantilla_negociacion($con_negociacion[$id]) ?>"
                        data-ventana-en="ventana-negociacion"
                        data-ventana-titulo="<?= htmlspecialchars((string) $p['empresa'], ENT_QUOTES, 'UTF-8') ?>">⇄ Negociación</button>
            <?php endif; ?>
            <?php if ($p['estado'] === 'Postulado'): ?>
                <a href="negociaciones.php?registrar=<?= $id ?>" class="btn btn-sm btn-app-ghost">+ Movimiento</a>
            <?php endif; ?>
            <?php if (in_array(($p['prioridad'] ?? 'Normal'), ['Ideal', 'Alta'], true)): ?>
                <a href="about.php?id=<?= $id ?>" class="btn btn-sm btn-app-ghost">About</a>
            <?php endif; ?>
            <a href="ficha.php?id=<?= $id ?>" class="btn btn-sm btn-app-ghost"><?= $tiene_ficha ? '☰ Ficha lista' : '☰ Preparar ficha' ?></a>
            <a href="editar.php?id=<?= $id ?>" class="btn btn-sm btn-app-primary">✎ Editar</a>
            <a href="eliminar.php?id=<?= $id ?>" class="btn btn-sm btn-outline-danger">× Eliminar</a>
        </div>
    </template>
    <?php
    return (string) ob_get_clean();
}

/**
 * Plantilla del historial completo de una negociación, del más reciente al
 * más antiguo. Es la profundización de "Con actividad".
 */
function plantilla_negociacion_html(array $negociacion): string {
    $puesto = trim((string) $negociacion['puesto']);
    ob_start(); ?>
    <template id="<?= id_plantilla_negociacion((string) $negociacion['clave']) ?>">
        <?php if ($puesto !== ''): ?>
            <p class="detalle-negociacion__puesto"><?= htmlspecialchars($puesto) ?></p>
        <?php endif; ?>
        <?= linea_tiempo_negociacion_html($negociacion['entradas']) ?>
        <a class="btn btn-sm btn-app-ghost" href="negociaciones.php?abrir=<?= id_plantilla_negociacion((string) $negociacion['clave']) ?>">Registrar avance</a>
    </template>
    <?php
    return (string) ob_get_clean();
}

/**
 * Renderiza el listado de postulaciones agrupadas por plataforma.
 *
 * @param array $por_plataforma Mapa plataforma => cantidad
 */
function plataforma_html(array $por_plataforma): void {
    if (empty($por_plataforma)) {
        return;
    }

    $maximo = max($por_plataforma);
    ?>
    <ul class="list-group list-group-flush plataforma-lista">
        <?php foreach ($por_plataforma as $plataforma => $cantidad):
            $ancho = $maximo > 0 ? (int) round(($cantidad / $maximo) * 100) : 0;
        ?>
            <li class="list-group-item plataforma-item">
                <div class="plataforma-item__fila">
                    <?= badge_plataforma_html($plataforma) ?>
                    <span class="plataforma-item__cantidad"><?= $cantidad ?></span>
                </div>
                <div class="plataforma-item__barra"><span style="width: <?= $ancho ?>%"></span></div>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
}

/**
 * Renderiza un enlace a la oferta o un guion si no hay URL.
 *
 * @param string|null $url URL de la oferta
 * @return string HTML seguro
 */
function url_oferta_html(?string $url): string {
    $url = trim((string) $url);
    if ($url === '') {
        return '<span class="text-muted">—</span>';
    }

    // El espacio duro mantiene la flecha pegada a "oferta": si la columna es
    // muy angosta el enlace baja de línea completo ("Ver" / "oferta ↗") y
    // nunca queda una flecha huérfana sola en la segunda línea.
    return '<a class="enlace-oferta" href="' . htmlspecialchars($url) . '" target="_blank" rel="noopener noreferrer">Ver oferta&nbsp;↗</a>';
}

/**
 * Renderiza un badge visual para el estado real de la postulación.
 *
 * @param string $estado Estado real calculado
 * @return string HTML seguro del badge
 */
function estado_badge_html(string $estado): string {
    $clase = match ($estado) {
        'Postulado' => 'estado-badge--postulado',
        'Vencido' => 'estado-badge--vencido',
        'Rechazado' => 'estado-badge--rechazado',
        default => '',
    };

    return '<span class="estado-badge ' . $clase . '">' . htmlspecialchars($estado) . '</span>';
}

/**
 * Estado para las listas: una activa dice cuándo vence, porque la fecha en que
 * se postuló no lo explica (DEC-040). Las demás muestran su estado.
 */
function vigencia_badge_html(array $p): string {
    $vence = $p['estado_real'] === 'Postulado' ? fecha_vencimiento($p) : null;
    if ($vence === null) {
        return estado_badge_html((string) $p['estado_real']);
    }

    return '<span class="estado-badge estado-badge--' . (por_vencer($vence) ? 'rechazado' : 'postulado') . '"'
        . ' title="Postulado · vence el ' . $vence->format('d/m/Y H:i') . '">' . ucfirst(texto_vence($vence)) . '</span>';
}

/**
 * Renderiza un badge visual para plataforma.
 *
 * @param string $plataforma Nombre de plataforma
 * @return string HTML seguro del badge
 */
function badge_plataforma_html(string $plataforma): string {
    $color = obtener_color_plataforma($plataforma);
    // El texto se mantiene neutro y el color queda en un punto: así la
    // plataforma sigue siendo reconocible de un vistazo sin competir con la
    // prioridad, que es la única señal fuerte de la fila (DEC-007).
    // El nombre completo vive en el atributo title: dentro de la tabla la
    // columna es angosta y el texto se recorta con puntos suspensivos, así
    // que el badge nunca se derrama sobre la columna siguiente.
    return '<span class="plataforma-badge plataforma-badge--' . htmlspecialchars($color) . '"'
        . ' title="' . htmlspecialchars($plataforma) . '">'
        . '<span class="plataforma-badge__texto">' . htmlspecialchars($plataforma) . '</span>'
        . '</span>';
}
