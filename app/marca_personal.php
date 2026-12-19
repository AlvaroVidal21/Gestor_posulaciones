<?php
/**
 * app/marca_personal.php
 * Lógica de Marca Personal: temas de bitácora y piezas por red social (DEC-015).
 *
 * Reglas:
 * - Dos entidades independientes de postulaciones: `temas_marca` (idea cruda
 *   en las palabras del usuario) y `piezas_marca` (adaptación por red social
 *   con su imagen y estado editorial).
 * - Los catálogos se validan en PHP antes de tocar SQLite (los CHECK de la base
 *   quedan como segunda barrera).
 * - `aprobado` es la puerta humana: la IA sólo puede publicar piezas en estado
 *   `aprobado`, nunca borradores.
 * - `publicada_en` se sella al pasar a `publicado` y vuelve a NULL si se reabre
 *   la pieza a otro estado.
 * - Sin depender de `mbstring`: el conteo UTF-8 usa PCRE con modificador `/u`.
 *
 * Todas las funciones aceptan un PDO opcional para que las pruebas corran sobre
 * bases temporales sin tocar la base real.
 */

require_once __DIR__ . '/config.php';

const MARCA_STORYTELLINGS = ['estado_a_privado', 'practicas', 'transversal'];
const MARCA_TEMA_ESTADOS  = ['idea', 'en_curso', 'archivado'];
const MARCA_REDES         = ['x', 'linkedin', 'tiktok'];
const MARCA_REDES_ACTIVAS = ['x', 'linkedin'];
const MARCA_FORMATOS      = ['post', 'hilo', 'guion_video'];
const MARCA_IMAGEN_TIPOS  = ['ninguna', 'captura', 'pinterest', 'generada'];
const MARCA_PIEZA_ESTADOS = ['borrador', 'aprobado', 'publicado', 'descartado'];
const MARCA_X_LIMITE      = 280;

function conexion_marca(?PDO $pdo = null): PDO {
    return $pdo instanceof PDO ? $pdo : obtener_conexion();
}

function ahora_marca(): string {
    return date('Y-m-d H:i:s');
}

/**
 * Cuenta caracteres UTF-8 reales sin usar `mbstring`.
 */
function contar_caracteres_utf8(?string $texto): int {
    $texto = (string) $texto;
    if ($texto === '') {
        return 0;
    }
    $cuenta = preg_match_all('/./us', $texto);
    return $cuenta === false ? strlen($texto) : $cuenta;
}

function validar_opcion_marca(string $valor, array $permitidos, string $mensaje): string {
    if (!in_array($valor, $permitidos, true)) {
        throw new InvalidArgumentException($mensaje);
    }
    return $valor;
}

function texto_opcional_marca($valor): ?string {
    $limpio = trim((string) $valor);
    return $limpio === '' ? null : $limpio;
}

/**
 * Invariante de contenido (DEC-015): una pieza solo puede estar `aprobado` o
 * `publicado` si tiene texto. La puerta humana no puede aprobar un borrador
 * vacío, porque esa pieza entraría a la cola de la IA sin nada que publicar.
 */
function validar_pieza_publicable(string $estado, ?string $borrador): void {
    if (!in_array($estado, ['aprobado', 'publicado'], true)) {
        return;
    }
    if (contar_caracteres_utf8($borrador) > 0) {
        return;
    }
    throw new InvalidArgumentException(
        'No se puede aprobar ni publicar una pieza sin texto: escribí el borrador primero.'
    );
}

// ─── Etiquetas legibles ─────────────────────────────────────────────────

function etiqueta_storytelling(string $clave): string {
    $mapa = [
        'estado_a_privado' => 'Fraude, Riesgos y Transición al privado',
        'practicas'        => 'Bonus TI, Datos e IA',
        'transversal'      => 'Bitácora, Proyectos y Ciberseguridad',
    ];
    return $mapa[$clave] ?? $clave;
}

function etiqueta_estado_tema(string $clave): string {
    $mapa = [
        'idea'      => 'Idea',
        'en_curso'  => 'En curso',
        'archivado' => 'Archivado',
    ];
    return $mapa[$clave] ?? $clave;
}

function etiqueta_red_marca(string $clave): string {
    $mapa = [
        'x'        => 'X',
        'linkedin' => 'LinkedIn',
        'tiktok'   => 'TikTok',
    ];
    return $mapa[$clave] ?? $clave;
}

