<?php
/**
 * app/briefing.php
 * Brief diario de búsqueda laboral (T1 de odd/tasks/brief-diario.md;
 * DEC-016 en docs/05_decisiones.md).
 *
 * Por qué existe:
 * El usuario pidió dos veces al día —mañana y noche— un resumen breve y
 * accionable de la búsqueda: postulaciones, respuestas, contactos de
 * LinkedIn, correo de reclutadores, vacantes nuevas y pendientes urgentes.
 * Este modelo guarda cada generación y lo que se consultó, para que la página
 * del brief y el historial tengan de dónde leer.
 *
 * Reglas:
 * - Existe un brief por (fecha, periodo): `manana` o `noche`. Guardar dos
 *   veces la misma clave actualiza la fila en vez de duplicarla.
 * - `estado` sólo acepta el catálogo de abajo; cualquier otro valor se rechaza
 *   antes de llegar a la base (el CHECK de SQLite queda como segunda barrera).
 * - `finalizada` sólo tiene valor cuando el estado es final (completo, parcial
 *   o error). Si el brief se reintenta, vuelve a en_curso y finalizada y error
 *   se limpian para no dejar un dato que mienta.
 * - `datos_json` y `fuentes_json` se validan como arreglos JSON antes de
 *   escribir: el brief guarda hechos y fuentes, no texto libre sin control.
 * - El brief es informativo (S7): este modelo no toca postulaciones,
 *   recordatorios, acciones ni personas, no postula y no contacta a nadie.
 *
 * Todas las funciones aceptan un PDO opcional para que los tests trabajen
 * sobre una base temporal en vez de la base real.
 */

require_once __DIR__ . '/config.php';

/** Los dos momentos del día en que se genera un brief (S1). */
const BRIEFING_PERIODOS = ['manana', 'noche'];

/** Estados posibles de una generación de brief (S9). */
const BRIEFING_ESTADOS = ['pendiente', 'en_curso', 'completo', 'parcial', 'error'];

/** Estados con los que una generación ya terminó (S12). */
const BRIEFING_ESTADOS_FINALES = ['completo', 'parcial', 'error'];

/**
 * Devuelve la conexión indicada o la de la aplicación.
 */
function conexion_briefing(?PDO $pdo = null): PDO {
    return $pdo instanceof PDO ? $pdo : obtener_conexion();
}

/**
 * Marca de tiempo completa: la que usan creada, actualizada y finalizada.
 */
function ahora_briefing(): string {
    return date('Y-m-d H:i:s');
}

/**
 * Valida y normaliza la fecha del brief a YYYY-MM-DD.
 *
 * @throws InvalidArgumentException si la fecha está vacía o no es real.
 */
