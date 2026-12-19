<?php
/**
 * app/recordatorio.php
 * Recordatorios con fecha (DEC-008 en docs/05_decisiones.md).
 *
 * Por qué existe:
 * El gestor sólo conocía postulaciones ya realizadas. Una convocatoria que
 * abre el 07/12 y a la que todavía no te postulaste no tenía dónde vivir, así
 * que el aviso dependía de la memoria del usuario o de una alarma externa.
 *
 * Reglas:
 * - `titulo` y `fecha` son obligatorios; la fecha se guarda como YYYY-MM-DD.
 * - `hora` es opcional (HH:MM, 24 h): NULL significa recordatorio de todo el
 *   día. Existe porque dos entrevistas el mismo día necesitaban distinguirse
 *   sin escribir la hora dentro del título (DEC-011 en docs/05_decisiones.md).
 * - El estado NO se almacena: se calcula comparando `fecha` con hoy, igual que
 *   "Vencido" en postulaciones (DEC-003). Estados: hecho, vencido, hoy,
 *   proximo (dentro del horizonte) y pendiente.
 * - `hecho` es manual: sólo el usuario marca el recordatorio como cumplido.
 * - Cancelar también es manual y lo cierra sin darlo por cumplido (DEC-036):
 *   `hecho` = 1 (cerrado, deja de avisar) y `motivo_cancelacion` dice por qué.
 * - La relación con una postulación es opcional y no la renombra: si se borra
 *   la postulación, el recordatorio queda sin vínculo (ON DELETE SET NULL).
 *
 * Todas las funciones aceptan un PDO opcional para que los tests trabajen
 * sobre una base temporal en vez de la base real.
 */

require_once __DIR__ . '/config.php';

/** Días hacia adelante que el dashboard considera "próximo". */
const RECORDATORIO_HORIZONTE_DIAS = 7;

/** Motivos para cancelar un recordatorio sin cumplirlo, con su texto visible. */
const RECORDATORIO_MOTIVOS_CANCELACION = [
    'no_sigo'       => 'Ya no sigo con esto',
    'plazo_vencido' => 'Se me venció el plazo',
];

/**
 * Devuelve la conexión indicada o la de la aplicación.
 */
function conexion_recordatorio(?PDO $pdo = null): PDO {
    return $pdo instanceof PDO ? $pdo : obtener_conexion();
}

/**
 * Valida y normaliza una fecha a YYYY-MM-DD.
 * Acepta YYYY-MM-DD y d/m/Y (lo que escriben los formularios HTML).
 *
 * @throws InvalidArgumentException si la fecha está vacía o no es válida.
 */
function normalizar_fecha_recordatorio(string $fecha): string {
    $fecha = trim($fecha);
    if ($fecha === '') {
        throw new InvalidArgumentException('La fecha del recordatorio es obligatoria.');
    }
    foreach (['Y-m-d', 'd/m/Y'] as $formato) {
        $d = DateTimeImmutable::createFromFormat('!' . $formato, $fecha);
        if ($d !== false && $d->format($formato) === $fecha) {
            return $d->format('Y-m-d');
        }
    }
    throw new InvalidArgumentException('La fecha del recordatorio debe ser una fecha válida (AAAA-MM-DD).');
}

/**
 * Valida y normaliza la hora opcional a HH:MM (24 h).
 * Vacía o null significa recordatorio de todo el día y se guarda como NULL.
 *
 * @throws InvalidArgumentException si la hora no tiene el formato HH:MM.
 */
function normalizar_hora_recordatorio(?string $hora): ?string {
    $hora = trim((string) $hora);
    if ($hora === '') {
        return null;
    }
    if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora) !== 1) {
        throw new InvalidArgumentException('La hora del recordatorio debe tener el formato HH:MM (24 horas), por ejemplo 15:00.');
    }
    return $hora;
}

/**
 * Días que faltan para la fecha. Negativo si ya pasó, 0 si es hoy.
 */
function dias_hasta_recordatorio(string $fecha, ?string $hoy = null): int {
    $desde = new DateTimeImmutable($hoy ?? date('Y-m-d'));
    $hasta = new DateTimeImmutable($fecha);
    return (int) $desde->diff($hasta)->format('%r%a');
}

/**
 * Estado calculado de un recordatorio: cancelado, hecho, vencido, hoy, proximo o pendiente.
 */
function estado_recordatorio(array $recordatorio, ?string $hoy = null): string {
    if ((int) ($recordatorio['hecho'] ?? 0) === 1) {
        return empty($recordatorio['motivo_cancelacion']) ? 'hecho' : 'cancelado';
    }
    $dias = dias_hasta_recordatorio($recordatorio['fecha'], $hoy);
    if ($dias < 0) {
        return 'vencido';
    }
    if ($dias === 0) {
        return 'hoy';
    }
    if ($dias <= RECORDATORIO_HORIZONTE_DIAS) {
        return 'proximo';
    }
    return 'pendiente';
}

/**
 * Texto corto del tiempo restante, para mostrar al lado de la fecha.
 */
