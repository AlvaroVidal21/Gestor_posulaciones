<?php
/**
 * app/asistente.php
 * Órdenes de postulación asistida por IA (DEC-019 en docs/05_decisiones.md;
 * Regla 13 en docs/02_reglas_negocio.md).
 *
 * Para qué sirve:
 * La aplicación no postula por su cuenta. Lo único que hace es dejar una
 * "orden de trabajo" con los datos de la vacante. El usuario le pasa esa orden
 * a una IA que maneja su navegador real, ya logueado con su cuenta: la IA abre
 * la oferta, completa el formulario y se detiene antes de enviar. El envío
 * final lo confirma el humano y sólo entonces se registra la postulación.
 *
 * Reglas que respeta este módulo:
 * - La app nunca guarda credenciales: no pide usuario ni contraseña. La sesión
 *   es la que el navegador del usuario ya tiene abierta.
 * - El envío no se automatiza: `marcar_enviada_asistida()` es la confirmación
 *   humana. La orden sólo pasa a `enviada` cuando el usuario lo dice.
 * - Crear una orden no crea ni modifica ninguna postulación. La postulación se
 *   registra recién al confirmar el envío, con los mismos campos que usa
 *   public/registrar.php.
 *
 * Estados de la orden: `pendiente`, `en_curso`, `enviada`, `fallida`,
 * `descartada`. `pendiente` y `en_curso` son los estados abiertos: todavía
 * falta trabajo.
 *
 * Las funciones aceptan un PDO explícito (como app/briefing.php) para que las
 * pruebas puedan trabajar sobre una copia temporal de la base sin tocar la real.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/postulacion.php';

/** Estados válidos de una orden asistida (coinciden con el CHECK de la tabla). */
const ASISTENTE_ESTADOS = ['pendiente', 'en_curso', 'enviada', 'fallida', 'descartada'];

/** Estados abiertos: todavía requieren trabajo de la IA o del usuario. */
const ASISTENTE_ESTADOS_ABIERTOS = ['pendiente', 'en_curso'];

/** Nota con la que se marca la postulación creada al confirmar el envío. */
const ASISTENTE_NOTA_POSTULACION = 'Postulación asistida por IA';

/**
 * Devuelve la conexión a usar: la recibida por parámetro o la de la app.
 *
 * @param PDO|null $pdo Conexión explícita (pruebas) o null para la real
 * @return PDO Conexión lista para usar
 */
function conexion_asistente(?PDO $pdo = null): PDO {
    return $pdo ?? obtener_conexion();
}

/**
 * Marca de tiempo actual de las órdenes asistidas.
 *
 * Usa "YYYY-MM-DD HH:MM", el mismo formato de las postulaciones (DEC-005), y
 * la zona horaria configurada en app/config.php.
 *
 * @return string Fecha y hora actual
 */
function ahora_asistente(): string {
    return date('Y-m-d H:i');
}

/**
 * Valida un estado contra la lista de estados posibles.
 *
 * @param string $estado Estado recibido
 * @return string Estado válido, sin espacios sobrantes
 * @throws InvalidArgumentException Si el estado no está en ASISTENTE_ESTADOS
 */
function normalizar_estado_asistente(string $estado): string {
    $estado = trim($estado);

    if (!in_array($estado, ASISTENTE_ESTADOS, true)) {
        throw new InvalidArgumentException('Estado no válido: ' . ($estado === '' ? '(vacío)' : $estado));
    }

    return $estado;
}

/**
 * Comprueba que un texto sea una URL http o https con host.
 *
 * Es la misma condición que la página de vacantes usa para mostrar "Ver
 * oferta": si el enlace no se puede abrir en el navegador, la IA no puede
 * trabajar con la orden.
 *
 * @param string $url Texto recibido
 * @return bool true si es una URL web absoluta
 */
function es_url_http(string $url): bool {
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }

    $esquema = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    $host = (string) parse_url($url, PHP_URL_HOST);

    return in_array($esquema, ['http', 'https'], true) && $host !== '';
}

/**
 * Busca una orden por su URL.
 *
 * Existe para que `crear_orden_asistida()` sea idempotente: la URL es la
 * identidad de la orden (`UNIQUE (url)`), así dos clics en "Preparar con IA"
 * no crean dos trabajos para la misma vacante.
 *
 * @param string $url URL buscada
 * @param PDO|null $pdo Conexión explícita o null
 * @return array|null Fila de la orden, o null si no existe
 */
function obtener_orden_por_url(string $url, ?PDO $pdo = null): ?array {
    $pdo = conexion_asistente($pdo);
    $stmt = $pdo->prepare('SELECT * FROM postulaciones_asistidas WHERE url = :url LIMIT 1');
    $stmt->execute([':url' => trim($url)]);
    $orden = $stmt->fetch();

    return $orden ?: null;
}

