<?php
/**
 * app/ficha_puesto.php
 * Lógica de Ficha Conceptual del Puesto / Chuleta de llamada (DEC-020).
 *
 * Por qué existe:
 * Cuando llama un reclutador, el usuario necesita buscar la postulación y leer
 * en segundos los conceptos clave del rubro (ej. cobranza preventiva, temprana,
 * tardía, castigada), qué hace el puesto y qué se espera hacer.
 *
 * Reglas:
 * - Relación 1 a 1 opcional con `postulaciones` (ON DELETE CASCADE).
 * - Guardar, copiar o eliminar una ficha NUNCA altera `estado` ni
 *   `fecha_ultima_actualizacion` en `postulaciones`.
 * - La generación asistida usa únicamente OpenCode Go
 *   (`opencode-go/deepseek-v4.1-flash`).
 *
 * Todas las funciones de BD aceptan un PDO opcional para pruebas en bases
 * temporales sin tocar la base real.
 */

require_once __DIR__ . '/config.php';

const FICHA_MODELO_IA = 'opencode-go/deepseek-v4.1-flash';

function conexion_ficha(?PDO $pdo = null): PDO {
    return $pdo instanceof PDO ? $pdo : obtener_conexion();
}

function ahora_ficha(): string {
    return date('Y-m-d H:i:s');
}

function texto_opcional_ficha($valor): ?string {
    $limpio = trim((string) $valor);
    return $limpio === '' ? null : $limpio;
}

function postulacion_existe_para_ficha(int $postulacion_id, PDO $db): bool {
    if ($postulacion_id <= 0) {
        return false;
    }
    $stmt = $db->prepare('SELECT 1 FROM postulaciones WHERE id = :id');
    $stmt->execute([':id' => $postulacion_id]);
    return $stmt->fetchColumn() !== false;
}

function obtener_ficha_por_postulacion(int $postulacion_id, ?PDO $pdo = null): ?array {
    $stmt = conexion_ficha($pdo)->prepare('SELECT * FROM fichas_puesto WHERE postulacion_id = :pid');
    $stmt->execute([':pid' => $postulacion_id]);
    $fila = $stmt->fetch();
    return $fila === false ? null : $fila;
}

/**
 * Crea o actualiza la ficha conceptual de una postulación.
 * Exige que la postulación exista y que al menos una sección tenga contenido.
 */