function texto_dias_recordatorio(array $recordatorio, ?string $hoy = null): string {
    if ((int) ($recordatorio['hecho'] ?? 0) === 1) {
        return empty($recordatorio['motivo_cancelacion']) ? 'Cumplido' : 'Cancelado';
    }
    $dias = dias_hasta_recordatorio($recordatorio['fecha'], $hoy);
    if ($dias === 0) {
        return 'Hoy' . sufijo_hora_recordatorio($recordatorio);
    }
    if ($dias === 1) {
        return 'Mañana' . sufijo_hora_recordatorio($recordatorio);
    }
    if ($dias > 1) {
        return 'En ' . $dias . ' días' . sufijo_hora_recordatorio($recordatorio);
    }
    return 'Venció hace ' . abs($dias) . ' día(s)' . sufijo_hora_recordatorio($recordatorio);
}

/**
 * Sufijo con la hora para el texto del tiempo restante: " · 15:00".
 * Vacío cuando el recordatorio es de todo el día.
 */
function sufijo_hora_recordatorio(array $recordatorio): string {
    $hora = trim((string) ($recordatorio['hora'] ?? ''));
    return $hora === '' ? '' : ' · ' . $hora;
}

/**
 * Clase Bootstrap del badge según el estado calculado.
 */
function clase_badge_recordatorio(array $recordatorio, ?string $hoy = null): string {
    return match (estado_recordatorio($recordatorio, $hoy)) {
        'hecho', 'cancelado' => 'text-bg-secondary',
        'vencido'   => 'text-bg-danger',
        'hoy'       => 'text-bg-warning',
        'proximo'   => 'text-bg-info',
        default     => 'text-bg-light',
    };
}

/**
 * Lista los recordatorios. Por defecto incluye los cumplidos.
 * Orden: pendientes primero (por fecha ascendente), cumplidos al final.
 * Dentro del mismo día van primero los que tienen hora (ascendente) y al
 * final los de todo el día, que no tienen hora que ordenar.
 */
function obtener_recordatorios(bool $incluir_hechos = true, ?PDO $pdo = null): array {
    $sql = 'SELECT * FROM recordatorios';
    if (!$incluir_hechos) {
        $sql .= ' WHERE hecho = 0';
    }
    $sql .= ' ORDER BY hecho ASC, fecha ASC, hora IS NULL ASC, hora ASC, id ASC';
    return conexion_recordatorio($pdo)->query($sql)->fetchAll();
}

/**
 * Recordatorios pendientes que vencen dentro del horizonte (incluye vencidos).
 * Es lo que alimenta el aviso del dashboard.
 * Mismo criterio de orden que el listado: fecha, hora y todo el día al final.
 */
