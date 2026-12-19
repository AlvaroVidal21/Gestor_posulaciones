<?php
/**
 * tests/prueba_about_pagina.php
 * Pruebas estructurales de la página About, su entrada en edición y el
 * dashboard (T4 y T5 de odd/tasks/about-empresas.md; S1, S7 y S8).
 *
 * Uso: php tests/prueba_about_pagina.php
 *
 * Por qué son estructurales: la página abre sesión, lee la base real y lanza
 * un generador en segundo plano, así que una prueba de integración tendría que
 * esperar minutos y depender de la IA. Estas comprobaciones revisan el código
 * fuente de la página, de `editar.php`, de `index.php` y del CSS:
 * - que use el modelo (`app/empresa_about.php`) y no SQL directo de escritura;
 * - que el token CSRF se genere con random_bytes y se compare con hash_equals;
 * - que valide la prioridad Alta/Ideal y no duplique una versión en curso;
 * - que lance nohup en segundo plano con escapeshellarg y registro en
 *   runtime/tmp, y que redirija en vez de esperar;
 * - que renderice el markdown con renderizar_about_md y escape las fuentes;
 * - que editar.php enlace al about y el dashboard lo ofrezca en Prioridades;
 * - que el CSS defina las clases del about y su variante oscura.
 *
 * No abre la base real, no lanza el generador y no modifica nada.
 */

$raiz = dirname(__DIR__);

$fallos = 0;
$total = 0;

function igual($esperado, $real, string $mensaje): void {
    global $fallos, $total;
    $total++;
    if ($esperado === $real) {
        return;
    }
    $fallos++;
    echo "FALLA: {$mensaje}\n";
    echo '  esperado: ' . var_export($esperado, true) . "\n";
    echo '  real:     ' . var_export($real, true) . "\n";
}

function cierto($condicion, string $mensaje): void {
    igual(true, (bool) $condicion, $mensaje);
}

/**
 * Lee un archivo del proyecto y falla si no existe o no se puede leer.
 */
function leer_archivo(string $ruta): string {
    global $fallos, $total;
    $total++;
    if (!is_file($ruta)) {
        $fallos++;
        echo "FALLA: no existe {$ruta}\n";
        return '';
    }
    $contenido = file_get_contents($ruta);
    if ($contenido === false) {
        $fallos++;
        echo "FALLA: no se pudo leer {$ruta}\n";
        return '';
    }
    return $contenido;
}

/**
 * Comprueba que un texto contenga una aguja literal.
 */
function contiene(string $aguja, string $texto, string $mensaje): void {
    global $fallos, $total;
    $total++;
    if (str_contains($texto, $aguja)) {
        return;
    }
    $fallos++;
    echo "FALLA: {$mensaje}\n";
    echo '  falta: ' . var_export($aguja, true) . "\n";
}

/**
 * Comprueba que un texto NO contenga una aguja literal (salidas peligrosas).
 */
function no_contiene(string $aguja, string $texto, string $mensaje): void {
    global $fallos, $total;
    $total++;
    if (!str_contains($texto, $aguja)) {
        return;
    }
    $fallos++;
    echo "FALLA: {$mensaje}\n";
    echo '  sobra: ' . var_export($aguja, true) . "\n";
}

/**
 * Comprueba que un texto coincida con una expresión regular.
 */
function coincide(string $patron, string $texto, string $mensaje): void {
    global $fallos, $total;
    $total++;
    if (preg_match($patron, $texto) === 1) {
        return;
    }
    $fallos++;
    echo "FALLA: {$mensaje}\n";
    echo '  patrón: ' . var_export($patron, true) . "\n";
}

// ─── Archivos bajo prueba ───────────────────────────────────────────────
$pagina = leer_archivo($raiz . '/public/about.php');
$editar = leer_archivo($raiz . '/public/editar.php');
$index = leer_archivo($raiz . '/public/index.php');
$css = leer_archivo($raiz . '/public/assets/css/app.css');

// ─── Página: usa el modelo y no escribe SQL a mano ──────────────────────
contiene("require_once __DIR__ . '/../app/postulacion.php';", $pagina,
    'la página lee la postulación con el modelo de postulaciones');
contiene("require_once __DIR__ . '/../app/empresa_about.php';", $pagina,
    'la página usa el modelo del about en vez de leer la tabla a mano');
contiene('about_para_postulacion($postulacion)', $pagina,
    'la página carga el about vigente de la postulación');
contiene('historial_about_empresa($empresa, $puesto)', $pagina,
    'la página lista el historial de versiones de la empresa y el puesto');
