<?php
/**
 * app/accion_estrategica.php
 * Acciones estratégicas (DEC-013 en docs/05_decisiones.md).
 *
 * Por qué existe:
 * El gestor sólo sabía de postulaciones y de recordatorios con fecha. Una
 * certificación, un curso, un trámite de licenciatura o una red de contactos
 * no es una postulación y no tenía dónde vivir, así que dependía de la
 * memoria del usuario. El caso que la motivó: obtener el certificado PLAFT
 * del SBS.
 *
 * Reglas:
 * - `titulo` es obligatorio; `detalle`, `fecha_objetivo`, `enlace` y `notas`
 *   son opcionales y se guardan como NULL cuando vienen vacíos.
 * - `categoria`, `frente`, `estado` y `prioridad` sólo aceptan los valores de
 *   los catálogos de abajo; cualquier otro se rechaza antes de llegar a la
 *   base (el CHECK de SQLite queda como segunda barrera).
 * - `frente` ata la acción a uno de los frentes de búsqueda declarados: así la
 *   sección sirve al plan y no es una lista suelta.
 * - `estado` se almacena porque lo mueve sólo el usuario. `completada` se
 *   sella al pasar a "hecha" y vuelve a NULL al reabrir, para no dejar una
 *   fecha que mienta.
 * - `actualizada` se refresca en cada cambio, igual que en postulaciones.
 *
 * Todas las funciones aceptan un PDO opcional para que los tests trabajen
 * sobre una base temporal en vez de la base real.
 */

require_once __DIR__ . '/config.php';

/** Categorías: qué tipo de movida es. */
const ACCION_CATEGORIAS = ['certificacion', 'formacion', 'experiencia', 'red', 'documento', 'otro'];

/** Frentes de búsqueda declarados. */
const ACCION_FRENTES = ['banca_finanzas', 'datos_desarrollo', 'sector_publico', 'mineria', 'transversal'];

/** Sectores derivados del frente para etiquetar rápidamente cada acción. */
const ACCION_SECTORES = ['privado', 'publico', 'transversal'];

/** Estados válidos. Los dos primeros siguen abiertos; los dos últimos, cerrados. */
const ACCION_ESTADOS = ['pendiente', 'en_curso', 'hecha', 'descartada'];

/** Estados que todavía piden acción. */
const ACCION_ESTADOS_ABIERTOS = ['pendiente', 'en_curso'];

/** Prioridad manual, mismo catálogo que postulaciones (DEC-007). */
const ACCION_PRIORIDADES = ['Alta', 'Media', 'Normal'];

/** Días hacia adelante que el resumen considera "próximas". */
const ACCION_RESUMEN_DIAS = 30;

/**
 * Devuelve la conexión indicada o la de la aplicación.
 */
function conexion_accion(?PDO $pdo = null): PDO {
    return $pdo instanceof PDO ? $pdo : obtener_conexion();
}

/**
 * Marca de tiempo completa: la que usan creada, actualizada y completada.
 */
function ahora_accion_estrategica(): string {
    return date('Y-m-d H:i:s');
}

/**
 * Valida y normaliza la fecha objetivo opcional a YYYY-MM-DD.
 * Vacía o null significa "sin fecha" y se guarda como NULL.
 *
 * @throws InvalidArgumentException si la fecha no es una fecha real en
 *   formato AAAA-MM-DD.
 */
