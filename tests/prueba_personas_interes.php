<?php
/**
 * tests/prueba_personas_interes.php
 * Pruebas de las Personas de Interés (DEC-015).
 *
 * Uso: php tests/prueba_personas_interes.php
 *
 * Trabaja sobre bases temporales creadas desde database/schema.sql, nunca
 * sobre database/gestor_postulaciones.sqlite. Todas las funciones probadas
 * aceptan un PDO explícito justamente para esto, y la migración expone
 * migrar_personas_interes() para correrla sobre una base temporal.
 */

require_once __DIR__ . '/../app/persona_interes.php';
require_once __DIR__ . '/../database/migrar_personas_interes.php';

$fallos = 0;
$total = 0;

function igual($esperado, $real, string $mensaje): void {
    global $fallos, $total;
    $total++;
    if ($esperado === $real) {
        return;
    }
    $fallos++;
    echo "FALLA: {$mensaje}\n";
    echo '  esperado: ' . var_export($esperado, true) . "\n";
    echo '  real:     ' . var_export($real, true) . "\n";
}

function cierto($condicion, string $mensaje): void {
    igual(true, (bool) $condicion, $mensaje);
}

/**
 * Comprueba que una función lance InvalidArgumentException.
 */
function lanza_excepcion(callable $fn, string $mensaje): void {
    global $fallos, $total;
    $total++;
    try {
        $fn();
        $fallos++;
        echo "FALLA: {$mensaje} (no lanzó excepción)\n";
    } catch (InvalidArgumentException $e) {
        return;
    } catch (Throwable $e) {
        $fallos++;
        echo "FALLA: {$mensaje} (lanzó " . get_class($e) . ")\n";
    }
}

/**
 * Comprueba que una escritura directa violando un CHECK de SQLite falle.
 * La base responde con PDOException, no con InvalidArgumentException.
 */
function lanza_error_bd(callable $fn, string $mensaje): void {
    global $fallos, $total;
    $total++;
    try {
        $fn();
        $fallos++;
        echo "FALLA: {$mensaje} (la base lo aceptó)\n";
    } catch (PDOException $e) {
        return;
    } catch (Throwable $e) {
        $fallos++;
        echo "FALLA: {$mensaje} (lanzó " . get_class($e) . ")\n";
    }
}

/**
 * Comprueba que una cadena tenga el formato "YYYY-MM-DD HH:MM:SS".
 */
function cierto_marca_tiempo($valor, string $mensaje): void {
    global $fallos, $total;
    $total++;
    if (is_string($valor) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $valor) === 1) {
        return;
    }
    $fallos++;
    echo "FALLA: {$mensaje}\n";
    echo '  real: ' . var_export($valor, true) . "\n";
}

// ─── Bases temporales ───────────────────────────────────────────────────
$rutas_temporales = [];

function ruta_temporal(string $nombre): string {
    global $rutas_temporales;
    $ruta = sys_get_temp_dir() . '/prueba_personas_' . getmypid() . '_' . $nombre . '.sqlite';
    @unlink($ruta);
    $rutas_temporales[] = $ruta;
    return $ruta;
}

function pdo_temporal(string $ruta): PDO {
    $pdo = new PDO('sqlite:' . $ruta);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}

function pdo_desde_esquema(string $ruta): PDO {
    $pdo = pdo_temporal($ruta);
    $pdo->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));
    return $pdo;
}

function contar_personas(PDO $pdo): int {
    return (int) $pdo->query('SELECT COUNT(*) FROM personas_interes')->fetchColumn();
}

$pdo = pdo_desde_esquema(ruta_temporal('general'));

// ─── Alta y lectura con todos los campos ────────────────────────────────
$id = crear_persona_interes([
    'nombre'       => 'Mario Ejemplo Rojas',
    'cargo'        => 'Analista de Prevención de Fraude | SPLAFT',
    'empresa'      => 'Entidad financiera',
    'area'         => 'Fraude y riesgo',
    'linkedin_url' => 'https://www.linkedin.com/in/persona-de-ejemplo',
    'prioridad'    => 'Alta',
    'estado'       => 'contactada',
    'notas'        => 'Trabaja con SQL, Python, Power BI, Power Automate y Databricks. Afinidad con datos y fraude.',
], $pdo);

cierto($id > 0, 'crear_persona_interes devuelve un id');
$guardada = obtener_persona_interes_por_id($id, $pdo);
igual('Mario Ejemplo Rojas', $guardada['nombre'], 'se guardó el nombre');
igual('Analista de Prevención de Fraude | SPLAFT', $guardada['cargo'], 'se guardó el cargo');
igual('Entidad financiera', $guardada['empresa'], 'se guardó la empresa');
igual('Fraude y riesgo', $guardada['area'], 'se guardó el área');
igual('https://www.linkedin.com/in/persona-de-ejemplo', $guardada['linkedin_url'], 'se guardó la URL de LinkedIn');
igual('Alta', $guardada['prioridad'], 'se guardó la prioridad');
igual('contactada', $guardada['estado'], 'se guardó el estado de contacto');
igual(
    'Trabaja con SQL, Python, Power BI, Power Automate y Databricks. Afinidad con datos y fraude.',
    $guardada['notas'],
    'se guardaron las notas'
);
cierto_marca_tiempo($guardada['creada'], 'creada trae marca de tiempo');
cierto_marca_tiempo($guardada['actualizada'], 'actualizada trae marca de tiempo');

