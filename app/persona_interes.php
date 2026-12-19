<?php
/**
 * app/persona_interes.php
 * Personas de interés (DEC-015 en docs/05_decisiones.md).
 *
 * Por qué existe:
 * Un contacto del sector que puede orientar, recomendar o acompañar la
 * búsqueda no es una postulación, no es una empresa y no siempre entra en
 * "acciones estratégicas". El caso que la motivó: un contacto real,
 * analista de prevención de fraude. El objetivo es pedir consejo o
 * referencias, no "conectar".
 *
 * Reglas:
 * - `nombre` es obligatorio; `cargo`, `empresa`, `area`, `linkedin_url` y
 *   `notas` son opcionales y se guardan como NULL cuando vienen vacíos.
 * - `prioridad` y `estado` sólo aceptan los valores de los catálogos de
 *   abajo; cualquier otro se rechaza antes de llegar a la base (el CHECK de
 *   SQLite queda como segunda barrera).
 * - `estado` se almacena porque lo mueve sólo el usuario. Sólo 'descartada'
 *   cierra el contacto; el resto sigue vivo.
 * - La edición no escribe `estado`: para eso está cambiar_estado_persona_interes(),
 *   así el listado no se desordena por una edición de datos.
 * - `actualizada` se refresca en cada cambio, igual que en postulaciones.
 * - Los mensajes de LinkedIn (DEC-016, T1 de brief-diario) viven en
 *   personas_interes_mensajes: persona, dirección, fecha, resumen y enlace del
 *   hilo. La sincronización es asistida y PHP nunca guarda credenciales de
 *   LinkedIn. `clave` es un SHA-256 determinista: sincronizar dos veces el
 *   mismo mensaje devuelve la misma fila en vez de duplicarla.
 *
 * Todas las funciones aceptan un PDO opcional para que los tests trabajen
 * sobre una base temporal en vez de la base real.
 */

require_once __DIR__ . '/config.php';

/** Prioridad manual, mismo catálogo que postulaciones y acciones (DEC-007). */
const PERSONA_PRIORIDADES = ['Alta', 'Media', 'Normal'];

/** Estados de contacto. Sólo 'descartada' cierra el contacto. */
const PERSONA_ESTADOS = ['pendiente', 'contactada', 'respondio', 'recomendo', 'descartada'];

/** Estados que todavía cuentan como contacto vivo. */
const PERSONA_ESTADOS_ABIERTOS = ['pendiente', 'contactada', 'respondio', 'recomendo'];

/**
 * Direcciones de un mensaje de LinkedIn (DEC-016): lo que enviamos y lo que
 * nos responden. El catálogo es cerrado para que el brief no tenga que
 * adivinar el sentido de un mensaje.
 */
const MENSAJE_DIRECCIONES = ['enviado', 'recibido'];

/**
 * Devuelve la conexión indicada o la de la aplicación.
 */
function conexion_persona_interes(?PDO $pdo = null): PDO {
    return $pdo instanceof PDO ? $pdo : obtener_conexion();
}

/**
 * Marca de tiempo completa: la que usan creada y actualizada.
 */
function ahora_persona_interes(): string {
    return date('Y-m-d H:i:s');
}

/**
 * Comprueba que un valor esté en su catálogo.
 *
 * @throws InvalidArgumentException con el mensaje recibido si no está.
 */
function validar_opcion_persona_interes(string $valor, array $permitidos, string $mensaje): string {
    if (!in_array($valor, $permitidos, true)) {
        throw new InvalidArgumentException($mensaje);
    }
    return $valor;
}

/**
 * Núcleo de validación de una URL de LinkedIn.
 *
 * Sólo admite HTTP o HTTPS y un host linkedin.com o subdominio. Se rechazan
 * esquemas ejecutables como javascript: y credenciales embebidas en la URL.
 * Vacío o null significa «sin enlace» y se guarda como NULL.
 *
 * @throws InvalidArgumentException con el mensaje recibido si no es válida.
 */
