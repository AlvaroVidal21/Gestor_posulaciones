<?php
/**
 * app/postulacion.php
 * Funciones de acceso a datos y lógica de negocio para Postulación.
 *
 * Centraliza todas las operaciones CRUD y el cálculo del estado real
 * (incluyendo la lógica de vencimiento), evitando dispersar consultas SQL
 * en las páginas del frontend.
 *
 * Sobre el estado "Vencido" (ver DEC-003 en docs/05_decisiones.md):
 * No se almacena en BD. Se calcula en cada consulta según la regla:
 *   - Si estado almacenado es "Rechazado" → se muestra "Rechazado"
 *   - Si estado almacenado es "Postulado" y pasaron >VENCIMIENTO_DIAS días desde
 *     que se postuló o desde el último movimiento → se muestra "Vencido"
 *   - Con una negociación en curso el plazo es VENCIMIENTO_NEGOCIACION_DIAS (DEC-037)
 *   - Editar no reinicia el plazo (DEC-041)
 *   - En cualquier otro caso → se muestra "Postulado"
 *
 * Sobre las fechas (ver DEC-005 en docs/05_decisiones.md):
 * Se guardan con hora en formato "YYYY-MM-DD HH:MM" dentro de columnas TEXT.
 * Las funciones de este archivo aceptan también "YYYY-MM-DD" para no romper
 * registros antiguos ni el formato que envían los formularios HTML.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/seguimiento.php';

/**
 * Obtiene todas las postulaciones con su estado real calculado.
 *
 * @return array Lista de postulaciones con campo "estado_real" agregado
 */
function obtener_todas(): array {
    $pdo = obtener_conexion();
    $stmt = $pdo->query('SELECT * FROM postulaciones ORDER BY fecha_ultima_actualizacion DESC');
    $postulaciones = $stmt->fetchAll();

    $movimientos = movimientos_por_postulacion();

    foreach ($postulaciones as &$p) {
        $p += $movimientos[(int) $p['id']] ?? [];
        $p['estado_real'] = calcular_estado($p);
    }
    unset($p);

    return $postulaciones;
}

/**
 * Obtiene una postulación por su ID.
 *
 * @param int $id
 * @return array|null Arreglo asociativo o null si no existe
 */