// Sin campos opcionales: nulos y valores por defecto del catálogo.
$idMinimo = crear_persona_interes(['nombre' => 'Contacto informal del sector'], $pdo);
$minima = obtener_persona_interes_por_id($idMinimo, $pdo);
igual(null, $minima['cargo'], 'sin cargo queda en null');
igual(null, $minima['empresa'], 'sin empresa queda en null');
igual(null, $minima['area'], 'sin área queda en null');
igual(null, $minima['linkedin_url'], 'sin LinkedIn queda en null');
igual(null, $minima['notas'], 'sin notas queda en null');
igual('Normal', $minima['prioridad'], 'prioridad por defecto');
igual('pendiente', $minima['estado'], 'estado por defecto');

// Los textos opcionales en blanco se guardan como NULL, no como cadena vacía.
$idBlanco = crear_persona_interes([
    'nombre' => 'Contacto con campos en blanco',
    'cargo'  => '   ',
    'notas'  => '',
], $pdo);
$blanco = obtener_persona_interes_por_id($idBlanco, $pdo);
igual(null, $blanco['cargo'], 'un cargo en blanco se guarda como null');
igual(null, $blanco['notas'], 'unas notas vacías se guardan como null');

// El nombre se recorta.
$idRecorte = crear_persona_interes(['nombre' => '  Nombre con espacios  '], $pdo);
igual(
    'Nombre con espacios',
    obtener_persona_interes_por_id($idRecorte, $pdo)['nombre'],
    'el nombre se recorta antes de guardar'
);

// ─── Validación ─────────────────────────────────────────────────────────
$filas_antes = contar_personas($pdo);

lanza_excepcion(fn() => crear_persona_interes(['nombre' => ''], $pdo), 'nombre vacío se rechaza');
lanza_excepcion(fn() => crear_persona_interes(['nombre' => '   '], $pdo), 'nombre en blanco se rechaza');
lanza_excepcion(fn() => crear_persona_interes([], $pdo), 'sin nombre se rechaza');
lanza_excepcion(
    fn() => crear_persona_interes(['nombre' => 'X', 'estado' => 'casado'], $pdo),
    'estado fuera del catálogo se rechaza'
);
lanza_excepcion(
    fn() => crear_persona_interes(['nombre' => 'X', 'prioridad' => 'Urgente'], $pdo),
    'prioridad fuera del catálogo se rechaza'
);
lanza_excepcion(
    fn() => crear_persona_interes(['nombre' => 'X', 'prioridad' => 'alta'], $pdo),
    'la prioridad distingue mayúsculas: alta no es Alta'
);
lanza_excepcion(
    fn() => crear_persona_interes(['nombre' => 'X', 'linkedin_url' => 'javascript:alert(1)'], $pdo),
    'una URL javascript se rechaza'
);
lanza_excepcion(
    fn() => crear_persona_interes(['nombre' => 'X', 'linkedin_url' => 'https://example.com/perfil'], $pdo),
    'una URL que no es de LinkedIn se rechaza'
);
lanza_excepcion(
    fn() => crear_persona_interes(['nombre' => 'X', 'linkedin_url' => 'no es una url'], $pdo),
    'una URL mal formada se rechaza'
);
lanza_excepcion(
    fn() => crear_persona_interes(['nombre' => 'X', 'linkedin_url' => 'https://evil.com\\www.linkedin.com/in/x'], $pdo),
    'una URL con barra invertida se rechaza aunque contenga linkedin.com'
);
lanza_excepcion(
    fn() => crear_persona_interes(['nombre' => 'X', 'linkedin_url' => 'https://user:pass@linkedin.com/in/x'], $pdo),
    'una URL con credenciales embebidas se rechaza'
);
lanza_excepcion(
    fn() => crear_persona_interes(['nombre' => 'X', 'linkedin_url' => 'https://linkedin.com.evil.com/in/x'], $pdo),
    'un dominio que sólo empieza como linkedin.com se rechaza'
);

lanza_excepcion(
    fn() => crear_persona_interes(['nombre' => ['No es un nombre']], $pdo),
    'un nombre recibido como array se rechaza'
);
lanza_excepcion(
    fn() => crear_persona_interes(['nombre' => 'X', 'cargo' => ['No es un cargo']], $pdo),
    'un cargo recibido como array se rechaza'
);
lanza_excepcion(
    fn() => crear_persona_interes(['nombre' => 'X', 'estado' => ['contactada']], $pdo),
    'un estado recibido como array se rechaza'
);
lanza_excepcion(
    fn() => crear_persona_interes(['nombre' => 'X', 'linkedin_url' => ['https://www.linkedin.com/in/x']], $pdo),
    'un LinkedIn recibido como array se rechaza'
);

$idLinkedin = crear_persona_interes([
    'nombre' => 'Perfil válido',
    'linkedin_url' => 'https://pe.linkedin.com/in/perfil-valido',
], $pdo);
igual(
    'https://pe.linkedin.com/in/perfil-valido',
    obtener_persona_interes_por_id($idLinkedin, $pdo)['linkedin_url'],
    'una URL de un subdominio de LinkedIn se acepta'
);

