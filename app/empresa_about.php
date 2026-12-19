<?php
/**
 * app/empresa_about.php
 * About de empresa por prioridad (T2 de odd/tasks/about-empresas.md;
 * S1, S4, S6 y S7).
 *
 * Por qué existe:
 * El usuario pidió que la IA investigue la empresa de las postulaciones con
 * prioridad Alta e Ideal, con una investigación más profunda en Ideal. Este
 * modelo guarda cada generación versionada —empresa, puesto, profundidad,
 * estado, modelo, fecha, contenido y fuentes— y resuelve cuál es el about
 * vigente que la página de la postulación debe mostrar.
 *
 * Reglas:
 * - Una empresa se identifica por su clave normalizada (minúsculas y espacios
 *   simples, sin quitar acentos) y por el puesto. `puesto` vacío es el about
 *   general de la empresa.
 * - `alcance` se deriva del puesto ('empresa' o 'empresa_puesto') y
 *   `profundidad` de la prioridad ('Ideal' => profunda, 'Alta' => rapida).
 * - `version` es MAX(version) + 1 para la misma empresa y puesto: cada
 *   generación deja su fila y ninguna pisa a la anterior (S7).
 * - `finalizada` sólo tiene valor con estado final (completo, parcial, error);
 *   al reintentar, el about vuelve a en_curso y se limpian finalizada y error.
 * - Un about completo o parcial exige `contenido_md`; uno en error exige
 *   mensaje. `datos_json` y `fuentes_json` se validan como arreglos JSON.
 * - El about es informativo (S6): este modelo no toca postulaciones, estado,
 *   prioridad, vencimiento ni `fecha_ultima_actualizacion`, no postula y no
 *   contacta a nadie.
 *
 * Todas las funciones aceptan un PDO opcional para que los tests trabajen
 * sobre una base temporal en vez de la base real.
 *
 * Nota sobre el nombre: la normalización de empresa se llama
 * `normalizar_empresa_clave_about` y no `normalizar_empresa_clave` porque
 * app/seguimiento.php ya define esa función con otra semántica (quita
 * acentos). El about no puede quitar acentos: "Telefónica" y "Telefonica"
 * serían empresas distintas, así que ambas funciones conviven con nombres
 * distintos en vez de pisarse.
 */

require_once __DIR__ . '/config.php';

/** Alcance del about: sólo la empresa o empresa más puesto (S2, S3). */
const ABOUT_ALCANCES = ['empresa', 'empresa_puesto'];

/** Profundidad de la investigación, derivada de la prioridad. */
const ABOUT_PROFUNDIDADES = ['rapida', 'profunda'];

/** Prioridades que generan about (S1). */
const ABOUT_PRIORIDADES = ['Alta', 'Ideal'];

/** Estados de una generación de about. */
const ABOUT_ESTADOS = ['en_curso', 'completo', 'parcial', 'error'];

/** Estados con los que una generación ya terminó. */
const ABOUT_ESTADOS_FINALES = ['completo', 'parcial', 'error'];

/** Días tras los cuales un about se considera viejo (mismo criterio que "Vencido"). */
const ABOUT_DIAS_VIGENCIA = 15;

/**
 * Devuelve la conexión indicada o la de la aplicación.
 */
function conexion_about(?PDO $pdo = null): PDO {
    return $pdo instanceof PDO ? $pdo : obtener_conexion();
}

/**
 * Marca de tiempo completa: la que usan creada, actualizada y finalizada.
 */
function ahora_about(): string {
    return date('Y-m-d H:i:s');
}

/**
 * Normaliza el nombre legible de una empresa: recorta y colapsa espacios.
 *
 * No pasa a minúsculas ni quita acentos: este texto es el que se muestra.
 *
 * @throws InvalidArgumentException si el nombre queda vacío.
 */
function normalizar_empresa_texto_about(string $texto): string {
    $limpio = preg_replace('/\s+/u', ' ', trim($texto));
    if (!is_string($limpio) || $limpio === '') {
        throw new InvalidArgumentException('La empresa del about no puede estar vacía.');
    }
    return $limpio;
}

