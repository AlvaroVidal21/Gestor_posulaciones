<?php
/**
 * scripts/guardar_about.php
 * Puente CLI entre el generador Python y app/empresa_about.php (T2 de
 * odd/tasks/about-empresas.md; S4, S6, S7).
 *
 * Por qué existe:
 * El about se investiga en Python, pero las reglas de guardado —catálogos,
 * derivación de alcance y profundidad, versiones, JSON validado, finalizada
 * coherente— viven en PHP. Este puente recibe una operación por stdin, llama a
 * las funciones del modelo y responde en JSON, así el generador no
 * reimplementa ninguna validación ni escribe en la base.
 *
 * Uso:
 *   echo '{"accion":"crear","postulacion_id":12,"empresa":"Interbank","puesto":"Practicante de datos","prioridad":"Alta","modelo":"opencode-go/deepseek-v4.1-flash"}' \
 *     | php scripts/guardar_about.php
 *   echo '{"accion":"en_curso","id":5}' | php scripts/guardar_about.php
 *   echo '{"accion":"finalizar","id":5,"estado":"completo","contenido_md":"## Resumen","datos_json":{...},"fuentes_json":[...]}' \
 *     | php scripts/guardar_about.php
 *
 * Acciones:
 * - crear:     crea la generación en estado en_curso (postulacion_id, empresa,
 *              puesto, prioridad, modelo) y devuelve su id.
 * - en_curso:  marca el about como en curso y limpia finalizada y error.
 * - finalizar: cierra con estado final (completo, parcial o error) aplicando
 *              las reglas del modelo; acepta contenido_md, datos_json o datos,
 *              fuentes_json o fuentes, error y modelo.
 *
 * Respuesta correcta en stdout: {"ok":true,"id":N}
 * Error en stderr: {"ok":false,"error":"..."} con salida 1.
 *
 * La base sale de app/config.php. La variable de entorno GESTOR_DB permite
 * apuntar a una base temporal en las pruebas: nunca se escribe en la base
 * real cuando está definida.
 */

ini_set('display_errors', '0');

require_once __DIR__ . '/../app/empresa_about.php';

/**
 * Responde y termina. El código 0 usa stdout; cualquier otro, stderr.
 */
function responder_puente_about(int $codigo, array $cuerpo): never {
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
function conexion_puente_about(): PDO {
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
function leer_solicitud_about(): array {
    $bruto = stream_get_contents(STDIN);
    if ($bruto === false || trim($bruto) === '') {
        responder_puente_about(1, ['ok' => false, 'error' => 'La solicitud debe ser un objeto JSON.']);
    }
    try {
        $datos = json_decode($bruto, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        responder_puente_about(1, ['ok' => false, 'error' => 'La solicitud no es JSON válido.']);
    }
    if (!is_array($datos)) {
        responder_puente_about(1, ['ok' => false, 'error' => 'La solicitud debe ser un objeto JSON.']);
    }
    if ($datos !== [] && array_is_list($datos)) {
        responder_puente_about(1, ['ok' => false, 'error' => 'La solicitud debe ser un objeto JSON.']);
    }
    return $datos;
}

/**
 * Devuelve el id del about exigiendo un entero positivo.
 */
function id_solicitud_about(array $datos): int {
    $valor = $datos['id'] ?? null;
    if (is_int($valor) && $valor > 0) {
        return $valor;
    }
    if (is_string($valor) && preg_match('/^\d+$/', trim($valor)) === 1 && (int) trim($valor) > 0) {
        return (int) trim($valor);
    }
    responder_puente_about(1, ['ok' => false, 'error' => 'La solicitud necesita un id de about válido.']);
}

/**
 * Copia sólo los campos que el modelo entiende, sin inventar otros.
 */
function campos_about(array $datos, array $permitidos): array {
    $campos = [];
    foreach ($permitidos as $campo) {
        if (array_key_exists($campo, $datos)) {
            $campos[$campo] = $datos[$campo];
        }
    }
    return $campos;
}

/**
 * Ejecuta la acción pedida y devuelve el id del about.
 *
 * @throws InvalidArgumentException si el modelo rechaza los datos.
 */
function ejecutar_accion_about(array $datos, PDO $pdo): int {
    $accion = $datos['accion'] ?? '';
    if (!is_string($accion) || trim($accion) === '') {
        throw new InvalidArgumentException('La solicitud necesita una acción válida.');
    }
    $accion = trim($accion);

    if ($accion === 'crear') {
        $campos = campos_about($datos, ['postulacion_id', 'empresa', 'puesto', 'prioridad', 'modelo']);
        return crear_about_empresa($campos, $pdo);
    }

    if ($accion === 'en_curso') {
        $id = id_solicitud_about($datos);
        marcar_about_en_curso($id, $pdo);
        return $id;
    }

    if ($accion === 'finalizar') {
        $id = id_solicitud_about($datos);
        $estado_valor = $datos['estado'] ?? '';
        if (!is_string($estado_valor)) {
            throw new InvalidArgumentException('El estado del about no es válido.');
        }
        $estado = trim($estado_valor);
        if (!estado_about_es_final($estado)) {
            throw new InvalidArgumentException(
                'Sólo se puede finalizar un about en estado completo, parcial o error (recibido: ' . $estado . ').'
            );
        }

        $cierre = ['estado' => $estado];
        foreach (['contenido_md', 'error', 'modelo'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $cierre[$campo] = $datos[$campo];
            }
        }
        if (array_key_exists('datos_json', $datos)) {
            $cierre['datos_json'] = $datos['datos_json'];
        } elseif (array_key_exists('datos', $datos)) {
            $cierre['datos_json'] = $datos['datos'];
        }
        if (array_key_exists('fuentes_json', $datos)) {
            $cierre['fuentes_json'] = $datos['fuentes_json'];
        } elseif (array_key_exists('fuentes', $datos)) {
            $cierre['fuentes_json'] = $datos['fuentes'];
        }

        // `estado` viaja aparte: el modelo lo recibe como argumento.
        $datos_cierre = $cierre;
        unset($datos_cierre['estado']);
        finalizar_about_empresa($id, $estado, $datos_cierre, $pdo);
        return $id;
    }

    throw new InvalidArgumentException('La acción del about no es válida.');
}

$solicitud = leer_solicitud_about();
try {
    $id = ejecutar_accion_about($solicitud, conexion_puente_about());
} catch (InvalidArgumentException $e) {
    responder_puente_about(1, ['ok' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    responder_puente_about(1, ['ok' => false, 'error' => 'No se pudo guardar el about.']);
}

responder_puente_about(0, ['ok' => true, 'id' => $id]);