contiene('crear_about_empresa([', $pagina, 'la página crea la versión con el modelo');
contiene('renderizar_about_md((string) ($about[\'contenido_md\'] ?? \'\'))', $pagina,
    'el contenido se renderiza con el renderizador del modelo');
contiene('about_esta_vencido($about)', $pagina,
    'la página avisa cuando el about quedó viejo');
no_contiene('actualizar_postulacion(', $pagina,
    'la página no modifica la postulación (S6)');
no_contiene('fecha_ultima_actualizacion', $pagina,
    'la página no toca la fecha de última actualización (S6)');
no_contiene('INSERT', $pagina, 'la página no escribe SQL directo');
no_contiene('UPDATE', $pagina, 'la página no escribe SQL directo');
no_contiene('DELETE', $pagina, 'la página no borra filas');
no_contiene('obtener_conexion(', $pagina, 'la página no abre la base por su cuenta');
no_contiene('new PDO(', $pagina, 'la página no abre la base por su cuenta');

// ─── Página: sesión y CSRF ──────────────────────────────────────────────
contiene('session_start();', $pagina, 'la página abre sesión para el token CSRF');
contiene("\$_SESSION['token_about']", $pagina, 'el token CSRF vive en la sesión');
contiene('bin2hex(random_bytes(32))', $pagina, 'el token CSRF se genera con random_bytes');
coincide('/hash_equals\(\$_SESSION\[\'token_about\'\], \$token\)/', $pagina,
    'el token recibido se compara con hash_equals');
contiene('http_response_code(403);', $pagina, 'un token inválido responde 403');
contiene('name="token" value="<?= htmlspecialchars((string) $_SESSION[\'token_about\']) ?>"', $pagina,
    'el formulario envía el token en un campo oculto escapado');

// ─── Página: prioridad y versiones en curso ─────────────────────────────
contiene('in_array($prioridad, ABOUT_PRIORIDADES, true)', $pagina,
    'la página valida la prioridad contra el catálogo del about (S1)');
contiene('Esta postulación no tiene nivel para generar about. Cambia la prioridad a Alta o Ideal.', $pagina,
    'la página explica que hace falta prioridad Alta o Ideal');
contiene("=== 'en_curso'", $pagina,
    'la página revisa si ya hay una generación en curso');
contiene('Ya hay una generación de about en curso', $pagina,
    'una generación en curso no se duplica y se avisa');
contiene('No se puede pedir otra mientras esa termine', $pagina,
    'la página dice qué hacer mientras hay una generación en curso');
contiene("finalizar_about_empresa(\$id_about, 'error', [", $pagina,
    'si el lanzamiento falla, la versión creada se cierra en error y no bloquea el reintento (S7)');

// ─── Página: generación en segundo plano ────────────────────────────────
contiene("'opencode-go/deepseek-v4.1-flash'", $pagina, 'la página fija el modelo del about');
contiene("\$python = '/usr/bin/python3'", $pagina, 'el generador usa el intérprete absoluto');
contiene("is_executable(\$python)", $pagina, 'la página valida el intérprete antes de lanzar');
contiene("\$nohup = '/usr/bin/nohup'", $pagina, 'nohup también se resuelve por ruta absoluta');
contiene('is_executable($nohup)', $pagina, 'la página valida nohup antes de lanzar');
contiene('escapeshellarg($python)', $pagina, 'la ruta de python se escapa antes de ejecutar');
contiene("'/scripts/generar_about.py'", $pagina, 'la página llama al generador real');
contiene('escapeshellarg((string) $id_about)', $pagina,
    'el id del about se pasa escapado al generador');
contiene('\' 2>&1 & echo $!\'', $pagina, 'el lanzamiento queda en segundo plano y devuelve el PID');
contiene('2>&1 &', $pagina, 'el generador queda en segundo plano con su salida redirigida');
contiene('exec($comando, $salida, $codigo)', $pagina, 'la página ejecuta el comando una sola vez');
contiene("dirname(__DIR__) . '/runtime/tmp'", $pagina, 'el registro del generador vive en runtime/tmp');
contiene("if (\$codigo !== 0 || \$pid === '')", $pagina, 'un fallo de lanzamiento se muestra como error');
contiene('header(\'Location: about.php?id=\'', $pagina,
    'la página redirige en vez de esperar el resultado');
no_contiene('shell_exec', $pagina, 'la página no usa shell_exec');
no_contiene('passthru', $pagina, 'la página no usa passthru');
no_contiene('proc_open', $pagina, 'la página no espera al generador con proc_open');

