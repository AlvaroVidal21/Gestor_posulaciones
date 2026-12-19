<?php
/**
 * public/briefing.php
 * Brief diario de búsqueda laboral (DEC-016; diseño en DEC-029).
 *
 * Para qué sirve: leer en un minuto cómo va la búsqueda. Arriba la frase que
 * resume el día; debajo, tres columnas a la vista: qué pasó, qué llegó y qué
 * toca hoy. Las ventanas flotantes profundizan: los registros detrás de cada
 * cifra, el texto completo con sus fuentes, el historial y la generación.
 *
 * Decisiones de implementación:
 * - GET: `?id=` muestra un brief del historial; `?periodo=` el de ese período.
 *   Sin parámetros, el período de la hora y, si hoy no hay, el último.
 * - POST `generar`: el generador corre con nohup en segundo plano y la página
 *   redirige en vez de esperar, porque investigar vacantes tarda minutos.
 * - El resumen se parte por sus secciones conocidas. Si no se reconocen, se
 *   muestra el texto entero y nada se pierde.
 * - Las cifras salen de count() sobre `hechos`: nunca se escriben a mano.
 * - El brief es informativo (S7): esta página sólo lee.
 */

require_once __DIR__ . '/../app/briefing.php';

// ─── Ayudas de la vista ─────────────────────────────────────────────────
// Sólo formatean y escapan texto. No leen la base ni cambian nada (S7).

/**
 * Meses abreviados en español, para las fechas cortas del brief.
 */
function briefing_meses_cortos(): array {
    return ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
}

/**
 * Fecha real a partir de un texto AAAA-MM-DD, o null si no lo es.
 */
