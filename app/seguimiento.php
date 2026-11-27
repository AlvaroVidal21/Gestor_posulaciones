<?php
/**
 * app/seguimiento.php
 * Historial de negociaciones de una postulación o de un contacto entrante.
 *
 * Por qué existe (DEC-006 en docs/05_decisiones.md):
 * El estado de una postulación solo dice si sigue vigente o fue rechazada.
 * No dice en qué quedó la conversación con el reclutador: si hubo contacto,
 * entrevista, condiciones ofrecidas o por qué se cerró. Ese historial vive
 * aquí y NO modifica las reglas de negocio del estado (ver 02_reglas_negocio.md).
 *
 * Una negociación puede existir sin postulación previa (por ejemplo, un
 * reclutador que escribe ofreciendo un puesto): en ese caso se guarda
 * empresa y puesto en el propio seguimiento.
 */

require_once __DIR__ . '/config.php';

const SEGUIMIENTO_MEDIOS = ['whatsapp', 'llamada', 'correo', 'portal', 'presencial'];
const SEGUIMIENTO_TIPOS = ['contacto', 'entrevista', 'condiciones', 'oferta', 'cierre'];
const SEGUIMIENTO_RESULTADOS = ['pendiente', 'interesado', 'sin_respuesta', 'descartado', 'aceptado'];

/**
 * Registra una entrada del historial de negociación.
 *
 * @param array $datos postulacion_id (opcional), empresa, puesto, medio, contacto,
 *                     tipo, resultado, detalle y fecha (opcional, por defecto ahora)
 * @return int ID del seguimiento creado
 * @throws InvalidArgumentException si faltan datos obligatorios o no son válidos
 */