function obtener_por_id(int $id): ?array {
    $pdo = obtener_conexion();
    $stmt = $pdo->prepare('SELECT * FROM postulaciones WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $postulacion = $stmt->fetch();

    if ($postulacion) {
        $postulacion += movimientos_por_postulacion()[$id] ?? [];
        $postulacion['estado_real'] = calcular_estado($postulacion);
    }

    return $postulacion ?: null;
}

/**
 * Días sin movimiento tras los cuales una postulación "Postulado" pasa a
 * "Vencido". Cambió de 15 a 12 el 2026-12-10 por decisión del usuario
 * (DEC-024): la regla es "más de 12 días" (13 días o más).
 */
const VENCIMIENTO_DIAS = 12;

/** Plazo cuando hay una negociación en curso: "más de 7 días" (DEC-037). */
const VENCIMIENTO_NEGOCIACION_DIAS = 7;

/**
 * Calcula el estado real de una postulación aplicando la regla de vencimiento.
 *
 * Regla de negocio (docs/02_reglas_negocio.md):
 * - Si el estado almacenado es "Postulado" y pasaron más de VENCIMIENTO_DIAS días
 *   desde que se postuló o desde el último movimiento registrado, lo más
 *   reciente, el estado real es "Vencido".
 * - Con una conversación en curso el plazo baja a VENCIMIENTO_NEGOCIACION_DIAS.
 * - Editar la postulación no reinicia el plazo (DEC-041); un movimiento sí.
 * - Si el estado almacenado es "Rechazado", se respeta.
 *
 * @param array $postulacion Fila de la BD con 'estado' y 'fecha_postulacion', más lo
 *                           que agrega movimientos_por_postulacion()
 * @return string Estado real: "Postulado", "Vencido" o "Rechazado"
 */
function calcular_estado(array $postulacion): string {
    if ($postulacion['estado'] === 'Rechazado') {
        return 'Rechazado';
    }

    if ($postulacion['estado'] === 'Postulado') {
        // Sin fecha legible no se puede afirmar que venció: se deja como activa.
        $vence = fecha_vencimiento($postulacion);
        if ($vence !== null && $vence <= new DateTime()) {
            return 'Vencido';
        }
    }

    return 'Postulado';
}

/**
 * Momento en que una postulación pasa a "Vencido" si nada ocurre antes.
 *
 * "Más de N días" significa N + 1 días completos desde la última fecha que
 * cuenta (ver calcular_estado()).
 *
 * @param array $postulacion Con 'fecha_postulacion' y, si hay movimientos,
 *                           'movimiento_fecha' y 'en_negociacion'
 * @return DateTime|null null si no hay ninguna fecha legible
 */
function fecha_vencimiento(array $postulacion): ?DateTime {
    $fechas = array_filter([
        parsear_fecha_hora((string) ($postulacion['fecha_postulacion'] ?? '')),
        parsear_fecha_hora((string) ($postulacion['movimiento_fecha'] ?? '')),
    ]);
    $desde = $fechas === [] ? null : max($fechas);
    $plazo = empty($postulacion['en_negociacion']) ? VENCIMIENTO_DIAS : VENCIMIENTO_NEGOCIACION_DIAS;

    return $desde === null ? null : (clone $desde)->modify('+' . ($plazo + 1) . ' days');
}

/** Cuándo vence, en días de calendario: «vence mañana», «vence en 4 días». */
function texto_vence(DateTime $vence): string {
    $dias = (int) (new DateTimeImmutable('today'))->diff((clone $vence)->setTime(0, 0))->days;
    return match ($dias) {
        0 => 'vence hoy',
        1 => 'vence mañana',
        default => 'vence en ' . $dias . ' días',
    };
}

/** Indica si vence hoy o mañana. */
function por_vencer(DateTime $vence): bool {
    return $vence < new DateTime('today +2 days');
}

/**
 * Indica si una negociación se quedó sin movimiento más allá de su plazo.
 *
 * Con postulación manda el estado de esa postulación; un contacto entrante sin
 * postulación se mide con la misma regla desde su último movimiento.
 *
 * @param array $negociacion Elemento de obtener_negociaciones()
 * @param array $estados     Mapa id de postulación => estado_real
 */
function negociacion_vencida(array $negociacion, array $estados): bool {
    if ($negociacion['postulacion_id'] !== null) {
        return ($estados[$negociacion['postulacion_id']] ?? '') === 'Vencido';
    }

    return calcular_estado(contacto_como_postulacion($negociacion)) === 'Vencido';
}

/**
 * Un contacto entrante sin postulación, con los campos que usa la regla de
 * vencimiento: todo cuenta desde su último movimiento.
 */
function contacto_como_postulacion(array $negociacion): array {
    return [
        'estado' => 'Postulado',
        'movimiento_fecha' => (string) $negociacion['ultimo']['fecha'],
        'en_negociacion' => negociacion_en_curso($negociacion['entradas']),
    ];
}

/**
 * Interpreta una fecha guardada en la base de datos.
 *
 * Acepta los formatos que existen en el sistema:
 * - "YYYY-MM-DD HH:MM" (formato actual, con hora)
 * - "YYYY-MM-DD" (registros antiguos, sin hora)
 * - "YYYY-MM-DD HH:MM:SS" (por si un valor llegó con segundos)
 *
 * @param string $valor Fecha almacenada
 * @return DateTime|null Objeto fecha, o null si el valor no es una fecha válida
 */
function parsear_fecha_hora(string $valor): ?DateTime {
    $valor = trim($valor);

    if ($valor === '') {
        return null;
    }

    foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'] as $formato) {
        $fecha = DateTime::createFromFormat('!' . $formato, $valor);

        if ($fecha === false) {
            continue;
        }

        // createFromFormat acepta fechas imposibles (31 de febrero): se descartan.
        $errores = DateTime::getLastErrors();
        if ($errores !== false && ($errores['warning_count'] > 0 || $errores['error_count'] > 0)) {
            continue;
        }

        return $fecha;
    }

    return null;
}