function normalizar_url_linkedin(?string $url, string $mensaje): ?string {
    $url = trim((string) $url);
    if ($url === '') {
        return null;
    }

    $partes = parse_url($url);
    $esquema = strtolower((string) ($partes['scheme'] ?? ''));
    $host = strtolower((string) ($partes['host'] ?? ''));
    $es_linkedin = $host === 'linkedin.com' || str_ends_with($host, '.linkedin.com');

    if ($partes === false || str_contains($url, '\\')
        || !in_array($esquema, ['http', 'https'], true)
        || !preg_match('/^[a-z0-9.-]+$/', $host)
        || !$es_linkedin || isset($partes['user']) || isset($partes['pass'])) {
        throw new InvalidArgumentException($mensaje);
    }

    return $url;
}

/**
 * Valida una URL opcional de LinkedIn.
 *
 * @throws InvalidArgumentException si la URL no es un perfil válido de LinkedIn.
 */
function normalizar_linkedin_url(?string $url): ?string {
    return normalizar_url_linkedin($url, 'El LinkedIn debe ser una URL válida de linkedin.com.');
}

/**
 * Valida los datos de una persona de interés y devuelve el arreglo limpio.
 *
 * @throws InvalidArgumentException si el nombre falta o un catálogo no cuadra.
 */
function normalizar_persona_interes(array $datos): array {
    $nombre_valor = $datos['nombre'] ?? '';
    if (!is_string($nombre_valor)) {
        throw new InvalidArgumentException('El nombre de la persona de interés debe ser texto.');
    }
    $nombre = trim($nombre_valor);
    if ($nombre === '') {
        throw new InvalidArgumentException('El nombre de la persona de interés es obligatorio.');
    }

    $texto = function (string $clave) use ($datos): ?string {
        $valor = $datos[$clave] ?? null;
        if ($valor === null) {
            return null;
        }
        if (!is_string($valor)) {
            throw new InvalidArgumentException('El campo ' . $clave . ' debe ser texto.');
        }
        $valor = trim($valor);
        return $valor === '' ? null : $valor;
    };

    $prioridad_valor = $datos['prioridad'] ?? '';
    if (!is_string($prioridad_valor)) {
        throw new InvalidArgumentException('La prioridad de la persona de interés debe ser texto.');
    }
    $estado_valor = $datos['estado'] ?? '';
    if (!is_string($estado_valor)) {
        throw new InvalidArgumentException('El estado de la persona de interés debe ser texto.');
    }

    return [
        'nombre'       => $nombre,
        'cargo'        => $texto('cargo'),
        'empresa'      => $texto('empresa'),
        'area'         => $texto('area'),
        'linkedin_url' => normalizar_linkedin_url($texto('linkedin_url')),
        'prioridad'    => validar_opcion_persona_interes(
            trim($prioridad_valor) === '' ? 'Normal' : trim($prioridad_valor),
            PERSONA_PRIORIDADES,
            'La prioridad de la persona de interés no es válida: usá Alta, Media o Normal.'
        ),
        'estado'       => validar_opcion_persona_interes(
            trim($estado_valor) === '' ? 'pendiente' : trim($estado_valor),
            PERSONA_ESTADOS,
            'El estado de la persona de interés no es válido.'
        ),
        'notas'        => $texto('notas'),
    ];
}

/**
 * Lista las personas de interés: primero las abiertas por prioridad
 * Alta, Media, Normal; dentro de cada prioridad, la última actualizada
 * primero. La descartada va al final, la más reciente arriba.
 *
 * Filtros opcionales (todos ignorados si vienen vacíos o fuera del catálogo,
 * salvo `area`, que es texto libre y se compara exacto):
 * - estado: uno de PERSONA_ESTADOS.
 * - prioridad: uno de PERSONA_PRIORIDADES.
 * - area: el área tal como se guardó.
 */