function etiqueta_formato_marca(string $clave): string {
    $mapa = [
        'post'        => 'Post',
        'hilo'        => 'Hilo',
        'guion_video' => 'Guion de video',
    ];
    return $mapa[$clave] ?? $clave;
}

function etiqueta_imagen_tipo(string $clave): string {
    $mapa = [
        'ninguna'   => 'Sin imagen',
        'captura'   => 'Captura propia',
        'pinterest' => 'Pinterest',
        'generada'  => 'Generada',
    ];
    return $mapa[$clave] ?? $clave;
}

function etiqueta_estado_pieza(string $clave): string {
    $mapa = [
        'borrador'   => 'Borrador',
        'aprobado'   => 'Aprobado',
        'publicado'  => 'Publicado',
        'descartado' => 'Descartado',
    ];
    return $mapa[$clave] ?? $clave;
}

// ─── Temas de bitácora (temas_marca) ────────────────────────────────────

function normalizar_tema_marca(array $datos): array {
    $titulo = trim((string) ($datos['titulo'] ?? ''));
    if ($titulo === '') {
        throw new InvalidArgumentException('El título del tema es obligatorio.');
    }

    $storytelling = validar_opcion_marca(
        (string) ($datos['storytelling'] ?? 'estado_a_privado'),
        MARCA_STORYTELLINGS,
        'Storytelling no válido.'
    );

    $estado = validar_opcion_marca(
        (string) ($datos['estado'] ?? 'idea'),
        MARCA_TEMA_ESTADOS,
        'Estado de tema no válido.'
    );

    return [
        'titulo'       => $titulo,
        'storytelling' => $storytelling,
        'idea'         => texto_opcional_marca($datos['idea'] ?? null),
        'angulo'       => texto_opcional_marca($datos['angulo'] ?? null),
        'estado'       => $estado,
    ];
}