function crear_seguimiento(array $datos): int {
    $postulacion_id = isset($datos['postulacion_id']) && $datos['postulacion_id'] !== ''
        ? (int) $datos['postulacion_id'] : null;
    $empresa = trim($datos['empresa'] ?? '');
    $puesto = trim($datos['puesto'] ?? '');
    $medio = trim($datos['medio'] ?? '');
    $tipo = trim($datos['tipo'] ?? '');
    $resultado = trim($datos['resultado'] ?? '');
    $contacto = trim($datos['contacto'] ?? '');
    $detalle = trim($datos['detalle'] ?? '');
    $fecha = trim($datos['fecha'] ?? '') ?: date('Y-m-d H:i:s');

    if ($postulacion_id === null && $empresa === '') {
        throw new InvalidArgumentException('Indicá una postulación o el nombre de la empresa.');
    }
    if (!in_array($medio, SEGUIMIENTO_MEDIOS, true)) {
        throw new InvalidArgumentException('Medio de contacto inválido.');
    }
    if (!in_array($tipo, SEGUIMIENTO_TIPOS, true)) {
        throw new InvalidArgumentException('Tipo de gestión inválido.');
    }
    if (!in_array($resultado, SEGUIMIENTO_RESULTADOS, true)) {
        throw new InvalidArgumentException('Resultado inválido.');
    }

    $pdo = obtener_conexion();
    $stmt = $pdo->prepare('
        INSERT INTO seguimientos (postulacion_id, empresa, puesto, fecha, medio, contacto, tipo, resultado, detalle)
        VALUES (:postulacion_id, :empresa, :puesto, :fecha, :medio, :contacto, :tipo, :resultado, :detalle)
    ');
    $stmt->execute([
        ':postulacion_id' => $postulacion_id,
        ':empresa' => $empresa ?: null,
        ':puesto' => $puesto ?: null,
        ':fecha' => $fecha,
        ':medio' => $medio,
        ':contacto' => $contacto ?: null,
        ':tipo' => $tipo,
        ':resultado' => $resultado,
        ':detalle' => $detalle ?: null,
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Devuelve el historial de una postulación, del más antiguo al más reciente.
 */
function obtener_seguimientos(int $postulacion_id): array {
    $pdo = obtener_conexion();
    $stmt = $pdo->prepare('SELECT * FROM seguimientos WHERE postulacion_id = :id ORDER BY fecha ASC, id ASC');
    $stmt->execute([':id' => $postulacion_id]);
    return $stmt->fetchAll();
}

/**
 * Devuelve una negociación por su ID.
 */
function obtener_negociacion_por_id(int $id): ?array {
    $pdo = obtener_conexion();
    $stmt = $pdo->prepare('SELECT * FROM seguimientos WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch();
    return $fila ?: null;
}

/**
 * Agrupa el historial en negociaciones: una por postulación y una por contacto
 * entrante sin postulación (empresa + puesto).
 *
 * @return array Lista con: clave, empresa, puesto, postulacion_id, entradas,
 *               ultimo (último seguimiento), resultado_actual
 */
function obtener_negociaciones(): array {
    $pdo = obtener_conexion();
    $filas = $pdo->query('
        SELECT s.*, p.empresa AS p_empresa, p.puesto AS p_puesto
        FROM seguimientos s
        LEFT JOIN postulaciones p ON p.id = s.postulacion_id
        ORDER BY s.fecha ASC, s.id ASC
    ')->fetchAll();

    $grupos = [];
    foreach ($filas as $f) {
        $clave = $f['postulacion_id'] !== null
            ? 'postulacion-' . $f['postulacion_id']
            : 'contacto-' . strtolower(($f['empresa'] ?? '') . '|' . ($f['puesto'] ?? ''));

        if (!isset($grupos[$clave])) {
            $grupos[$clave] = [
                'clave' => $clave,
                'postulacion_id' => $f['postulacion_id'] !== null ? (int) $f['postulacion_id'] : null,
                'empresa' => $f['p_empresa'] ?? $f['empresa'] ?? 'Sin empresa',
                'puesto' => $f['p_puesto'] ?? $f['puesto'] ?? '',
                'entradas' => [],
            ];
        }
        $grupos[$clave]['entradas'][] = $f;
        $grupos[$clave]['ultimo'] = $f;
        $grupos[$clave]['resultado_actual'] = $f['resultado'];
    }

    // Ordenar por fecha del último movimiento, más reciente primero
    uasort($grupos, fn($a, $b) => strcmp($b['ultimo']['fecha'], $a['ultimo']['fecha']));
    return array_values($grupos);
}

/**
 * Cuenta negociaciones por resultado actual.
 */
function resumen_negociaciones(array $negociaciones): array {
    $resumen = array_fill_keys(SEGUIMIENTO_RESULTADOS, 0);
    foreach ($negociaciones as $n) {
        $r = $n['resultado_actual'] ?? 'pendiente';
        $resumen[$r] = ($resumen[$r] ?? 0) + 1;
    }
    return $resumen;
}

/**
 * Clase Bootstrap del badge según el resultado.
 */
function badge_resultado(string $resultado): string {
    return match ($resultado) {
        'aceptado' => 'text-bg-success',
        'interesado' => 'text-bg-primary',
        'pendiente' => 'text-bg-secondary',
        'sin_respuesta' => 'text-bg-warning',
        'descartado' => 'text-bg-dark',
        default => 'text-bg-light',
    };
}

/**
 * Color del punto del timeline según el tipo de gestión.
 */
function color_tipo(string $tipo): string {
    return match ($tipo) {
        'contacto' => 'secondary',
        'entrevista' => 'primary',
        'condiciones' => 'warning',
        'oferta' => 'success',
        'cierre' => 'dark',
        default => 'light',
    };
}

/**
 * Texto legible de la fecha de un seguimiento.
 */
function fecha_seguimiento(string $fecha): string {
    $ts = strtotime($fecha);
    if ($ts === false) {
        return $fecha;
    }
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'set', 'oct', 'nov', 'dic'];
    return date('d', $ts) . ' ' . $meses[(int) date('n', $ts) - 1] . ' ' . date('H:i', $ts);
}