// ─── Página: render del about y escape de fuentes ───────────────────────
contiene('Generar about', $pagina, 'la página tiene el botón Generar about');
contiene('Actualizar about', $pagina, 'la página tiene el botón Actualizar about');
contiene('resumen ampliado para la entrevista', $pagina, 'la página aclara que Ideal es un resumen ampliado de entrevista');
contiene('resumen para la entrevista', $pagina, 'la página aclara que Alta es un resumen de entrevista');
contiene("'datos_json'", $pagina, 'la página lee los datos guardados');
contiene("'fuentes_json'", $pagina, 'la página lee las fuentes guardadas');
contiene("preg_match('#^https?://\\S+$#i', \$url)", $pagina,
    'sólo se enlazan URLs http o https');
contiene('href="<?= htmlspecialchars($url_fuente) ?>"', $pagina,
    'la URL de la fuente se escapa antes de usarse como enlace');
contiene('<?= htmlspecialchars($titulo_fuente !== \'\' ? $titulo_fuente : $url_fuente) ?>', $pagina,
    'el título de la fuente se escapa');
contiene('Sin fuentes registradas.', $pagina, 'una versión sin fuentes se explica, no se inventa');
contiene("htmlspecialchars(\$error_ultimo)", $pagina,
    'el error de la última generación se muestra escapado y visible (S7)');
contiene('Historial de versiones', $pagina, 'la página lista las versiones anteriores');
contiene('data-ventana-plantilla="version-', $pagina, 'cada versión del historial abre su texto (DEC-031)');
contiene('about-vacio', $pagina, 'la página tiene estados vacíos propios del about');
contiene("header('Location: index.php?mensaje=Postulación+no+encontrada", $pagina,
    'sin postulación válida se vuelve al dashboard con mensaje');

// ─── editar.php: panel «About de empresa» ───────────────────────────────
contiene('About de empresa', $editar, 'editar.php tiene el panel About de empresa');
contiene('href="about.php?id=<?= (int) $postulacion[\'id\'] ?>"', $editar,
    'el panel enlaza al about de esa postulación');
contiene('Ver about', $editar, 'el panel ofrece el enlace Ver about');
contiene('Cambiá la prioridad y guardá', $editar,
    'sin prioridad Alta/Ideal el panel explica cómo activarlo');
cierto(substr_count($editar, '<form') === 1,
    'editar.php sigue teniendo un solo formulario: el panel no anida formularios');
cierto(strpos($editar, '</form>') !== false
    && strpos($editar, 'about.php?id=') !== false
    && strpos($editar, '</form>') < strpos($editar, 'about.php?id='),
    'el panel del about va después del formulario, no dentro');

// ─── index.php: acceso directo desde Prioritarias (S8, DEC-027) ─────────
// Cada fila de Prioritarias abre la ventana de detalle, y ahí están los accesos.
contiene('data-ventana-plantilla="detalle-foco-', $index,
    'cada prioritaria del dashboard abre su ventana de detalle');
$inicio_detalle = strpos($index, 'function plantilla_postulacion_html(');
$fin_detalle = strpos($index, 'function plantilla_negociacion_html(');
cierto($inicio_detalle !== false && $fin_detalle !== false && $inicio_detalle < $fin_detalle,
    'el dashboard define la plantilla del detalle');
$bloque_detalle = ($inicio_detalle !== false && $fin_detalle !== false)
    ? substr($index, $inicio_detalle, $fin_detalle - $inicio_detalle)
    : '';
contiene('About</a>', $bloque_detalle, 'el detalle enlaza al about');
contiene('Editar</a>', $bloque_detalle, 'el detalle enlaza a editar');

// ─── CSS: clases del about y variante oscura ────────────────────────────
foreach ([
    '.about-contenido {',
    '.about-badge {',
    '.about-badge--vigente {',
    '.about-badge--en-curso {',
    '.about-resumen {',
    '.about-fuentes__lista {',
    '.about-fuente {',
    '.about-vacio {',
    '.about-historial__tabla {',
    '.about-meta {',
] as $clase) {
    contiene($clase, $css, 'el CSS define ' . rtrim($clase, ' {'));
}

foreach ([
    '[data-bs-theme="dark"] .about-resumen {',
    '[data-bs-theme="dark"] .about-fuente {',
    '[data-bs-theme="dark"] .about-contenido strong {',
    '[data-bs-theme="dark"] .about-vacio {',
] as $regla) {
    contiene($regla, $css, 'el CSS tiene variante oscura para ' . rtrim($regla, ' {'));
}

// ─── Resumen ────────────────────────────────────────────────────────────
if ($fallos === 0) {
    echo "OK: {$total} comprobaciones\n";
    exit(0);
}

echo "FALLARON {$fallos} de {$total} comprobaciones\n";
exit(1);
