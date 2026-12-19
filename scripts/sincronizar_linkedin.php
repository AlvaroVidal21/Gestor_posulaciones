<?php
/**
 * scripts/sincronizar_linkedin.php
 * Puente CLI para registrar mensajes de LinkedIn con personas de interés
 * (T2 de odd/tasks/brief-diario.md; S5 y DEC-016 en docs/05_decisiones.md).
 *
 * Por qué existe:
 * La sincronización es asistida: la sesión real del agente lee los hilos de
 * LinkedIn y entrega los mensajes como datos. PHP no usa credenciales de
 * LinkedIn ni intenta saltarse el inicio de sesión; sólo guarda el hecho con
 * las validaciones de app/persona_interes.php.
 *
 * Uso:
 *   echo '[{"persona_id":1,"fecha":"2026-01-10 15:00:00","direccion":"enviado","resumen":"Le escribí."}]' \
 *     | php scripts/sincronizar_linkedin.php
 *   php scripts/sincronizar_linkedin.php --archivo /tmp/mensajes.json
 *
 * Cada elemento necesita persona_id, fecha (AAAA-MM-DD HH:MM:SS), direccion
 * (enviado o recibido) y resumen; url_hilo es opcional y debe ser de
 * linkedin.com. `crear_mensaje_persona_interes` es idempotente: sincronizar
 * dos veces el mismo mensaje devuelve el mismo id y no duplica filas.
 *
 * Este script nunca cambia el estado de la persona: sólo inserta mensajes.
 *
 * Respuesta en stdout: {"ok":true,"ids":[...],"guardados":N,"errores":[{"indice":i,"error":"..."}]}
 * Los errores por mensaje no abortan el resto. Un problema de entrada
 * (archivo ilegible, JSON inválido o que no sea un arreglo) responde JSON en
 * stderr con salida 1.
 *
 * La base sale de app/config.php. GESTOR_DB permite apuntar a una base
 * temporal en las pruebas.
 */

ini_set('display_errors', '0');

require_once __DIR__ . '/../app/persona_interes.php';

/**
 * Responde y termina. El código 0 usa stdout; cualquier otro, stderr.
 */
function responder_sincronizacion(int $codigo, array $cuerpo): never {
    $json = json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        $json = '{"ok":false,"error":"No se pudo serializar la respuesta."}';
        $codigo = 1;
    }
    if ($codigo === 0) {
        echo $json . PHP_EOL;
        exit(0);
    }
    fwrite(STDERR, $json . PHP_EOL);
    exit($codigo);
}

/**
 * Conexión a la base indicada por GESTOR_DB, o null para usar la de la app.
 */
function conexion_sincronizacion(): ?PDO {
    $ruta = getenv('GESTOR_DB');
    if (!is_string($ruta) || trim($ruta) === '') {
        return null;
    }
    $pdo = new PDO('sqlite:' . $ruta);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}

/**
 * Lee la entrada: --archivo ruta o stdin. Devuelve el texto JSON.
 */
function leer_entrada(array $argumentos): string {
    $archivo = null;
    $total = count($argumentos);
    for ($i = 0; $i < $total; $i++) {
        $argumento = $argumentos[$i];
        if ($argumento === '--archivo') {
            $archivo = $argumentos[$i + 1] ?? null;
            $i++;
            continue;
        }
        if (str_starts_with($argumento, '--archivo=')) {
            $archivo = substr($argumento, strlen('--archivo='));
            continue;
        }
        responder_sincronizacion(1, [
            'ok'    => false,
            'error' => 'Opción no reconocida: ' . $argumento,
        ]);
    }

    if ($archivo !== null) {
        $ruta = trim($archivo);
        if ($ruta === '' || !is_file($ruta) || !is_readable($ruta)) {
            responder_sincronizacion(1, [
                'ok'    => false,
                'error' => 'No se pudo leer el archivo de mensajes.',
            ]);
        }
        $bruto = file_get_contents($ruta);
        if ($bruto === false) {
            responder_sincronizacion(1, [
                'ok'    => false,
                'error' => 'No se pudo leer el archivo de mensajes.',
            ]);
        }
        return $bruto;
    }

    $bruto = stream_get_contents(STDIN);
    if ($bruto === false || trim($bruto) === '') {
        responder_sincronizacion(1, [
            'ok'    => false,
            'error' => 'La sincronización necesita un arreglo JSON de mensajes.',
        ]);
    }
    return $bruto;
}

$texto = leer_entrada(array_slice($argv, 1));

try {
    $mensajes = json_decode($texto, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    responder_sincronizacion(1, ['ok' => false, 'error' => 'La entrada no es JSON válido.']);
}

if (!is_array($mensajes) || !array_is_list($mensajes)) {
    responder_sincronizacion(1, [
        'ok'    => false,
        'error' => 'La sincronización necesita un arreglo JSON de mensajes.',
    ]);
}

$pdo = conexion_sincronizacion();
$ids = [];
$errores = [];

foreach ($mensajes as $indice => $mensaje) {
    if (!is_array($mensaje) || ($mensaje !== [] && array_is_list($mensaje))) {
        $errores[] = [
            'indice' => $indice,
            'error'  => 'El mensaje debe ser un objeto JSON.',
        ];
        continue;
    }
    try {
        $ids[] = crear_mensaje_persona_interes($mensaje, $pdo);
    } catch (InvalidArgumentException $e) {
        $errores[] = ['indice' => $indice, 'error' => $e->getMessage()];
    } catch (Throwable $e) {
        $errores[] = ['indice' => $indice, 'error' => 'No se pudo guardar el mensaje.'];
    }
}

responder_sincronizacion(0, [
    'ok'        => true,
    'ids'       => $ids,
    'guardados' => count($ids),
    'errores'   => $errores,
]);