function briefing_fecha_valida(string $fecha): ?DateTimeImmutable {
    $fecha = trim($fecha);
    if ($fecha === '') {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    return ($d !== false && $d->format('Y-m-d') === $fecha) ? $d : null;
}

/**
 * '2026-11-28' → '28 nov 2026'. Si no es una fecha real, devuelve el texto.
 */
function briefing_fecha_larga(string $fecha): string {
    $d = briefing_fecha_valida($fecha);
    if ($d === null) {
        return $fecha;
    }
    $meses = briefing_meses_cortos();
    return $d->format('j') . ' ' . $meses[(int) $d->format('n') - 1] . ' ' . $d->format('Y');
}

/**
 * '2026-11-30' → '30 nov'. Agrega el año sólo si no es el año en curso.
 */
function briefing_fecha_breve(string $fecha): string {
    $d = briefing_fecha_valida($fecha);
    if ($d === null) {
        return $fecha;
    }
    $meses = briefing_meses_cortos();
    $texto = $d->format('j') . ' ' . $meses[(int) $d->format('n') - 1];
    return $d->format('Y') === date('Y') ? $texto : $texto . ' ' . $d->format('Y');
}

/**
 * '13:32:07' → '13:32'. Vacío o inválido devuelve cadena vacía.
 */
function briefing_hora_corta(?string $hora): string {
    $hora = trim((string) $hora);
    if (preg_match('/^(\d{2}):(\d{2})/', $hora, $m) !== 1) {
        return '';
    }
    return $m[1] . ':' . $m[2];
}

/**
 * Marca de tiempo 'AAAA-MM-DD HH:MM:SS' → hora corta, o cadena vacía.
 */
function briefing_hora_de_marca(?string $marca): string {
    $marca = trim((string) $marca);
    return strlen($marca) >= 16 ? briefing_hora_corta(substr($marca, 11, 8)) : '';
}

/**
 * Escapa un texto del resumen y le da formato markdown en línea.
 *
 * Soporta lo que produce el generador: enlaces `[texto](url)`, **negrita**,
 * *cursiva*, _cursiva_ y `código`. Todo lo demás se escapa con
 * htmlspecialchars, así el resumen nunca inyecta HTML.
 *
 * Los enlaces se sustituyen primero por marcadores para que el formato de
 * énfasis no toque las URLs (una URL con guiones bajos se rompería).
 */
function briefing_texto_enlazado(string $texto): string {
    $html = htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');
    $enlaces = [];

    $html = preg_replace_callback(
        '/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/u',
        static function (array $m) use (&$enlaces): string {
            $marcador = "\x01" . count($enlaces) . "\x01";
            $enlaces[$marcador] = '<a href="' . $m[2] . '" target="_blank" rel="noopener">'
                . $m[1] . '</a>';
            return $marcador;
        },
        $html
    ) ?? $html;

    // **negrita** (antes que la cursiva, para no partir los pares)
    $html = preg_replace('/\*\*(?!\s)(.+?)(?<!\s)\*\*/us', '<strong>$1</strong>', $html) ?? $html;

    // *cursiva*, sin tocar lo que ya quedó como negrita
    $html = preg_replace('/(?<![\*\w])\*(?!\s)([^*\n]+?)(?<!\s)\*(?!\*)/u', '<em>$1</em>', $html) ?? $html;

    // _cursiva_ (con límites, para no romper identificadores ni URLs)
    $html = preg_replace('/(?<![\w_])_(?!\s)([^_\n]+?)(?<!\s)_(?![\w_])/u', '<em>$1</em>', $html) ?? $html;

    // `código`
    $html = preg_replace('/`([^`\n]+)`/u', '<code>$1</code>', $html) ?? $html;

    // Títulos markdown al inicio de línea (el historial muestra el resumen crudo)
    $html = preg_replace('/(^|\n)#{1,6}[ \t]+([^\n]+)/u', '$1<strong>$2</strong>', $html) ?? $html;

    return $enlaces === [] ? $html : strtr($html, $enlaces);
}

/**
 * Secciones que escribe el generador, con el nombre que usa la vista.
 */
const BRIEFING_SECCIONES = [
    'resumen en una frase' => 'titular',
    'postulaciones'        => 'postulaciones',
    'contactos y mensajes' => 'contactos',
    'correo'               => 'correo',
    'vacantes nuevas'      => 'vacantes',
    'hoy'                  => 'hoy',
    'límites'              => 'limites',
];

/**
 * Parte el resumen en sus secciones conocidas: clave => líneas.
 *
 * El modelo no siempre escribe igual los encabezados: «1. Hoy», «**6. Hoy**»,
 * «## 6. Hoy» o sólo «Hoy». Se reconoce la línea cuyo texto, sin marcas ni
 * número, es exactamente un título conocido. Devuelve [] si no hay ninguno.
 */
function briefing_secciones(string $resumen): array {
    $secciones = [];
    $actual = null;
    foreach (preg_split('/\R/u', $resumen) ?: [] as $linea) {
        $titulo = (string) preg_replace('/^[#*\s]*(?:\d+\.\s*)?|[*:\s]+$/u', '', $linea);
        $clave = BRIEFING_SECCIONES[str_replace('Í', 'í', strtolower($titulo))] ?? null;
        if ($clave !== null && !isset($secciones[$clave])) {
            $actual = $clave;
            $secciones[$actual] = [];
        } elseif ($actual !== null) {
            $secciones[$actual][] = rtrim($linea);
        }
    }
    return $secciones;
}

/** Escapa texto para HTML. */
function e_brief($texto): string {
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

/** 'AAAA-MM-DD HH:MM:SS' → '17 dic 08:24'. */
function briefing_momento(string $marca): string {
    return trim(briefing_fecha_breve(substr($marca, 0, 10)) . ' ' . briefing_hora_de_marca($marca));
}

/**
 * Lista de registros detrás de una cifra, para su ventana. Cada fila se arma
 * con los campos que trae ese tipo de hecho.
 */
function briefing_registros_html(string $tipo, array $registros): string {
    $html = '<ul class="brief-registros">';
    foreach ($registros as $r) {
        if (!is_array($r)) {
            continue;
        }
        [$principal, $secundario, $meta, $url] = match ($tipo) {
            'correo'   => [$r['asunto'] ?? '', $r['extracto'] ?? '', ($r['de'] ?? '') . ' · ' . briefing_momento((string) ($r['fecha'] ?? '')), ''],
            'vacantes' => [($r['title'] ?? '') . ' — ' . ($r['company'] ?? ''), $r['salary_text'] ?? '', $r['location'] ?? '', $r['url'] ?? ''],
            'contactos' => [
                // Mensaje de LinkedIn (persona_nombre) o seguimiento (empresa y puesto).
                $r['persona_nombre'] ?? implode(' — ', array_filter([$r['empresa'] ?? '', $r['puesto'] ?? ''])),
                $r['resumen'] ?? $r['detalle'] ?? '',
                briefing_momento((string) ($r['fecha'] ?? '')) . ' · ' . str_replace('_', ' ', (string) ($r['direccion'] ?? $r['resultado'] ?? '')),
                $r['url_hilo'] ?? '',
            ],
            default => [
                ($r['empresa'] ?? '') . ' — ' . ($r['puesto'] ?? ''),
                '',
                ($r['plataforma'] ?? '') . ' · ' . ($r['estado_real'] ?? $r['estado'] ?? '') . ' · prioridad ' . ($r['prioridad'] ?? 'Normal'),
                isset($r['id']) ? 'editar.php?id=' . (int) $r['id'] : '',
            ],
        };
        $es_url = preg_match('/^(https?:\/\/|editar\.php)/', (string) $url) === 1;
        $html .= '<li><p class="brief-registros__titulo">'
            . ($es_url ? '<a href="' . e_brief($url) . '"' . (str_starts_with((string) $url, 'http') ? ' target="_blank" rel="noopener"' : '') . '>' . e_brief($principal) . '</a>' : e_brief($principal))
            . '</p><p class="brief-registros__meta">' . e_brief($meta) . '</p>'
            . ($secundario !== '' && $secundario !== null ? '<p class="brief-registros__texto">' . e_brief($secundario) . '</p>' : '')
            . '</li>';
    }
    return $html . '</ul>';
}

/**
 * Primer párrafo de una sección (o su primera línea si empieza con lista).
 */
function briefing_primer_parrafo(array $lineas): string {
    $parrafo = [];
    foreach ($lineas as $linea) {
        $linea = trim((string) $linea);
        if ($linea === '' || str_starts_with($linea, '- ')) {
            if ($parrafo !== []) {
                break;
            }
            continue;
        }
        $parrafo[] = $linea;
    }
    if ($parrafo === []) {
        foreach ($lineas as $linea) {
            $linea = trim((string) $linea);
            if ($linea !== '') {
                return (string) preg_replace('/^-\s+/u', '', $linea);
            }
        }
        return '';
    }
    return (string) preg_replace('/\s+/u', ' ', implode(' ', $parrafo));
}

/**
 * HTML de las líneas de una sección: párrafos y listas de guiones.
 */
function briefing_seccion_html(array $lineas): string {
    $html = '';
    $parrafo = [];
    $lista = [];

    $cerrar_parrafo = function () use (&$html, &$parrafo): void {
        if ($parrafo !== []) {
            $html .= '<p class="brief-seccion__parrafo">'
                . briefing_texto_enlazado((string) preg_replace('/\s+/u', ' ', implode(' ', $parrafo)))
                . '</p>';
            $parrafo = [];
        }
    };
    $cerrar_lista = function () use (&$html, &$lista): void {
        if ($lista !== []) {
            $html .= '<ul class="brief-seccion__lista">';
            foreach ($lista as $item) {
                $html .= '<li>' . briefing_texto_enlazado($item) . '</li>';
            }
            $html .= '</ul>';
            $lista = [];
        }
    };

    foreach ($lineas as $linea) {
        $linea = trim((string) $linea);
        if ($linea === '') {
            $cerrar_parrafo();
            $cerrar_lista();
            continue;
        }
        // Títulos markdown: se muestran como subtítulo y se descarta el que repite
        // el encabezado de la página ("# Brief diario ...").
        if (preg_match('/^#{1,6}\s+(.+)$/u', $linea, $titulo_md) === 1) {
            $cerrar_parrafo();
            $cerrar_lista();
            if (preg_match('/^brief\b/iu', $titulo_md[1]) !== 1) {
                $html .= '<p class="brief-seccion__subtitulo">'
                    . briefing_texto_enlazado($titulo_md[1]) . '</p>';
            }
            continue;
        }
        if (str_starts_with($linea, '- ')) {
            $cerrar_parrafo();
            $lista[] = trim(substr($linea, 2));
            continue;
        }
        $cerrar_lista();
        $parrafo[] = $linea;
    }
    $cerrar_parrafo();
    $cerrar_lista();

    return $html;
}

// ─── Sesión y token ─────────────────────────────────────────────────────
session_start();
if (empty($_SESSION['token_briefing'])) {
    $_SESSION['token_briefing'] = bin2hex(random_bytes(32));
}

$hoy = date('Y-m-d');
$errores = [];
$mensaje = is_string($_GET['mensaje'] ?? null) ? trim($_GET['mensaje']) : '';

// --- Acción: generar ahora (en segundo plano) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = is_string($_POST['token'] ?? null) ? $_POST['token'] : '';
    if (!hash_equals($_SESSION['token_briefing'], $token)) {
        http_response_code(403);
        exit('Solicitud no válida.');
    }

    $accion = is_string($_POST['accion'] ?? null) ? $_POST['accion'] : '';
    $periodo = is_string($_POST['periodo'] ?? null) ? trim($_POST['periodo']) : '';
    $investigar = is_string($_POST['investigar'] ?? null) ? trim($_POST['investigar']) : '0';

    if ($accion !== 'generar') {
        $errores[] = 'La acción solicitada no es válida.';
    } elseif (!in_array($periodo, BRIEFING_PERIODOS, true)) {
        $errores[] = 'El período del brief no es válido: usá manana o noche.';
    } elseif (!in_array($investigar, ['0', '1'], true)) {
        $errores[] = 'El indicador de investigación debe ser 0 o 1.';
    } else {
        $directorio_registros = dirname(__DIR__) . '/runtime/tmp';
        if (!is_dir($directorio_registros)
            && !mkdir($directorio_registros, 0775, true)
            && !is_dir($directorio_registros)) {
            $errores[] = 'No se pudo preparar la carpeta de registros del brief.';
        } else {
            $python = '/usr/bin/python3';
            $nohup = '/usr/bin/nohup';
            if (!is_executable($python) || !is_executable($nohup)) {
                $errores[] = 'No se encontraron python3 o nohup para lanzar el brief.';
            } else {
                $registro = $directorio_registros . '/briefing-' . $periodo . '-'
                    . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.log';
                $comando = $nohup . ' ' . escapeshellarg($python) . ' '
                    . escapeshellarg(dirname(__DIR__) . '/scripts/generar_briefing.py')
                    . ' --periodo ' . escapeshellarg($periodo)
                    . ($investigar === '1' ? ' --investigar' : '')
                    . ' > ' . escapeshellarg($registro) . ' 2>&1 & echo $!';
                $salida = [];
                $codigo = 0;
                exec($comando, $salida, $codigo);
                $pid = trim((string) ($salida[0] ?? ''));
                if ($codigo !== 0 || $pid === '') {
                    $errores[] = 'No se pudo lanzar la generación del brief. Revisa el registro del servidor.';
                } else {
                    $texto = 'Generación del brief de ' . strtolower(etiqueta_periodo_briefing($periodo))
                        . ' en curso. Recarga en un minuto para ver el resultado.';
                    header('Location: briefing.php?mensaje=' . urlencode($texto));
                    exit;
                }
            }
        }
    }
}

// --- Lectura: un brief por id, o el de hoy por período con caída al último ---
$historial = [];
$brief = null;
$error_lectura = '';
$periodo_inicial = (int) date('G') < 14 ? 'manana' : 'noche';
$periodo_vista = is_string($_GET['periodo'] ?? null) ? trim($_GET['periodo']) : '';
if (!in_array($periodo_vista, BRIEFING_PERIODOS, true)) {
    $periodo_vista = $periodo_inicial;
}
try {
    $historial = obtener_briefings();
    $id_pedido = is_string($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
    if ($id_pedido > 0) {
        $brief = obtener_briefing_por_id($id_pedido);
    }
    if ($brief === null) {
        $periodo = $periodo_vista;
        $brief = obtener_briefing_por_fecha_periodo($hoy, $periodo);
        if ($brief === null) {
            $anteriores = obtener_briefings(['periodo' => $periodo, 'limite' => 1]);
            $brief = $anteriores[0] ?? null;
        }
    }
} catch (PDOException $e) {
    $error_lectura = 'La base todavía no tiene las tablas del brief. '
        . 'Ejecuta php database/migrar_briefing.php y recarga esta página.';
}

// --- Derivados del brief que se muestra ---
$hechos = [];
$fuentes = [];
$metadatos = [];
$secciones = [];
$titular = '';
$minutos_cubiertos = null;
$anterior = null;
$siguiente = null;
$es_de_hoy = false;

if ($brief !== null) {
    $periodo_vista = (string) $brief['periodo'];
    $es_de_hoy = $brief['fecha'] === $hoy;
    $payload = json_decode((string) ($brief['datos_json'] ?? ''), true);
    $hechos = is_array($payload['hechos'] ?? null) ? $payload['hechos'] : [];
    $metadatos = is_array($payload['metadatos'] ?? null) ? $payload['metadatos'] : [];
    $fuentes = json_decode((string) ($brief['fuentes_json'] ?? ''), true);
    $fuentes = is_array($fuentes) ? array_values(array_filter($fuentes, 'is_array')) : [];

    $secciones = briefing_secciones((string) ($brief['resumen'] ?? ''));
    $titular = briefing_primer_parrafo($secciones['titular'] ?? []);

    $desde = strtotime((string) ($metadatos['desde'] ?? ''));
    $hasta = strtotime((string) ($metadatos['hasta'] ?? ''));
    if ($desde !== false && $hasta !== false) {
        $minutos_cubiertos = intdiv($hasta - $desde, 60);
    }

    // Vecinos en el historial (viene del más nuevo al más viejo).
    foreach ($historial as $i => $b) {
        if ((int) $b['id'] === (int) $brief['id']) {
            $siguiente = $historial[$i - 1] ?? null;
            $anterior = $historial[$i + 1] ?? null;
            break;
        }
    }
}

$lista = fn(string $clave): array => is_array($hechos[$clave] ?? null) ? $hechos[$clave] : [];
$fuentes_con_aviso = array_values(array_filter($fuentes, fn($f) => !in_array(strtolower((string) ($f['estado'] ?? '')), ['ok', 'completo'], true)));

// Columnas de lectura: cada bloque junta el texto del brief con sus registros.
$columnas = [
    'Qué pasó' => [
        ['clave' => 'postulaciones', 'titulo' => 'Postulaciones', 'vacio' => 'Sin postulaciones nuevas ni cambios.',
         'registros' => array_merge($lista('postulaciones_nuevas'), $lista('postulaciones_actualizadas'))],
        ['clave' => 'contactos', 'titulo' => 'Contactos y mensajes', 'vacio' => 'Sin mensajes ni seguimientos.',
         'registros' => array_merge($lista('mensajes_contactos'), $lista('seguimientos'))],
    ],
    'Qué llegó' => [
        ['clave' => 'vacantes', 'titulo' => 'Vacantes nuevas', 'vacio' => 'Sin vacantes nuevas.', 'registros' => $lista('vacantes')],
        ['clave' => 'correo', 'titulo' => 'Correo', 'vacio' => 'Sin correos relevantes.', 'registros' => $lista('correo')],
    ],
];

// Qué toca hoy: recordatorios y las acciones de prioridad Alta, en su orden.
$recordatorios = $lista('recordatorios_proximos');
$acciones = $lista('acciones_abiertas');
$acciones_altas = array_values(array_filter($acciones, fn($a) => ($a['prioridad'] ?? '') === 'Alta'));
usort($acciones_altas, fn($a, $b) => strcmp((string) ($a['titulo'] ?? ''), (string) ($b['titulo'] ?? '')));
$otras_acciones = count($acciones) - count($acciones_altas);

$nombre_periodo = $periodo_vista === 'manana' ? 'la mañana' : 'la noche';
$titulo = 'Brief diario';
$clase_cuerpo = 'pagina-cabina';
require_once __DIR__ . '/_header.php';
?>

<div class="cabina">
    <header class="cabina__barra">
        <h1 class="cabina__titulo">Brief</h1>
        <nav class="brief-periodos" aria-label="Período del brief">
            <?php foreach (BRIEFING_PERIODOS as $periodo): ?>
                <a class="brief-periodos__enlace <?= $periodo === $periodo_vista ? 'brief-periodos__enlace--activo' : '' ?>"
                   href="briefing.php?periodo=<?= e_brief($periodo) ?>"
                   <?= $periodo === $periodo_vista ? 'aria-current="page"' : '' ?>><?= e_brief(etiqueta_periodo_briefing($periodo)) ?></a>
            <?php endforeach; ?>
        </nav>
        <?php if ($brief !== null): ?>
            <div class="brief-fecha">
                <?php if ($anterior !== null): ?><a href="briefing.php?id=<?= (int) $anterior['id'] ?>" aria-label="Brief anterior" title="Brief anterior">‹</a><?php endif; ?>
                <strong><?= e_brief(briefing_fecha_larga((string) $brief['fecha'])) ?></strong>
                <?php if ($siguiente !== null): ?><a href="briefing.php?id=<?= (int) $siguiente['id'] ?>" aria-label="Brief siguiente" title="Brief siguiente">›</a><?php endif; ?>
            </div>
        <?php endif; ?>
        <div class="plan-filtros">
            <?php if ($brief !== null): ?>
                <button type="button" class="btn btn-sm btn-app-ghost<?= $fuentes_con_aviso !== [] ? ' brief-aviso' : '' ?>" data-ventana-abrir="ventana-texto">
                    Texto completo<?= $fuentes_con_aviso !== [] ? ' · ' . count($fuentes_con_aviso) . (count($fuentes_con_aviso) === 1 ? ' fuente con aviso' : ' fuentes con aviso') : '' ?>
                </button>
            <?php endif; ?>
            <button type="button" class="btn btn-sm btn-app-ghost" data-ventana-abrir="ventana-historial">Historial</button>
            <button type="button" class="btn btn-sm btn-app-primary" data-ventana-abrir="ventana-generar">Generar ahora</button>
        </div>
    </header>

    <?php if ($mensaje !== ''): ?><div class="alert alert-success cabina__aviso"><?= e_brief($mensaje) ?></div><?php endif; ?>
    <?php if ($error_lectura !== ''): ?><div class="alert alert-warning cabina__aviso"><?= e_brief($error_lectura) ?></div><?php endif; ?>
    <?php if (!empty($errores)): ?><div class="alert alert-danger cabina__aviso"><?= e_brief(implode(' ', $errores)) ?></div><?php endif; ?>

    <?php if ($brief === null): ?>
        <div class="estado-vacio">
            <p class="estado-vacio__titulo">Todavía no hay brief de <?= $nombre_periodo ?></p>
            <p class="estado-vacio__texto">Usa «Generar ahora», o espera: se genera solo a las <?= $periodo_vista === 'manana' ? '08:00' : '20:00' ?>.</p>
        </div>
    <?php else: ?>
        <section class="modulo modulo--foco brief-portada">
            <p class="brief-portada__titular"><?= e_brief($titular !== '' ? $titular : 'Este brief no trae una frase de resumen.') ?></p>
            <p class="brief-portada__meta">
                <?php if ((string) $brief['estado'] !== 'completo'): ?>
                    <span class="estado-badge <?= e_brief(clase_estado_briefing((string) $brief['estado'])) ?>"><?= e_brief(etiqueta_estado_briefing((string) $brief['estado'])) ?></span>
                <?php endif; ?>
                <?php if ($minutos_cubiertos !== null && $minutos_cubiertos < 5): ?>
                    <span class="brief-portada__alerta">Este brief casi no cubrió tiempo (<?= $minutos_cubiertos ?> min): que diga «sin novedades» no significa que no las hubo.</span>
                <?php elseif ($minutos_cubiertos !== null): ?>
                    <span>Cubre del <?= e_brief(briefing_momento((string) $metadatos['desde'])) ?> al <?= e_brief(briefing_momento((string) $metadatos['hasta'])) ?></span>
                <?php endif; ?>
                <?php if (!$es_de_hoy && !isset($_GET['id'])): ?>
                    <span class="brief-portada__alerta">Es el último de <?= $nombre_periodo ?>; el de hoy aún no se genera.</span>
                <?php endif; ?>
                <?php if (!empty($brief['error'])): ?><span class="brief-portada__alerta"><?= e_brief($brief['error']) ?></span><?php endif; ?>
            </p>
        </section>

        <div class="brief-columnas">
            <?php if ($secciones === []): ?>
                <section class="modulo brief-columnas__entero">
                    <div class="modulo__cuerpo brief-lectura">
                        <?php if (trim((string) ($brief['resumen'] ?? '')) === ''): ?>
                            <p class="modulo__vacio">Este brief no tiene texto. Revisa sus fuentes en «Texto completo».</p>
                        <?php else: ?>
                            <div class="brief-resumen"><?= nl2br(briefing_texto_enlazado((string) $brief['resumen'])) ?></div>
                        <?php endif; ?>
                    </div>
                </section>
            <?php else: ?>
                <?php foreach ($columnas as $titulo_columna => $bloques): ?>
                    <section class="modulo" aria-label="<?= e_brief($titulo_columna) ?>">
                        <header class="modulo__cabeza"><h2 class="modulo__titulo"><?= e_brief($titulo_columna) ?></h2></header>
                        <div class="modulo__cuerpo brief-lectura">
                            <?php foreach ($bloques as $bloque): $cantidad = count($bloque['registros']); ?>
                                <article class="brief-bloque<?= $cantidad === 0 ? ' brief-bloque--vacio' : '' ?>">
                                    <h3 class="brief-bloque__cabeza">
                                        <?= e_brief($bloque['titulo']) ?>
                                        <?php if ($cantidad > 0): ?>
                                            <button type="button" class="brief-bloque__cuenta" data-ventana-plantilla="registros-<?= $bloque['clave'] ?>"
                                                    data-ventana-en="ventana-registros" data-ventana-titulo="<?= e_brief($bloque['titulo']) ?>"
                                                    title="Ver los registros"><?= $cantidad ?> ↗</button>
                                        <?php endif; ?>
                                    </h3>
                                    <?php if ($cantidad === 0): ?>
                                        <p class="brief-bloque__nada"><?= e_brief($bloque['vacio']) ?></p>
                                    <?php else: ?>
                                        <?= briefing_seccion_html($secciones[$bloque['clave']] ?? []) ?>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            <?php endif; ?>

            <section class="modulo" aria-labelledby="brief-hoy">
                <header class="modulo__cabeza">
                    <h2 class="modulo__titulo" id="brief-hoy"><?= $es_de_hoy ? 'Qué toca hoy' : 'Qué tocaba ese día' ?></h2>
                </header>
                <div class="modulo__cuerpo brief-lectura">
                    <article class="brief-bloque">
                        <h3 class="brief-bloque__cabeza">Recordatorios <a class="modulo__enlace" href="/recordatorios.php">Abrir</a></h3>
                        <?php if ($recordatorios === []): ?><p class="brief-bloque__nada">Sin recordatorios próximos.</p><?php endif; ?>
                        <?php foreach ($recordatorios as $r):
                            $vence = (string) ($r['fecha'] ?? '');
                            $hora = briefing_hora_corta(is_string($r['hora'] ?? null) ? $r['hora'] : null);
                        ?>
                            <div class="mini-recordatorio<?= $vence !== '' && $vence < (string) $brief['fecha'] ? ' mini-recordatorio--vencido' : '' ?>">
                                <span class="mini-recordatorio__fecha"><?= e_brief(briefing_fecha_breve($vence) . ($hora !== '' ? ' · ' . $hora : '')) ?></span>
                                <span class="mini-recordatorio__texto brief-completo"><?= e_brief($r['titulo'] ?? '') ?></span>
                            </div>
                        <?php endforeach; ?>
                    </article>
                    <article class="brief-bloque">
                        <h3 class="brief-bloque__cabeza">Acciones prioritarias <a class="modulo__enlace" href="/acciones.php">Abrir</a></h3>
                        <?php if ($acciones_altas === []): ?><p class="brief-bloque__nada">Ninguna de prioridad Alta abierta.</p><?php endif; ?>
                        <ul class="brief-seccion__lista">
                            <?php foreach ($acciones_altas as $a): ?><li><?= e_brief($a['titulo'] ?? '') ?></li><?php endforeach; ?>
                        </ul>
                        <?php if ($otras_acciones > 0): ?><p class="brief-bloque__nada">Y <?= $otras_acciones ?> más de prioridad Media o Normal.</p><?php endif; ?>
                    </article>
                </div>
            </section>
        </div>
    <?php endif; ?>
</div>

<div hidden>
    <?php foreach ($columnas as $bloques): foreach ($bloques as $bloque): if ($bloque['registros'] !== []): ?>
        <template id="registros-<?= $bloque['clave'] ?>"><?= briefing_registros_html($bloque['clave'], $bloque['registros']) ?></template>
    <?php endif; endforeach; endforeach; ?>
</div>

<!-- Ventana: registros detrás de una cifra -->
<aside class="drawer" id="ventana-registros" aria-hidden="true">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel drawer__panel--form" role="dialog" aria-modal="true" aria-labelledby="ventana-registros-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-registros-titulo" data-ventana-titulo>Registros</h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo" data-ventana-cuerpo></div>
    </section>
</aside>

<?php if ($brief !== null): ?>
<!-- Ventana: texto completo y fuentes, para auditar -->
<aside class="drawer" id="ventana-texto" aria-hidden="true">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel drawer__panel--ancha" role="dialog" aria-modal="true" aria-labelledby="ventana-texto-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-texto-titulo">Texto completo y fuentes</h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo">
            <?php if ($fuentes === []): ?><p class="brief-bloque__nada">Sin fuentes registradas.</p><?php endif; ?>
            <ul class="brief-fuentes-lista">
                <?php foreach ($fuentes as $fuente): ?>
                    <li class="<?= in_array($fuente, $fuentes_con_aviso, true) ? 'brief-fuentes-lista__aviso' : '' ?>">
                        <strong><?= e_brief($fuente['nombre'] ?? 'fuente') ?></strong> · <?= e_brief($fuente['estado'] ?? 'sin dato') ?>
                        — <?= e_brief($fuente['detalle'] ?? 'sin dato') ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="brief-resumen"><?= nl2br(briefing_texto_enlazado((string) $brief['resumen'])) ?></div>
        </div>
    </section>
</aside>
<?php endif; ?>

<!-- Ventana: historial -->
<aside class="drawer" id="ventana-historial" aria-hidden="true">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel" role="dialog" aria-modal="true" aria-labelledby="ventana-historial-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-historial-titulo">Historial</h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo">
            <?php if ($historial === []): ?><p class="brief-bloque__nada">Todavía no hay briefs generados.</p><?php endif; ?>
            <ul class="mini-lista">
                <?php foreach ($historial as $b):
                    $frase = briefing_primer_parrafo(briefing_secciones((string) ($b['resumen'] ?? ''))['titular'] ?? []);
                ?>
                    <li>
                        <a class="mini-item<?= $brief !== null && (int) $b['id'] === (int) $brief['id'] ? ' mini-item--actual' : '' ?>" href="briefing.php?id=<?= (int) $b['id'] ?>">
                            <span class="mini-item__linea">
                                <span class="mini-item__principal"><?= e_brief(briefing_fecha_breve((string) $b['fecha'])) ?> · <?= e_brief(etiqueta_periodo_briefing((string) $b['periodo'])) ?></span>
                                <?php if ((string) $b['estado'] !== 'completo'): ?>
                                    <span class="estado-badge <?= e_brief(clase_estado_briefing((string) $b['estado'])) ?>"><?= e_brief(etiqueta_estado_briefing((string) $b['estado'])) ?></span>
                                <?php endif; ?>
                            </span>
                            <span class="mini-item__secundaria" title="<?= e_brief($frase) ?>"><?= e_brief($frase) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>
</aside>

<!-- Ventana: generar -->
<aside class="drawer" id="ventana-generar" aria-hidden="true">
    <div class="drawer__fondo" data-drawer-cerrar></div>
    <section class="drawer__panel" role="dialog" aria-modal="true" aria-labelledby="ventana-generar-titulo">
        <header class="drawer__head">
            <h2 class="drawer__titulo" id="ventana-generar-titulo">Generar ahora</h2>
            <button type="button" class="drawer__cerrar" data-drawer-cerrar aria-label="Cerrar">&times;</button>
        </header>
        <div class="drawer__cuerpo">
            <form method="POST" action="briefing.php" class="d-grid gap-3">
                <input type="hidden" name="token" value="<?= htmlspecialchars((string) $_SESSION['token_briefing']) ?>">
                <input type="hidden" name="accion" value="generar">
                <div>
                    <label class="form-label" for="periodo">Período</label>
                    <select class="form-select form-select-sm" id="periodo" name="periodo" data-ventana-foco>
                        <?php foreach (BRIEFING_PERIODOS as $periodo): ?>
                            <option value="<?= e_brief($periodo) ?>" <?= $periodo === $periodo_inicial ? 'selected' : '' ?>><?= e_brief(etiqueta_periodo_briefing($periodo)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="investigar">Investigar vacantes</label>
                    <select class="form-select form-select-sm" id="investigar" name="investigar">
                        <option value="0">No: solo consolidar</option>
                        <option value="1">Sí: buscar vacantes</option>
                    </select>
                </div>
                <p class="brief-bloque__nada">Reemplaza el brief de hoy de ese período. Corre en segundo plano y puede tardar unos minutos.</p>
                <button type="submit" class="btn btn-sm btn-app-primary">Generar</button>
            </form>
        </div>
    </section>
</aside>

<?php require_once __DIR__ . '/_footer.php'; ?>