/**
 * Normaliza una fecha recibida de un formulario al formato "YYYY-MM-DD HH:MM".
 *
 * Los campos <input type="datetime-local"> envían "YYYY-MM-DDTHH:MM",
 * por eso se reemplaza la "T" antes de interpretar el valor.
 *
 * @param string $valor Valor recibido por POST
 * @return string Fecha normalizada, o cadena vacía si no es válida
 */
function normalizar_fecha_hora(string $valor): string {
    $valor = str_replace('T', ' ', trim($valor));
    $fecha = parsear_fecha_hora($valor);

    return $fecha === null ? '' : $fecha->format('Y-m-d H:i');
}

/**
 * Obtiene métricas agregadas para el dashboard.
 *
 * @return array Arreglo con: total, activas, rechazadas, vencidas, por_plataforma
 */
function obtener_metricas(): array {
    $postulaciones = obtener_todas();

    $total = count($postulaciones);
    $activas = 0;
    $rechazadas = 0;
    $vencidas = 0;
    $prioritarias = 0;
    $por_plataforma = [];

    foreach ($postulaciones as $p) {
        switch ($p['estado_real']) {
            case 'Postulado':
                $activas++;
                break;
            case 'Rechazado':
                $rechazadas++;
                break;
            case 'Vencido':
                $vencidas++;
                break;
        }

        $plataforma = $p['plataforma'];
        if (!isset($por_plataforma[$plataforma])) {
            $por_plataforma[$plataforma] = 0;
        }
        $por_plataforma[$plataforma]++;

        // Solo las prioritarias activas: una vencida ya no pide acción (DEC-037).
        if ($p['estado_real'] === 'Postulado' && in_array(($p['prioridad'] ?? 'Normal'), ['Ideal', 'Alta'], true)) {
            $prioritarias++;
        }
    }

    // Ordenar plataformas de mayor a menor cantidad
    arsort($por_plataforma);

    return [
        'total' => $total,
        'activas' => $activas,
        'rechazadas' => $rechazadas,
        'vencidas' => $vencidas,
        'prioritarias' => $prioritarias,
        'por_plataforma' => $por_plataforma,
    ];
}

/**
 * Cuenta postulaciones agrupadas por plataforma.
 *
 * @param array $postulaciones Lista de postulaciones (típicamente ya filtradas)
 * @return array Mapa plataforma => cantidad, ordenado de mayor a menor
 */
function contar_por_plataforma(array $postulaciones): array {
    $por_plataforma = [];

    foreach ($postulaciones as $p) {
        $plataforma = $p['plataforma'];
        if (!isset($por_plataforma[$plataforma])) {
            $por_plataforma[$plataforma] = 0;
        }
        $por_plataforma[$plataforma]++;
    }

    arsort($por_plataforma);

    return $por_plataforma;
}

/**
 * Busca y filtra postulaciones según criterios especificados.
 *
 * CU-003: Búsqueda textual sobre empresa, puesto y plataforma.
 * CU-004: Filtros combinables por estado, empresa y plataforma.
 *
 * El filtrado se hace en PHP porque "Vencido" es un estado calculado,
 * no almacenado en BD, por lo que no se puede filtrar directamente en SQL.
 *
 * @param array $criterios Arreglo con claves opcionales: busqueda, estado, empresa, plataforma, prioridad
 * @return array Lista de postulaciones filtradas
 */