function normalizar_fecha_briefing(string $fecha): string {
    $fecha = trim($fecha);
    $mensaje = 'La fecha del brief debe ser una fecha válida (AAAA-MM-DD).';
    if ($fecha === '') {
        throw new InvalidArgumentException($mensaje);
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    if ($d === false || $d->format('Y-m-d') !== $fecha) {
        throw new InvalidArgumentException($mensaje);
    }
    return $fecha;
}

/**
 * Valida el período del brief contra su catálogo.
 *
 * @throws InvalidArgumentException si el período no es manana ni noche.
 */
function normalizar_periodo_briefing(string $periodo): string {
    $periodo = trim($periodo);
    if (!in_array($periodo, BRIEFING_PERIODOS, true)) {
        throw new InvalidArgumentException('El período del brief no es válido: usá manana o noche.');
    }
    return $periodo;
}

/**
 * Valida el estado del brief contra su catálogo.
 *
 * @throws InvalidArgumentException si el estado no está en el catálogo.
 */
function normalizar_estado_briefing(string $estado): string {
    $estado = trim($estado);
    if (!in_array($estado, BRIEFING_ESTADOS, true)) {
        throw new InvalidArgumentException('El estado del brief no es válido.');
    }
    return $estado;
}

/**
 * ¿El estado ya cierra la generación?
 */
function estado_briefing_es_final(string $estado): bool {
    return in_array($estado, BRIEFING_ESTADOS_FINALES, true);
}

/**
 * Valida un texto opcional del brief: en blanco significa NULL.
 *
 * @throws InvalidArgumentException si el valor no es texto.
 */
function normalizar_texto_briefing($valor, string $campo): ?string {
    if ($valor === null) {
        return null;
    }
    if (!is_string($valor)) {
        throw new InvalidArgumentException('El campo ' . $campo . ' del brief debe ser texto.');
    }
    $valor = trim($valor);
    return $valor === '' ? null : $valor;
}

/**
 * Valida una marca de tiempo opcional del brief (YYYY-MM-DD HH:MM:SS).
 *
 * @throws InvalidArgumentException si el valor no es una marca de tiempo real.
 */
function normalizar_marca_tiempo_briefing($valor, string $campo): ?string {
    if ($valor === null) {
        return null;
    }
    $mensaje = 'La marca de tiempo del campo ' . $campo . ' del brief debe tener el formato AAAA-MM-DD HH:MM:SS.';
    if (!is_string($valor)) {
        throw new InvalidArgumentException($mensaje);
    }
    $valor = trim($valor);
    if ($valor === '') {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $valor);
    if ($d === false || $d->format('Y-m-d H:i:s') !== $valor) {
        throw new InvalidArgumentException($mensaje);
    }
    return $valor;
}

/**
 * Valida un campo JSON del brief y lo devuelve canónico.
 *
 * Acepta un arreglo PHP o un texto que decodifique a arreglo; cualquier otro
 * JSON (escalar, número, texto suelto) y el JSON mal formado se rechazan.
 * Vacío o NULL se guarda como NULL.
 *
 * @throws InvalidArgumentException si el valor no es un arreglo JSON válido.
 */
function normalizar_json_briefing($valor, string $campo): ?string {
    $mensaje = 'El campo ' . $campo . ' del brief debe ser un arreglo JSON válido.';

    $codificar = function (array $arreglo) use ($mensaje): string {
        try {
            return json_encode(
                $arreglo,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );
        } catch (JsonException $e) {
            throw new InvalidArgumentException($mensaje);
        }
    };

    if ($valor === null) {
        return null;
    }
    if (is_array($valor)) {
        return $codificar($valor);
    }
    if (!is_string($valor)) {
        throw new InvalidArgumentException($mensaje);
    }

    $texto = trim($valor);
    if ($texto === '') {
        return null;
    }

    try {
        $decodificado = json_decode($texto, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        throw new InvalidArgumentException($mensaje);
    }
    if (!is_array($decodificado)) {
        throw new InvalidArgumentException($mensaje);
    }

    return $codificar($decodificado);
}

/**
 * Devuelve un brief por id, o null si no existe.
 */
function obtener_briefing_por_id(int $id, ?PDO $pdo = null): ?array {
    $stmt = conexion_briefing($pdo)->prepare('SELECT * FROM briefings WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch();
    return $fila ?: null;
}

/**
 * Devuelve el brief de una fecha y período, o null si todavía no existe.
 *
 * @throws InvalidArgumentException si la fecha o el período no son válidos.
 */
function obtener_briefing_por_fecha_periodo(string $fecha, string $periodo, ?PDO $pdo = null): ?array {
    $fecha = normalizar_fecha_briefing($fecha);
    $periodo = normalizar_periodo_briefing($periodo);

    $stmt = conexion_briefing($pdo)->prepare('
        SELECT * FROM briefings WHERE fecha = :fecha AND periodo = :periodo
    ');
    $stmt->execute([':fecha' => $fecha, ':periodo' => $periodo]);
    $fila = $stmt->fetch();
    return $fila ?: null;
}

/**
 * Guarda un brief: crea la fila de (fecha, periodo) o actualiza la existente.
 *
 * Devuelve el id de la fila guardada, así la generación puede seguir
 * trabajando sobre el mismo brief sin duplicarlo.
 *
 * @throws InvalidArgumentException si la fecha, el período, el estado o los
 *         campos JSON no son válidos.
 */
function guardar_briefing(array $datos, ?PDO $pdo = null): int {
    $pdo = conexion_briefing($pdo);

    $fecha_valor = $datos['fecha'] ?? '';
    if (!is_string($fecha_valor)) {
        throw new InvalidArgumentException('La fecha del brief debe ser una fecha válida (AAAA-MM-DD).');
    }
    $fecha = normalizar_fecha_briefing($fecha_valor);

    $periodo_valor = $datos['periodo'] ?? '';
    if (!is_string($periodo_valor)) {
        throw new InvalidArgumentException('El período del brief no es válido: usá manana o noche.');
    }
    $periodo = normalizar_periodo_briefing($periodo_valor);

    $estado_valor = $datos['estado'] ?? 'pendiente';
    if (!is_string($estado_valor)) {
        throw new InvalidArgumentException('El estado del brief no es válido.');
    }
    $estado = normalizar_estado_briefing(trim($estado_valor) === '' ? 'pendiente' : $estado_valor);

    $resumen = normalizar_texto_briefing($datos['resumen'] ?? null, 'resumen');
    $error = normalizar_texto_briefing($datos['error'] ?? null, 'error');
    $datos_json = normalizar_json_briefing($datos['datos_json'] ?? null, 'datos_json');
    $fuentes_json = normalizar_json_briefing($datos['fuentes_json'] ?? null, 'fuentes_json');

    $existente = obtener_briefing_por_fecha_periodo($fecha, $periodo, $pdo);
    $ahora = ahora_briefing();

    // La finalización sólo tiene sentido con un estado final: si el brief
    // vuelve a estar pendiente o en curso, se limpia en vez de mentir.
    if (array_key_exists('finalizada', $datos)) {
        $finalizada = normalizar_marca_tiempo_briefing($datos['finalizada'], 'finalizada');
    } else {
        $finalizada = $existente['finalizada'] ?? null;
    }
    $finalizada = estado_briefing_es_final($estado) ? ($finalizada ?? $ahora) : null;

    if ($existente !== null) {
        $stmt = $pdo->prepare('
            UPDATE briefings
            SET estado = :estado, resumen = :resumen, datos_json = :datos_json,
                fuentes_json = :fuentes_json, error = :error,
                actualizada = :actualizada, finalizada = :finalizada
            WHERE id = :id
        ');
        $stmt->execute([
            ':estado'       => $estado,
            ':resumen'      => $resumen,
            ':datos_json'   => $datos_json,
            ':fuentes_json' => $fuentes_json,
            ':error'        => $error,
            ':actualizada'  => $ahora,
            ':finalizada'   => $finalizada,
            ':id'           => (int) $existente['id'],
        ]);
        return (int) $existente['id'];
    }

    $stmt = $pdo->prepare('
        INSERT INTO briefings
            (fecha, periodo, estado, resumen, datos_json, fuentes_json, error,
             creada, actualizada, finalizada)
        VALUES
            (:fecha, :periodo, :estado, :resumen, :datos_json, :fuentes_json, :error,
             :creada, :actualizada, :finalizada)
    ');
    $stmt->execute([
        ':fecha'        => $fecha,
        ':periodo'      => $periodo,
        ':estado'       => $estado,
        ':resumen'      => $resumen,
        ':datos_json'   => $datos_json,
        ':fuentes_json' => $fuentes_json,
        ':error'        => $error,
        ':creada'       => $ahora,
        ':actualizada'  => $ahora,
        ':finalizada'   => $finalizada,
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Historial de briefs, del más reciente al más antiguo.
 *
 * Dentro del mismo día, el de la noche va antes que el de la mañana porque es
 * el último que se generó. Filtros opcionales (los valores fuera del catálogo
 * se ignoran en vez de romper el listado):
 * - periodo: manana o noche.
 * - estado: uno del catálogo de estados.
 * - limite: cantidad máxima de filas; se ignora si no es positivo.
 */
function obtener_briefings(array $filtros = [], ?PDO $pdo = null): array {
    $pdo = conexion_briefing($pdo);

    $condiciones = [];
    $parametros = [];

    $periodo = trim((string) ($filtros['periodo'] ?? ''));
    if ($periodo !== '' && in_array($periodo, BRIEFING_PERIODOS, true)) {
        $condiciones[] = 'periodo = :periodo';
        $parametros[':periodo'] = $periodo;
    }

    $estado = trim((string) ($filtros['estado'] ?? ''));
    if ($estado !== '' && in_array($estado, BRIEFING_ESTADOS, true)) {
        $condiciones[] = 'estado = :estado';
        $parametros[':estado'] = $estado;
    }

    $sql = 'SELECT * FROM briefings';
    if ($condiciones !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $condiciones);
    }
    $sql .= "
        ORDER BY
            fecha DESC,
            CASE periodo WHEN 'noche' THEN 0 WHEN 'manana' THEN 1 ELSE 2 END ASC,
            id DESC
    ";

    $limite = (int) ($filtros['limite'] ?? 0);
    if ($limite > 0) {
        $sql .= ' LIMIT ' . $limite;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    return $stmt->fetchAll();
}

/**
 * El último brief generado, o null si todavía no hay ninguno.
 */
function obtener_ultimo_briefing(?PDO $pdo = null): ?array {
    $filas = obtener_briefings(['limite' => 1], $pdo);
    return $filas[0] ?? null;
}

/**
 * Marca un brief como en curso y limpia finalizada y error.
 *
 * Sirve para reintentar una generación que quedó completa, parcial o en error
 * sin arrastrar datos de la corrida anterior.
 *
 * @throws InvalidArgumentException si el brief no existe.
 */
function marcar_briefing_en_curso(int $id, ?PDO $pdo = null): void {
    $pdo = conexion_briefing($pdo);
    if (obtener_briefing_por_id($id, $pdo) === null) {
        throw new InvalidArgumentException('El brief indicado no existe.');
    }

    $stmt = $pdo->prepare('
        UPDATE briefings
        SET estado = :estado, error = NULL, finalizada = NULL, actualizada = :actualizada
        WHERE id = :id
    ');
    $stmt->execute([
        ':estado'      => 'en_curso',
        ':actualizada' => ahora_briefing(),
        ':id'          => $id,
    ]);
}

/**
 * Cierra un brief con un estado final y sella `finalizada`.
 *
 * Un brief completo no puede quedar con error; uno parcial exige resumen (el
 * fallback local determinista de S12); uno en error exige el motivo visible.
 * El resumen y el error que no se pasan se conservan de la fila anterior.
 *
 * @throws InvalidArgumentException si el estado no es final, falta el resumen
 *         o el error que ese estado exige, o el brief no existe.
 */
function finalizar_briefing(int $id, string $estado, array $datos = [], ?PDO $pdo = null): void {
    $pdo = conexion_briefing($pdo);

    $estado = trim($estado);
    if (!estado_briefing_es_final($estado)) {
        throw new InvalidArgumentException(
            'Sólo se puede finalizar un brief en estado completo, parcial o error (recibido: ' . $estado . ').'
        );
    }

    $actual = obtener_briefing_por_id($id, $pdo);
    if ($actual === null) {
        throw new InvalidArgumentException('El brief indicado no existe.');
    }

    $resumen = array_key_exists('resumen', $datos)
        ? normalizar_texto_briefing($datos['resumen'], 'resumen')
        : $actual['resumen'];

    if ($estado === 'completo') {
        $error = null;
    } elseif (array_key_exists('error', $datos)) {
        $error = normalizar_texto_briefing($datos['error'], 'error');
    } else {
        $error = $actual['error'];
    }

    if ($estado === 'parcial' && $resumen === null) {
        throw new InvalidArgumentException('Un brief parcial necesita un resumen.');
    }
    if ($estado === 'error' && $error === null) {
        throw new InvalidArgumentException('Un brief en error necesita un mensaje de error.');
    }

    $ahora = ahora_briefing();
    $stmt = $pdo->prepare('
        UPDATE briefings
        SET estado = :estado, resumen = :resumen, error = :error,
            finalizada = :finalizada, actualizada = :actualizada
        WHERE id = :id
    ');
    $stmt->execute([
        ':estado'      => $estado,
        ':resumen'     => $resumen,
        ':error'       => $error,
        ':finalizada'  => $ahora,
        ':actualizada' => $ahora,
        ':id'          => $id,
    ]);
}

/**
 * Etiqueta legible de un período, para la vista.
 */
function etiqueta_periodo_briefing(string $periodo): string {
    return match ($periodo) {
        'manana' => 'Mañana',
        'noche'  => 'Noche',
        default  => $periodo,
    };
}

/**
 * Etiqueta legible de un estado de brief, para la vista.
 */
function etiqueta_estado_briefing(string $estado): string {
    return match ($estado) {
        'en_curso' => 'En curso',
        'completo' => 'Completo',
        'parcial'  => 'Parcial',
        'error'    => 'Error',
        default    => 'Pendiente',
    };
}

/**
 * Clase de la píldora de estado, coherente con los tonos del resto del sitio.
 */
function clase_estado_briefing(string $estado): string {
    return 'estado-badge--' . $estado;
}