function obtener_personas_interes(?PDO $pdo = null, array $filtros = []): array {
    $pdo = conexion_persona_interes($pdo);

    $condiciones = [];
    $parametros = [];

    $estado = trim((string) ($filtros['estado'] ?? ''));
    if ($estado !== '' && in_array($estado, PERSONA_ESTADOS, true)) {
        $condiciones[] = 'estado = :estado';
        $parametros[':estado'] = $estado;
    }

    $prioridad = trim((string) ($filtros['prioridad'] ?? ''));
    if ($prioridad !== '' && in_array($prioridad, PERSONA_PRIORIDADES, true)) {
        $condiciones[] = 'prioridad = :prioridad';
        $parametros[':prioridad'] = $prioridad;
    }

    $area = trim((string) ($filtros['area'] ?? ''));
    if ($area !== '') {
        $condiciones[] = 'area = :area';
        $parametros[':area'] = $area;
    }

    $sql = 'SELECT * FROM personas_interes';
    if ($condiciones !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $condiciones);
    }
    $sql .= "
        ORDER BY
            CASE WHEN estado = 'descartada' THEN 1 ELSE 0 END ASC,
            CASE WHEN estado = 'descartada' THEN 0 ELSE
                CASE prioridad WHEN 'Alta' THEN 0 WHEN 'Media' THEN 1 ELSE 2 END
            END ASC,
            actualizada DESC,
            id ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    return $stmt->fetchAll();
}

/**
 * Devuelve una persona por id, o null si no existe.
 */