/**
 * Crea una orden de postulación asistida, o devuelve la que ya existe.
 *
 * Es idempotente por URL: si la vacante ya tiene una orden, se devuelve su id
 * sin tocar la fila existente. La orden nace en estado `pendiente` y no crea
 * ninguna postulación: eso pasa recién cuando el humano confirma el envío.
 *
 * @param array $datos Claves: url (obligatoria), empresa (obligatoria),
 *                     puesto (obligatorio), plataforma, vacante_id
 * @param PDO|null $pdo Conexión explícita o null
 * @return int Id de la orden creada o de la existente
 * @throws InvalidArgumentException Si la URL no es http/https o falta empresa o puesto
 */
function crear_orden_asistida(array $datos, ?PDO $pdo = null): int {
    $pdo = conexion_asistente($pdo);

    $url = trim((string) ($datos['url'] ?? ''));
    $empresa = trim((string) ($datos['empresa'] ?? ''));
    $puesto = trim((string) ($datos['puesto'] ?? ''));
    $plataforma = normalizar_plataforma((string) ($datos['plataforma'] ?? ''));
    $vacante_id = trim((string) ($datos['vacante_id'] ?? ''));

    if (!es_url_http($url)) {
        throw new InvalidArgumentException('La URL de la vacante tiene que empezar con http:// o https://.');
    }
    if ($empresa === '') {
        throw new InvalidArgumentException('El campo "Empresa" es obligatorio.');
    }
    if ($puesto === '') {
        throw new InvalidArgumentException('El campo "Puesto" es obligatorio.');
    }

    $existente = obtener_orden_por_url($url, $pdo);
    if ($existente !== null) {
        return (int) $existente['id'];
    }

    $ahora = ahora_asistente();

    try {
        $stmt = $pdo->prepare('
            INSERT INTO postulaciones_asistidas
                (vacante_id, url, empresa, puesto, plataforma, estado, creada, actualizada)
            VALUES
                (:vacante_id, :url, :empresa, :puesto, :plataforma, :estado, :creada, :actualizada)
        ');
        $stmt->execute([
            ':vacante_id'  => $vacante_id !== '' ? $vacante_id : null,
            ':url'         => $url,
            ':empresa'     => $empresa,
            ':puesto'      => $puesto,
            ':plataforma'  => $plataforma !== '' ? $plataforma : null,
            ':estado'      => 'pendiente',
            ':creada'      => $ahora,
            ':actualizada' => $ahora,
        ]);
    } catch (PDOException $e) {
        // Otra petición pudo insertar la misma URL entre la consulta y el
        // INSERT: el UNIQUE sobre url la frena y se devuelve la fila ganadora.
        $existente = obtener_orden_por_url($url, $pdo);
        if ($existente !== null) {
            return (int) $existente['id'];
        }
        throw $e;
    }

    return (int) $pdo->lastInsertId();
}

/**
 * Lista las órdenes asistidas.
 *
 * El orden pone primero lo que todavía requiere trabajo (`pendiente` y
 * `en_curso`) y, dentro de cada grupo, lo actualizado más recientemente.
 * Lo ya cerrado queda abajo para no competir con lo que hay que hacer.
 *
 * @param string|null $estado Estado a filtrar, o null para todas
 * @param PDO|null $pdo Conexión explícita o null
 * @return array Lista de órdenes
 * @throws InvalidArgumentException Si el filtro no es un estado válido
 */
function obtener_ordenes_asistidas(?string $estado = null, ?PDO $pdo = null): array {
    $pdo = conexion_asistente($pdo);

    $parametros = [];
    $filtro = '';

    if ($estado !== null) {
        $filtro = 'WHERE estado = :estado';
        $parametros[':estado'] = normalizar_estado_asistente($estado);
    }

    $abiertos = "'" . implode("', '", ASISTENTE_ESTADOS_ABIERTOS) . "'";

    $stmt = $pdo->prepare("
        SELECT *
        FROM postulaciones_asistidas
        {$filtro}
        ORDER BY CASE WHEN estado IN ({$abiertos}) THEN 0 ELSE 1 END ASC,
                 actualizada DESC,
                 id DESC
    ");
    $stmt->execute($parametros);

    return $stmt->fetchAll();
}

/**
 * Obtiene una orden asistida por su id.
 *
 * @param int $id Identificador de la orden
 * @param PDO|null $pdo Conexión explícita o null
 * @return array|null Fila de la orden, o null si no existe
 */
function obtener_orden_asistida(int $id, ?PDO $pdo = null): ?array {
    $pdo = conexion_asistente($pdo);
    $stmt = $pdo->prepare('SELECT * FROM postulaciones_asistidas WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $orden = $stmt->fetch();

    return $orden ?: null;
}

/**
 * Cambia el estado de una orden asistida.
 *
 * No crea postulaciones: sólo mueve la orden. `descartada` sirve para cerrar
 * una orden que ya no interesa y `pendiente` para reabrirla. Las notas, si se
 * envían, reemplazan a las anteriores; si se omite el parámetro se conservan.
 *
 * @param int $id Identificador de la orden
 * @param string $estado Nuevo estado (ver ASISTENTE_ESTADOS)
 * @param string|null $notas Nota del resultado, o null para no tocarla
 * @param PDO|null $pdo Conexión explícita o null
 * @return bool true si se actualizó alguna fila
 * @throws InvalidArgumentException Si el estado no es válido
 */
function cambiar_estado_asistida(int $id, string $estado, ?string $notas = null, ?PDO $pdo = null): bool {
    $pdo = conexion_asistente($pdo);
    $estado = normalizar_estado_asistente($estado);

    $campos = ['estado = :estado', 'actualizada = :actualizada'];
    $parametros = [
        ':id'          => $id,
        ':estado'      => $estado,
        ':actualizada' => ahora_asistente(),
    ];

    if ($notas !== null) {
        $campos[] = 'notas = :notas';
        $parametros[':notas'] = trim($notas);
    }

    $stmt = $pdo->prepare('UPDATE postulaciones_asistidas SET ' . implode(', ', $campos) . ' WHERE id = :id');
    $stmt->execute($parametros);

    return $stmt->rowCount() > 0;
}

/**
 * Confirma el envío de una orden y registra la postulación correspondiente.
 *
 * Es la confirmación humana del envío: hasta que no se llama a esta función,
 * la orden no pasa a `enviada` y no existe ninguna postulación nueva.
 *
 * En una sola transacción:
 * 1. Crea la fila en `postulaciones` con los mismos campos que
 *    public/registrar.php: estado `Postulado`, fecha de postulación y de
 *    última actualización con la hora actual, y una nota que deja claro que
 *    fue asistida por IA.
 * 2. Marca la orden como `enviada` y guarda el `postulacion_id`.
 *
 * Si la orden ya estaba enviada devuelve la postulación existente sin crear
 * otra, así dos clics en "Marcar enviada" no duplican el registro.
 *
 * @param int $id Identificador de la orden
 * @param PDO|null $pdo Conexión explícita o null
 * @return int Id de la postulación creada o de la ya enlazada
 * @throws InvalidArgumentException Si la orden no existe
 */
function marcar_enviada_asistida(int $id, ?PDO $pdo = null): int {
    $pdo = conexion_asistente($pdo);

    // Si la conexión ya trae una transacción abierta (por ejemplo, desde una
    // prueba), no se anida: la maneja quien la abrió.
    $propia = !$pdo->inTransaction();

    if ($propia) {
        $pdo->beginTransaction();
    }

    try {
        $orden = obtener_orden_asistida($id, $pdo);

        if ($orden === null) {
            throw new InvalidArgumentException('La orden asistida no existe.');
        }

        if ($orden['postulacion_id'] !== null) {
            if ($propia) {
                $pdo->commit();
            }

            return (int) $orden['postulacion_id'];
        }

        $ahora = ahora_asistente();
        $plataforma = normalizar_plataforma((string) ($orden['plataforma'] ?? ''));
        if ($plataforma === '') {
            $plataforma = 'No especificada';
        }

        $insertar = $pdo->prepare('
            INSERT INTO postulaciones
                (empresa, puesto, plataforma, url_oferta, fecha_postulacion, fecha_ultima_actualizacion, estado, notas)
            VALUES
                (:empresa, :puesto, :plataforma, :url_oferta, :fecha_postulacion, :fecha_ultima_actualizacion, :estado, :notas)
        ');
        $insertar->execute([
            ':empresa'                    => (string) $orden['empresa'],
            ':puesto'                     => (string) $orden['puesto'],
            ':plataforma'                 => $plataforma,
            ':url_oferta'                 => (string) $orden['url'],
            ':fecha_postulacion'          => $ahora,
            ':fecha_ultima_actualizacion' => $ahora,
            ':estado'                     => 'Postulado',
            ':notas'                      => ASISTENTE_NOTA_POSTULACION,
        ]);

        $postulacion_id = (int) $pdo->lastInsertId();

        $actualizar = $pdo->prepare('
            UPDATE postulaciones_asistidas
            SET estado = :estado,
                postulacion_id = :postulacion_id,
                actualizada = :actualizada
            WHERE id = :id
        ');
        $actualizar->execute([
            ':estado'         => 'enviada',
            ':postulacion_id' => $postulacion_id,
            ':actualizada'    => $ahora,
            ':id'             => $id,
        ]);

        if ($propia) {
            $pdo->commit();
        }

        return $postulacion_id;
    } catch (Throwable $e) {
        if ($propia && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
}

/**
 * Cuenta las órdenes que todavía esperan que la IA las tome.
 *
 * Sólo cuenta `pendiente`: `en_curso` ya está en manos de la IA y `enviada`,
 * `fallida` y `descartada` ya no son trabajo pendiente.
 *
 * @param PDO|null $pdo Conexión explícita o null
 * @return int Cantidad de órdenes pendientes
 */
function contar_ordenes_pendientes(?PDO $pdo = null): int {
    $pdo = conexion_asistente($pdo);

    return (int) $pdo->query("SELECT COUNT(*) FROM postulaciones_asistidas WHERE estado = 'pendiente'")->fetchColumn();
}