function obtener_recordatorios_proximos(int $dias = RECORDATORIO_HORIZONTE_DIAS, ?PDO $pdo = null): array {
    $limite = (new DateTimeImmutable(date('Y-m-d')))
        ->modify('+' . max(0, $dias) . ' days')
        ->format('Y-m-d');

    $stmt = conexion_recordatorio($pdo)->prepare('
        SELECT * FROM recordatorios
        WHERE hecho = 0 AND fecha <= :limite
        ORDER BY fecha ASC, hora IS NULL ASC, hora ASC, id ASC
    ');
    $stmt->execute([':limite' => $limite]);
    return $stmt->fetchAll();
}

/**
 * Cantidad de recordatorios que exigen atención (vencidos o dentro del horizonte).
 */
function contar_recordatorios_atencion(?PDO $pdo = null): int {
    return count(obtener_recordatorios_proximos(RECORDATORIO_HORIZONTE_DIAS, $pdo));
}

/**
 * Recordatorios que ya tocan: pendientes cuya fecha es hoy o anterior.
 *
 * Es lo que dispara la toma de pantalla completa. Incluye los vencidos a
 * propósito: si la fecha pasó y nunca se marcó, la postulación sigue sin
 * hacerse y el recordatorio tiene que seguir reclamando atención.
 *
 * @return array Lista ordenada por fecha ascendente (el más viejo primero).
 */
function recordatorios_para_toma(?PDO $pdo = null): array {
    $stmt = conexion_recordatorio($pdo)->prepare('
        SELECT * FROM recordatorios
        WHERE hecho = 0 AND fecha <= :hoy
        ORDER BY fecha ASC, id ASC
    ');
    $stmt->execute([':hoy' => date('Y-m-d')]);
    return $stmt->fetchAll();
}

/**
 * Devuelve un recordatorio por id, o null si no existe.
 */
function obtener_recordatorio_por_id(int $id, ?PDO $pdo = null): ?array {
    $stmt = conexion_recordatorio($pdo)->prepare('SELECT * FROM recordatorios WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch();
    return $fila ?: null;
}

/**
 * Valida los datos de un recordatorio y devuelve el arreglo limpio.
 */
function normalizar_recordatorio(array $datos): array {
    $titulo = trim((string) ($datos['titulo'] ?? ''));
    if ($titulo === '') {
        throw new InvalidArgumentException('El título del recordatorio es obligatorio.');
    }

    $vacio = fn(string $clave): ?string => trim((string) ($datos[$clave] ?? '')) === '' ? null : trim((string) $datos[$clave]);

    $postulacion_id = $datos['postulacion_id'] ?? '';
    $postulacion_id = ($postulacion_id === '' || $postulacion_id === null) ? null : (int) $postulacion_id;

    return [
        'titulo'         => $titulo,
        'entidad'        => $vacio('entidad'),
        'puesto'         => $vacio('puesto'),
        'url'            => $vacio('url'),
        'fecha'          => normalizar_fecha_recordatorio((string) ($datos['fecha'] ?? '')),
        'hora'           => normalizar_hora_recordatorio($datos['hora'] ?? null),
        'postulacion_id' => $postulacion_id,
        'notas'          => $vacio('notas'),
    ];
}

/**
 * Crea un recordatorio y devuelve su id.
 */
function crear_recordatorio(array $datos, ?PDO $pdo = null): int {
    $limpio = normalizar_recordatorio($datos);
    $pdo = conexion_recordatorio($pdo);

    $stmt = $pdo->prepare('
        INSERT INTO recordatorios (titulo, entidad, puesto, url, fecha, hora, postulacion_id, notas, hecho)
        VALUES (:titulo, :entidad, :puesto, :url, :fecha, :hora, :postulacion_id, :notas, 0)
    ');
    $stmt->execute([
        ':titulo'         => $limpio['titulo'],
        ':entidad'        => $limpio['entidad'],
        ':puesto'         => $limpio['puesto'],
        ':url'            => $limpio['url'],
        ':fecha'          => $limpio['fecha'],
        ':hora'           => $limpio['hora'],
        ':postulacion_id' => $limpio['postulacion_id'],
        ':notas'          => $limpio['notas'],
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Actualiza un recordatorio existente.
 *
 * @throws InvalidArgumentException si el id no existe o los datos no son válidos.
 */
function actualizar_recordatorio(int $id, array $datos, ?PDO $pdo = null): void {
    $pdo = conexion_recordatorio($pdo);
    if (obtener_recordatorio_por_id($id, $pdo) === null) {
        throw new InvalidArgumentException('El recordatorio indicado no existe.');
    }
    $limpio = normalizar_recordatorio($datos);

    $stmt = $pdo->prepare('
        UPDATE recordatorios
        SET titulo = :titulo, entidad = :entidad, puesto = :puesto, url = :url,
            fecha = :fecha, hora = :hora, postulacion_id = :postulacion_id, notas = :notas
        WHERE id = :id
    ');
    $stmt->execute([
        ':titulo'         => $limpio['titulo'],
        ':entidad'        => $limpio['entidad'],
        ':puesto'         => $limpio['puesto'],
        ':url'            => $limpio['url'],
        ':fecha'          => $limpio['fecha'],
        ':hora'           => $limpio['hora'],
        ':postulacion_id' => $limpio['postulacion_id'],
        ':notas'          => $limpio['notas'],
        ':id'             => $id,
    ]);
}

/**
 * Marca el recordatorio como cumplido (true) o lo vuelve a dejar pendiente (false).
 * En ambos casos borra el motivo si antes se había cancelado.
 *
 * @throws InvalidArgumentException si el id no existe.
 */
function marcar_recordatorio(int $id, bool $hecho = true, ?PDO $pdo = null): void {
    $pdo = conexion_recordatorio($pdo);
    if (obtener_recordatorio_por_id($id, $pdo) === null) {
        throw new InvalidArgumentException('El recordatorio indicado no existe.');
    }
    $stmt = $pdo->prepare('UPDATE recordatorios SET hecho = :hecho, motivo_cancelacion = NULL WHERE id = :id');
    $stmt->execute([':hecho' => $hecho ? 1 : 0, ':id' => $id]);
}

/**
 * Cancela un recordatorio: deja de avisar, pero no cuenta como cumplido.
 * No toca la postulación vinculada.
 *
 * @throws InvalidArgumentException si el id no existe, ya está cerrado o el motivo no es válido.
 */
function cancelar_recordatorio(int $id, string $motivo, ?PDO $pdo = null): void {
    if (!isset(RECORDATORIO_MOTIVOS_CANCELACION[$motivo])) {
        throw new InvalidArgumentException('Indica por qué cancelas el recordatorio.');
    }
    $stmt = conexion_recordatorio($pdo)->prepare('
        UPDATE recordatorios SET hecho = 1, motivo_cancelacion = :motivo WHERE id = :id AND hecho = 0
    ');
    $stmt->execute([':motivo' => $motivo, ':id' => $id]);
    if ($stmt->rowCount() === 0) {
        throw new InvalidArgumentException('El recordatorio no existe o ya está cerrado.');
    }
}

/**
 * Elimina un recordatorio.
 *
 * @throws InvalidArgumentException si el id no existe.
 */
function eliminar_recordatorio(int $id, ?PDO $pdo = null): void {
    $pdo = conexion_recordatorio($pdo);
    if (obtener_recordatorio_por_id($id, $pdo) === null) {
        throw new InvalidArgumentException('El recordatorio indicado no existe.');
    }
    $stmt = $pdo->prepare('DELETE FROM recordatorios WHERE id = :id');
    $stmt->execute([':id' => $id]);
}