function obtener_persona_interes_por_id(int $id, ?PDO $pdo = null): ?array {
    $stmt = conexion_persona_interes($pdo)->prepare('SELECT * FROM personas_interes WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch();
    return $fila ?: null;
}

/**
 * Áreas ya cargadas, sin repetir ni vacíos, en orden alfabético.
 * Alimentan el filtro de la página sin obligar a otro catálogo cerrado.
 */
function obtener_areas_personas_interes(?PDO $pdo = null): array {
    $filas = conexion_persona_interes($pdo)->query("
        SELECT DISTINCT area FROM personas_interes
        WHERE area IS NOT NULL AND TRIM(area) <> ''
        ORDER BY area ASC
    ")->fetchAll();

    return array_column($filas, 'area');
}

/**
 * Crea una persona de interés y devuelve su id.
 *
 * @throws InvalidArgumentException si los datos no son válidos.
 */
function crear_persona_interes(array $datos, ?PDO $pdo = null): int {
    $limpio = normalizar_persona_interes($datos);
    $pdo = conexion_persona_interes($pdo);
    $ahora = ahora_persona_interes();

    $stmt = $pdo->prepare('
        INSERT INTO personas_interes
            (nombre, cargo, empresa, area, linkedin_url, prioridad, estado, notas, creada, actualizada)
        VALUES
            (:nombre, :cargo, :empresa, :area, :linkedin_url, :prioridad, :estado, :notas, :creada, :actualizada)
    ');
    $stmt->execute([
        ':nombre'       => $limpio['nombre'],
        ':cargo'        => $limpio['cargo'],
        ':empresa'      => $limpio['empresa'],
        ':area'         => $limpio['area'],
        ':linkedin_url' => $limpio['linkedin_url'],
        ':prioridad'    => $limpio['prioridad'],
        ':estado'       => $limpio['estado'],
        ':notas'        => $limpio['notas'],
        ':creada'       => $ahora,
        ':actualizada'  => $ahora,
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Actualiza los datos editables de una persona existente.
 *
 * No escribe `estado` ni `creada`: el estado se mueve sólo con
 * cambiar_estado_persona_interes().
 *
 * @throws InvalidArgumentException si el id no existe o los datos no son válidos.
 */
function actualizar_persona_interes(int $id, array $datos, ?PDO $pdo = null): void {
    $pdo = conexion_persona_interes($pdo);
    if (obtener_persona_interes_por_id($id, $pdo) === null) {
        throw new InvalidArgumentException('La persona de interés indicada no existe.');
    }
    $limpio = normalizar_persona_interes($datos);

    $stmt = $pdo->prepare('
        UPDATE personas_interes
        SET nombre = :nombre, cargo = :cargo, empresa = :empresa, area = :area,
            linkedin_url = :linkedin_url, prioridad = :prioridad, notas = :notas,
            actualizada = :actualizada
        WHERE id = :id
    ');
    $stmt->execute([
        ':nombre'       => $limpio['nombre'],
        ':cargo'        => $limpio['cargo'],
        ':empresa'      => $limpio['empresa'],
        ':area'         => $limpio['area'],
        ':linkedin_url' => $limpio['linkedin_url'],
        ':prioridad'    => $limpio['prioridad'],
        ':notas'        => $limpio['notas'],
        ':actualizada'  => ahora_persona_interes(),
        ':id'           => $id,
    ]);
}

/**
 * Cambia el estado de una persona de interés y refresca `actualizada`.
 *
 * @throws InvalidArgumentException si el id no existe o el estado no es válido.
 */
function cambiar_estado_persona_interes(int $id, string $estado, ?PDO $pdo = null): void {
    $pdo = conexion_persona_interes($pdo);
    validar_opcion_persona_interes($estado, PERSONA_ESTADOS, 'El estado de la persona de interés no es válido.');
    if (obtener_persona_interes_por_id($id, $pdo) === null) {
        throw new InvalidArgumentException('La persona de interés indicada no existe.');
    }

    $stmt = $pdo->prepare('
        UPDATE personas_interes
        SET estado = :estado, actualizada = :actualizada
        WHERE id = :id
    ');
    $stmt->execute([
        ':estado'      => $estado,
        ':actualizada' => ahora_persona_interes(),
        ':id'          => $id,
    ]);
}

/**
 * Elimina una persona de interés.
 *
 * @throws InvalidArgumentException si el id no existe.
 */
function eliminar_persona_interes(int $id, ?PDO $pdo = null): void {
    $pdo = conexion_persona_interes($pdo);
    if (obtener_persona_interes_por_id($id, $pdo) === null) {
        throw new InvalidArgumentException('La persona de interés indicada no existe.');
    }
    $stmt = $pdo->prepare('DELETE FROM personas_interes WHERE id = :id');
    $stmt->execute([':id' => $id]);
}

/**
 * Etiqueta legible de un estado de contacto, para la vista.
 */
function etiqueta_estado_persona_interes(string $estado): string {
    return match ($estado) {
        'contactada' => 'Contactada',
        'respondio'  => 'Respondió',
        'recomendo'  => 'Recomendó',
        'descartada' => 'Descartada',
        default      => 'Pendiente',
    };
}

/**
 * Clase de la píldora de estado, coherente con los tonos de postulaciones.
 */
function clase_estado_persona_interes(string $estado): string {
    return match ($estado) {
        'contactada' => 'estado-badge--contactada',
        'respondio'  => 'estado-badge--respondio',
        'recomendo'  => 'estado-badge--recomendo',
        'descartada' => 'estado-badge--descartada',
        default      => 'estado-badge--pendiente',
    };
}

// ─── Mensajes de LinkedIn con la persona (DEC-016) ──────────────────────

/**
 * Valida y normaliza la fecha de un mensaje a YYYY-MM-DD HH:MM:SS.
 *
 * Acepta la marca de tiempo completa, sin segundos o sólo la fecha; en los
 * dos últimos casos completa los ceros que faltan. La fecha se guarda
 * completa para que el brief pueda ordenar y filtrar sin ambigüedad.
 *
 * @throws InvalidArgumentException si la fecha está vacía o no es real.
 */
function normalizar_fecha_mensaje(string $fecha): string {
    $fecha = trim($fecha);
    $mensaje = 'La fecha del mensaje debe ser una marca de tiempo válida (AAAA-MM-DD HH:MM:SS).';
    if ($fecha === '') {
        throw new InvalidArgumentException($mensaje);
    }
    foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'] as $formato) {
        $d = DateTimeImmutable::createFromFormat('!' . $formato, $fecha);
        if ($d !== false && $d->format($formato) === $fecha) {
            return $d->format('Y-m-d H:i:s');
        }
    }
    throw new InvalidArgumentException($mensaje);
}

/**
 * Valida la dirección del mensaje contra su catálogo.
 *
 * @throws InvalidArgumentException si no es 'enviado' ni 'recibido'.
 */
function normalizar_direccion_mensaje(string $direccion): string {
    $direccion = trim($direccion);
    if (!in_array($direccion, MENSAJE_DIRECCIONES, true)) {
        throw new InvalidArgumentException('La dirección del mensaje no es válida: usá enviado o recibido.');
    }
    return $direccion;
}

/**
 * Valida el enlace opcional del hilo de mensajería de LinkedIn.
 *
 * Usa la misma barrera que los perfiles: sólo HTTP/HTTPS en linkedin.com o un
 * subdominio, sin credenciales embebidas ni barra invertida. Vacío o null se
 * guarda como NULL.
 *
 * @throws InvalidArgumentException si el enlace no es de LinkedIn.
 */
function normalizar_url_hilo_mensaje(?string $url): ?string {
    return normalizar_url_linkedin($url, 'El enlace del hilo debe ser una URL válida de linkedin.com.');
}

/**
 * Valida los datos de un mensaje y devuelve el arreglo limpio.
 *
 * La persona tiene que existir: un mensaje sin contacto no tiene sentido y la
 * FK de SQLite lo rechazaría igual. No escribe nada en la base.
 *
 * @throws InvalidArgumentException si la persona falta, el resumen está vacío
 *         o algún campo no respeta su catálogo.
 */
function normalizar_mensaje_persona_interes(array $datos, ?PDO $pdo = null): array {
    $persona_valor = $datos['persona_id'] ?? null;
    $persona_id = 0;
    if (is_int($persona_valor)) {
        $persona_id = $persona_valor;
    } elseif (is_string($persona_valor) && preg_match('/^\d+$/', trim($persona_valor)) === 1) {
        $persona_id = (int) trim($persona_valor);
    } else {
        throw new InvalidArgumentException('El mensaje necesita una persona de interés válida.');
    }
    if ($persona_id <= 0
        || obtener_persona_interes_por_id($persona_id, conexion_persona_interes($pdo)) === null) {
        throw new InvalidArgumentException('La persona de interés indicada no existe.');
    }

    $fecha_valor = $datos['fecha'] ?? '';
    if (!is_string($fecha_valor)) {
        throw new InvalidArgumentException('La fecha del mensaje debe ser una marca de tiempo válida (AAAA-MM-DD HH:MM:SS).');
    }

    $direccion_valor = $datos['direccion'] ?? '';
    if (!is_string($direccion_valor)) {
        throw new InvalidArgumentException('La dirección del mensaje no es válida: usá enviado o recibido.');
    }

    $resumen_valor = $datos['resumen'] ?? '';
    if (!is_string($resumen_valor)) {
        throw new InvalidArgumentException('El resumen del mensaje debe ser texto.');
    }
    $resumen = trim($resumen_valor);
    if ($resumen === '') {
        throw new InvalidArgumentException('El resumen del mensaje es obligatorio.');
    }

    $url_valor = $datos['url_hilo'] ?? null;
    if ($url_valor !== null && !is_string($url_valor)) {
        throw new InvalidArgumentException('El enlace del hilo debe ser una URL válida de linkedin.com.');
    }

    return [
        'persona_id' => $persona_id,
        'fecha'      => normalizar_fecha_mensaje($fecha_valor),
        'direccion'  => normalizar_direccion_mensaje($direccion_valor),
        'resumen'    => $resumen,
        'url_hilo'   => normalizar_url_hilo_mensaje($url_valor),
    ];
}

/**
 * Clave determinista de un mensaje sincronizado.
 *
 * Es un SHA-256 del contenido normalizado: persona, fecha, dirección, resumen
 * y enlace del hilo. Dos sincronizaciones del mismo mensaje producen la misma
 * clave y por lo tanto una sola fila.
 */
function clave_mensaje_persona_interes(array $limpio): string {
    $canonico = json_encode([
        'persona_id' => (int) ($limpio['persona_id'] ?? 0),
        'fecha'      => (string) ($limpio['fecha'] ?? ''),
        'direccion'  => (string) ($limpio['direccion'] ?? ''),
        'resumen'    => (string) ($limpio['resumen'] ?? ''),
        'url_hilo'   => $limpio['url_hilo'] ?? null,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

    return hash('sha256', $canonico === false ? '' : $canonico);
}

/**
 * Registra un mensaje sincronizado y devuelve su id.
 *
 * Es idempotente: si la clave determinista ya existe, devuelve el id de la
 * fila guardada sin escribir de nuevo, porque volver a leer el mismo hilo no
 * debería crear otro mensaje ni mover `sincronizado_en`.
 *
 * @throws InvalidArgumentException si los datos no son válidos.
 */
function crear_mensaje_persona_interes(array $datos, ?PDO $pdo = null): int {
    $pdo = conexion_persona_interes($pdo);
    $limpio = normalizar_mensaje_persona_interes($datos, $pdo);
    $clave = clave_mensaje_persona_interes($limpio);

    $stmt = $pdo->prepare('SELECT id FROM personas_interes_mensajes WHERE clave = :clave');
    $stmt->execute([':clave' => $clave]);
    $existente = $stmt->fetchColumn();
    if ($existente !== false) {
        return (int) $existente;
    }

    $ahora = ahora_persona_interes();
    $stmt = $pdo->prepare('
        INSERT INTO personas_interes_mensajes
            (persona_id, fecha, direccion, resumen, url_hilo, sincronizado_en, creada, clave)
        VALUES
            (:persona_id, :fecha, :direccion, :resumen, :url_hilo, :sincronizado_en, :creada, :clave)
    ');
    $stmt->execute([
        ':persona_id'      => $limpio['persona_id'],
        ':fecha'           => $limpio['fecha'],
        ':direccion'       => $limpio['direccion'],
        ':resumen'         => $limpio['resumen'],
        ':url_hilo'        => $limpio['url_hilo'],
        ':sincronizado_en' => $ahora,
        ':creada'          => $ahora,
        ':clave'           => $clave,
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Mensajes de una persona, del más reciente al más antiguo.
 */
function obtener_mensajes_persona_interes(int $persona_id, ?PDO $pdo = null): array {
    $stmt = conexion_persona_interes($pdo)->prepare('
        SELECT * FROM personas_interes_mensajes
        WHERE persona_id = :persona_id
        ORDER BY fecha DESC, id DESC
    ');
    $stmt->execute([':persona_id' => $persona_id]);
    return $stmt->fetchAll();
}

/**
 * Mensajes sincronizados desde una fecha, en orden cronológico.
 *
 * Es la lectura que alimenta el brief: incluye el nombre de la persona para
 * que el resumen no dependa de otra consulta.
 *
 * @throws InvalidArgumentException si la fecha no es válida.
 */
function obtener_mensajes_desde(string $desde, ?PDO $pdo = null): array {
    $desde = normalizar_fecha_mensaje($desde);

    $stmt = conexion_persona_interes($pdo)->prepare('
        SELECT m.*, p.nombre AS persona_nombre
        FROM personas_interes_mensajes m
        JOIN personas_interes p ON p.id = m.persona_id
        WHERE m.fecha >= :desde
        ORDER BY m.fecha ASC, m.id ASC
    ');
    $stmt->execute([':desde' => $desde]);
    return $stmt->fetchAll();
}
