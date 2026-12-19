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
 * Indica si hay una conversación en curso: la empresa respondió, entrevistó o
 * puso condiciones alguna vez, y no se cerró (DEC-037). Escribir uno mismo y no
 * recibir respuesta no cuenta como negociación.
 *
 * @param array $entradas Seguimientos, del más antiguo al más reciente
 */
function negociacion_en_curso(array $entradas): bool {
    if ($entradas === [] || resolver_situacion($entradas)['situacion'] === 'cerrado') {
        return false;
    }
    foreach ($entradas as $e) {
        if (in_array($e['tipo'], ['entrevista', 'condiciones', 'oferta'], true) || $e['resultado'] === 'interesado') {
            return true;
        }
    }
    return false;
}

/**
 * Último movimiento de cada postulación, para calcular su vencimiento (DEC-041).
 * Una conversación cerrada no cuenta: cerrarla no debe reactivar la postulación.
 *
 * @return array Mapa id de postulación => ['movimiento_fecha' => fecha, 'en_negociacion' => bool]
 */
function movimientos_por_postulacion(): array {
    $movimientos = [];
    foreach (obtener_negociaciones() as $n) {
        if ($n['postulacion_id'] !== null && resolver_situacion($n['entradas'])['situacion'] !== 'cerrado') {
            $movimientos[$n['postulacion_id']] = [
                'movimiento_fecha' => (string) $n['ultimo']['fecha'],
                'en_negociacion' => negociacion_en_curso($n['entradas']),
            ];
        }
    }
    return $movimientos;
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
 * Devuelve el último movimiento de cada empresa + puesto que tiene historial.
 *
 * El dashboard reúne la actividad por conversación, no por postulación: si la
 * misma empresa tiene dos postulaciones, al usuario le interesa el último
 * movimiento y no dos filas repetidas. Por eso se agrupa por empresa + puesto
 * reutilizando los grupos que ya arma obtener_negociaciones() (que además
 * incluye los contactos entrantes sin postulación, ver DEC-006).
 *
 * @param int $limite Cantidad máxima de conversaciones a devolver
 * @return array Lista con: clave, empresa, puesto, postulacion_id, entradas,
 *               ultimo (último seguimiento), resultado_actual; la más reciente primero
 */
function ultimos_seguimientos_por_origen(int $limite = 5): array {
    $por_origen = [];

    foreach (obtener_negociaciones() as $negociacion) {
        $clave = normalizar_empresa_clave((string) $negociacion['empresa'])
            . '|' . normalizar_empresa_clave((string) $negociacion['puesto']);
        $fecha = (string) $negociacion['ultimo']['fecha'];

        // Se queda el movimiento más reciente de cada empresa + puesto.
        if (!isset($por_origen[$clave]) || strcmp($fecha, (string) $por_origen[$clave]['ultimo']['fecha']) > 0) {
            $por_origen[$clave] = $negociacion;
        }
    }

    // Más reciente primero; a igual fecha, el último registrado.
    uasort($por_origen, fn($a, $b) => strcmp((string) $b['ultimo']['fecha'], (string) $a['ultimo']['fecha'])
        ?: ((int) $b['ultimo']['id'] <=> (int) $a['ultimo']['id']));

    return array_slice(array_values($por_origen), 0, max(0, $limite));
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

// ─── Situación de respuesta (calculada, no almacenada) ──────────────────────
//
// El dashboard necesita ver de un vistazo quién contestó y quién está
// negociando. Ese dato NO se guarda en la postulación (DEC-006 descartó
// agregar estados nuevos): se deriva del historial de `seguimientos` cada vez
// que se lee, igual que "Vencido" (DEC-003, DEC-009).

/**
 * Normaliza el nombre de una empresa para poder compararlo.
 *
 * No hay extensión mbstring en este servidor, así que se pasa a minúsculas
 * y se quitan los acentos más comunes con un mapa fijo.
 *
 * @param string $empresa Nombre tal como está guardado
 * @return string Clave en minúsculas, sin acentos y con espacios simples
 */
function normalizar_empresa_clave(string $empresa): string {
    $mapa = [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u',
        'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u',
        'ñ' => 'n', 'Ñ' => 'n',
    ];

    $clave = strtolower(strtr(trim($empresa), $mapa));

    return preg_replace('/\s+/', ' ', $clave) ?? '';
}

/**
 * Resuelve la situación de respuesta a partir del último seguimiento.
 *
 * Precedencia (del último movimiento hacia atrás en importancia):
 * cerrado > en negociación > entrevista > respondió > sin respuesta.
 *
 * @param array $entradas Seguimientos de la postulación, del más antiguo al más reciente
 * @return array|null Claves: situacion, etiqueta, detalle, fecha; null si no hay historial
 */
function resolver_situacion(array $entradas): ?array {
    if ($entradas === []) {
        return null;
    }

    $entradas = array_values($entradas);
    $ultimo = $entradas[count($entradas) - 1];
    $tipo = (string) ($ultimo['tipo'] ?? '');
    $resultado = (string) ($ultimo['resultado'] ?? '');

    [$situacion, $etiqueta] = match (true) {
        $tipo === 'cierre',
        in_array($resultado, ['aceptado', 'descartado'], true) => ['cerrado', 'Cerrado'],
        in_array($tipo, ['condiciones', 'oferta'], true) => ['en_negociacion', 'En negociación'],
        $tipo === 'entrevista' => ['entrevista', 'Entrevista'],
        $resultado === 'interesado' => ['respondio', 'Respondió'],
        default => ['sin_respuesta', 'Sin respuesta'],
    };

    return [
        'situacion' => $situacion,
        'etiqueta' => $etiqueta,
        'detalle' => $tipo . ' · ' . fecha_seguimiento((string) $ultimo['fecha']),
        'motivo' => trim((string) ($ultimo['detalle'] ?? '')),
        'fecha' => (string) $ultimo['fecha'],
    ];
}

/**
 * Calcula la situación de respuesta de cada postulación listada.
 *
 * Un seguimiento se vincula a la postulación por `postulacion_id`. Cuando no
 * tiene ID (contacto entrante, ver DEC-006) se vincula por nombre de empresa:
 * es lo que permite ver que "Atento" ya contestó aunque la postulación se
 * llame "Atento - campana Falabella.com".
 *
 * Por nombre no cuentan los movimientos que ya habían vencido (más de 7 días)
 * cuando se postuló: son de otro proceso con la misma empresa (DEC-040).
 *
 * @param array $postulaciones Postulaciones ya filtradas, para mostrar
 * @return array Mapa id de postulación => situación resuelta
 */
function situaciones_postulaciones(array $postulaciones): array {
    $filas = obtener_conexion()
        ->query('SELECT * FROM seguimientos ORDER BY fecha ASC, id ASC')
        ->fetchAll();

    $por_postulacion = [];
    $por_empresa = [];

    foreach ($filas as $fila) {
        if (!empty($fila['postulacion_id'])) {
            $por_postulacion[(int) $fila['postulacion_id']][] = $fila;
            continue;
        }

        $clave = normalizar_empresa_clave((string) ($fila['empresa'] ?? ''));
        if ($clave !== '') {
            $por_empresa[$clave][] = $fila;
        }
    }

    $situaciones = [];

    foreach ($postulaciones as $postulacion) {
        $id = (int) $postulacion['id'];
        $entradas = $por_postulacion[$id] ?? [];
        $vinculo = $entradas === [] ? 'empresa' : 'postulacion';

        if ($entradas === []) {
            $empresa = normalizar_empresa_clave((string) $postulacion['empresa']);
            $postulado = strtotime((string) ($postulacion['fecha_postulacion'] ?? ''));
            $desde = $postulado === false ? '' : date('Y-m-d', strtotime('-7 days', $postulado));

            foreach ($por_empresa as $clave => $grupo) {
                // Con menos de 4 letras la comparación por contención da falsos positivos.
                if (strlen($clave) < 4) {
                    continue;
                }
                if (str_contains($empresa, $clave) || str_contains($clave, $empresa)) {
                    $entradas = array_merge($entradas, array_filter($grupo, fn($g) => (string) $g['fecha'] >= $desde));
                }
            }

            usort($entradas, fn($a, $b) => strcmp((string) $a['fecha'], (string) $b['fecha'])
                ?: ((int) $a['id'] <=> (int) $b['id']));
        }

        $situacion = resolver_situacion($entradas);
        if ($situacion !== null) {
            $situacion['vinculo'] = $vinculo;
            $situaciones[$id] = $situacion;
        }
    }

    return $situaciones;
}

/**
 * Renderiza la etiqueta visual de situación de respuesta.
 *
 * @param array $situacion Resultado de resolver_situacion()
 * @return string HTML de la etiqueta
 */
function situacion_badge_html(array $situacion): string {
    $titulo = 'Último movimiento: ' . $situacion['detalle'];

    // El motivo deja ver por qué se cerró (o qué se acordó), no solo que pasó.
    $motivo = trim((string) ($situacion['motivo'] ?? ''));
    if ($motivo !== '') {
        if (strlen($motivo) > 200) {
            $motivo = substr($motivo, 0, 200) . '…';
        }
        $titulo .= ' — ' . $motivo;
    }

    if (($situacion['vinculo'] ?? '') === 'empresa') {
        $titulo .= ' (vinculado por nombre de empresa)';
    }

    return '<span class="situacion-badge situacion-badge--' . htmlspecialchars($situacion['situacion']) . '"'
        . ' title="' . htmlspecialchars($titulo) . '">'
        . htmlspecialchars($situacion['etiqueta'])
        . '</span>';
}

/**
 * Id de la plantilla del historial de una negociación. La clave puede traer
 * espacios o barras (contactos sin postulación), así que se resume con md5.
 */
function id_plantilla_negociacion(string $clave): string {
    return 'neg-' . substr(md5($clave), 0, 12);
}

/**
 * Renderiza un badge suave para el tipo de gestión o el resultado de un
 * seguimiento.
 *
 * El dashboard no usa los badges `text-bg-*` de Bootstrap: el color fuerte
 * está reservado a la prioridad (DEC-007), así que acá se usan solo los tonos
 * suaves del tema.
 *
 * @param string $valor tipo de gestión o resultado tal como está guardado
 * @return string HTML seguro del badge
 */
function badge_foco_html(string $valor): string {
    $etiqueta = ucfirst(str_replace('_', ' ', $valor));

    return '<span class="foco-badge foco-badge--' . htmlspecialchars($valor) . '">'
        . htmlspecialchars($etiqueta)
        . '</span>';
}

/**
 * Línea de tiempo de una negociación, del movimiento más reciente al más
 * antiguo. La usan el dashboard y Negociaciones dentro de sus ventanas.
 */
function linea_tiempo_negociacion_html(array $entradas): string {
    $html = '<ol class="detalle-negociacion">';
    foreach (array_reverse($entradas) as $entrada) {
        $html .= '<li class="detalle-negociacion__paso"><div class="detalle-negociacion__meta">'
            . '<span class="fecha-chip">' . htmlspecialchars(fecha_seguimiento((string) $entrada['fecha'])) . '</span>'
            . badge_foco_html((string) $entrada['tipo'])
            . badge_foco_html((string) $entrada['resultado'])
            . '<span class="detalle-negociacion__medio">' . htmlspecialchars((string) $entrada['medio']) . '</span></div>';
        if (!empty($entrada['contacto'])) {
            $html .= '<p class="detalle-negociacion__contacto">' . htmlspecialchars((string) $entrada['contacto']) . '</p>';
        }
        if (!empty($entrada['detalle'])) {
            $html .= '<p class="detalle-negociacion__texto">' . nl2br(htmlspecialchars((string) $entrada['detalle'])) . '</p>';
        }
        $html .= '</li>';
    }
    return $html . '</ol>';
}