function guardar_ficha_puesto(int $postulacion_id, array $datos, ?PDO $pdo = null): int {
    $db = conexion_ficha($pdo);
    if (!postulacion_existe_para_ficha($postulacion_id, $db)) {
        throw new InvalidArgumentException('La postulación indicada no existe.');
    }

    $resumen_rol     = texto_opcional_ficha($datos['resumen_rol'] ?? null);
    $conceptos_clave = texto_opcional_ficha($datos['conceptos_clave'] ?? null);
    $que_hacer       = texto_opcional_ficha($datos['que_hacer'] ?? null);
    $preguntas_clave = texto_opcional_ficha($datos['preguntas_clave'] ?? null);

    if ($resumen_rol === null && $conceptos_clave === null && $que_hacer === null && $preguntas_clave === null) {
        throw new InvalidArgumentException('Escribe al menos una sección antes de guardar la ficha.');
    }

    $generada_por = texto_opcional_ficha($datos['generada_por'] ?? null) ?? 'manual';
    $ahora = ahora_ficha();

    $existente = obtener_ficha_por_postulacion($postulacion_id, $db);
    if ($existente !== null) {
        $stmt = $db->prepare("
            UPDATE fichas_puesto
            SET resumen_rol = :resumen_rol,
                conceptos_clave = :conceptos_clave,
                que_hacer = :que_hacer,
                preguntas_clave = :preguntas_clave,
                generada_por = :generada_por,
                actualizada = :actualizada
            WHERE postulacion_id = :pid
        ");
        $stmt->execute([
            ':resumen_rol'     => $resumen_rol,
            ':conceptos_clave' => $conceptos_clave,
            ':que_hacer'       => $que_hacer,
            ':preguntas_clave' => $preguntas_clave,
            ':generada_por'    => $generada_por,
            ':actualizada'     => $ahora,
            ':pid'             => $postulacion_id,
        ]);
        return (int) $existente['id'];
    }

    $stmt = $db->prepare("
        INSERT INTO fichas_puesto (
            postulacion_id, resumen_rol, conceptos_clave, que_hacer,
            preguntas_clave, generada_por, creada, actualizada
        ) VALUES (
            :pid, :resumen_rol, :conceptos_clave, :que_hacer,
            :preguntas_clave, :generada_por, :creada, :actualizada
        )
    ");
    $stmt->execute([
        ':pid'             => $postulacion_id,
        ':resumen_rol'     => $resumen_rol,
        ':conceptos_clave' => $conceptos_clave,
        ':que_hacer'       => $que_hacer,
        ':preguntas_clave' => $preguntas_clave,
        ':generada_por'    => $generada_por,
        ':creada'          => $ahora,
        ':actualizada'     => $ahora,
    ]);

    return (int) $db->lastInsertId();
}

/**
 * Copia la ficha conceptual de otra postulación (útil para puestos parecidos,
 * por ejemplo varias postulaciones de Cobranzas o Back Office).
 */
function copiar_ficha_puesto(int $origen_postulacion_id, int $destino_postulacion_id, ?PDO $pdo = null): int {
    $db = conexion_ficha($pdo);
    if ($origen_postulacion_id === $destino_postulacion_id) {
        throw new InvalidArgumentException('Elige una postulación distinta para copiar la ficha.');
    }
    $origen = obtener_ficha_por_postulacion($origen_postulacion_id, $db);
    if ($origen === null) {
        throw new InvalidArgumentException('La postulación de origen no tiene ficha conceptual.');
    }

    return guardar_ficha_puesto($destino_postulacion_id, [
        'resumen_rol'     => $origen['resumen_rol'],
        'conceptos_clave' => $origen['conceptos_clave'],
        'que_hacer'       => $origen['que_hacer'],
        'preguntas_clave' => $origen['preguntas_clave'],
        'generada_por'    => 'copiada',
    ], $db);
}

function eliminar_ficha_puesto(int $postulacion_id, ?PDO $pdo = null): bool {
    $stmt = conexion_ficha($pdo)->prepare('DELETE FROM fichas_puesto WHERE postulacion_id = :pid');
    $stmt->execute([':pid' => $postulacion_id]);
    return $stmt->rowCount() > 0;
}

/**
 * Mapa [postulacion_id => true] de postulaciones que ya tienen ficha.
 * Tolerante si la tabla aún no fue migrada (devuelve arreglo vacío).
 */
function ids_postulaciones_con_ficha(?PDO $pdo = null): array {
    $db = conexion_ficha($pdo);
    $existe = (int) $db->query("
        SELECT COUNT(*) FROM sqlite_master
        WHERE type = 'table' AND name = 'fichas_puesto'
    ")->fetchColumn();
    if ($existe === 0) {
        return [];
    }
    $mapa = [];
    foreach ($db->query('SELECT postulacion_id FROM fichas_puesto') as $fila) {
        $mapa[(int) $fila['postulacion_id']] = true;
    }
    return $mapa;
}

/**
 * Lista fichas existentes (con empresa y puesto) para ofrecer copia en 1 clic.
 */
function listar_fichas_para_copiar(int $excluir_postulacion_id = 0, ?PDO $pdo = null): array {
    $stmt = conexion_ficha($pdo)->prepare("
        SELECT f.postulacion_id, p.empresa, p.puesto, f.actualizada
        FROM fichas_puesto f
        INNER JOIN postulaciones p ON p.id = f.postulacion_id
        WHERE f.postulacion_id != :excluir
        ORDER BY f.actualizada DESC, p.empresa ASC
    ");
    $stmt->execute([':excluir' => $excluir_postulacion_id]);
    return $stmt->fetchAll();
}

/**
 * Genera un borrador de ficha conceptual usando OpenCode Go
 * (`opencode-go/deepseek-v4.1-flash`) a través de scripts/generar_ficha_puesto.py.
 *
 * @throws RuntimeException si el script falla o devuelve un JSON inválido.
 */
function generar_ficha_con_opencode(array $postulacion): array {
    $script = __DIR__ . '/../scripts/generar_ficha_puesto.py';
    if (!is_file($script)) {
        throw new RuntimeException('No se encontró scripts/generar_ficha_puesto.py.');
    }

    $entrada = json_encode([
        'empresa'    => (string) ($postulacion['empresa'] ?? ''),
        'puesto'     => (string) ($postulacion['puesto'] ?? ''),
        'notas'      => (string) ($postulacion['notas'] ?? ''),
        'url_oferta' => (string) ($postulacion['url_oferta'] ?? ''),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $descriptores = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $proceso = proc_open(['python3', $script], $descriptores, $pipes);
    if (!is_resource($proceso)) {
        throw new RuntimeException('No se pudo iniciar el generador de ficha.');
    }

    fwrite($pipes[0], $entrada);
    fclose($pipes[0]);

    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);

    $codigo = proc_close($proceso);
    $respuesta = json_decode((string) $stdout, true);

    if ($codigo !== 0 || !is_array($respuesta) || empty($respuesta['ok'])) {
        $detalle = is_array($respuesta) && !empty($respuesta['error'])
            ? (string) $respuesta['error']
            : trim((string) $stderr);
        throw new RuntimeException($detalle !== '' ? $detalle : 'OpenCode Go no pudo generar la ficha.');
    }

    return [
        'resumen_rol'     => (string) ($respuesta['resumen_rol'] ?? ''),
        'conceptos_clave' => (string) ($respuesta['conceptos_clave'] ?? ''),
        'que_hacer'       => (string) ($respuesta['que_hacer'] ?? ''),
        'preguntas_clave' => (string) ($respuesta['preguntas_clave'] ?? ''),
        'generada_por'    => FICHA_MODELO_IA,
    ];
}
