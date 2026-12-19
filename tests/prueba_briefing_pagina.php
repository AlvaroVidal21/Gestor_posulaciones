<?php
/**
 * tests/prueba_briefing_pagina.php
 * Pruebas de la página Brief, su entrada en el menú y su programación
 * (T4 y T5 de odd/tasks/brief-diario.md; S1, S3, S7, S9, S10).
 *
 * Uso: php tests/prueba_briefing_pagina.php
 *
 * Por qué son estructurales: la página abre sesión y lee la base real, y las
 * unidades de systemd no se pueden arrancar desde una prueba. Estas
 * comprobaciones revisan el código fuente de la página, del menú, del CSS, de
 * las cuatro unidades y del instalador:
 * - que exista el token CSRF y se compare con hash_equals;
 * - que el período se valide contra BRIEFING_PERIODOS y la investigación
 *   contra el catálogo 0/1;
 * - que la generación se lance en segundo plano (nohup + &), con su registro
 *   en runtime/tmp, y que la página redirija en vez de esperar;
 * - que el resumen y el payload se escapen;
 * - que el menú tenga «Brief» después de «Dashboard»;
 * - que los timers usen 08:00 y 20:00 de America/Lima con Persistent=true y
 *   que la mañana investigue y la noche no.
 *
 * No ejecuta el instalador, no habilita timers, no abre ninguna base de datos
 * y no toca la base real.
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
$pagina = leer_archivo($raiz . '/public/briefing.php');
$cabecera = leer_archivo($raiz . '/public/_header.php');
$css = leer_archivo($raiz . '/public/assets/css/app.css');
$servicio_manana = leer_archivo($raiz . '/scripts/systemd/briefing-manana.service');
$timer_manana = leer_archivo($raiz . '/scripts/systemd/briefing-manana.timer');
$servicio_noche = leer_archivo($raiz . '/scripts/systemd/briefing-noche.service');
$timer_noche = leer_archivo($raiz . '/scripts/systemd/briefing-noche.timer');
$instalador = leer_archivo($raiz . '/scripts/instalar_briefing.sh');

// ─── Página: sesión y CSRF ──────────────────────────────────────────────
contiene("require_once __DIR__ . '/../app/briefing.php';", $pagina,
    'la página usa el modelo del brief en vez de leer la tabla a mano');
contiene('session_start();', $pagina, 'la página abre sesión para el token CSRF');
contiene("\$_SESSION['token_briefing']", $pagina, 'el token CSRF vive en la sesión');
contiene('bin2hex(random_bytes(32))', $pagina, 'el token CSRF se genera con random_bytes');
coincide('/hash_equals\(\$_SESSION\[\'token_briefing\'], \$token\)/', $pagina,
    'el token recibido se compara con hash_equals');
contiene('http_response_code(403);', $pagina, 'un token inválido responde 403');
contiene('name="token" value="<?= htmlspecialchars((string) $_SESSION[\'token_briefing\']) ?>"', $pagina,
    'el formulario envía el token en un campo oculto escapado');

// ─── Página: validación de período e investigación ──────────────────────
contiene('in_array($periodo, BRIEFING_PERIODOS, true)', $pagina,
    'el período se valida contra el catálogo BRIEFING_PERIODOS');
contiene("in_array(\$investigar, ['0', '1'], true)", $pagina,
    'la investigación se valida contra el catálogo 0/1');
contiene('El período del brief no es válido: usá manana o noche.', $pagina,
    'el error de período es explícito');

// ─── Página: generación en segundo plano ────────────────────────────────
contiene('$python = \'/usr/bin/python3\'', $pagina, 'el generador usa el intérprete absoluto');
contiene('is_executable($python)', $pagina, 'la página valida el intérprete antes de lanzar');
contiene('$nohup = \'/usr/bin/nohup\'', $pagina, 'nohup también se resuelve por ruta absoluta');
contiene('is_executable($nohup)', $pagina, 'la página valida nohup antes de lanzar');
contiene('escapeshellarg($python)', $pagina, 'la ruta de python se escapa antes de ejecutar');
contiene('exec($comando, $salida, $codigo)', $pagina, 'la página captura la salida del lanzamiento');
contiene("if (\$codigo !== 0 || \$pid === '')", $pagina, 'un fallo de lanzamiento se muestra como error');
contiene('2>&1 &', $pagina, 'el generador queda en segundo plano con su salida redirigida');
contiene("dirname(__DIR__) . '/runtime/tmp'", $pagina,
    'el registro del generador vive en runtime/tmp');
contiene("'/scripts/generar_briefing.py'", $pagina, 'la página llama al generador real');
contiene("' --investigar'", $pagina, 'la página puede pedir investigación de vacantes');
contiene("header('Location: briefing.php?mensaje='", $pagina,
    'la página redirige en vez de esperar el resultado');
coincide('/exec\(\$comando, \$salida, \$codigo\);/', $pagina, 'el comando en segundo plano se ejecuta una sola vez');
contiene('\' 2>&1 & echo $!\'', $pagina, 'el lanzamiento devuelve el PID para detectar fallos');
no_contiene('shell_exec', $pagina, 'la página no usa shell_exec');
no_contiene('passthru', $pagina, 'la página no usa passthru');
no_contiene('proc_open', $pagina, 'la página no espera al generador con proc_open');

// ─── Página: lectura, períodos, historial ───────────────────────────────
contiene('obtener_briefing_por_fecha_periodo($hoy, $periodo)', $pagina,
    'la página busca el brief de hoy para cada período');
contiene("\$anteriores = obtener_briefings(['periodo' => \$periodo, 'limite' => 1]);", $pagina,
    'si hoy no hay brief, cae al último disponible del período');
contiene('obtener_briefings();', $pagina, 'la página lista el historial completo');
contiene('BRIEFING_PERIODOS as $periodo', $pagina, 'la página recorre los dos períodos');
contiene('la mañana', $pagina, 'la página nombra el brief de la mañana');
contiene('la noche', $pagina, 'la página nombra el brief de la noche');
contiene('Generar ahora', $pagina, 'la página tiene el botón Generar ahora');
contiene('estado-vacio', $pagina, 'la página tiene estados vacíos');

// ─── Página: escape de la salida ────────────────────────────────────────
contiene('nl2br(briefing_texto_enlazado((string) $brief[\'resumen\']))', $pagina,
    'el resumen se escapa, conserva sus saltos de línea y aplica formato markdown');
contiene('briefing_registros_html($bloque[\'clave\'], $bloque[\'registros\'])', $pagina,
    'los hechos se muestran como registros legibles en su ventana (DEC-029)');
no_contiene('json_encode($payload', $pagina, 'el JSON crudo no se muestra en pantalla (DEC-029)');
contiene("'datos_json'", $pagina, 'la página lee los hechos guardados');
contiene("'fuentes_json'", $pagina, 'la página lee las fuentes guardadas');
contiene('Sin fuentes registradas.', $pagina, 'una generación sin fuentes se explica, no se inventa');

// ─── Página: el brief es informativo (S7) ───────────────────────────────
no_contiene('guardar_briefing(', $pagina, 'la página no escribe briefs');
no_contiene('finalizar_briefing(', $pagina, 'la página no finaliza briefs');
no_contiene('marcar_briefing_en_curso(', $pagina, 'la página no cambia el estado de un brief');
no_contiene('INSERT', $pagina, 'la página no inserta filas');
no_contiene('DELETE', $pagina, 'la página no borra filas');

// ─── Menú ───────────────────────────────────────────────────────────────
$pos_dashboard = strpos($cabecera, 'href="/index.php">Dashboard</a>');
$pos_brief = strpos($cabecera, 'href="/briefing.php">Brief</a>');
cierto($pos_dashboard !== false && $pos_brief !== false,
    'el menú tiene «Dashboard» y «Brief»');
cierto($pos_dashboard !== false && $pos_brief !== false && $pos_brief > $pos_dashboard,
    '«Brief» va después de «Dashboard» en el menú');
coincide('/\$asset_version = \'\d{8}[a-z]\';/', $cabecera,
    'asset_version tiene el formato de fecha más letra');
no_contiene("\$asset_version = '20261127e'", $cabecera,
    'asset_version subió para invalidar el CSS en caché');

// ─── CSS: tonos de estado del brief ─────────────────────────────────────
foreach (['completo', 'parcial', 'error', 'en_curso'] as $estado) {
    contiene('.estado-badge--' . $estado . ' {', $css,
        'el CSS define el estado «' . $estado . '» del brief');
}
contiene('.brief-resumen {', $css, 'el CSS define el bloque del resumen');

// ─── Timers: 08:00 y 20:00 de Lima, con recuperación ────────────────────
coincide('/^OnCalendar=\*-\*-\* 08:00:00 America\/Lima$/m', $timer_manana,
    'el timer de la mañana dispara a las 08:00 de America/Lima');
coincide('/^OnCalendar=\*-\*-\* 20:00:00 America\/Lima$/m', $timer_noche,
    'el timer de la noche dispara a las 20:00 de America/Lima');
coincide('/^Persistent=true$/m', $timer_manana,
    'el timer de la mañana recupera la corrida perdida');
coincide('/^Persistent=true$/m', $timer_noche,
    'el timer de la noche recupera la corrida perdida');
coincide('/^Unit=briefing-manana\.service$/m', $timer_manana,
    'el timer de la mañana dispara su propio servicio');
coincide('/^Unit=briefing-noche\.service$/m', $timer_noche,
    'el timer de la noche dispara su propio servicio');
coincide('/^WantedBy=timers\.target$/m', $timer_manana,
    'el timer de la mañana se habilita en timers.target');
coincide('/^WantedBy=timers\.target$/m', $timer_noche,
    'el timer de la noche se habilita en timers.target');

// ─── Servicios: python3 del sistema, ruta absoluta, journal ─────────────
coincide('/^Type=oneshot$/m', $servicio_manana, 'el servicio de la mañana es oneshot');
coincide('/^Type=oneshot$/m', $servicio_noche, 'el servicio de la noche es oneshot');
coincide('/^ExecStart=\/usr\/bin\/python3 \/.*\/scripts\/generar_briefing\.py --periodo manana --investigar$/m',
    $servicio_manana, 'la mañana usa /usr/bin/python3 con ruta absoluta e investiga vacantes');
coincide('/^ExecStart=\/usr\/bin\/python3 \/.*\/scripts\/generar_briefing\.py --periodo noche$/m',
    $servicio_noche, 'la noche usa /usr/bin/python3 con ruta absoluta y consolida sin investigar');
no_contiene('--investigar', $servicio_noche, 'la noche no investiga vacantes');
no_contiene('StandardOutput=null', $servicio_manana, 'la mañana escribe en el journal');
no_contiene('StandardOutput=null', $servicio_noche, 'la noche escribe en el journal');
no_contiene('/dev/null', $servicio_manana, 'la mañana no descarta su salida');
no_contiene('/dev/null', $servicio_noche, 'la noche no descarta su salida');

// ─── Instalador ─────────────────────────────────────────────────────────
cierto(is_file($raiz . '/scripts/instalar_briefing.sh'), 'el instalador existe');
cierto(is_executable($raiz . '/scripts/instalar_briefing.sh'), 'el instalador es ejecutable');
contiene('set -Eeuo pipefail', $instalador, 'el instalador corta ante cualquier error');
foreach ([
    'briefing-manana.service',
    'briefing-manana.timer',
    'briefing-noche.service',
    'briefing-noche.timer',
] as $unidad) {
    contiene($unidad, $instalador, 'el instalador copia ' . $unidad);
}
contiene('${XDG_CONFIG_HOME:-$HOME/.config}/systemd/user', $instalador,
    'el instalador escribe en las unidades de usuario');
contiene('systemctl --user daemon-reload', $instalador,
    'el instalador recarga systemd antes de habilitar');
contiene('systemctl --user enable --now briefing-manana.timer briefing-noche.timer', $instalador,
    'el instalador habilita los dos timers');
contiene('systemctl --user list-timers', $instalador, 'el instalador imprime el estado de los timers');
contiene('/usr/bin/python3', $instalador, 'el instalador exige el python3 del sistema');

// ─── Resumen ────────────────────────────────────────────────────────────
if ($fallos === 0) {
    echo "OK: {$total} comprobaciones\n";
    exit(0);
}

echo "FALLARON {$fallos} de {$total} comprobaciones\n";
exit(1);