function normalizar_fecha_objetivo(?string $fecha): ?string {
    $fecha = trim((string) $fecha);
    if ($fecha === '') {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    if ($d === false || $d->format('Y-m-d') !== $fecha) {
        throw new InvalidArgumentException('La fecha objetivo debe ser una fecha válida (AAAA-MM-DD).');
    }
    return $d->format('Y-m-d');
}

/**
 * Comprueba que un valor esté en su catálogo.
 *
 * @throws InvalidArgumentException con el mensaje recibido si no está.
 */
function validar_opcion_accion(string $valor, array $permitidos, string $mensaje): string {
    if (!in_array($valor, $permitidos, true)) {
        throw new InvalidArgumentException($mensaje);
    }
    return $valor;
}

/**
 * Valida los datos de una acción estratégica y devuelve el arreglo limpio.
 *
 * @throws InvalidArgumentException si el título falta o un catálogo no cuadra.
 */
function normalizar_accion(array $datos): array {
    $titulo = trim((string) ($datos['titulo'] ?? ''));
    if ($titulo === '') {
        throw new InvalidArgumentException('El título de la acción estratégica es obligatorio.');
    }

    $texto = fn(string $clave): ?string => trim((string) ($datos[$clave] ?? '')) === ''
        ? null
        : trim((string) $datos[$clave]);

    return [
        'titulo'         => $titulo,
        'detalle'        => $texto('detalle'),
        'categoria'      => validar_opcion_accion(
            trim((string) ($datos['categoria'] ?? '')) === '' ? 'certificacion' : trim((string) $datos['categoria']),
            ACCION_CATEGORIAS,
            'La categoría de la acción estratégica no es válida.'
        ),
        'frente'         => validar_opcion_accion(
            trim((string) ($datos['frente'] ?? '')) === '' ? 'transversal' : trim((string) $datos['frente']),
            ACCION_FRENTES,
            'El frente de la acción estratégica no es válido.'
        ),
        'estado'         => validar_opcion_accion(
            trim((string) ($datos['estado'] ?? '')) === '' ? 'pendiente' : trim((string) $datos['estado']),
            ACCION_ESTADOS,
            'El estado de la acción estratégica no es válido.'
        ),
        'prioridad'      => validar_opcion_accion(
            trim((string) ($datos['prioridad'] ?? '')) === '' ? 'Media' : trim((string) $datos['prioridad']),
            ACCION_PRIORIDADES,
            'La prioridad de la acción estratégica no es válida: usá Alta, Media o Normal.'
        ),
        'fecha_objetivo' => normalizar_fecha_objetivo($datos['fecha_objetivo'] ?? null),
        'enlace'         => $texto('enlace'),
        'notas'          => $texto('notas'),
    ];
}

/**
 * Lista las acciones estratégicas en el orden que pelea contra el olvido:
 * primero las abiertas (pendiente, en_curso) por prioridad Alta, Media,
 * Normal; dentro de cada prioridad, por fecha objetivo ascendente y sin fecha
 * al final; y a igualdad, por título, para respetar «Paso 1, Paso 2…». Las cerradas
 * (hecha, descartada) van al final, la más reciente primero.
 */
function obtener_acciones(?PDO $pdo = null): array {
    $sql = "
        SELECT * FROM acciones_estrategicas
        ORDER BY
            CASE WHEN estado IN ('pendiente','en_curso') THEN 0 ELSE 1 END ASC,
            CASE WHEN estado IN ('pendiente','en_curso') THEN
                CASE prioridad WHEN 'Alta' THEN 0 WHEN 'Media' THEN 1 ELSE 2 END
            ELSE 0 END ASC,
            CASE WHEN estado IN ('pendiente','en_curso') THEN
                CASE WHEN fecha_objetivo IS NULL THEN 1 ELSE 0 END
            ELSE 0 END ASC,
            CASE WHEN estado IN ('pendiente','en_curso') THEN fecha_objetivo END ASC,
            CASE WHEN estado IN ('pendiente','en_curso') THEN NULL ELSE actualizada END DESC,
            CASE WHEN estado IN ('pendiente','en_curso') THEN titulo END ASC,
            id ASC
    ";
    return conexion_accion($pdo)->query($sql)->fetchAll();
}

/**
 * Devuelve una acción por id, o null si no existe.
 */
function obtener_accion_por_id(int $id, ?PDO $pdo = null): ?array {
    $stmt = conexion_accion($pdo)->prepare('SELECT * FROM acciones_estrategicas WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch();
    return $fila ?: null;
}

/**
 * Crea una acción estratégica y devuelve su id.
 *
 * Si nace ya en estado "hecha", completada se sella en el momento.
 *
 * @throws InvalidArgumentException si los datos no son válidos.
 */
function crear_accion(array $datos, ?PDO $pdo = null): int {
    $limpio = normalizar_accion($datos);
    $pdo = conexion_accion($pdo);
    $ahora = ahora_accion_estrategica();
    $completada = $limpio['estado'] === 'hecha' ? $ahora : null;

    $stmt = $pdo->prepare('
        INSERT INTO acciones_estrategicas
            (titulo, detalle, categoria, frente, estado, prioridad, fecha_objetivo,
             enlace, notas, creada, actualizada, completada)
        VALUES
            (:titulo, :detalle, :categoria, :frente, :estado, :prioridad, :fecha_objetivo,
             :enlace, :notas, :creada, :actualizada, :completada)
    ');
    $stmt->execute([
        ':titulo'         => $limpio['titulo'],
        ':detalle'        => $limpio['detalle'],
        ':categoria'      => $limpio['categoria'],
        ':frente'         => $limpio['frente'],
        ':estado'         => $limpio['estado'],
        ':prioridad'      => $limpio['prioridad'],
        ':fecha_objetivo' => $limpio['fecha_objetivo'],
        ':enlace'         => $limpio['enlace'],
        ':notas'          => $limpio['notas'],
        ':creada'         => $ahora,
        ':actualizada'    => $ahora,
        ':completada'     => $completada,
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Actualiza los datos editables de una acción existente.
 *
 * No escribe `estado` ni `completada`: el estado se mueve sólo con
 * cambiar_estado_accion(), para que la fecha de completada no quede
 * desincronizada del estado. `creada` tampoco se toca.
 *
 * @throws InvalidArgumentException si el id no existe o los datos no son válidos.
 */
function actualizar_accion(int $id, array $datos, ?PDO $pdo = null): void {
    $pdo = conexion_accion($pdo);
    if (obtener_accion_por_id($id, $pdo) === null) {
        throw new InvalidArgumentException('La acción estratégica indicada no existe.');
    }
    $limpio = normalizar_accion($datos);

    $stmt = $pdo->prepare('
        UPDATE acciones_estrategicas
        SET titulo = :titulo, detalle = :detalle, categoria = :categoria,
            frente = :frente, prioridad = :prioridad, fecha_objetivo = :fecha_objetivo,
            enlace = :enlace, notas = :notas, actualizada = :actualizada
        WHERE id = :id
    ');
    $stmt->execute([
        ':titulo'         => $limpio['titulo'],
        ':detalle'        => $limpio['detalle'],
        ':categoria'      => $limpio['categoria'],
        ':frente'         => $limpio['frente'],
        ':prioridad'      => $limpio['prioridad'],
        ':fecha_objetivo' => $limpio['fecha_objetivo'],
        ':enlace'         => $limpio['enlace'],
        ':notas'          => $limpio['notas'],
        ':actualizada'    => ahora_accion_estrategica(),
        ':id'             => $id,
    ]);
}

/**
 * Cambia el estado de una acción.
 *
 * Al pasar a "hecha" sella `completada` con la hora actual; al salir de
 * "hecha" la vuelve a NULL. `actualizada` se refresca siempre.
 *
 * @throws InvalidArgumentException si el id no existe o el estado no es válido.
 */
function cambiar_estado_accion(int $id, string $estado, ?PDO $pdo = null): void {
    $pdo = conexion_accion($pdo);
    validar_opcion_accion($estado, ACCION_ESTADOS, 'El estado de la acción estratégica no es válido.');
    if (obtener_accion_por_id($id, $pdo) === null) {
        throw new InvalidArgumentException('La acción estratégica indicada no existe.');
    }

    $ahora = ahora_accion_estrategica();
    $stmt = $pdo->prepare('
        UPDATE acciones_estrategicas
        SET estado = :estado, completada = :completada, actualizada = :actualizada
        WHERE id = :id
    ');
    $stmt->execute([
        ':estado'      => $estado,
        ':completada'  => $estado === 'hecha' ? $ahora : null,
        ':actualizada' => $ahora,
        ':id'          => $id,
    ]);
}

/**
 * Elimina una acción estratégica.
 *
 * @throws InvalidArgumentException si el id no existe.
 */
function eliminar_accion(int $id, ?PDO $pdo = null): void {
    $pdo = conexion_accion($pdo);
    if (obtener_accion_por_id($id, $pdo) === null) {
        throw new InvalidArgumentException('La acción estratégica indicada no existe.');
    }
    $stmt = $pdo->prepare('DELETE FROM acciones_estrategicas WHERE id = :id');
    $stmt->execute([':id' => $id]);
}

/**
 * Resumen para el dashboard: cuántas hay por estado y cuántas abiertas vencen
 * dentro de los próximos 30 días.
 *
 * Las fechas vencidas no entran en `proximas_30`: el listado las muestra
 * marcadas como vencidas, que es donde reclaman atención.
 *
 * @return array{total:int, pendiente:int, en_curso:int, hecha:int, descartada:int, abiertas:int, proximas_30:int}
 */
function resumen_acciones(?PDO $pdo = null): array {
    $pdo = conexion_accion($pdo);

    $conteo = array_fill_keys(ACCION_ESTADOS, 0);
    $filas = $pdo->query('SELECT estado, COUNT(*) AS total FROM acciones_estrategicas GROUP BY estado')->fetchAll();
    foreach ($filas as $fila) {
        $conteo[$fila['estado']] = (int) $fila['total'];
    }

    $hoy = date('Y-m-d');
    $limite = (new DateTimeImmutable($hoy))
        ->modify('+' . ACCION_RESUMEN_DIAS . ' days')
        ->format('Y-m-d');

    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM acciones_estrategicas
        WHERE estado IN ('pendiente','en_curso')
          AND fecha_objetivo IS NOT NULL
          AND fecha_objetivo >= :hoy
          AND fecha_objetivo <= :limite
    ");
    $stmt->execute([':hoy' => $hoy, ':limite' => $limite]);

    return [
        'total'       => array_sum($conteo),
        'pendiente'   => $conteo['pendiente'],
        'en_curso'    => $conteo['en_curso'],
        'hecha'       => $conteo['hecha'],
        'descartada'  => $conteo['descartada'],
        'abiertas'    => $conteo['pendiente'] + $conteo['en_curso'],
        'proximas_30' => (int) $stmt->fetchColumn(),
    ];
}

/**
 * Etiqueta legible de una categoría, para la vista.
 */
function etiqueta_categoria_accion(string $categoria): string {
    return match ($categoria) {
        'certificacion' => 'Certificación',
        'formacion'     => 'Formación',
        'experiencia'   => 'Experiencia',
        'red'           => 'Red de contactos',
        'documento'     => 'Documento',
        default         => 'Otro',
    };
}

/**
 * Etiqueta legible de un frente de búsqueda.
 */
function etiqueta_frente_accion(string $frente): string {
    return match ($frente) {
        'banca_finanzas'   => 'Banca y finanzas',
        'datos_desarrollo' => 'Datos y desarrollo',
        'sector_publico'   => 'Sector público',
        'mineria'          => 'Minería y gestión social',
        default            => 'Transversal',
    };
}

/**
 * Clasifica una acción por sector laboral (privado, publico o transversal)
 * a partir de su frente, sin duplicar columnas en la base de datos.
 */
function sector_accion(string $frente): string {
    return match ($frente) {
        'banca_finanzas', 'mineria' => 'privado',
        'sector_publico'            => 'publico',
        default                     => 'transversal',
    };
}

/**
 * Etiqueta legible del sector (Privado, Público o Transversal).
 */
function etiqueta_sector_accion(string $sector): string {
    return match ($sector) {
        'privado' => 'Privado',
        'publico' => 'Público',
        default   => 'Transversal',
    };
}

/**
 * Clase CSS de la etiqueta de sector para distinguir visualmente cada ámbito.
 */
function clase_sector_accion(string $sector): string {
    return match ($sector) {
        'privado' => 'accion-sector--privado',
        'publico' => 'accion-sector--publico',
        default   => 'accion-sector--transversal',
    };
}

/**
 * Etiqueta legible de un estado.
 */
function etiqueta_estado_accion(string $estado): string {
    return match ($estado) {
        'pendiente'  => 'Pendiente',
        'en_curso'   => 'En curso',
        'hecha'      => 'Hecha',
        default      => 'Descartada',
    };
}

/**
 * Clase de la píldora de estado, coherente con los tonos de postulaciones.
 */
function clase_estado_accion(string $estado): string {
    return match ($estado) {
        'pendiente' => 'estado-badge--pendiente',
        'en_curso'  => 'estado-badge--en-curso',
        'hecha'     => 'estado-badge--hecha',
        default     => 'estado-badge--descartada',
    };
}

/**
 * True si la acción sigue abierta y su fecha objetivo ya pasó.
 * Una acción hecha o descartada nunca se marca vencida: ya no pide acción.
 */
function accion_esta_vencida(array $accion, ?string $hoy = null): bool {
    if (!in_array($accion['estado'] ?? '', ACCION_ESTADOS_ABIERTOS, true)) {
        return false;
    }
    $fecha = trim((string) ($accion['fecha_objetivo'] ?? ''));
    if ($fecha === '') {
        return false;
    }
    return $fecha < ($hoy ?? date('Y-m-d'));
}
