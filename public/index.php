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

$criterios = [
    'busqueda' => $_GET['busqueda'] ?? '',
    // Sin parámetro "estado" en la URL → filtro por defecto "Postulado"
    'estado' => array_key_exists('estado', $_GET) ? ($_GET['estado'] ?? '') : 'Postulado',
    'empresa' => $_GET['empresa'] ?? '',
    'plataforma' => $_GET['plataforma'] ?? '',
    'prioridad' => $_GET['prioridad'] ?? '',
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
$mensaje = $_GET['mensaje'] ?? null;
$tipo_mensaje = $_GET['tipo'] ?? 'success';

$titulo = 'Dashboard';
require_once __DIR__ . '/_header.php';
?>

<?php if ($mensaje): ?>
    <div class="alert alert-<?= htmlspecialchars($tipo_mensaje) ?> alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($mensaje) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<header class="page-header">
    <div>
        <h1 class="page-header__titulo">Dashboard</h1>
        <p class="page-header__subtitulo">Seguimiento de tus postulaciones laborales en un solo lugar.</p>
    </div>
    <a href="/registrar.php" class="btn btn-app-primary d-none d-md-inline-flex">+ Nueva postulación</a>
</header>

<!-- Tarjetas de métricas (clicables como atajos de filtro) -->
<div class="metricas-grid">
    <a href="/index.php?estado=" class="metrica-card metrica-card--total <?= $criterios['estado'] === '' ? 'metrica-card--activa' : '' ?>">
        <span class="metrica-card__valor"><?= $metricas['total'] ?></span>
        <span class="metrica-card__etiqueta">Total</span>
    </a>
    <a href="/index.php" class="metrica-card metrica-card--activas <?= $criterios['estado'] === 'Postulado' ? 'metrica-card--activa' : '' ?>">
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
    <a href="/index.php?estado=&prioridad=Alta" class="metrica-card metrica-card--prioritarias <?= $criterios['prioridad'] === 'Alta' ? 'metrica-card--activa' : '' ?>">
        <span class="metrica-card__valor"><?= $metricas['prioritarias'] ?></span>
        <span class="metrica-card__etiqueta">Prioritarias</span>
    </a>
</div>

<div class="dashboard-layout">
    <div class="dashboard-layout__principal">
        <!-- Formulario de búsqueda y filtros -->
        <div class="panel panel-filtros">
            <div class="panel__encabezado">
                <p class="panel__titulo">Buscar y filtrar</p>
            </div>
            <div class="panel__cuerpo">
                <form method="GET" class="row g-3 align-items-end" id="filtros">
                    <div class="col-md-3">
                        <label for="busqueda" class="form-label">Buscar</label>
                        <div class="busqueda-wrap">
                            <input type="text" class="form-control" id="busqueda" name="busqueda"
                                   value="<?= htmlspecialchars($criterios['busqueda']) ?>"
                                   placeholder="Empresa, puesto o plataforma..."
                                   autocomplete="off">
                        </div>
                    </div>
                    <div class="col-md-2">
                        <label for="estado" class="form-label">Estado</label>
                        <select class="form-select" id="estado" name="estado">
                            <option value="" <?= $criterios['estado'] === '' ? 'selected' : '' ?>>Todos</option>
                            <option value="Postulado" <?= $criterios['estado'] === 'Postulado' ? 'selected' : '' ?>>Postulado</option>
                            <option value="Vencido" <?= $criterios['estado'] === 'Vencido' ? 'selected' : '' ?>>Vencido</option>
                            <option value="Rechazado" <?= $criterios['estado'] === 'Rechazado' ? 'selected' : '' ?>>Rechazado</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="plataforma" class="form-label">Plataforma</label>
                        <select class="form-select" id="plataforma" name="plataforma">
                            <option value="">Todas</option>
                            <?php foreach ($plataformas as $p): ?>
                                <option value="<?= htmlspecialchars($p) ?>" <?= $criterios['plataforma'] === $p ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($p) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label for="prioridad" class="form-label">Prioridad</label>
                        <select class="form-select" id="prioridad" name="prioridad">
                            <option value="">Todas</option>
                            <?php foreach (obtener_prioridades() as $prioridad): ?>
                                <option value="<?= htmlspecialchars($prioridad) ?>" <?= $criterios['prioridad'] === $prioridad ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($prioridad) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <a href="/index.php" class="btn btn-app-ghost w-100">Limpiar</a>
                    </div>
                </form>
                <div class="filtros-activos" id="filtros-activos" aria-live="polite"></div>
            </div>
        </div>

        <div id="resultados" class="resultados-panel" aria-live="polite">
            <?php resultados_html($postulaciones, $criterios); ?>
        </div>
    </div>

    <aside class="dashboard-layout__sidebar" id="contenedor-por-plataforma" <?= empty($por_plataforma_filtrado) ? 'style="display:none"' : '' ?>>
        <div class="panel">
            <div class="panel__encabezado">
                <p class="panel__titulo">Por plataforma</p>
            </div>
            <div id="por-plataforma">
                <?php plataforma_html($por_plataforma_filtrado); ?>
            </div>
        </div>
    </aside>
</div>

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
                <!-- Jerarquía de anchos: se declara acá con <colgroup> (y no
                     con nth-child desde CSS) para que las reglas afecten solo
                     a esta tabla. vencidas.php comparte .tabla-envoltorio
                     pero tiene otras columnas y no se ve afectada. -->
                <colgroup>
                    <col class="columna-empresa">
                    <col class="columna-puesto">
                    <col class="columna-plataforma">
                    <col class="columna-url">
                    <col class="columna-fecha">
                    <col class="columna-estado">
                    <col class="columna-acciones">
                </colgroup>
                <thead class="table-dark">
                    <tr>
                        <th>Empresa</th>
                        <th>Puesto</th>
                        <th>Plataforma</th>
                        <th>URL</th>
                        <th>Fecha y hora</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($postulaciones as $p): ?>
                        <tr class="<?= ($p['prioridad'] ?? 'Normal') === 'Alta' ? 'fila-prioritaria' : '' ?>">
                            <td class="celda-prioridad"><?= prioridad_badge_html($p['prioridad'] ?? 'Normal') ?><?= badge_empresa_html($p['empresa']) ?></td>
                            <td><span class="celda-puesto" title="<?= htmlspecialchars($p['puesto']) ?>"><?= htmlspecialchars($p['puesto']) ?></span></td>
                            <td><?= badge_plataforma_html($p['plataforma']) ?></td>
                            <td><?= url_oferta_html($p['url_oferta'] ?? '') ?></td>
                            <td><span class="fecha-chip"><?= htmlspecialchars(formatear_fecha_hora($p['fecha_postulacion'])) ?></span></td>
                            <td><?= estado_badge_html($p['estado_real']) ?></td>
                            <td>
                                <div class="acciones-inline">
                                    <a href="editar.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-action btn-action-edit" aria-label="Editar" title="Editar">
                                        <span aria-hidden="true">✎</span>
                                        <span class="visually-hidden">Editar</span>
                                    </a>
                                    <a href="eliminar.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-action btn-action-delete" aria-label="Eliminar" title="Eliminar">
                                        <span aria-hidden="true">×</span>
                                        <span class="visually-hidden">Eliminar</span>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="resultados-tarjetas d-md-none">
            <?php foreach ($postulaciones as $p): ?>
                <article class="postulacion-card <?= ($p['prioridad'] ?? 'Normal') === 'Alta' ? 'postulacion-card--prioritaria' : '' ?>">
                    <div class="postulacion-card__encabezado">
                        <div class="postulacion-card__empresa"><?= badge_empresa_html($p['empresa']) ?><?= prioridad_badge_html($p['prioridad'] ?? 'Normal') ?></div>
                        <p class="postulacion-card__puesto"><?= htmlspecialchars($p['puesto']) ?></p>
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
                            <span class="postulacion-card__etiqueta">Fecha y hora</span>
                            <span class="postulacion-card__valor"><span class="fecha-chip"><?= htmlspecialchars(formatear_fecha_hora($p['fecha_postulacion'])) ?></span></span>
                        </div>
                        <div class="postulacion-card__fila">
                            <span class="postulacion-card__etiqueta">Estado</span>
                            <span class="postulacion-card__valor"><?= estado_badge_html($p['estado_real']) ?></span>
                        </div>
                    </div>

                    <div class="postulacion-card__acciones">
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

    return '<a class="enlace-oferta" href="' . htmlspecialchars($url) . '" target="_blank" rel="noopener noreferrer">Ver oferta ↗</a>';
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
    return '<span class="plataforma-badge plataforma-badge--' . htmlspecialchars($color) . '">'
        . htmlspecialchars($plataforma)
        . '</span>';
}
