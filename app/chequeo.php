<?php
/**
 * app/chequeo.php
 * Chequeo rápido de empresa con cinco señales (T2 de
 * odd/tasks/chequeo-empresa.md; S1, S2, S3, S4 y S5).
 *
 * Por qué existe:
 * El usuario quiere saber si una empresa es confiable ANTES de priorizar o
 * postular. No es un about de entrevista: son cinco señales verificables, cada
 * una con tres valores, y un veredicto que se calcula al leer.
 *
 * Reglas:
 * - Cada señal acepta únicamente `si`, `no` o `no_dice` (S1). Nunca texto
 *   libre: el valor de la señal es un catálogo cerrado.
 * - El veredicto se CALCULA en `calcular_veredicto()` y no se guarda (S2).
 *   El orden de las reglas es el de la spec: puente, descartar, dudar,
 *   postular y, por falta de información, dudar con tres o más `no_dice`.
 * - Un chequeo existe para cualquier postulación, sea `Ideal`, `Alta`, `Media`
 *   o `Normal` (S3): acá no hay prioridad mínima, porque el chequeo sirve
 *   justamente para decidir la prioridad.
 * - Hay como máximo un chequeo por postulación (S4): guardar de nuevo
 *   actualiza la fila existente y refresca `actualizada`, sin duplicar el
 *   historial. La base lo garantiza con `UNIQUE(postulacion_id)`.
 * - El chequeo es información de apoyo (S5): no cambia `estado`, no cambia
 *   `prioridad` y no renueva `fecha_ultima_actualizacion` de la postulación.
 *
 * Todas las funciones aceptan un PDO opcional para que los tests trabajen
 * sobre una base temporal en vez de la base real.
 */

require_once __DIR__ . '/config.php';

/** Las cinco señales del chequeo, en el orden de la spec (S1). */
const CHEQUEO_SENALES = [
    'planilla',
    'modalidad_real',
    'sede_viable',
    'reputacion',
    'sin_quejas_plata',
];

/** Valores posibles de cada señal (S1). Nada de texto libre. */
const CHEQUEO_ESTADOS_SENAL = ['si', 'no', 'no_dice'];

/** Veredictos posibles; siempre calculados, nunca guardados (S2). */
const CHEQUEO_VEREDICTOS = ['postular', 'dudar', 'puente', 'descartar'];

/** Cantidad de señales en `no_dice` que deja el veredicto en `dudar` (S2). */
const CHEQUEO_NO_DICE_LIMITE = 3;

/**
 * Devuelve la conexión indicada o la de la aplicación.
 */
function conexion_chequeo(?PDO $pdo = null): PDO {
    return $pdo instanceof PDO ? $pdo : obtener_conexion();
}

/**
 * Marca de tiempo completa: la que usan creada y actualizada.
 */
function ahora_chequeo(): string {
    return date('Y-m-d H:i:s');
}

/**
 * Valida el valor de una señal contra su catálogo (S1).
 *
 * @throws InvalidArgumentException si el valor no es `si`, `no` o `no_dice`.
 */
function normalizar_estado_senal(string $valor, string $senal): string {
    $valor = trim($valor);
    if (!in_array($valor, CHEQUEO_ESTADOS_SENAL, true)) {
        throw new InvalidArgumentException(
            'La señal "' . $senal . '" sólo acepta si, no o no_dice.'
        );
    }
    return $valor;
}

/**
 * Valida las cinco señales y las devuelve normalizadas, en el orden del
 * catálogo (S1).
 *
 * Las cinco son obligatorias: un chequeo a medias no permite calcular el
 * veredicto sin inventar datos.
 *
 * @throws InvalidArgumentException si falta una señal o su valor no es válido.
 */
function normalizar_senales(array $datos): array {
    $senales = [];
    foreach (CHEQUEO_SENALES as $senal) {
        $valor = $datos[$senal] ?? null;
        if (!is_string($valor)) {
            throw new InvalidArgumentException('El chequeo necesita las cinco señales.');
        }
        $senales[$senal] = normalizar_estado_senal($valor, $senal);
    }
    return $senales;
}

/**
 * Calcula el veredicto a partir de las cinco señales (S2).
 *
 * Las reglas se aplican en el orden de la spec y la primera que coincide
 * decide:
 * 1. `planilla = no` y `sede_viable = si` → `puente`.
 * 2. dos o más señales en `no` → `descartar`.
 * 3. una sola señal en `no` → `dudar`.
 * 4. ninguna señal en `no` → `postular`.
 * 5. tres o más señales en `no_dice` → `dudar` por falta de información.
 *
 * @throws InvalidArgumentException si las señales no son válidas.
 */
function calcular_veredicto(array $senales): string {
    $senales = normalizar_senales($senales);

    if ($senales['planilla'] === 'no' && $senales['sede_viable'] === 'si') {
        return 'puente';
    }

    $no = count(array_keys($senales, 'no', true));
    if ($no >= 2) {
        return 'descartar';
    }
    if ($no === 1) {
        return 'dudar';
    }

    // Sin ninguna señal en `no`, la falta de información todavía puede dudar.
    $no_dice = count(array_keys($senales, 'no_dice', true));
    if ($no_dice >= CHEQUEO_NO_DICE_LIMITE) {
        return 'dudar';
    }

    return 'postular';
}

/**
 * Agrega el veredicto calculado a una fila de chequeo (S2).
 *
 * El veredicto no vive en la base: cada lectura lo recalcula.
 */