function buscar_postulaciones(array $criterios = []): array {
    $postulaciones = obtener_todas();

    // Filtrar por texto de búsqueda (coincidencia parcial en empresa, puesto o plataforma)
    if (!empty($criterios['busqueda'])) {
        $termino = strtolower($criterios['busqueda']);
        $postulaciones = array_filter($postulaciones, function ($p) use ($termino) {
            return strpos(strtolower($p['empresa']), $termino) !== false
                || strpos(strtolower($p['puesto']), $termino) !== false
                || strpos(strtolower($p['plataforma']), $termino) !== false;
        });
    }

    // Filtrar por estado (usa estado_real, no el almacenado)
    if (!empty($criterios['estado'])) {
        $postulaciones = array_filter($postulaciones, function ($p) use ($criterios) {
            return $p['estado_real'] === $criterios['estado'];
        });
    }

    // Filtrar por empresa (coincidencia exacta parcial)
    if (!empty($criterios['empresa'])) {
        $termino = strtolower($criterios['empresa']);
        $postulaciones = array_filter($postulaciones, function ($p) use ($termino) {
            return strpos(strtolower($p['empresa']), $termino) !== false;
        });
    }

    // Filtrar por plataforma (coincidencia exacta)
    if (!empty($criterios['plataforma'])) {
        $postulaciones = array_filter($postulaciones, function ($p) use ($criterios) {
            return $p['plataforma'] === $criterios['plataforma'];
        });
    }

    // Filtrar por prioridad (coincidencia exacta, DEC-007). "Prioritarias" es
    // un filtro de vista que agrupa Ideal + Alta; no es un valor almacenable.
    if (!empty($criterios['prioridad'])) {
        $postulaciones = array_filter($postulaciones, function ($p) use ($criterios) {
            $prioridad = $p['prioridad'] ?? 'Normal';
            if ($criterios['prioridad'] === 'Prioritarias') {
                return in_array($prioridad, ['Ideal', 'Alta'], true);
            }

            return $prioridad === $criterios['prioridad'];
        });
    }

    // Filtrar por marca de lectura rápida (DEC-014)
    if (!empty($criterios['marca'])) {
        $marca = $criterios['marca'];
        $postulaciones = array_filter($postulaciones, function ($p) use ($marca) {
            if ($marca === 'ti') {
                return normalizar_bandera($p['es_ti'] ?? 0) === 1;
            }

            if ($marca === 'practica') {
                return normalizar_bandera($p['es_practica'] ?? 0) === 1;
            }

            return true;
        });
    }

    // Re-indexar array después de los filtros
    return array_values($postulaciones);
}

/**
 * Actualiza los datos de una postulación existente.
 *
 * Regla 6 (docs/02_reglas_negocio.md):
 * Editar no reactiva una postulación vencida; registrar un movimiento sí (DEC-041).
 *
 * @param int   $id    ID de la postulación
 * @param array $datos Arreglo con campos a actualizar
 * @return bool True si se actualizó correctamente
 */