igual($filas_antes + 1, contar_personas($pdo), 'las URL rechazadas no guardan filas');

// ─── Catálogos completos ────────────────────────────────────────────────
igual('Alta, Media, Normal', implode(', ', PERSONA_PRIORIDADES), 'el catálogo de prioridades es el acordado');
igual(
    'pendiente, contactada, respondio, recomendo, descartada',
    implode(', ', PERSONA_ESTADOS),
    'el catálogo de estados es el acordado'
);

$pdoCatalogo = pdo_desde_esquema(ruta_temporal('catalogo'));
foreach (PERSONA_ESTADOS as $estado) {
    $idEstado = crear_persona_interes(['nombre' => 'Estado ' . $estado, 'estado' => $estado], $pdoCatalogo);
    igual(
        $estado,
        obtener_persona_interes_por_id($idEstado, $pdoCatalogo)['estado'],
        'el estado ' . $estado . ' se acepta y se guarda'
    );
}
foreach (PERSONA_PRIORIDADES as $prioridad) {
    $idPrioridad = crear_persona_interes(['nombre' => 'Prioridad ' . $prioridad, 'prioridad' => $prioridad], $pdoCatalogo);
    igual(
        $prioridad,
        obtener_persona_interes_por_id($idPrioridad, $pdoCatalogo)['prioridad'],
        'la prioridad ' . $prioridad . ' se acepta y se guarda'
    );
}