function crear_tema_marca(array $datos, ?PDO $pdo = null): int {
    $limpio = normalizar_tema_marca($datos);
    $ahora = ahora_marca();
    $db = conexion_marca($pdo);

    $stmt = $db->prepare("
        INSERT INTO temas_marca (titulo, storytelling, idea, angulo, estado, creada, actualizada)
        VALUES (:titulo, :storytelling, :idea, :angulo, :estado, :creada, :actualizada)
    ");
    $stmt->execute([
        ':titulo'       => $limpio['titulo'],
        ':storytelling' => $limpio['storytelling'],
        ':idea'         => $limpio['idea'],
        ':angulo'       => $limpio['angulo'],
        ':estado'       => $limpio['estado'],
        ':creada'       => $ahora,
        ':actualizada'  => $ahora,
    ]);

    return (int) $db->lastInsertId();
}

function obtener_tema_marca(int $id, ?PDO $pdo = null): ?array {
    $stmt = conexion_marca($pdo)->prepare('SELECT * FROM temas_marca WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch();
    return $fila === false ? null : $fila;
}

/**
 * Lista temas ordenados: en_curso primero, luego idea, y archivado al final;
 * dentro de cada grupo, la actualización más reciente primero.
 */
function listar_temas_marca(array $filtros = [], ?PDO $pdo = null): array {
    $where = [];
    $params = [];

    if (!empty($filtros['storytelling'])) {
        $where[] = 'storytelling = :storytelling';
        $params[':storytelling'] = validar_opcion_marca(
            (string) $filtros['storytelling'],
            MARCA_STORYTELLINGS,
            'Filtro de storytelling no válido.'
        );
    }

    if (!empty($filtros['estado'])) {
        $where[] = 'estado = :estado';
        $params[':estado'] = validar_opcion_marca(
            (string) $filtros['estado'],
            MARCA_TEMA_ESTADOS,
            'Filtro de estado de tema no válido.'
        );
    }

    $sql = 'SELECT * FROM temas_marca';
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= "
        ORDER BY
            CASE estado
                WHEN 'en_curso' THEN 0
                WHEN 'idea'     THEN 1
                ELSE 2
            END ASC,
            actualizada DESC,
            id DESC
    ";

    $stmt = conexion_marca($pdo)->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function actualizar_tema_marca(int $id, array $datos, ?PDO $pdo = null): bool {
    $actual = obtener_tema_marca($id, $pdo);
    if ($actual === null) {
        return false;
    }

    $limpio = normalizar_tema_marca(array_merge($actual, $datos));
    $stmt = conexion_marca($pdo)->prepare("
        UPDATE temas_marca
        SET titulo = :titulo,
            storytelling = :storytelling,
            idea = :idea,
            angulo = :angulo,
            estado = :estado,
            actualizada = :actualizada
        WHERE id = :id
    ");
    $stmt->execute([
        ':titulo'       => $limpio['titulo'],
        ':storytelling' => $limpio['storytelling'],
        ':idea'         => $limpio['idea'],
        ':angulo'       => $limpio['angulo'],
        ':estado'       => $limpio['estado'],
        ':actualizada'  => ahora_marca(),
        ':id'           => $id,
    ]);

    return $stmt->rowCount() > 0;
}

function cambiar_estado_tema_marca(int $id, string $estado, ?PDO $pdo = null): bool {
    $estado_valido = validar_opcion_marca($estado, MARCA_TEMA_ESTADOS, 'Estado de tema no válido.');
    $stmt = conexion_marca($pdo)->prepare("
        UPDATE temas_marca
        SET estado = :estado, actualizada = :actualizada
        WHERE id = :id
    ");
    $stmt->execute([
        ':estado'      => $estado_valido,
        ':actualizada' => ahora_marca(),
        ':id'          => $id,
    ]);
    return $stmt->rowCount() > 0;
}

function eliminar_tema_marca(int $id, ?PDO $pdo = null): bool {
    $stmt = conexion_marca($pdo)->prepare('DELETE FROM temas_marca WHERE id = :id');
    $stmt->execute([':id' => $id]);
    return $stmt->rowCount() > 0;
}

// ─── Piezas por red social (piezas_marca) ───────────────────────────────

function normalizar_pieza_marca(array $datos): array {
    $tema_id = (int) ($datos['tema_id'] ?? 0);
    if ($tema_id <= 0) {
        throw new InvalidArgumentException('Toda pieza debe pertenecer a un tema válido.');
    }

    $red = validar_opcion_marca(
        (string) ($datos['red'] ?? ''),
        MARCA_REDES,
        'Red social no válida.'
    );

    $formato_por_defecto = $red === 'tiktok' ? 'guion_video' : 'post';
    $formato = validar_opcion_marca(
        (string) ($datos['formato'] ?? $formato_por_defecto),
        MARCA_FORMATOS,
        'Formato de pieza no válido.'
    );

    $imagen_tipo = validar_opcion_marca(
        (string) ($datos['imagen_tipo'] ?? 'ninguna'),
        MARCA_IMAGEN_TIPOS,
        'Tipo de imagen no válido.'
    );

    $estado = validar_opcion_marca(
        (string) ($datos['estado'] ?? 'borrador'),
        MARCA_PIEZA_ESTADOS,
        'Estado de pieza no válido.'
    );

    return [
        'tema_id'       => $tema_id,
        'red'           => $red,
        'formato'       => $formato,
        'borrador'      => texto_opcional_marca($datos['borrador'] ?? null),
        'imagen_tipo'   => $imagen_tipo,
        'imagen_ref'    => texto_opcional_marca($datos['imagen_ref'] ?? null),
        'estado'        => $estado,
        'url_publicada' => texto_opcional_marca($datos['url_publicada'] ?? null),
        'notas'         => texto_opcional_marca($datos['notas'] ?? null),
    ];
}

function crear_pieza_marca(array $datos, ?PDO $pdo = null): int {
    $limpio = normalizar_pieza_marca($datos);
    $db = conexion_marca($pdo);

    if (obtener_tema_marca($limpio['tema_id'], $db) === null) {
        throw new InvalidArgumentException('El tema indicado no existe.');
    }

    validar_pieza_publicable($limpio['estado'], $limpio['borrador']);

    $ahora = ahora_marca();
    $publicada_en = $limpio['estado'] === 'publicado' ? $ahora : null;

    $stmt = $db->prepare("
        INSERT INTO piezas_marca (
            tema_id, red, formato, borrador, imagen_tipo, imagen_ref,
            estado, url_publicada, publicada_en, notas, creada, actualizada
        ) VALUES (
            :tema_id, :red, :formato, :borrador, :imagen_tipo, :imagen_ref,
            :estado, :url_publicada, :publicada_en, :notas, :creada, :actualizada
        )
    ");
    $stmt->execute([
        ':tema_id'       => $limpio['tema_id'],
        ':red'           => $limpio['red'],
        ':formato'       => $limpio['formato'],
        ':borrador'      => $limpio['borrador'],
        ':imagen_tipo'   => $limpio['imagen_tipo'],
        ':imagen_ref'    => $limpio['imagen_ref'],
        ':estado'        => $limpio['estado'],
        ':url_publicada' => $limpio['url_publicada'],
        ':publicada_en'  => $publicada_en,
        ':notas'         => $limpio['notas'],
        ':creada'        => $ahora,
        ':actualizada'   => $ahora,
    ]);

    return (int) $db->lastInsertId();
}

function obtener_pieza_marca(int $id, ?PDO $pdo = null): ?array {
    $stmt = conexion_marca($pdo)->prepare("
        SELECT p.*,
               t.titulo AS tema_titulo,
               t.storytelling AS storytelling,
               t.idea AS tema_idea,
               t.angulo AS tema_angulo
        FROM piezas_marca p
        INNER JOIN temas_marca t ON t.id = p.tema_id
        WHERE p.id = :id
    ");
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch();
    return $fila === false ? null : $fila;
}

/**
 * Lista piezas con los datos de su tema padre.
 * Orden: aprobadas (cola lista para IA), borradores, publicadas, descartadas.
 */
function listar_piezas_marca(array $filtros = [], ?PDO $pdo = null): array {
    $where = [];
    $params = [];

    if (!empty($filtros['tema_id'])) {
        $where[] = 'p.tema_id = :tema_id';
        $params[':tema_id'] = (int) $filtros['tema_id'];
    }

    if (!empty($filtros['storytelling'])) {
        $where[] = 't.storytelling = :storytelling';
        $params[':storytelling'] = validar_opcion_marca(
            (string) $filtros['storytelling'],
            MARCA_STORYTELLINGS,
            'Filtro de storytelling no válido.'
        );
    }

    if (!empty($filtros['red'])) {
        $where[] = 'p.red = :red';
        $params[':red'] = validar_opcion_marca(
            (string) $filtros['red'],
            MARCA_REDES,
            'Filtro de red no válido.'
        );
    }

    if (!empty($filtros['estado'])) {
        $where[] = 'p.estado = :estado';
        $params[':estado'] = validar_opcion_marca(
            (string) $filtros['estado'],
            MARCA_PIEZA_ESTADOS,
            'Filtro de estado de pieza no válido.'
        );
    }

    $sql = "
        SELECT p.*,
               t.titulo AS tema_titulo,
               t.storytelling AS storytelling,
               t.idea AS tema_idea,
               t.angulo AS tema_angulo
        FROM piezas_marca p
        INNER JOIN temas_marca t ON t.id = p.tema_id
    ";
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= "
        ORDER BY
            CASE p.estado
                WHEN 'aprobado'   THEN 0
                WHEN 'borrador'   THEN 1
                WHEN 'publicado'  THEN 2
                ELSE 3
            END ASC,
            p.actualizada DESC,
            p.id DESC
    ";

    $stmt = conexion_marca($pdo)->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function actualizar_pieza_marca(int $id, array $datos, ?PDO $pdo = null): bool {
    $db = conexion_marca($pdo);
    $actual = obtener_pieza_marca($id, $db);
    if ($actual === null) {
        return false;
    }

    $limpio = normalizar_pieza_marca(array_merge($actual, $datos));
    if (obtener_tema_marca($limpio['tema_id'], $db) === null) {
        throw new InvalidArgumentException('El tema indicado no existe.');
    }

    validar_pieza_publicable($limpio['estado'], $limpio['borrador']);

    $ahora = ahora_marca();
    if ($limpio['estado'] === 'publicado') {
        $publicada_en = $actual['publicada_en'] ?: $ahora;
    } else {
        $publicada_en = null;
    }

    $stmt = $db->prepare("
        UPDATE piezas_marca
        SET tema_id = :tema_id,
            red = :red,
            formato = :formato,
            borrador = :borrador,
            imagen_tipo = :imagen_tipo,
            imagen_ref = :imagen_ref,
            estado = :estado,
            url_publicada = :url_publicada,
            publicada_en = :publicada_en,
            notas = :notas,
            actualizada = :actualizada
        WHERE id = :id
    ");
    $stmt->execute([
        ':tema_id'       => $limpio['tema_id'],
        ':red'           => $limpio['red'],
        ':formato'       => $limpio['formato'],
        ':borrador'      => $limpio['borrador'],
        ':imagen_tipo'   => $limpio['imagen_tipo'],
        ':imagen_ref'    => $limpio['imagen_ref'],
        ':estado'        => $limpio['estado'],
        ':url_publicada' => $limpio['url_publicada'],
        ':publicada_en'  => $publicada_en,
        ':notas'         => $limpio['notas'],
        ':actualizada'   => $ahora,
        ':id'            => $id,
    ]);

    return $stmt->rowCount() > 0;
}

/**
 * Cambia el estado de una pieza. Al pasar a `publicado` sella `publicada_en`
 * y opcionalmente guarda `url_publicada`; al reabrir borra `publicada_en`.
 */
function cambiar_estado_pieza_marca(int $id, string $estado, ?string $url_publicada = null, ?PDO $pdo = null): bool {
    $db = conexion_marca($pdo);
    $actual = obtener_pieza_marca($id, $db);
    if ($actual === null) {
        return false;
    }

    $estado_valido = validar_opcion_marca($estado, MARCA_PIEZA_ESTADOS, 'Estado de pieza no válido.');
    validar_pieza_publicable($estado_valido, $actual['borrador']);

    $ahora = ahora_marca();
    $publicada_en = $estado_valido === 'publicado' ? ($actual['publicada_en'] ?: $ahora) : null;
    $url = $url_publicada !== null ? texto_opcional_marca($url_publicada) : $actual['url_publicada'];

    $stmt = $db->prepare("
        UPDATE piezas_marca
        SET estado = :estado,
            url_publicada = :url_publicada,
            publicada_en = :publicada_en,
            actualizada = :actualizada
        WHERE id = :id
    ");
    $stmt->execute([
        ':estado'        => $estado_valido,
        ':url_publicada' => $url,
        ':publicada_en'  => $publicada_en,
        ':actualizada'   => $ahora,
        ':id'            => $id,
    ]);

    return $stmt->rowCount() > 0;
}

function eliminar_pieza_marca(int $id, ?PDO $pdo = null): bool {
    $stmt = conexion_marca($pdo)->prepare('DELETE FROM piezas_marca WHERE id = :id');
    $stmt->execute([':id' => $id]);
    return $stmt->rowCount() > 0;
}

// ─── Resumen y aprendizaje continuo ─────────────────────────────────────

function resumen_marca_personal(?PDO $pdo = null): array {
    $db = conexion_marca($pdo);

    $temas_activos = (int) $db->query("
        SELECT COUNT(*) FROM temas_marca WHERE estado IN ('idea', 'en_curso')
    ")->fetchColumn();

    $conteos_pieza = [
        'borrador'   => 0,
        'aprobado'   => 0,
        'publicado'  => 0,
        'descartado' => 0,
    ];
    foreach ($db->query('SELECT estado, COUNT(*) AS n FROM piezas_marca GROUP BY estado') as $fila) {
        if (isset($conteos_pieza[$fila['estado']])) {
            $conteos_pieza[$fila['estado']] = (int) $fila['n'];
        }
    }

    return [
        'temas_activos' => $temas_activos,
        'borradores'    => $conteos_pieza['borrador'],
        'aprobadas'     => $conteos_pieza['aprobado'],
        'publicadas'    => $conteos_pieza['publicado'],
        'descartadas'   => $conteos_pieza['descartado'],
    ];
}

/**
 * Devuelve las últimas piezas que el usuario validó (`aprobado` o `publicado`)
 * junto con su idea cruda original, para que la IA aprenda continuamente cómo
 * transforma sus ideas en publicaciones reales.
 */
function ultimas_piezas_validadas(int $limite = 5, ?PDO $pdo = null): array {
    $limite = max(1, min(20, $limite));
    $stmt = conexion_marca($pdo)->prepare("
        SELECT p.id, p.red, p.formato, p.estado, p.borrador, p.imagen_tipo,
               p.imagen_ref, p.url_publicada, p.publicada_en, p.actualizada,
               t.titulo AS tema_titulo, t.storytelling, t.idea AS tema_idea,
               t.angulo AS tema_angulo
        FROM piezas_marca p
        INNER JOIN temas_marca t ON t.id = p.tema_id
        WHERE p.estado IN ('aprobado', 'publicado')
          AND TRIM(COALESCE(p.borrador, '')) <> ''
        ORDER BY COALESCE(p.publicada_en, p.actualizada) DESC, p.id DESC
        LIMIT :limite
    ");
    $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}