/**
 * Clave normalizada de la empresa: recorta, colapsa espacios y pasa a
 * minúsculas sin quitar los acentos.
 *
 * No hay mbstring en este servidor, así que las vocales acentuadas en
 * mayúscula se pasan a minúscula con un mapa fijo y el resto lo resuelve
 * strtolower. "Telefónica" y "Telefonica" producen claves distintas a
 * propósito: son empresas distintas.
 *
 * @throws InvalidArgumentException si el nombre queda vacío.
 */
function normalizar_empresa_clave_about(string $texto): string {
    $texto = normalizar_empresa_texto_about($texto);
    $minusculas = strtr($texto, [
        'Á' => 'á', 'É' => 'é', 'Í' => 'í', 'Ó' => 'ó', 'Ú' => 'ú',
        'Ü' => 'ü', 'Ñ' => 'ñ',
    ]);
    return strtolower($minusculas);
}

/**
 * Normaliza el puesto: recorta y colapsa espacios, sin cambiar mayúsculas.
 *
 * Un puesto vacío significa about general de la empresa.
 */
function normalizar_puesto_about(string $texto): string {
    $limpio = preg_replace('/\s+/u', ' ', trim($texto));
    return is_string($limpio) ? $limpio : '';
}

/**
 * Deriva el alcance a partir del puesto: con puesto es empresa_puesto.
 */
function derivar_alcance_about(string $puesto): string {
    return normalizar_puesto_about($puesto) === '' ? 'empresa' : 'empresa_puesto';
}

/**
 * Deriva la profundidad a partir de la prioridad (S2, S3).
 *
 * @throws InvalidArgumentException si la prioridad no genera about.
 */
function derivar_profundidad_about(string $prioridad): string {
    $prioridad = trim($prioridad);
    if (!in_array($prioridad, ABOUT_PRIORIDADES, true)) {
        throw new InvalidArgumentException('El about sólo se genera para prioridades Alta o Ideal.');
    }
    return $prioridad === 'Ideal' ? 'profunda' : 'rapida';
}

/**
 * Valida la prioridad contra su catálogo.
 *
 * @throws InvalidArgumentException si la prioridad no genera about.
 */
function normalizar_prioridad_about(string $prioridad): string {
    // derivar_profundidad_about ya exige el catálogo; se reutiliza para que el
    // mensaje de error sea uno solo.
    derivar_profundidad_about($prioridad);
    return trim($prioridad);
}

/**
 * Valida el alcance contra su catálogo.
 *
 * @throws InvalidArgumentException si el alcance no es válido.
 */
function normalizar_alcance_about(string $alcance): string {
    $alcance = trim($alcance);
    if (!in_array($alcance, ABOUT_ALCANCES, true)) {
        throw new InvalidArgumentException('El alcance del about no es válido.');
    }
    return $alcance;
}

/**
 * Valida la profundidad contra su catálogo.
 *
 * @throws InvalidArgumentException si la profundidad no es válida.
 */
function normalizar_profundidad_about(string $profundidad): string {
    $profundidad = trim($profundidad);
    if (!in_array($profundidad, ABOUT_PROFUNDIDADES, true)) {
        throw new InvalidArgumentException('La profundidad del about no es válida.');
    }
    return $profundidad;
}

/**
 * Valida el estado contra su catálogo.
 *
 * @throws InvalidArgumentException si el estado no está en el catálogo.
 */
function normalizar_estado_about(string $estado): string {
    $estado = trim($estado);
    if (!in_array($estado, ABOUT_ESTADOS, true)) {
        throw new InvalidArgumentException('El estado del about no es válido.');
    }
    return $estado;
}

/**
 * ¿El estado ya cierra la generación?
 */
function estado_about_es_final(string $estado): bool {
    return in_array($estado, ABOUT_ESTADOS_FINALES, true);
}

/**
 * Valida un texto opcional del about: en blanco significa NULL.
 *
 * @throws InvalidArgumentException si el valor no es texto.
 */