// ─── CHECK de SQLite como segunda barrera (esquema) ─────────────────────
lanza_error_bd(function () use ($pdoCatalogo) {
    $pdoCatalogo->exec("
        INSERT INTO personas_interes (nombre, estado, creada, actualizada)
        VALUES ('Estado roto', 'casado', '2026-11-27 10:00:00', '2026-11-27 10:00:00')
    ");
}, 'el esquema rechaza un estado fuera del catálogo');

lanza_error_bd(function () use ($pdoCatalogo) {
    $pdoCatalogo->exec("
        INSERT INTO personas_interes (nombre, prioridad, creada, actualizada)
        VALUES ('Prioridad rota', 'Urgente', '2026-11-27 10:00:00', '2026-11-27 10:00:00')
    ");
}, 'el esquema rechaza una prioridad fuera del catálogo');

lanza_error_bd(function () use ($pdoCatalogo) {
    $pdoCatalogo->exec("
        INSERT INTO personas_interes (estado, creada, actualizada)
        VALUES ('pendiente', '2026-11-27 10:00:00', '2026-11-27 10:00:00')
    ");
}, 'el esquema exige el nombre');

// ─── Cambio de estado ───────────────────────────────────────────────────
$antesEstado = obtener_persona_interes_por_id($idMinimo, $pdo);
$pdo->exec("UPDATE personas_interes SET actualizada = '2026-01-01 08:00:00' WHERE id = {$idMinimo}");

cambiar_estado_persona_interes($idMinimo, 'respondio', $pdo);
$respondio = obtener_persona_interes_por_id($idMinimo, $pdo);
igual('respondio', $respondio['estado'], 'el estado pasa a respondio');
cierto($respondio['actualizada'] > '2026-01-01 08:00:00', 'cambiar de estado refresca actualizada');
igual($antesEstado['creada'], $respondio['creada'], 'cambiar de estado no toca creada');

cambiar_estado_persona_interes($idMinimo, 'recomendo', $pdo);
igual('recomendo', obtener_persona_interes_por_id($idMinimo, $pdo)['estado'], 'el estado pasa a recomendo');

cambiar_estado_persona_interes($idMinimo, 'descartada', $pdo);
igual('descartada', obtener_persona_interes_por_id($idMinimo, $pdo)['estado'], 'el estado pasa a descartada');

lanza_excepcion(
    fn() => cambiar_estado_persona_interes($idMinimo, 'inventado', $pdo),
    'un estado inventado en el cambio se rechaza'
);
lanza_excepcion(
    fn() => cambiar_estado_persona_interes(999999, 'contactada', $pdo),
    'cambiar el estado de un id inexistente falla'
);
igual(
    'descartada',
    obtener_persona_interes_por_id($idMinimo, $pdo)['estado'],
    'un cambio de estado rechazado no altera el estado'
);

// ─── Orden: primero las abiertas por prioridad, la descartada al final ──
$pdoOrden = pdo_desde_esquema(ruta_temporal('orden'));

$orden = [
    'Alta pendiente antigua'   => ['prioridad' => 'Alta', 'estado' => 'pendiente', 'actualizada' => '2026-11-20 09:00:00'],
    'Alta contactada reciente' => ['prioridad' => 'Alta', 'estado' => 'contactada', 'actualizada' => '2026-11-25 09:00:00'],
    'Media respondió'          => ['prioridad' => 'Media', 'estado' => 'respondio', 'actualizada' => '2026-11-24 09:00:00'],
    'Normal pendiente'         => ['prioridad' => 'Normal', 'estado' => 'pendiente', 'actualizada' => '2026-11-26 09:00:00'],
    'Normal recomendó'         => ['prioridad' => 'Normal', 'estado' => 'recomendo', 'actualizada' => '2026-11-23 09:00:00'],
    'Normal descartada'        => ['prioridad' => 'Normal', 'estado' => 'descartada', 'actualizada' => '2026-11-27 09:00:00'],
];
foreach ($orden as $nombre => $datos) {
    $idOrden = crear_persona_interes([
        'nombre'    => $nombre,
        'prioridad' => $datos['prioridad'],
        'estado'    => $datos['estado'],
    ], $pdoOrden);
    $pdoOrden->exec("UPDATE personas_interes SET actualizada = '{$datos['actualizada']}' WHERE id = {$idOrden}");
}

igual(
    [
        'Alta contactada reciente',
        'Alta pendiente antigua',
        'Media respondió',
        'Normal pendiente',
        'Normal recomendó',
        'Normal descartada',
    ],
    array_column(obtener_personas_interes($pdoOrden), 'nombre'),
    'abiertas por prioridad y última actualización; la descartada va al final'
);

// ─── Filtros del listado ────────────────────────────────────────────────
igual(
    ['Media respondió'],
    array_column(obtener_personas_interes($pdoOrden, ['estado' => 'respondio']), 'nombre'),
    'filtrar por estado devuelve sólo ese estado'
);
igual(
    ['Media respondió'],
    array_column(obtener_personas_interes($pdoOrden, ['prioridad' => 'Media']), 'nombre'),
    'filtrar por prioridad devuelve sólo esa prioridad'
);
igual(
    [],
    array_column(obtener_personas_interes($pdoOrden, ['estado' => 'contactada', 'prioridad' => 'Normal']), 'nombre'),
    'los filtros se combinan'
);
igual(
    6,
    count(obtener_personas_interes($pdoOrden, ['estado' => 'inventado'])),
    'un filtro fuera del catálogo se ignora y no rompe el listado'
);

$pdoArea = pdo_desde_esquema(ruta_temporal('filtro_area'));
crear_persona_interes(['nombre' => 'De fraude', 'area' => 'Fraude y riesgo'], $pdoArea);
crear_persona_interes(['nombre' => 'De datos', 'area' => 'Datos y desarrollo'], $pdoArea);
crear_persona_interes(['nombre' => 'Sin área'], $pdoArea);
igual(
    ['De fraude'],
    array_column(obtener_personas_interes($pdoArea, ['area' => 'Fraude y riesgo']), 'nombre'),
    'filtrar por área devuelve sólo esa área'
);

// ─── Áreas para el filtro ───────────────────────────────────────────────
$pdoAreas = pdo_desde_esquema(ruta_temporal('areas'));
crear_persona_interes(['nombre' => 'Sin área'], $pdoAreas);
crear_persona_interes(['nombre' => 'De datos', 'area' => 'Datos y desarrollo'], $pdoAreas);
crear_persona_interes(['nombre' => 'De fraude', 'area' => 'Fraude y riesgo'], $pdoAreas);
crear_persona_interes(['nombre' => 'Otro de datos', 'area' => 'Datos y desarrollo'], $pdoAreas);
igual(
    ['Datos y desarrollo', 'Fraude y riesgo'],
    obtener_areas_personas_interes($pdoAreas),
    'las áreas salen sin repetir, sin vacíos y en orden'
);

// ─── Actualizar ─────────────────────────────────────────────────────────
$creada_original = obtener_persona_interes_por_id($id, $pdo)['creada'];
$pdo->exec("UPDATE personas_interes SET actualizada = '2026-01-01 08:00:00' WHERE id = {$id}");

actualizar_persona_interes($id, [
    'nombre'       => 'Mario Ejemplo',
    'cargo'        => 'Analista de Prevención de Fraude',
    'empresa'      => '',
    'area'         => 'Fraude y riesgo',
    'linkedin_url' => 'https://www.linkedin.com/in/persona-de-ejemplo',
    'prioridad'    => 'Media',
    'notas'        => 'Le escribí para pedirle consejo sobre el stack de datos.',
], $pdo);

$editada = obtener_persona_interes_por_id($id, $pdo);
igual('Mario Ejemplo', $editada['nombre'], 'actualizar cambia el nombre');
igual('Analista de Prevención de Fraude', $editada['cargo'], 'actualizar cambia el cargo');
igual(null, $editada['empresa'], 'vaciar la empresa la deja en null');
igual('Fraude y riesgo', $editada['area'], 'actualizar conserva el área');
igual(
    'https://www.linkedin.com/in/persona-de-ejemplo',
    $editada['linkedin_url'],
    'actualizar conserva el LinkedIn'
);
igual('Media', $editada['prioridad'], 'actualizar cambia la prioridad');
igual('Le escribí para pedirle consejo sobre el stack de datos.', $editada['notas'], 'actualizar cambia las notas');
cierto($editada['actualizada'] > '2026-01-01 08:00:00', 'actualizar refresca actualizada');
igual($creada_original, $editada['creada'], 'actualizar no toca creada');
igual('contactada', $editada['estado'], 'actualizar no cambia el estado');

lanza_excepcion(
    fn() => actualizar_persona_interes($id, ['nombre' => ''], $pdo),
    'actualizar con nombre vacío se rechaza'
);
lanza_excepcion(
    fn() => actualizar_persona_interes($id, ['nombre' => 'X', 'prioridad' => 'Urgente'], $pdo),
    'actualizar con prioridad inválida se rechaza'
);
igual('Mario Ejemplo', obtener_persona_interes_por_id($id, $pdo)['nombre'], 'una edición rechazada no altera la fila');
lanza_excepcion(
    fn() => actualizar_persona_interes(999999, ['nombre' => 'X'], $pdo),
    'actualizar un id inexistente falla'
);

// ─── Eliminar ───────────────────────────────────────────────────────────
eliminar_persona_interes($idRecorte, $pdo);
igual(null, obtener_persona_interes_por_id($idRecorte, $pdo), 'eliminar borra la fila');
lanza_excepcion(fn() => eliminar_persona_interes($idRecorte, $pdo), 'eliminar dos veces falla');

// ─── Migración idempotente ──────────────────────────────────────────────
$pdoMigracion = pdo_temporal(ruta_temporal('migracion'));
$pdoMigracion->exec('CREATE TABLE postulaciones (id INTEGER PRIMARY KEY, empresa TEXT)');
$pdoMigracion->exec("INSERT INTO postulaciones (empresa) VALUES ('Entidad intacta')");

igual(true, migrar_personas_interes($pdoMigracion), 'la primera migración crea la tabla');
igual(false, migrar_personas_interes($pdoMigracion), 'la segunda migración no hace nada');
igual(false, migrar_personas_interes($pdoMigracion), 'la tercera migración tampoco hace nada');

igual(
    ['id', 'nombre', 'cargo', 'empresa', 'area', 'linkedin_url', 'prioridad',
     'estado', 'notas', 'creada', 'actualizada'],
    array_column($pdoMigracion->query('PRAGMA table_info(personas_interes)')->fetchAll(), 'name'),
    'la tabla migrada trae todas las columnas'
);
igual(
    1,
    (int) $pdoMigracion->query('SELECT COUNT(*) FROM postulaciones')->fetchColumn(),
    'la migración no toca otras tablas'
);

lanza_error_bd(function () use ($pdoMigracion) {
    $pdoMigracion->exec("
        INSERT INTO personas_interes (nombre, estado, creada, actualizada)
        VALUES ('Check estado', 'casado', '2026-11-27 10:00:00', '2026-11-27 10:00:00')
    ");
}, 'la tabla migrada conserva el CHECK de estado');

lanza_error_bd(function () use ($pdoMigracion) {
    $pdoMigracion->exec("
        INSERT INTO personas_interes (nombre, prioridad, creada, actualizada)
        VALUES ('Check prioridad', 'Urgente', '2026-11-27 10:00:00', '2026-11-27 10:00:00')
    ");
}, 'la tabla migrada conserva el CHECK de prioridad');

// La tabla migrada también funciona con los valores por defecto del catálogo.
$idMigrada = crear_persona_interes(['nombre' => 'Persona migrada'], $pdoMigracion);
$migrada = obtener_persona_interes_por_id($idMigrada, $pdoMigracion);
igual('Normal', $migrada['prioridad'], 'la persona migrada nace con prioridad Normal');
igual('pendiente', $migrada['estado'], 'la persona migrada nace pendiente');

// ─── Etiquetas para la vista ────────────────────────────────────────────
igual('Pendiente', etiqueta_estado_persona_interes('pendiente'), 'pendiente tiene etiqueta legible');
igual('Contactada', etiqueta_estado_persona_interes('contactada'), 'contactada tiene etiqueta legible');
igual('Respondió', etiqueta_estado_persona_interes('respondio'), 'respondio tiene etiqueta legible');
igual('Recomendó', etiqueta_estado_persona_interes('recomendo'), 'recomendo tiene etiqueta legible');
igual('Descartada', etiqueta_estado_persona_interes('descartada'), 'descartada tiene etiqueta legible');
igual('estado-badge--pendiente', clase_estado_persona_interes('pendiente'), 'pendiente tiene clase de píldora');
igual('estado-badge--contactada', clase_estado_persona_interes('contactada'), 'contactada tiene clase de píldora');
igual('estado-badge--respondio', clase_estado_persona_interes('respondio'), 'respondio tiene clase de píldora');
igual('estado-badge--recomendo', clase_estado_persona_interes('recomendo'), 'recomendo tiene clase de píldora');
igual('estado-badge--descartada', clase_estado_persona_interes('descartada'), 'descartada tiene clase de píldora');

// ─── Mensajes de la persona de interés (T1 de brief-diario, S5) ────────
igual('enviado, recibido', implode(', ', MENSAJE_DIRECCIONES), 'el catálogo de direcciones es el acordado');

igual('2026-12-01 09:30:00', normalizar_fecha_mensaje('2026-12-01 09:30:00'), 'una marca de tiempo completa se acepta');
igual('2026-12-01 09:30:00', normalizar_fecha_mensaje(' 2026-12-01 09:30 '), 'una marca sin segundos se completa');
igual('2026-12-01 00:00:00', normalizar_fecha_mensaje('2026-12-01'), 'una fecha sin hora arranca a las 00:00:00');
lanza_excepcion(fn() => normalizar_fecha_mensaje(''), 'una fecha de mensaje vacía se rechaza');
lanza_excepcion(fn() => normalizar_fecha_mensaje('2026-12-01 24:00:00'), 'una hora fuera de rango se rechaza');
lanza_excepcion(fn() => normalizar_fecha_mensaje('01/12/2026 09:30'), 'el formato d/m/Y se rechaza en mensajes');
lanza_excepcion(fn() => normalizar_fecha_mensaje('2026-12-32 09:30:00'), 'un día imposible se rechaza en mensajes');

igual('enviado', normalizar_direccion_mensaje('enviado'), 'enviado es una dirección válida');
igual('recibido', normalizar_direccion_mensaje(' recibido '), 'recibido se recorta y se acepta');
lanza_excepcion(fn() => normalizar_direccion_mensaje('otro'), 'una dirección fuera del catálogo se rechaza');
lanza_excepcion(fn() => normalizar_direccion_mensaje('Enviado'), 'la dirección distingue mayúsculas');

igual(null, normalizar_url_hilo_mensaje(null), 'sin enlace del hilo queda en null');
igual(null, normalizar_url_hilo_mensaje('   '), 'un enlace en blanco queda en null');
igual(
    'https://www.linkedin.com/messaging/thread/123',
    normalizar_url_hilo_mensaje('https://www.linkedin.com/messaging/thread/123'),
    'un enlace de mensajería de LinkedIn se acepta'
);
igual(
    'https://pe.linkedin.com/messaging/thread/123',
    normalizar_url_hilo_mensaje('https://pe.linkedin.com/messaging/thread/123'),
    'un subdominio de LinkedIn se acepta como enlace del hilo'
);
lanza_excepcion(
    fn() => normalizar_url_hilo_mensaje('javascript:alert(1)'),
    'un enlace del hilo javascript se rechaza'
);
lanza_excepcion(
    fn() => normalizar_url_hilo_mensaje('https://example.com/messaging/thread/1'),
    'un enlace del hilo que no es de LinkedIn se rechaza'
);
lanza_excepcion(
    fn() => normalizar_url_hilo_mensaje('https://user:pass@linkedin.com/messaging/thread/1'),
    'un enlace del hilo con credenciales embebidas se rechaza'
);
lanza_excepcion(
    fn() => normalizar_url_hilo_mensaje('https://evil.com\\www.linkedin.com/messaging/thread/1'),
    'un enlace del hilo con barra invertida se rechaza'
);
lanza_excepcion(
    fn() => normalizar_url_hilo_mensaje('https://linkedin.com.evil.com/messaging/thread/1'),
    'un dominio que sólo empieza como linkedin.com se rechaza en el hilo'
);

// Base con una persona para colgarle mensajes.
$pdoMensajes = pdo_desde_esquema(ruta_temporal('mensajes'));
$personaMensajes = crear_persona_interes(['nombre' => 'Mario Ejemplo Rojas'], $pdoMensajes);
$otraPersona = crear_persona_interes(['nombre' => 'Otra persona del sector'], $pdoMensajes);

$idMensaje = crear_mensaje_persona_interes([
    'persona_id' => $personaMensajes,
    'fecha'      => '2026-12-01 09:30',
    'direccion'  => 'enviado',
    'resumen'    => 'Le pedí consejo sobre el stack de datos y fraude.',
    'url_hilo'   => 'https://www.linkedin.com/messaging/thread/123',
], $pdoMensajes);

cierto($idMensaje > 0, 'crear_mensaje_persona_interes devuelve un id');
$mensajes = obtener_mensajes_persona_interes($personaMensajes, $pdoMensajes);
igual(1, count($mensajes), 'se guardó un mensaje');
$guardado = $mensajes[0];
igual($personaMensajes, (int) $guardado['persona_id'], 'se guardó la persona del mensaje');
igual('2026-12-01 09:30:00', $guardado['fecha'], 'la fecha del mensaje se guarda completa');
igual('enviado', $guardado['direccion'], 'se guardó la dirección');
igual('Le pedí consejo sobre el stack de datos y fraude.', $guardado['resumen'], 'se guardó el resumen');
igual(
    'https://www.linkedin.com/messaging/thread/123',
    $guardado['url_hilo'],
    'se guardó el enlace del hilo'
);
cierto_marca_tiempo($guardado['sincronizado_en'], 'sincronizado_en trae marca de tiempo');
cierto_marca_tiempo($guardado['creada'], 'creada trae marca de tiempo');
cierto(
    is_string($guardado['clave']) && preg_match('/^[0-9a-f]{64}$/', $guardado['clave']) === 1,
    'la clave de sincronización es un SHA-256 hexadecimal'
);

// Sin enlace del hilo queda en NULL.
$idSinHilo = crear_mensaje_persona_interes([
    'persona_id' => $personaMensajes,
    'fecha'      => '2026-12-02 10:00:00',
    'direccion'  => 'recibido',
    'resumen'    => 'Me respondió con una recomendación.',
    'url_hilo'   => '',
], $pdoMensajes);
$sinHilo = obtener_mensajes_persona_interes($personaMensajes, $pdoMensajes)[0];
igual((int) $idSinHilo, (int) $sinHilo['id'], 'el mensaje nuevo sin hilo queda primero');
igual(null, $sinHilo['url_hilo'], 'un enlace del hilo vacío se guarda como null');

// Validación antes de escribir.
$mensajesAntes = (int) $pdoMensajes->query('SELECT COUNT(*) FROM personas_interes_mensajes')->fetchColumn();
lanza_excepcion(
    fn() => crear_mensaje_persona_interes([
        'persona_id' => $personaMensajes, 'fecha' => '2026-12-03 10:00:00',
        'direccion' => 'enviado', 'resumen' => '',
    ], $pdoMensajes),
    'un resumen vacío se rechaza'
);
lanza_excepcion(
    fn() => crear_mensaje_persona_interes([
        'persona_id' => $personaMensajes, 'fecha' => '2026-12-03 10:00:00',
        'direccion' => 'enviado', 'resumen' => "   \n  ",
    ], $pdoMensajes),
    'un resumen en blanco se rechaza'
);
lanza_excepcion(
    fn() => crear_mensaje_persona_interes([
        'persona_id' => $personaMensajes, 'fecha' => '2026-12-03 10:00:00',
        'direccion' => 'enviado', 'resumen' => ['No es texto'],
    ], $pdoMensajes),
    'un resumen recibido como array se rechaza'
);
lanza_excepcion(
    fn() => crear_mensaje_persona_interes([
        'persona_id' => $personaMensajes, 'fecha' => '2026-12-03 10:00:00',
        'direccion' => 'otro', 'resumen' => 'Resumen',
    ], $pdoMensajes),
    'una dirección inválida se rechaza'
);
lanza_excepcion(
    fn() => crear_mensaje_persona_interes([
        'persona_id' => $personaMensajes, 'fecha' => '2026-12-03 25:00:00',
        'direccion' => 'enviado', 'resumen' => 'Resumen',
    ], $pdoMensajes),
    'una fecha inválida se rechaza'
);
lanza_excepcion(
    fn() => crear_mensaje_persona_interes([
        'persona_id' => $personaMensajes, 'fecha' => '2026-12-03 10:00:00',
        'direccion' => 'enviado', 'resumen' => 'Resumen',
        'url_hilo' => ['https://www.linkedin.com/messaging/thread/9'],
    ], $pdoMensajes),
    'un enlace del hilo recibido como array se rechaza'
);
lanza_excepcion(
    fn() => crear_mensaje_persona_interes([
        'persona_id' => $personaMensajes, 'fecha' => '2026-12-03 10:00:00',
        'direccion' => 'enviado', 'resumen' => 'Resumen',
        'url_hilo' => 'javascript:alert(1)',
    ], $pdoMensajes),
    'un enlace del hilo javascript se rechaza al crear'
);
lanza_excepcion(
    fn() => crear_mensaje_persona_interes([
        'persona_id' => 999999, 'fecha' => '2026-12-03 10:00:00',
        'direccion' => 'enviado', 'resumen' => 'Resumen',
    ], $pdoMensajes),
    'un mensaje de una persona inexistente se rechaza'
);
igual(
    $mensajesAntes,
    (int) $pdoMensajes->query('SELECT COUNT(*) FROM personas_interes_mensajes')->fetchColumn(),
    'los mensajes rechazados no dejan filas'
);

// ─── Sincronización idempotente por clave ───────────────────────────────
$carga = [
    'persona_id' => $personaMensajes,
    'fecha'      => '2026-12-04 08:15:00',
    'direccion'  => 'enviado',
    'resumen'    => 'Le compartí mi portafolio.',
    'url_hilo'   => 'https://www.linkedin.com/messaging/thread/777',
];
$idSincronizado = crear_mensaje_persona_interes($carga, $pdoMensajes);
$filaOriginal = $pdoMensajes->query('SELECT * FROM personas_interes_mensajes WHERE id = ' . $idSincronizado)->fetch();
$claveEsperada = clave_mensaje_persona_interes(normalizar_mensaje_persona_interes($carga, $pdoMensajes));
igual($claveEsperada, $filaOriginal['clave'], 'la clave guardada es la clave determinista del mensaje');

$idRepetido = crear_mensaje_persona_interes($carga, $pdoMensajes);
igual($idSincronizado, $idRepetido, 'sincronizar el mismo mensaje dos veces devuelve el mismo id');
igual(
    1,
    (int) $pdoMensajes->query('SELECT COUNT(*) FROM personas_interes_mensajes WHERE clave = ' . $pdoMensajes->quote($claveEsperada))->fetchColumn(),
    'sincronizar el mismo mensaje dos veces no crea otra fila'
);
$filaRepetida = $pdoMensajes->query('SELECT * FROM personas_interes_mensajes WHERE id = ' . $idSincronizado)->fetch();
igual($filaOriginal['sincronizado_en'], $filaRepetida['sincronizado_en'], 'la sincronización repetida no cambia sincronizado_en');
igual($filaOriginal['creada'], $filaRepetida['creada'], 'la sincronización repetida no cambia creada');

// Un resumen distinto es otro mensaje, aunque persona, fecha y dirección coincidan.
$idDistinto = crear_mensaje_persona_interes(
    ['resumen' => 'Le mandé un segundo mensaje.'] + $carga,
    $pdoMensajes
);
cierto($idDistinto !== $idSincronizado, 'un resumen distinto genera una clave distinta');

// ─── Orden de los mensajes de una persona ───────────────────────────────
$idViejo = crear_mensaje_persona_interes([
    'persona_id' => $personaMensajes, 'fecha' => '2026-11-20 08:00:00',
    'direccion' => 'recibido', 'resumen' => 'Mensaje viejo.',
], $pdoMensajes);
igual(
    ['2026-12-04 08:15:00', '2026-12-04 08:15:00', '2026-12-02 10:00:00', '2026-12-01 09:30:00', '2026-11-20 08:00:00'],
    array_column(obtener_mensajes_persona_interes($personaMensajes, $pdoMensajes), 'fecha'),
    'los mensajes de la persona van del más reciente al más antiguo'
);

// ─── Mensajes desde una fecha, para el brief ────────────────────────────
crear_mensaje_persona_interes([
    'persona_id' => $otraPersona, 'fecha' => '2026-12-04 18:00:00',
    'direccion' => 'recibido', 'resumen' => 'Me escribió otro contacto.',
], $pdoMensajes);
$desde = obtener_mensajes_desde('2026-12-04 00:00:00', $pdoMensajes);
igual(3, count($desde), 'obtener_mensajes_desde filtra por fecha');
igual(
    ['2026-12-04 08:15:00', '2026-12-04 08:15:00', '2026-12-04 18:00:00'],
    array_column($desde, 'fecha'),
    'obtener_mensajes_desde devuelve en orden cronológico'
);
igual(
    ['Mario Ejemplo Rojas', 'Mario Ejemplo Rojas', 'Otra persona del sector'],
    array_column($desde, 'persona_nombre'),
    'obtener_mensajes_desde trae el nombre de la persona'
);
igual(
    [],
    obtener_mensajes_desde('2027-01-01 00:00:00', $pdoMensajes),
    'sin mensajes desde esa fecha devuelve una lista vacía'
);
lanza_excepcion(
    fn() => obtener_mensajes_desde('ayer', $pdoMensajes),
    'una fecha desde inválida se rechaza'
);

// ─── La FK borra los mensajes en cascada ────────────────────────────────
eliminar_persona_interes($otraPersona, $pdoMensajes);
igual(
    0,
    (int) $pdoMensajes->query('SELECT COUNT(*) FROM personas_interes_mensajes WHERE persona_id = ' . $otraPersona)->fetchColumn(),
    'borrar la persona borra sus mensajes en cascada'
);

// ─── Barreras del esquema para los mensajes ─────────────────────────────
lanza_error_bd(function () use ($pdoMensajes, $personaMensajes) {
    $pdoMensajes->exec("INSERT INTO personas_interes_mensajes
        (persona_id, fecha, direccion, resumen, sincronizado_en, creada, clave)
        VALUES ({$personaMensajes}, '2026-12-05 09:00:00', 'otro', 'Resumen',
                '2026-12-05 09:00:00', '2026-12-05 09:00:00', 'clave-direccion-rota')");
}, 'el esquema rechaza una dirección fuera del catálogo');

lanza_error_bd(function () use ($pdoMensajes) {
    $pdoMensajes->exec("INSERT INTO personas_interes_mensajes
        (persona_id, fecha, direccion, sincronizado_en, creada, clave)
        VALUES (1, '2026-12-05 09:00:00', 'enviado',
                '2026-12-05 09:00:00', '2026-12-05 09:00:00', 'clave-sin-resumen')");
}, 'el esquema exige el resumen del mensaje');

lanza_error_bd(function () use ($pdoMensajes) {
    $pdoMensajes->exec("INSERT INTO personas_interes_mensajes
        (persona_id, fecha, direccion, resumen, sincronizado_en, creada, clave)
        VALUES (999999, '2026-12-05 09:00:00', 'enviado', 'Resumen',
                '2026-12-05 09:00:00', '2026-12-05 09:00:00', 'clave-sin-persona')");
}, 'el esquema exige una persona existente');

lanza_error_bd(function () use ($pdoMensajes, $personaMensajes, $claveEsperada) {
    $pdoMensajes->exec("INSERT INTO personas_interes_mensajes
        (persona_id, fecha, direccion, resumen, sincronizado_en, creada, clave)
        VALUES ({$personaMensajes}, '2026-12-06 09:00:00', 'enviado', 'Resumen repetido',
                '2026-12-06 09:00:00', '2026-12-06 09:00:00', {$pdoMensajes->quote($claveEsperada)})");
}, 'el esquema impide repetir la clave de sincronización');

// ─── Cierre ─────────────────────────────────────────────────────────────
$pdo = null;
$pdoCatalogo = null;
$pdoOrden = null;
$pdoAreas = null;
$pdoArea = null;
$pdoMigracion = null;
$pdoMensajes = null;

foreach ($rutas_temporales as $ruta) {
    @unlink($ruta);
}

if ($fallos === 0) {
    echo "OK: {$total} comprobaciones\n";
    exit(0);
}

echo "FALLARON {$fallos} de {$total} comprobaciones\n";
exit(1);
