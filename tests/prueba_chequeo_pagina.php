<?php
/**
 * tests/prueba_chequeo_pagina.php
 * Pruebas estructurales de la página del chequeo rápido de empresa (T3 de
 * odd/tasks/chequeo-empresa.md; S1, S2, S3 y S5).
 *
 * Uso: php tests/prueba_chequeo_pagina.php
 *
 * Por qué son estructurales: la página abre sesión y lee la base real, así que
 * una prueba de integración tendría que montar un servidor. Estas
 * comprobaciones revisan el código fuente de public/chequeo.php:
 * - que use el modelo (app/chequeo.php) y no escriba SQL directo;
 * - que el token CSRF se genere con random_bytes y se compare con hash_equals;
 * - que las cinco señales del formulario acepten sólo si, no y no_dice;
 * - que el veredicto se muestre calculado, con sus cuatro etiquetas;
 * - que liste los chequeos con su resumen;
 * - que no toque la postulación (S5): ni estado, ni prioridad, ni fechas.
 *
 * No abre la base real y no modifica nada.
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
$pagina = leer_archivo($raiz . '/public/chequeo.php');

// ─── La página usa el modelo y no escribe SQL a mano ────────────────────
contiene("require_once __DIR__ . '/../app/postulacion.php';", $pagina,
    'la página lee la postulación con el modelo de postulaciones');
contiene("require_once __DIR__ . '/../app/chequeo.php';", $pagina,
    'la página usa el modelo del chequeo en vez de leer la tabla a mano');
contiene('obtener_por_id($id)', $pagina, 'la página busca la postulación pedida');
contiene('guardar_chequeo($datos_chequeo)', $pagina, 'la página guarda con el modelo del chequeo');
contiene('obtener_chequeo_por_postulacion(', $pagina,
    'la página carga el chequeo vigente de la postulación');
contiene('listar_chequeos(', $pagina, 'la página lista los chequeos guardados');
contiene('resumen_chequeos(', $pagina, 'la página muestra el resumen de veredictos');
no_contiene('actualizar_postulacion(', $pagina,
    'la página no modifica la postulación (S5)');
no_contiene('fecha_ultima_actualizacion', $pagina,
    'la página no toca la fecha de última actualización (S5)');
no_contiene('INSERT', $pagina, 'la página no escribe SQL directo');
no_contiene('UPDATE', $pagina, 'la página no escribe SQL directo');
no_contiene('DELETE', $pagina, 'la página no borra filas');
no_contiene('obtener_conexion(', $pagina, 'la página no abre la base por su cuenta');
no_contiene('new PDO(', $pagina, 'la página no abre la base por su cuenta');

// ─── Sesión y CSRF ──────────────────────────────────────────────────────
contiene('session_start();', $pagina, 'la página abre sesión para el token CSRF');
contiene("\$_SESSION['token_chequeo']", $pagina, 'el token CSRF vive en la sesión');
contiene('bin2hex(random_bytes(32))', $pagina, 'el token CSRF se genera con random_bytes');
coincide('/hash_equals\(\$_SESSION\[\'token_chequeo\'\], \$token\)/', $pagina,
    'el token recibido se compara con hash_equals');
contiene('http_response_code(403);', $pagina, 'un token inválido responde 403');
contiene('name="token" value="<?= htmlspecialchars((string) $_SESSION[\'token_chequeo\']) ?>"', $pagina,
    'el formulario envía el token en un campo oculto escapado');

// ─── Las cinco señales del formulario (S1) ──────────────────────────────
foreach (['planilla', 'modalidad_real', 'sede_viable', 'reputacion', 'sin_quejas_plata'] as $senal) {
    contiene("'" . $senal . "' => [", $pagina,
        'la página explica la señal ' . $senal . ' en su propio bloque');
}
contiene('foreach (CHEQUEO_SENALES as $senal)', $pagina,
    'las cinco señales se dibujan desde el catálogo, sin listas duplicadas');
contiene('foreach (CHEQUEO_ESTADOS_SENAL as $estado_senal)', $pagina,
    'cada señal ofrece sólo los estados del catálogo (si, no, no_dice)');
contiene('name="<?= htmlspecialchars($senal) ?>"', $pagina,
    'cada señal se envía con el nombre del catálogo');
contiene('chequeo_etiqueta_senal(', $pagina, 'los valores de la señal se muestran en lenguaje del usuario');
contiene("'no_dice'", $pagina, 'la página contempla el estado no_dice');
contiene('¿El aviso ofrece planilla', $pagina, 'la página explica qué significa la señal planilla');
contiene('¿La modalidad que anuncia coincide', $pagina,
    'la página explica qué significa la señal modalidad_real');
contiene('Santa Anita', $pagina, 'la página explica el radio de la señal sede_viable');
contiene('3.5', $pagina, 'la página explica el umbral de la señal reputacion');
contiene('capacitación no pagada', $pagina,
    'la página explica qué se busca en la señal sin_quejas_plata');
contiene('method="POST"', $pagina, 'el formulario de señales se envía por POST');
contiene('action="chequeo.php?id=<?= (int) $postulacion[\'id\'] ?>"', $pagina,
    'el formulario apunta a la postulación abierta');

// ─── Veredicto visible (S2) ─────────────────────────────────────────────
contiene('$chequeo[\'veredicto\']', $pagina, 'el veredicto se muestra desde el cálculo del modelo');
contiene('function chequeo_etiqueta_veredicto(', $pagina,
    'la página traduce los veredictos a texto legible');
contiene("'postular'  => 'Postular'", $pagina, 'el veredicto postular se muestra como Postular');
contiene("'dudar'     => 'Dudar'", $pagina, 'el veredicto dudar se muestra como Dudar');
contiene("'puente'    => 'Puente'", $pagina, 'el veredicto puente se muestra como Puente');
contiene("'descartar' => 'Descartar'", $pagina, 'el veredicto descartar se muestra como Descartar');
contiene('ingreso temporal', $pagina, 'la página explica que puente no es estabilidad');
contiene('falta de información', $pagina,
    'la página explica que tres no_dice dejan el veredicto en dudar');
contiene('Todavía no hay chequeo', $pagina, 'sin chequeo la página tiene un estado vacío propio');

// ─── Listado de chequeos y resumen ──────────────────────────────────────
contiene('Todavía no hay chequeos', $pagina, 'sin chequeos la página tiene un estado vacío propio');
contiene('$fila[\'empresa\']', $pagina, 'el listado muestra la empresa de la postulación');
contiene('$fila[\'puesto\']', $pagina, 'el listado muestra el puesto de la postulación');
contiene('$fila[\'veredicto\']', $pagina, 'el listado muestra el veredicto calculado de cada chequeo');
contiene('chequeo_clase_veredicto(', $pagina, 'cada veredicto tiene su color en el listado');
contiene('<table', $pagina, 'el listado de chequeos es una tabla');
contiene('Hacer chequeo', $pagina, 'la página permite empezar un chequeo nuevo');
contiene('name="id"', $pagina, 'el formulario GET elige la postulación a chequear');

// ─── Escape de texto y redirección tras guardar ─────────────────────────
contiene('htmlspecialchars($postulacion[\'empresa\'])', $pagina,
    'la empresa se escapa antes de mostrarse');
contiene('htmlspecialchars($postulacion[\'puesto\'])', $pagina,
    'el puesto se escapa antes de mostrarse');
contiene("header('Location: chequeo.php?id='", $pagina,
    'tras guardar la página redirige en vez de repintar el POST');
contiene('header(\'Location: index.php?mensaje=Postulación+no+encontrada', $pagina,
    'sin postulación válida se vuelve al dashboard con mensaje');

// ─── S3: ninguna restricción por prioridad ──────────────────────────────
no_contiene("in_array(\$prioridad, ", $pagina,
    'la página no exige una prioridad mínima para chequear (S3)');
no_contiene('Cambiá la prioridad', $pagina,
    'la página no pide cambiar la prioridad antes de chequear (S3)');

// ─── Resumen ────────────────────────────────────────────────────────────
if ($fallos === 0) {
    echo "OK: {$total} comprobaciones\n";
    exit(0);
}

echo "FALLARON {$fallos} de {$total} comprobaciones\n";
exit(1);