function normalizar_texto_about($valor, string $campo): ?string {
    if ($valor === null) {
        return null;
    }
    if (!is_string($valor)) {
        throw new InvalidArgumentException('El campo ' . $campo . ' del about debe ser texto.');
    }
    $valor = trim($valor);
    return $valor === '' ? null : $valor;
}

/**
 * Valida un campo JSON del about y lo devuelve canónico.
 *
 * Acepta un arreglo PHP o un texto que decodifique a arreglo; cualquier otro
 * JSON (escalar, número, texto suelto) y el JSON mal formado se rechazan.
 * Vacío o NULL se guarda como NULL.
 *
 * @throws InvalidArgumentException si el valor no es un arreglo JSON válido.
 */
function normalizar_json_about($valor, string $campo): ?string {
    $mensaje = 'El campo ' . $campo . ' del about debe ser un arreglo JSON válido.';

    $codificar = function (array $arreglo) use ($mensaje): string {
        try {
            return json_encode(
                $arreglo,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );
        } catch (JsonException $e) {
            throw new InvalidArgumentException($mensaje);
        }
    };

    if ($valor === null) {
        return null;
    }
    if (is_array($valor)) {
        return $codificar($valor);
    }
    if (!is_string($valor)) {
        throw new InvalidArgumentException($mensaje);
    }

    $texto = trim($valor);
    if ($texto === '') {
        return null;
    }

    try {
        $decodificado = json_decode($texto, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        throw new InvalidArgumentException($mensaje);
    }
    if (!is_array($decodificado)) {
        throw new InvalidArgumentException($mensaje);
    }

    return $codificar($decodificado);
}

/**
 * Devuelve un id opcional positivo, o NULL si no viene.
 *
 * @throws InvalidArgumentException si el valor no es un entero positivo.
 */
function normalizar_id_about($valor, string $campo): ?int {
    if ($valor === null) {
        return null;
    }
    if (is_int($valor)) {
        if ($valor > 0) {
            return $valor;
        }
        throw new InvalidArgumentException('El campo ' . $campo . ' del about debe ser un id positivo.');
    }
    if (is_string($valor) && preg_match('/^\d+$/', trim($valor)) === 1 && (int) trim($valor) > 0) {
        return (int) trim($valor);
    }
    throw new InvalidArgumentException('El campo ' . $campo . ' del about debe ser un id positivo.');
}

/**
 * Crea una generación de about en estado en_curso.
 *
 * Deriva el alcance del puesto y la profundidad de la prioridad, y calcula la
 * versión siguiente para la misma empresa y puesto. Devuelve el id de la fila
 * creada, que es la que el generador irá cerrando.
 *
 * @throws InvalidArgumentException si la empresa, la prioridad o la
 *         postulación no son válidas.
 */
function crear_about_empresa(array $datos, ?PDO $pdo = null): int {
    $pdo = conexion_about($pdo);

    $empresa_valor = $datos['empresa'] ?? '';
    if (!is_string($empresa_valor)) {
        throw new InvalidArgumentException('La empresa del about no puede estar vacía.');
    }
    $empresa_texto = normalizar_empresa_texto_about($empresa_valor);
    $empresa_clave = normalizar_empresa_clave_about($empresa_texto);

    $puesto_valor = $datos['puesto'] ?? '';
    if (!is_string($puesto_valor)) {
        throw new InvalidArgumentException('El campo puesto del about debe ser texto.');
    }
    $puesto = normalizar_puesto_about($puesto_valor);

    $prioridad_valor = $datos['prioridad'] ?? '';
    if (!is_string($prioridad_valor)) {
        throw new InvalidArgumentException('El about sólo se genera para prioridades Alta o Ideal.');
    }
    $prioridad = normalizar_prioridad_about($prioridad_valor);

    $alcance = derivar_alcance_about($puesto);
    $profundidad = derivar_profundidad_about($prioridad);
    $modelo = normalizar_texto_about($datos['modelo'] ?? null, 'modelo');

    $postulacion_id = null;
    if (array_key_exists('postulacion_id', $datos) && $datos['postulacion_id'] !== null) {
        $postulacion_id = normalizar_id_about($datos['postulacion_id'], 'postulacion_id');
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM postulaciones WHERE id = :id');
        $stmt->execute([':id' => $postulacion_id]);
        if ((int) $stmt->fetchColumn() === 0) {
            throw new InvalidArgumentException('La postulación indicada no existe.');
        }
    }

    $ahora = ahora_about();

    // La versión y la inserción son una sola operación: si otra generación
    // gana la carrera, el UNIQUE protege y la transacción no deja medias filas.
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('
            SELECT COALESCE(MAX(version), 0)
            FROM empresas_about
            WHERE empresa_clave = :empresa_clave AND puesto = :puesto
        ');
        $stmt->execute([':empresa_clave' => $empresa_clave, ':puesto' => $puesto]);
        $version = (int) $stmt->fetchColumn() + 1;

        $stmt = $pdo->prepare('
            INSERT INTO empresas_about
                (postulacion_id, empresa_clave, empresa_texto, puesto, alcance,
                 profundidad, prioridad, version, estado, modelo, creada, actualizada)
            VALUES
                (:postulacion_id, :empresa_clave, :empresa_texto, :puesto, :alcance,
                 :profundidad, :prioridad, :version, :estado, :modelo, :creada, :actualizada)
        ');
        $stmt->execute([
            ':postulacion_id' => $postulacion_id,
            ':empresa_clave'  => $empresa_clave,
            ':empresa_texto'  => $empresa_texto,
            ':puesto'         => $puesto,
            ':alcance'        => $alcance,
            ':profundidad'    => $profundidad,
            ':prioridad'      => $prioridad,
            ':version'        => $version,
            ':estado'         => 'en_curso',
            ':modelo'         => $modelo,
            ':creada'         => $ahora,
            ':actualizada'    => $ahora,
        ]);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return $id;
}

/**
 * Devuelve un about por id, o null si no existe.
 */
function obtener_about_por_id(int $id, ?PDO $pdo = null): ?array {
    $stmt = conexion_about($pdo)->prepare('SELECT * FROM empresas_about WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch();
    return $fila ?: null;
}

/**
 * Marca un about como en curso y limpia finalizada y error.
 *
 * Sirve para reintentar una generación que quedó completa, parcial o en error
 * sin arrastrar datos que mientan sobre el cierre anterior (S7).
 *
 * @throws InvalidArgumentException si el about no existe.
 */
function marcar_about_en_curso(int $id, ?PDO $pdo = null): void {
    $pdo = conexion_about($pdo);
    if (obtener_about_por_id($id, $pdo) === null) {
        throw new InvalidArgumentException('El about indicado no existe.');
    }

    $stmt = $pdo->prepare('
        UPDATE empresas_about
        SET estado = :estado, error = NULL, finalizada = NULL, actualizada = :actualizada
        WHERE id = :id
    ');
    $stmt->execute([
        ':estado'      => 'en_curso',
        ':actualizada' => ahora_about(),
        ':id'          => $id,
    ]);
}

/**
 * Cierra un about con un estado final y sella `finalizada`.
 *
 * Un about completo o parcial exige contenido markdown; uno en error exige el
 * motivo visible. Un cierre completo limpia el error anterior. El contenido,
 * las fuentes, el modelo y el error que no se pasan se conservan de la fila.
 *
 * @throws InvalidArgumentException si el estado no es final, falta el
 *         contenido o el motivo que ese estado exige, o el about no existe.
 */
function finalizar_about_empresa(int $id, string $estado, array $datos = [], ?PDO $pdo = null): void {
    $pdo = conexion_about($pdo);

    $estado = trim($estado);
    if (!estado_about_es_final($estado)) {
        throw new InvalidArgumentException(
            'Sólo se puede finalizar un about en estado completo, parcial o error (recibido: ' . $estado . ').'
        );
    }

    $actual = obtener_about_por_id($id, $pdo);
    if ($actual === null) {
        throw new InvalidArgumentException('El about indicado no existe.');
    }

    $contenido = array_key_exists('contenido_md', $datos)
        ? normalizar_texto_about($datos['contenido_md'], 'contenido_md')
        : ($actual['contenido_md'] === null ? null : (string) $actual['contenido_md']);

    if ($contenido === null) {
        if ($estado === 'completo') {
            throw new InvalidArgumentException('Un about completo necesita contenido.');
        }
        if ($estado === 'parcial') {
            throw new InvalidArgumentException('Un about parcial necesita contenido.');
        }
    }

    if ($estado === 'completo') {
        $error = null;
    } elseif (array_key_exists('error', $datos)) {
        $error = normalizar_texto_about($datos['error'], 'error');
    } else {
        $error = $actual['error'];
    }
    if ($estado === 'error' && $error === null) {
        throw new InvalidArgumentException('Un about en error necesita un mensaje de error.');
    }

    $datos_json = array_key_exists('datos_json', $datos)
        ? normalizar_json_about($datos['datos_json'], 'datos_json')
        : $actual['datos_json'];
    $fuentes_json = array_key_exists('fuentes_json', $datos)
        ? normalizar_json_about($datos['fuentes_json'], 'fuentes_json')
        : $actual['fuentes_json'];
    $modelo = array_key_exists('modelo', $datos)
        ? normalizar_texto_about($datos['modelo'], 'modelo')
        : $actual['modelo'];

    $ahora = ahora_about();
    $stmt = $pdo->prepare('
        UPDATE empresas_about
        SET estado = :estado, contenido_md = :contenido_md, datos_json = :datos_json,
            fuentes_json = :fuentes_json, modelo = :modelo, error = :error,
            finalizada = :finalizada, actualizada = :actualizada
        WHERE id = :id
    ');
    $stmt->execute([
        ':estado'       => $estado,
        ':contenido_md' => $contenido,
        ':datos_json'   => $datos_json,
        ':fuentes_json' => $fuentes_json,
        ':modelo'       => $modelo,
        ':error'        => $error,
        ':finalizada'   => $ahora,
        ':actualizada'  => $ahora,
        ':id'           => $id,
    ]);
}

/**
 * Última versión terminada (completo o parcial) de una empresa y puesto.
 */
function buscar_about_vigente(string $empresa_clave, string $puesto, PDO $pdo): ?array {
    $stmt = $pdo->prepare("
        SELECT * FROM empresas_about
        WHERE empresa_clave = :empresa_clave
          AND puesto = :puesto
          AND estado IN ('completo', 'parcial')
        ORDER BY version DESC, id DESC
        LIMIT 1
    ");
    $stmt->execute([':empresa_clave' => $empresa_clave, ':puesto' => $puesto]);
    $fila = $stmt->fetch();
    return $fila ?: null;
}

/**
 * About vigente de una empresa: la última versión terminada del puesto o,
 * si no hay, la del about general de la empresa.
 *
 * Devuelve null si la empresa todavía no tiene ningún about terminado: nunca
 * inventa un resultado con una generación en curso o en error.
 */
function obtener_about_vigente(string $empresa, string $puesto = '', ?PDO $pdo = null): ?array {
    $pdo = conexion_about($pdo);
    $empresa_clave = normalizar_empresa_clave_about($empresa);
    $puesto = normalizar_puesto_about($puesto);

    $vigente = buscar_about_vigente($empresa_clave, $puesto, $pdo);
    if ($vigente === null && $puesto !== '') {
        $vigente = buscar_about_vigente($empresa_clave, '', $pdo);
    }
    return $vigente;
}

/**
 * Historial de versiones de una empresa y puesto, de la más nueva a la más vieja.
 */
function historial_about_empresa(string $empresa, string $puesto = '', ?PDO $pdo = null): array {
    $pdo = conexion_about($pdo);
    $empresa_clave = normalizar_empresa_clave_about($empresa);
    $puesto = normalizar_puesto_about($puesto);

    $stmt = $pdo->prepare('
        SELECT * FROM empresas_about
        WHERE empresa_clave = :empresa_clave AND puesto = :puesto
        ORDER BY version DESC, id DESC
    ');
    $stmt->execute([':empresa_clave' => $empresa_clave, ':puesto' => $puesto]);
    return $stmt->fetchAll();
}

/**
 * About vigente de una postulación, usando su empresa y su puesto.
 *
 * Devuelve null si la postulación no tiene about terminado.
 */
function about_para_postulacion(array $postulacion, ?PDO $pdo = null): ?array {
    $empresa = $postulacion['empresa'] ?? '';
    $puesto = $postulacion['puesto'] ?? '';
    if (!is_string($empresa) || trim($empresa) === '') {
        return null;
    }
    return obtener_about_vigente($empresa, is_string($puesto) ? $puesto : '', $pdo);
}

/**
 * ¿El about quedó viejo? Se mide desde finalizada (o actualizada) con el mismo
 * criterio de 15 días que el vencimiento de postulaciones.
 */
function about_esta_vencido(array $about, int $dias = ABOUT_DIAS_VIGENCIA): bool {
    $referencia = $about['finalizada'] ?? $about['actualizada'] ?? $about['creada'] ?? null;
    if (!is_string($referencia) || trim($referencia) === '') {
        return false;
    }
    $referencia = trim($referencia);
    $marca = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $referencia)
        ?: DateTimeImmutable::createFromFormat('!Y-m-d', $referencia);
    if ($marca === false) {
        return false;
    }

    $dias = max(0, $dias);
    $limite = (new DateTimeImmutable('now'))->sub(new DateInterval('P' . $dias . 'D'));
    return $marca < $limite;
}

/**
 * Renderiza el markdown del about de forma segura.
 *
 * Todo el texto se escapa primero con htmlspecialchars y después sólo se
 * agregan etiquetas propias para encabezados (`#` a `######`), listas con
 * guion o asterisco y negritas (`**texto**`). No se usa ninguna librería de
 * Markdown y ningún HTML de entrada llega al navegador como etiqueta.
 *
 * Los encabezados se limitan a h2, h3 y h4 para no duplicar el h1 de la
 * página que los muestra.
 */
function renderizar_about_md(string $md): string {
    $texto = trim(htmlspecialchars($md, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    if ($texto === '') {
        return '';
    }

    $negritas = static function (string $linea): string {
        return preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $linea) ?? $linea;
    };

    $lineas = preg_split('/\R/u', $texto);
    if (!is_array($lineas)) {
        return '';
    }

    $bloques = [];
    $parrafo = [];
    $lista = [];

    $cerrarParrafo = static function () use (&$parrafo, &$bloques): void {
        if ($parrafo === []) {
            return;
        }
        $bloques[] = '<p>' . implode(' ', $parrafo) . '</p>';
        $parrafo = [];
    };
    $cerrarLista = static function () use (&$lista, &$bloques): void {
        if ($lista === []) {
            return;
        }
        $bloques[] = "<ul>\n" . implode("\n", $lista) . "\n</ul>";
        $lista = [];
    };

    foreach ($lineas as $linea) {
        $recortada = trim($linea);
        if ($recortada === '') {
            $cerrarParrafo();
            $cerrarLista();
            continue;
        }

        if (preg_match('/^(#{1,6})\s+(.+)$/u', $recortada, $coincidencia) === 1) {
            $cerrarParrafo();
            $cerrarLista();
            // ## es un título de sección (h2); ### y #### bajan un nivel.
            $nivel = min(4, max(2, strlen($coincidencia[1])));
            $bloques[] = '<h' . $nivel . '>' . $negritas(trim($coincidencia[2])) . '</h' . $nivel . '>';
            continue;
        }

        if (preg_match('/^[-*]\s+(.+)$/u', $recortada, $coincidencia) === 1) {
            $cerrarParrafo();
            $lista[] = '<li>' . $negritas(trim($coincidencia[1])) . '</li>';
            continue;
        }

        $cerrarLista();
        $parrafo[] = $negritas($recortada);
    }

    $cerrarParrafo();
    $cerrarLista();

    return implode("\n", $bloques);
}
