<?php
/**
 * scripts/guardar_chequeo.php
 * Puente CLI en JSON para guardar un chequeo de empresa (T4 de
 * odd/tasks/chequeo-empresa.md; S1, S3, S4 y S5).
 *
 * Por qué existe:
 * La investigación de la empresa la hace un agente con el navegador, pero las
 * reglas de guardado —catálogo cerrado de señales, veredicto calculado, un
 * chequeo por postulación— viven en PHP. Este puente recibe la investigación
 * por stdin, llama a las funciones del modelo y responde en JSON, así el
 * agente no reimplementa ninguna validación ni escribe en la base.
 *
 * Uso:
 *   echo '{"postulacion_id":34,"planilla":"no","modalidad_real":"no","sede_viable":"si","reputacion":"no_dice","sin_quejas_plata":"no"}' \
 *     | php scripts/guardar_chequeo.php
 *
 * Las cinco señales son obligatorias y cada una acepta sólo `si`, `no` o
 * `no_dice` (S1). Guardar de nuevo la misma postulación actualiza el chequeo
 * existente (S4) y refresca `actualizada`; nunca toca la postulación (S5).
 *
 * Respuesta correcta en stdout: {"ok":true,"id":N,"veredicto":"puente"}
 * Error en stderr: {"ok":false,"error":"..."} con salida 1.
 *
 * La base sale de app/config.php. La variable de entorno GESTOR_DB permite
 * apuntar a una base temporal en las pruebas: nunca se escribe en la base
 * real cuando está definida.
 */

ini_set('display_errors', '0');

require_once __DIR__ . '/../app/chequeo.php';

/**
 * Responde y termina. El código 0 usa stdout; cualquier otro, stderr.
 */
function responder_puente_chequeo(int $codigo, array $cuerpo): never {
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
 * Conexión a la base indicada por GESTOR_DB, o la de la app si no está.
 *
 * Existe para que las pruebas trabajen sobre bases temporales sin tocar
 * database/gestor_postulaciones.sqlite.
 */
function conexion_puente_chequeo(): PDO {
    $ruta = getenv('GESTOR_DB');
    if (!is_string($ruta) || trim($ruta) === '') {
        return obtener_conexion();
    }
    $pdo = new PDO('sqlite:' . trim($ruta));
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}

/**
 * Lee la solicitud JSON de stdin y exige un objeto.
 */
function leer_solicitud_chequeo(): array {
    $bruto = stream_get_contents(STDIN);
    if ($bruto === false || trim($bruto) === '') {
        responder_puente_chequeo(1, ['ok' => false, 'error' => 'La solicitud debe ser un objeto JSON.']);
    }
    try {
        $datos = json_decode($bruto, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        responder_puente_chequeo(1, ['ok' => false, 'error' => 'La solicitud no es JSON válido.']);
    }
    if (!is_array($datos)) {
        responder_puente_chequeo(1, ['ok' => false, 'error' => 'La solicitud debe ser un objeto JSON.']);
    }
    if ($datos !== [] && array_is_list($datos)) {
        responder_puente_chequeo(1, ['ok' => false, 'error' => 'La solicitud debe ser un objeto JSON.']);
    }
    return $datos;
}

/**
 * Copia sólo los campos que el modelo entiende, sin inventar otros.
 */
function campos_chequeo(array $datos): array {
    $campos = [];
    foreach (array_merge(['postulacion_id'], CHEQUEO_SENALES) as $campo) {
        if (array_key_exists($campo, $datos)) {
            $campos[$campo] = $datos[$campo];
        }
    }
    return $campos;
}

$solicitud = leer_solicitud_chequeo();

try {
    $pdo = conexion_puente_chequeo();
    $id = guardar_chequeo(campos_chequeo($solicitud), $pdo);
    $chequeo = $pdo->prepare('SELECT * FROM chequeos_empresa WHERE id = :id');
    $chequeo->execute([':id' => $id]);
    $fila = $chequeo->fetch();
    $veredicto = $fila ? con_veredicto($fila)['veredicto'] : '';
} catch (InvalidArgumentException $e) {
    responder_puente_chequeo(1, ['ok' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    responder_puente_chequeo(1, ['ok' => false, 'error' => 'No se pudo guardar el chequeo.']);
}

responder_puente_chequeo(0, ['ok' => true, 'id' => $id, 'veredicto' => $veredicto]);