function actualizar_postulacion(int $id, array $datos): bool {
    $pdo = obtener_conexion();

    $stmt = $pdo->prepare('
        UPDATE postulaciones SET
            empresa = :empresa,
            puesto = :puesto,
            plataforma = :plataforma,
            url_oferta = :url_oferta,
            fecha_postulacion = :fecha_postulacion,
            fecha_ultima_actualizacion = :fecha_ultima_actualizacion,
            estado = :estado,
            prioridad = :prioridad,
            es_practica = :es_practica,
            es_ti = :es_ti,
            notas = :notas
        WHERE id = :id
    ');

    return $stmt->execute([
        ':id' => $id,
        ':empresa' => $datos['empresa'],
        ':puesto' => $datos['puesto'],
        ':plataforma' => normalizar_plataforma($datos['plataforma']),
        ':url_oferta' => $datos['url_oferta'] ?: null,
        ':fecha_postulacion' => $datos['fecha_postulacion'],
        ':fecha_ultima_actualizacion' => date('Y-m-d H:i'), // Siempre se actualiza al momento actual
        ':estado' => $datos['estado'],
        ':prioridad' => normalizar_prioridad($datos['prioridad'] ?? 'Normal'),
        ':es_practica' => normalizar_bandera($datos['es_practica'] ?? 0),
        ':es_ti' => normalizar_bandera($datos['es_ti'] ?? 0),
        ':notas' => $datos['notas'] ?: null,
    ]);
}

/**
 * Elimina una postulación por su ID.
 *
 * @param int $id ID de la postulación
 * @return bool True si se eliminó correctamente
 */
function eliminar_postulacion(int $id): bool {
    $pdo = obtener_conexion();
    $stmt = $pdo->prepare('DELETE FROM postulaciones WHERE id = :id');
    return $stmt->execute([':id' => $id]);
}

/**
 * Obtiene la lista de plataformas únicas registradas.
 *
 * @return array Lista de nombres de plataforma
 */
function obtener_plataformas(): array {
    $pdo = obtener_conexion();
    $stmt = $pdo->query("
        SELECT DISTINCT TRIM(plataforma) AS plataforma
        FROM postulaciones
        WHERE TRIM(plataforma) <> ''
        ORDER BY plataforma COLLATE NOCASE
    ");
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Normaliza el texto de plataforma para evitar variantes por espacios.
 *
 * No convierte el texto a minusculas porque el usuario puede preferir
 * nombres como "LinkedIn" o "Get on Board".
 *
 * @param string $plataforma Texto ingresado por el usuario
 * @return string Plataforma normalizada
 */
function normalizar_plataforma(string $plataforma): string {
    $plataforma = trim($plataforma);
    return preg_replace('/\s+/', ' ', $plataforma) ?? $plataforma;
}

/**
 * Asigna un color Bootstrap estable a una plataforma.
 *
 * El color se calcula desde el nombre, por lo que una misma plataforma
 * mantiene el mismo color sin crear una tabla adicional.
 *
 * @param string $plataforma Nombre de plataforma
 * @return string Color Bootstrap para usar con text-bg-*
 */
function obtener_color_plataforma(string $plataforma): string {
    $colores = [
        'primary',
        'success',
        'danger',
        'warning',
        'info',
        'dark',
        'secondary',
    ];

    $plataforma_normalizada = strtolower(normalizar_plataforma($plataforma));

    if ($plataforma_normalizada === '') {
        return 'secondary';
    }

    $indice = (int) (sprintf('%u', crc32($plataforma_normalizada)) % count($colores));
    return $colores[$indice];
}

/**
 * Asigna un par fondo/texto estable a una empresa.
 *
 * Usa una paleta propia (distinta a plataformas) para que el nombre
 * de la empresa sea el elemento visual principal de cada fila.
 *
 * @param string $empresa Nombre de la empresa
 * @return array{fondo: string, texto: string}
 */
function obtener_color_empresa(string $empresa): array {
    $paleta = [
        ['fondo' => '#e8f2f3', 'texto' => '#2a4f54', 'borde' => '#c9dfe2'],
        ['fondo' => '#ebeff5', 'texto' => '#3a4f68', 'borde' => '#cdd6e4'],
        ['fondo' => '#f0ecf4', 'texto' => '#4f4260', 'borde' => '#d8d0e3'],
        ['fondo' => '#e9f2ec', 'texto' => '#355a47', 'borde' => '#c9dfd2'],
        ['fondo' => '#f5eaed', 'texto' => '#6a4450', 'borde' => '#e2ccd2'],
        ['fondo' => '#f3efe8', 'texto' => '#5c4e38', 'borde' => '#dbd3c4'],
        ['fondo' => '#e8eef5', 'texto' => '#3a5068', 'borde' => '#cad4e2'],
        ['fondo' => '#eeeaf5', 'texto' => '#4c4560', 'borde' => '#d5cfe3'],
        ['fondo' => '#eaf2ee', 'texto' => '#3f5c4f', 'borde' => '#c9ddd3'],
        ['fondo' => '#f2eaef', 'texto' => '#5c4552', 'borde' => '#d9ccd6'],
    ];

    $empresa_normalizada = strtolower(trim($empresa));

    if ($empresa_normalizada === '') {
        return ['fondo' => '#f0f2f3', 'texto' => '#5a6b75', 'borde' => '#d5dee3'];
    }

    $indice = (int) (sprintf('%u', crc32('empresa:' . $empresa_normalizada)) % count($paleta));
    return $paleta[$indice];
}

/**
 * Renderiza un badge visual para empresa con color estable.
 *
 * @param string $empresa Nombre de la empresa
 * @return string HTML seguro del badge
 */
function badge_empresa_html(string $empresa): string {
    $color = obtener_color_empresa($empresa);

    return '<span class="empresa-badge" style="--empresa-fondo:'
        . htmlspecialchars($color['fondo'])
        . ';--empresa-texto:'
        . htmlspecialchars($color['texto'])
        . ';--empresa-borde:'
        . htmlspecialchars($color['borde'])
        . '">'
        . htmlspecialchars($empresa)
        . '</span>';
}

/**
 * Prioridades válidas, en el orden en que se muestran en los formularios.
 *
 * Es una lista fija y no una tabla aparte porque el usuario no crea
 * prioridades nuevas: solo elige entre cuatro niveles (DEC-007).
 *
 * @return array Lista de prioridades válidas
 */
function obtener_prioridades(): array {
    return ['Ideal', 'Alta', 'Media', 'Normal'];
}

/**
 * Normaliza el texto de prioridad recibido desde un formulario.
 *
 * Si llega un valor vacío o desconocido se usa 'Normal', porque el
 * usuario nunca quiso marcar esa postulación como importante.
 *
 * @param string $prioridad Valor ingresado
 * @return string Prioridad válida
 */
function normalizar_prioridad(string $prioridad): string {
    $prioridad = ucfirst(strtolower(trim($prioridad)));
    return in_array($prioridad, obtener_prioridades(), true) ? $prioridad : 'Normal';
}

/**
 * Renderiza la etiqueta visual de prioridad.
 *
 * En 'Normal' devuelve una cadena vacía a propósito: si todas las filas
 * tuvieran etiqueta, la etiqueta dejaría de distinguir algo.
 *
 * @param string $prioridad Prioridad de la postulación
 * @return string HTML seguro de la etiqueta, o cadena vacía en 'Normal'
 */
function prioridad_badge_html(string $prioridad): string {
    $prioridad = normalizar_prioridad($prioridad);

    if ($prioridad === 'Normal') {
        return '';
    }

    $simbolos = ['Ideal' => '✦', 'Alta' => '★', 'Media' => '·'];
    $simbolo = $simbolos[$prioridad] ?? '·';

    return '<span class="prioridad-badge prioridad-badge--' . strtolower($prioridad) . '"'
        . ' title="Prioridad ' . htmlspecialchars($prioridad) . '">'
        . $simbolo . ' ' . htmlspecialchars($prioridad)
        . '</span>';
}

/**
 * Normaliza una marca de sí/no que llega de un formulario.
 *
 * Los checkboxes HTML no envían nada cuando están desmarcados, así que la
 * ausencia de la clave es un 0 legítimo, no un error. Cualquier valor que no
 * sea afirmativo se guarda como 0 para que la base nunca vea un texto suelto
 * en una columna que solo acepta 0 y 1.
 *
 * @param mixed $valor Valor recibido del formulario
 * @return int 1 si la marca está activa, 0 en cualquier otro caso
 */
function normalizar_bandera($valor): int {
    if (is_bool($valor)) {
        return $valor ? 1 : 0;
    }

    $texto = strtolower(trim((string) $valor));

    return in_array($texto, ['1', 'on', 'true', 'si', 'sí'], true) ? 1 : 0;
}

/**
 * Renderiza las marcas de lectura rápida: práctica y/o TI (DEC-014).
 *
 * Estética de terminal: mayúsculas, monoespaciada y con corchetes, para que
 * la marca se reconozca de un vistazo y no compita con la etiqueta de
 * prioridad ni con el badge de estado. Sin marcas devuelve cadena vacía: si
 * todas las filas tuvieran marca, la marca dejaría de distinguir algo.
 *
 * @param array $postulacion Fila con las claves es_practica y es_ti
 * @return string HTML seguro de las marcas, o cadena vacía si no hay ninguna
 */
function marcas_ti_badge_html(array $postulacion): string {
    $marcas = [];

    if (normalizar_bandera($postulacion['es_practica'] ?? 0) === 1) {
        $marcas[] = ['practica', 'PRÁCTICA', 'Práctica preprofesional o profesional', '>'];
    }

    if (normalizar_bandera($postulacion['es_ti'] ?? 0) === 1) {
        $marcas[] = ['ti', 'TI', 'Puesto relacionado con tecnología', '>'];
    }

    $html = '';

    foreach ($marcas as [$clase, $texto, $titulo]) {
        $html .= '<span class="marca-fallout marca-fallout--' . $clase . '"'
            . ' title="' . htmlspecialchars($titulo) . '">'
            . '[' . htmlspecialchars($texto) . ']'
            . '</span>';
    }

    return $html;
}

/**
 * Devuelve las marcas disponibles para el filtro del dashboard.
 *
 * @return array Clave interna => etiqueta visible
 */
function obtener_marcas_ti(): array {
    return [
        'ti'       => 'Solo TI',
        'practica' => 'Solo prácticas',
    ];
}

/**
 * Convierte una fecha guardada a un formato breve y legible para interfaz.
 *
 * @param string $fecha Fecha en formato "YYYY-MM-DD HH:MM" o "YYYY-MM-DD"
 * @return string Fecha formateada como "16 jun 2026"
 */
function formatear_fecha_corta(string $fecha): string {
    $fecha_objeto = parsear_fecha_hora($fecha);

    if ($fecha_objeto === null) {
        return $fecha;
    }

    $meses = [
        1 => 'ene',
        2 => 'feb',
        3 => 'mar',
        4 => 'abr',
        5 => 'may',
        6 => 'jun',
        7 => 'jul',
        8 => 'ago',
        9 => 'sep',
        10 => 'oct',
        11 => 'nov',
        12 => 'dic',
    ];

    $mes = $meses[(int) $fecha_objeto->format('n')] ?? $fecha_objeto->format('m');

    return $fecha_objeto->format('d') . ' ' . $mes . ' ' . $fecha_objeto->format('Y');
}

/**
 * Convierte una fecha guardada en fecha y hora legibles para la interfaz.
 *
 * @param string $fecha Fecha en formato "YYYY-MM-DD HH:MM" o "YYYY-MM-DD"
 * @return string Fecha y hora formateadas como "16 jun 2026 · 14:30"
 */
function formatear_fecha_hora(string $fecha): string {
    $fecha_objeto = parsear_fecha_hora($fecha);

    if ($fecha_objeto === null) {
        return $fecha;
    }

    return formatear_fecha_corta($fecha) . ' · ' . $fecha_objeto->format('H:i');
}

/**
 * Convierte una fecha guardada al valor que espera un <input type="datetime-local">.
 *
 * El navegador necesita "YYYY-MM-DDTHH:MM": con un espacio en lugar de la "T"
 * el campo se muestra vacío.
 *
 * @param string $fecha Fecha en formato "YYYY-MM-DD HH:MM" o "YYYY-MM-DD"
 * @return string Valor para el formulario, o cadena vacía si no es válida
 */
function valor_para_input_fecha_hora(string $fecha): string {
    $fecha_objeto = parsear_fecha_hora($fecha);

    return $fecha_objeto === null ? '' : $fecha_objeto->format('Y-m-d\TH:i');
}

/**
 * Ordena las postulaciones por importancia para el dashboard.
 *
 * Criterio (de mayor a menor peso):
 * 1. Primero las abiertas; al final las cerradas (negociación cerrada o rechazadas),
 *    porque ya no requieren acción.
 * 2. Dentro de cada grupo, prioridad manual: Ideal, Alta, Media, Normal (DEC-007).
 * 3. Después, las que tienen movimiento real en la conversación: en negociación,
 *    entrevista, respondió, sin respuesta, sin historial.
 * 4. Por último, la actualización más reciente primero.
 *
 * El orden se calcula al leer y no se guarda (DEC-009): si cambia el historial o
 * la prioridad, el orden cambia solo.
 *
 * @param array $postulaciones Lista ya filtrada
 * @param array $situaciones    Mapa id => situación calculada (puede ir vacío)
 * @return array Lista ordenada
 */
function ordenar_por_importancia(array $postulaciones, array $situaciones = []): array {
    $peso_prioridad = ['Ideal' => 0, 'Alta' => 1, 'Media' => 2, 'Normal' => 3];
    $peso_situacion = [
        'en_negociacion' => 0,
        'entrevista' => 1,
        'respondio' => 2,
        'sin_respuesta' => 3,
        'cerrado' => 4,
    ];

    $postulaciones = array_values($postulaciones);

    usort($postulaciones, function (array $a, array $b) use ($peso_prioridad, $peso_situacion, $situaciones): int {
        $situacion_a = $situaciones[$a['id']]['situacion'] ?? '';
        $situacion_b = $situaciones[$b['id']]['situacion'] ?? '';

        // 1. Cerradas al final (por historial o porque fueron rechazadas).
        $cerrada_a = $situacion_a === 'cerrado' || ($a['estado_real'] ?? '') === 'Rechazado';
        $cerrada_b = $situacion_b === 'cerrado' || ($b['estado_real'] ?? '') === 'Rechazado';

        if ($cerrada_a !== $cerrada_b) {
            return $cerrada_a <=> $cerrada_b;
        }

        // 2. Prioridad manual.
        $prioridad_a = $peso_prioridad[$a['prioridad'] ?? 'Normal'] ?? 3;
        $prioridad_b = $peso_prioridad[$b['prioridad'] ?? 'Normal'] ?? 3;

        if ($prioridad_a !== $prioridad_b) {
            return $prioridad_a <=> $prioridad_b;
        }

        // 3. Con movimiento real en la conversación primero.
        $orden_situacion_a = $peso_situacion[$situacion_a] ?? 5;
        $orden_situacion_b = $peso_situacion[$situacion_b] ?? 5;

        if ($orden_situacion_a !== $orden_situacion_b) {
            return $orden_situacion_a <=> $orden_situacion_b;
        }

        // 4. Actualización más reciente primero.
        return strcmp((string) ($b['fecha_ultima_actualizacion'] ?? ''), (string) ($a['fecha_ultima_actualizacion'] ?? ''));
    });

    return $postulaciones;
}

/**
 * Indica si una postulación ya está cerrada y no requiere acción.
 *
 * Cuenta como cerrada cuando la negociación terminó (cierre/aceptado/descartado,
 * DEC-009) o cuando la postulación fue rechazada.
 *
 * @param array  $postulacion Fila de la base de datos
 * @param string $situacion   Situación calculada, si se conoce
 * @return bool
 */
function postulacion_cerrada(array $postulacion, string $situacion = ''): bool {
    return $situacion === 'cerrado' || ($postulacion['estado_real'] ?? '') === 'Rechazado';
}
