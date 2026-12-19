<?php
/**
 * scripts/guardar_briefing.php
 * Puente CLI entre el colector Python y app/briefing.php (T2 de
 * odd/tasks/brief-diario.md; DEC-016 en docs/05_decisiones.md).
 *
 * Por qué existe:
 * El brief se arma en Python, pero las reglas de guardado —catálogos de
 * período, estado, JSON validado, finalizada coherente— viven en PHP. Este
 * puente recibe una operación por stdin, llama a las funciones del modelo y
 * responde en JSON, así el colector no reimplementa ninguna validación.
 *
 * Uso:
 *   echo '{"accion":"guardar","fecha":"2026-01-10","periodo":"noche","estado":"pendiente"}' \
 *     | php scripts/guardar_briefing.php
 *   echo '{"accion":"en_curso","id":12}' | php scripts/guardar_briefing.php
 *   echo '{"accion":"finalizar","id":12,"estado":"completo","resumen":"...","datos_json":{...},"fuentes_json":[...]}' \
 *     | php scripts/guardar_briefing.php
 *
 * Acciones:
 * - guardar:   crea o actualiza el brief (fecha, periodo, estado, resumen,
 *              datos_json, fuentes_json, error, finalizada).
 * - en_curso:  marca el brief como en curso y limpia finalizada y error.
 * - finalizar: persiste datos/fuentes si vienen y cierra con estado final
 *              (completo, parcial o error) aplicando las reglas del modelo.
 *
 * Respuesta correcta en stdout: {"ok":true,"id":N}
 * Error en stderr: {"ok":false,"error":"..."} con salida 1.
 *
 * La base sale de app/config.php. La variable de entorno GESTOR_DB permite
 * apuntar a una base temporal en las pruebas: nunca se escribe en la base
 * real cuando está definida.
 */

ini_set('display_errors', '0');

require_once __DIR__ . '/../app/briefing.php';

/**
 * Responde y termina. El código 0 usa stdout; cualquier otro, stderr.
 */
function responder_puente(int $codigo, array $cuerpo): never {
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
 *
 * Existe para que las pruebas trabajen sobre bases temporales sin tocar
 * database/gestor_postulaciones.sqlite.
 */
function conexion_puente(): PDO {
    $ruta = getenv('GESTOR_DB');
    if (!is_string($ruta) || trim($ruta) === '') {
        return obtener_conexion();
    }
    $pdo = new PDO('sqlite:' . $ruta);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}

/**
 * Lee la solicitud JSON de stdin y exige un objeto.
 */
function leer_solicitud(): array {
    $bruto = stream_get_contents(STDIN);
    if ($bruto === false || trim($bruto) === '') {
        responder_puente(1, ['ok' => false, 'error' => 'La solicitud debe ser un objeto JSON.']);
    }
    try {
        $datos = json_decode($bruto, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        responder_puente(1, ['ok' => false, 'error' => 'La solicitud no es JSON válido.']);
    }
    if (!is_array($datos)) {
        responder_puente(1, ['ok' => false, 'error' => 'La solicitud debe ser un objeto JSON.']);
    }
    if ($datos !== [] && array_is_list($datos)) {
        responder_puente(1, ['ok' => false, 'error' => 'La solicitud debe ser un objeto JSON.']);
    }
    return $datos;
}

/**
 * Devuelve el id del brief exigiendo un entero positivo.
 */
function id_solicitud(array $datos): int {
    $valor = $datos['id'] ?? null;
    if (is_int($valor) && $valor > 0) {
        return $valor;
    }
    if (is_string($valor) && preg_match('/^\d+$/', trim($valor)) === 1 && (int) $valor > 0) {
        return (int) trim($valor);
    }
    responder_puente(1, ['ok' => false, 'error' => 'La solicitud necesita un id de brief válido.']);
}

/**
 * Copia sólo los campos que el modelo entiende, sin inventar otros.
 */
function campos_guardado(array $datos, array $permitidos): array {
    $campos = [];
    foreach ($permitidos as $campo) {
        if (array_key_exists($campo, $datos)) {
            $campos[$campo] = $datos[$campo];
        }
    }
    return $campos;
}

/**
 * Ejecuta la acción pedida y devuelve el id del brief.
 *
 * @throws InvalidArgumentException si el modelo rechaza los datos.
 */
function ejecutar_accion(array $datos, PDO $pdo): int {
    $accion = $datos['accion'] ?? '';
    if (!is_string($accion) || trim($accion) === '') {
        throw new InvalidArgumentException('La solicitud necesita una acción válida.');
    }
    $accion = trim($accion);

    if ($accion === 'guardar') {
        $campos = campos_guardado($datos, [
            'fecha', 'periodo', 'estado', 'resumen',
            'datos_json', 'fuentes_json', 'error', 'finalizada',
        ]);
        return guardar_briefing($campos, $pdo);
    }

    if ($accion === 'en_curso') {
        $id = id_solicitud($datos);
        marcar_briefing_en_curso($id, $pdo);
        return $id;
    }

    if ($accion === 'finalizar') {
        $id = id_solicitud($datos);
        $estado_valor = $datos['estado'] ?? '';
        if (!is_string($estado_valor)) {
            throw new InvalidArgumentException('El estado del brief no es válido.');
        }
        $estado = trim($estado_valor);
        if (!estado_briefing_es_final($estado)) {
            throw new InvalidArgumentException(
                'Sólo se puede finalizar un brief en estado completo, parcial o error (recibido: ' . $estado . ').'
            );
        }

        $actual = obtener_briefing_por_id($id, $pdo);
        if ($actual === null) {
            throw new InvalidArgumentException('El brief indicado no existe.');
        }

        $datos_json = array_key_exists('datos_json', $datos)
            ? $datos['datos_json']
            : ($datos['datos'] ?? null);
        $fuentes_json = $datos['fuentes_json'] ?? null;

        // El payload y el cierre son una sola operación: si la validación final
        // falla, la fila debe quedar byte-idéntica a como estaba.
        $pdo->beginTransaction();
        try {
            // El payload se persiste antes de cerrar, pero en estado en_curso:
            // si la validación final falla, el rollback restaura la fila.
            if ($datos_json !== null || $fuentes_json !== null) {
                $persistir = [
                    'fecha'   => $actual['fecha'],
                    'periodo' => $actual['periodo'],
                    'estado'  => 'en_curso',
                ];
                if (array_key_exists('resumen', $datos)) {
                    $persistir['resumen'] = $datos['resumen'];
                }
                if (array_key_exists('error', $datos)) {
                    $persistir['error'] = $datos['error'];
                }
                if ($datos_json !== null) {
                    $persistir['datos_json'] = $datos_json;
                }
                if ($fuentes_json !== null) {
                    $persistir['fuentes_json'] = $fuentes_json;
                }
                guardar_briefing($persistir, $pdo);
            }

            $finalizar = [];
            if (array_key_exists('resumen', $datos)) {
                $finalizar['resumen'] = $datos['resumen'];
            }
            if (array_key_exists('error', $datos)) {
                $finalizar['error'] = $datos['error'];
            }
            finalizar_briefing($id, $estado, $finalizar, $pdo);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        return $id;
    }

    throw new InvalidArgumentException('La acción del brief no es válida.');
}

$solicitud = leer_solicitud();
try {
    $id = ejecutar_accion($solicitud, conexion_puente());
} catch (InvalidArgumentException $e) {
    responder_puente(1, ['ok' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    responder_puente(1, ['ok' => false, 'error' => 'No se pudo guardar el brief.']);
}

responder_puente(0, ['ok' => true, 'id' => $id]);