function con_veredicto(array $fila): array {
    $senales = [];
    foreach (CHEQUEO_SENALES as $senal) {
        $senales[$senal] = (string) ($fila[$senal] ?? '');
    }
    $fila['veredicto'] = calcular_veredicto($senales);
    return $fila;
}

/**
 * Guarda el chequeo de una postulación: crea el primero o actualiza el que ya
 * existe (S4).
 *
 * Nunca toca la postulación (S5): sólo escribe en chequeos_empresa.
 *
 * @return int id de la fila del chequeo.
 * @throws InvalidArgumentException si la postulación o las señales no son
 *         válidas.
 */
function guardar_chequeo(array $datos, ?PDO $pdo = null): int {
    $pdo = conexion_chequeo($pdo);

    $valor = $datos['postulacion_id'] ?? null;
    $postulacion_id = 0;
    if (is_int($valor) && $valor > 0) {
        $postulacion_id = $valor;
    } elseif (is_string($valor) && preg_match('/^\d+$/', trim($valor)) === 1) {
        $postulacion_id = (int) trim($valor);
    }
    if ($postulacion_id <= 0) {
        throw new InvalidArgumentException('El chequeo necesita una postulación válida.');
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM postulaciones WHERE id = :id');
    $stmt->execute([':id' => $postulacion_id]);
    if ((int) $stmt->fetchColumn() === 0) {
        throw new InvalidArgumentException('La postulación indicada no existe.');
    }

    $senales = normalizar_senales($datos);
    $ahora = ahora_chequeo();

    $stmt = $pdo->prepare('SELECT id FROM chequeos_empresa WHERE postulacion_id = :postulacion_id');
    $stmt->execute([':postulacion_id' => $postulacion_id]);
    $id = $stmt->fetchColumn();

    if ($id !== false && $id !== null) {
        $id = (int) $id;
        $stmt = $pdo->prepare('
            UPDATE chequeos_empresa
            SET planilla = :planilla, modalidad_real = :modalidad_real,
                sede_viable = :sede_viable, reputacion = :reputacion,
                sin_quejas_plata = :sin_quejas_plata, actualizada = :actualizada
            WHERE id = :id
        ');
        $stmt->execute([
            ':planilla'         => $senales['planilla'],
            ':modalidad_real'   => $senales['modalidad_real'],
            ':sede_viable'      => $senales['sede_viable'],
            ':reputacion'       => $senales['reputacion'],
            ':sin_quejas_plata' => $senales['sin_quejas_plata'],
            ':actualizada'      => $ahora,
            ':id'               => $id,
        ]);
        return $id;
    }

    $stmt = $pdo->prepare('
        INSERT INTO chequeos_empresa
            (postulacion_id, planilla, modalidad_real, sede_viable, reputacion,
             sin_quejas_plata, creada, actualizada)
        VALUES
            (:postulacion_id, :planilla, :modalidad_real, :sede_viable, :reputacion,
             :sin_quejas_plata, :creada, :actualizada)
    ');
    $stmt->execute([
        ':postulacion_id'   => $postulacion_id,
        ':planilla'         => $senales['planilla'],
        ':modalidad_real'   => $senales['modalidad_real'],
        ':sede_viable'      => $senales['sede_viable'],
        ':reputacion'       => $senales['reputacion'],
        ':sin_quejas_plata' => $senales['sin_quejas_plata'],
        ':creada'           => $ahora,
        ':actualizada'      => $ahora,
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Chequeo vigente de una postulación, con su veredicto calculado (S2, S4).
 *
 * Devuelve null si la postulación todavía no tiene chequeo.
 */
function obtener_chequeo_por_postulacion(int $postulacion_id, ?PDO $pdo = null): ?array {
    if ($postulacion_id <= 0) {
        return null;
    }
    $stmt = conexion_chequeo($pdo)->prepare(
        'SELECT * FROM chequeos_empresa WHERE postulacion_id = :postulacion_id'
    );
    $stmt->execute([':postulacion_id' => $postulacion_id]);
    $fila = $stmt->fetch();
    return $fila ? con_veredicto($fila) : null;
}

/**
 * Lista los chequeos guardados con los datos de su postulación y el veredicto
 * calculado, del más reciente al más viejo.
 */
function listar_chequeos(?PDO $pdo = null): array {
    $stmt = conexion_chequeo($pdo)->query('
        SELECT c.*, p.empresa, p.puesto, p.prioridad
        FROM chequeos_empresa c
        JOIN postulaciones p ON p.id = c.postulacion_id
        ORDER BY c.actualizada DESC, c.id DESC
    ');

    $filas = [];
    foreach ($stmt->fetchAll() as $fila) {
        $filas[] = con_veredicto($fila);
    }
    return $filas;
}

/**
 * Resumen de veredictos: total de chequeos y cuántos hay de cada veredicto.
 *
 * Los cuatro veredictos siempre están en el arreglo, aunque estén en cero.
 */
function resumen_chequeos(?PDO $pdo = null): array {
    $resumen = ['total' => 0];
    foreach (CHEQUEO_VEREDICTOS as $veredicto) {
        $resumen[$veredicto] = 0;
    }

    foreach (listar_chequeos($pdo) as $fila) {
        $resumen['total']++;
        $resumen[$fila['veredicto']]++;
    }

    return $resumen;
}
