<?php
/**
 * tests/prueba_acciones_estrategicas.php
 * Pruebas de las acciones estratégicas (DEC-013).
 *
 * Uso: php tests/prueba_acciones_estrategicas.php
 *
 * Trabaja sobre bases temporales creadas desde database/schema.sql, nunca
 * sobre database/gestor_postulaciones.sqlite. Todas las funciones probadas
 * aceptan un PDO explícito justamente para esto, y la migración expone
 * migrar_acciones_estrategicas() para correrla sobre una base temporal.
 */

require_once __DIR__ . '/../app/accion_estrategica.php';
require_once __DIR__ . '/../database/migrar_acciones_estrategicas.php';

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
    $ruta = sys_get_temp_dir() . '/prueba_acciones_' . getmypid() . '_' . $nombre . '.sqlite';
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

$pdo = pdo_desde_esquema(ruta_temporal('general'));

$hoy = date('Y-m-d');
$en5 = date('Y-m-d', strtotime('+5 days'));
$en30 = date('Y-m-d', strtotime('+30 days'));
$en40 = date('Y-m-d', strtotime('+40 days'));

// ─── Alta y lectura con todos los campos ────────────────────────────────
$id = crear_accion([
    'titulo'         => 'Obtener el certificado PLAFT del SBS',
    'detalle'        => 'Inscripción virtual en el portal del SBS para el curso PLAFT.',
    'categoria'      => 'certificacion',
    'frente'         => 'banca_finanzas',
    'prioridad'      => 'Alta',
    'fecha_objetivo' => '2026-12-31',
    'enlace'         => 'https://www.sbs.gob.pe/plaft',
    'notas'          => 'Pedir constancia de no adeudo antes de postular.',
], $pdo);

cierto($id > 0, 'crear_accion devuelve un id');
$guardada = obtener_accion_por_id($id, $pdo);
igual('Obtener el certificado PLAFT del SBS', $guardada['titulo'], 'se guardó el título');
igual('Inscripción virtual en el portal del SBS para el curso PLAFT.', $guardada['detalle'], 'se guardó el detalle');
igual('certificacion', $guardada['categoria'], 'se guardó la categoría');
igual('banca_finanzas', $guardada['frente'], 'se guardó el frente');
igual('pendiente', $guardada['estado'], 'nace pendiente');
igual('Alta', $guardada['prioridad'], 'se guardó la prioridad');
igual('2026-12-31', $guardada['fecha_objetivo'], 'se guardó la fecha objetivo');
igual('https://www.sbs.gob.pe/plaft', $guardada['enlace'], 'se guardó el enlace');
igual('Pedir constancia de no adeudo antes de postular.', $guardada['notas'], 'se guardaron las notas');
cierto_marca_tiempo($guardada['creada'], 'creada trae marca de tiempo');
cierto_marca_tiempo($guardada['actualizada'], 'actualizada trae marca de tiempo');
igual(null, $guardada['completada'], 'una acción pendiente no tiene fecha de completada');

// Sin campos opcionales: se guardan nulos con los valores por defecto.
$idMinimo = crear_accion(['titulo' => 'Red de contactos del sector público'], $pdo);
$minima = obtener_accion_por_id($idMinimo, $pdo);
igual('certificacion', $minima['categoria'], 'categoría por defecto');
igual('transversal', $minima['frente'], 'frente por defecto');
igual('pendiente', $minima['estado'], 'estado por defecto');
igual('Media', $minima['prioridad'], 'prioridad por defecto');
igual(null, $minima['fecha_objetivo'], 'sin fecha objetivo queda en null');
igual(null, $minima['detalle'], 'sin detalle queda en null');
igual(null, $minima['enlace'], 'sin enlace queda en null');

// ─── Validación ─────────────────────────────────────────────────────────
$filas_antes = (int) $pdo->query('SELECT COUNT(*) FROM acciones_estrategicas')->fetchColumn();

lanza_excepcion(fn() => crear_accion(['titulo' => ''], $pdo), 'título vacío se rechaza');
lanza_excepcion(fn() => crear_accion(['titulo' => '   '], $pdo), 'título en blanco se rechaza');
lanza_excepcion(fn() => crear_accion([], $pdo), 'sin título se rechaza');
lanza_excepcion(
    fn() => crear_accion(['titulo' => 'X', 'categoria' => 'curso'], $pdo),
    'categoría fuera de la lista se rechaza'
);
lanza_excepcion(
    fn() => crear_accion(['titulo' => 'X', 'frente' => 'remoto'], $pdo),
    'frente fuera de la lista se rechaza'
);
lanza_excepcion(
    fn() => crear_accion(['titulo' => 'X', 'estado' => 'terminada'], $pdo),
    'estado fuera de la lista se rechaza'
);
lanza_excepcion(
    fn() => crear_accion(['titulo' => 'X', 'prioridad' => 'Urgente'], $pdo),
    'prioridad fuera de la lista se rechaza'
);
lanza_excepcion(
    fn() => crear_accion(['titulo' => 'X', 'fecha_objetivo' => '2026-13-01'], $pdo),
    'mes imposible se rechaza'
);
lanza_excepcion(
    fn() => crear_accion(['titulo' => 'X', 'fecha_objetivo' => '31/02/2026'], $pdo),
    'fecha que no existe se rechaza'
);
lanza_excepcion(
    fn() => crear_accion(['titulo' => 'X', 'fecha_objetivo' => '31-12-2026'], $pdo),
    'fecha en otro formato se rechaza'
);

igual(
    $filas_antes,
    (int) $pdo->query('SELECT COUNT(*) FROM acciones_estrategicas')->fetchColumn(),
    'un alta rechazada no guarda nada'
);

// ─── Cambio de estado y completada ──────────────────────────────────────
cambiar_estado_accion($id, 'hecha', $pdo);
$hecha = obtener_accion_por_id($id, $pdo);
igual('hecha', $hecha['estado'], 'el estado pasa a hecha');
cierto_marca_tiempo($hecha['completada'], 'marcar hecha sella la fecha de completada');

cambiar_estado_accion($id, 'en_curso', $pdo);
$reabierta = obtener_accion_por_id($id, $pdo);
igual('en_curso', $reabierta['estado'], 'el estado vuelve a en_curso');
igual(null, $reabierta['completada'], 'salir de hecha limpia la fecha de completada');
cierto($reabierta['actualizada'] >= $hecha['actualizada'], 'cambiar de estado refresca actualizada');

cambiar_estado_accion($id, 'descartada', $pdo);
igual('descartada', obtener_accion_por_id($id, $pdo)['estado'], 'el estado pasa a descartada');
lanza_excepcion(fn() => cambiar_estado_accion($id, 'inventado', $pdo), 'un estado inventado se rechaza');
lanza_excepcion(fn() => cambiar_estado_accion(999999, 'hecha', $pdo), 'cambiar un id inexistente falla');
igual('descartada', obtener_accion_por_id($id, $pdo)['estado'], 'un cambio rechazado no altera el estado');

// ─── Orden: lo abierto y urgente primero, lo terminado al final ─────────
$pdoOrden = pdo_desde_esquema(ruta_temporal('orden'));

crear_accion(['titulo' => 'Alta con fecha lejana', 'prioridad' => 'Alta', 'fecha_objetivo' => $en30], $pdoOrden);
crear_accion(['titulo' => 'Alta con fecha cercana', 'prioridad' => 'Alta', 'fecha_objetivo' => $en5], $pdoOrden);
crear_accion(['titulo' => 'Media con fecha', 'prioridad' => 'Media', 'fecha_objetivo' => $en5], $pdoOrden);
crear_accion(['titulo' => 'Normal en curso', 'prioridad' => 'Normal', 'estado' => 'en_curso', 'fecha_objetivo' => $hoy], $pdoOrden);
crear_accion(['titulo' => 'Normal sin fecha', 'prioridad' => 'Normal'], $pdoOrden);
crear_accion(['titulo' => 'Hecha antigua', 'estado' => 'hecha'], $pdoOrden);
crear_accion(['titulo' => 'Descartada reciente', 'estado' => 'descartada'], $pdoOrden);

// Las dos terminadas se distinguen por su última actualización.
$pdoOrden->exec("UPDATE acciones_estrategicas SET actualizada = '2026-11-20 09:00:00' WHERE titulo = 'Hecha antigua'");
$pdoOrden->exec("UPDATE acciones_estrategicas SET actualizada = '2026-11-25 09:00:00' WHERE titulo = 'Descartada reciente'");

igual(
    [
        'Alta con fecha cercana',
        'Alta con fecha lejana',
        'Media con fecha',
        'Normal en curso',
        'Normal sin fecha',
        'Descartada reciente',
        'Hecha antigua',
    ],
    array_column(obtener_acciones($pdoOrden), 'titulo'),
    'abiertas por prioridad y fecha (null al final), terminadas después y la más reciente primero'
);

// ─── Actualizar ─────────────────────────────────────────────────────────
$creada_original = obtener_accion_por_id($idMinimo, $pdo)['creada'];
$pdo->exec("UPDATE acciones_estrategicas SET actualizada = '2026-01-01 08:00:00' WHERE id = {$idMinimo}");

actualizar_accion($idMinimo, [
    'titulo'         => 'Contactar a la red del sector público',
    'detalle'        => 'Escribir a los contactos del MTPE.',
    'categoria'      => 'red',
    'frente'         => 'sector_publico',
    'prioridad'      => 'Normal',
    'fecha_objetivo' => '2026-12-15',
    'enlace'         => 'https://www.gob.pe/mtpe',
    'notas'          => '',
], $pdo);

$editada = obtener_accion_por_id($idMinimo, $pdo);
igual('Contactar a la red del sector público', $editada['titulo'], 'actualizar cambia el título');
igual('Escribir a los contactos del MTPE.', $editada['detalle'], 'actualizar cambia el detalle');
igual('red', $editada['categoria'], 'actualizar cambia la categoría');
igual('sector_publico', $editada['frente'], 'actualizar cambia el frente');
igual('Normal', $editada['prioridad'], 'actualizar cambia la prioridad');
igual('2026-12-15', $editada['fecha_objetivo'], 'actualizar cambia la fecha objetivo');
igual('https://www.gob.pe/mtpe', $editada['enlace'], 'actualizar cambia el enlace');
igual(null, $editada['notas'], 'vaciar las notas las deja en null');
cierto($editada['actualizada'] > '2026-01-01 08:00:00', 'actualizar refresca actualizada');
igual('pendiente', $editada['estado'], 'actualizar no cambia el estado');
igual($creada_original, $editada['creada'], 'actualizar no toca creada');
lanza_excepcion(
    fn() => actualizar_accion(999999, ['titulo' => 'X'], $pdo),
    'actualizar un id inexistente falla'
);

// ─── Eliminar ───────────────────────────────────────────────────────────
eliminar_accion($idMinimo, $pdo);
igual(null, obtener_accion_por_id($idMinimo, $pdo), 'eliminar borra la fila');
lanza_excepcion(fn() => eliminar_accion($idMinimo, $pdo), 'eliminar dos veces falla');

// ─── Migración idempotente ──────────────────────────────────────────────
$pdoMigracion = pdo_temporal(ruta_temporal('migracion'));
$pdoMigracion->exec('CREATE TABLE postulaciones (id INTEGER PRIMARY KEY, empresa TEXT)');
$pdoMigracion->exec("INSERT INTO postulaciones (empresa) VALUES ('Entidad intacta')");

igual(true, migrar_acciones_estrategicas($pdoMigracion), 'la primera migración crea la tabla');
igual(false, migrar_acciones_estrategicas($pdoMigracion), 'la segunda migración no hace nada');

igual(
    ['id', 'titulo', 'detalle', 'categoria', 'frente', 'estado', 'prioridad',
     'fecha_objetivo', 'enlace', 'notas', 'creada', 'actualizada', 'completada'],
    array_column($pdoMigracion->query('PRAGMA table_info(acciones_estrategicas)')->fetchAll(), 'name'),
    'la tabla migrada trae todas las columnas'
);
igual(
    1,
    (int) $pdoMigracion->query('SELECT COUNT(*) FROM postulaciones')->fetchColumn(),
    'la migración no toca otras tablas'
);

lanza_error_bd(function () use ($pdoMigracion) {
    $pdoMigracion->exec("
        INSERT INTO acciones_estrategicas (titulo, estado, creada, actualizada)
        VALUES ('Check', 'terminada', '2026-11-27 10:00:00', '2026-11-27 10:00:00')
    ");
}, 'la tabla migrada conserva el CHECK de estado');

// ─── Resumen ────────────────────────────────────────────────────────────
$pdoResumen = pdo_desde_esquema(ruta_temporal('resumen'));

crear_accion(['titulo' => 'Pendiente próxima', 'fecha_objetivo' => $en5], $pdoResumen);
crear_accion(['titulo' => 'Pendiente sin fecha'], $pdoResumen);
crear_accion(['titulo' => 'En curso lejana', 'estado' => 'en_curso', 'fecha_objetivo' => $en40], $pdoResumen);
crear_accion(['titulo' => 'Ya hecha', 'estado' => 'hecha'], $pdoResumen);
crear_accion(['titulo' => 'Descartada', 'estado' => 'descartada'], $pdoResumen);

$resumen = resumen_acciones($pdoResumen);
igual(5, $resumen['total'], 'el resumen cuenta el total');
igual(2, $resumen['pendiente'], 'el resumen cuenta las pendientes');
igual(1, $resumen['en_curso'], 'el resumen cuenta las que están en curso');
igual(1, $resumen['hecha'], 'el resumen cuenta las hechas');
igual(1, $resumen['descartada'], 'el resumen cuenta las descartadas');
igual(3, $resumen['abiertas'], 'el resumen cuenta las abiertas');
igual(1, $resumen['proximas_30'], 'sólo la abierta que vence en 30 días o menos');

// ─── Etiquetas para la vista ────────────────────────────────────────────
igual('Certificación', etiqueta_categoria_accion('certificacion'), 'la categoría tiene etiqueta legible');
igual('Sector público', etiqueta_frente_accion('sector_publico'), 'el frente tiene etiqueta legible');
igual('privado', sector_accion('banca_finanzas'), 'banca y finanzas se clasifica como privado');
igual('publico', sector_accion('sector_publico'), 'sector público se clasifica como público');
igual('transversal', sector_accion('transversal'), 'transversal se clasifica como transversal');
igual('Privado', etiqueta_sector_accion('privado'), 'etiqueta de sector privado');
igual('Público', etiqueta_sector_accion('publico'), 'etiqueta de sector público');
igual('Transversal', etiqueta_sector_accion('transversal'), 'etiqueta de sector transversal');
igual('En curso', etiqueta_estado_accion('en_curso'), 'el estado tiene etiqueta legible');
cierto(accion_esta_vencida(['estado' => 'pendiente', 'fecha_objetivo' => $hoy], date('Y-m-d', strtotime('+1 day'))), 'una fecha objetivo pasada y abierta está vencida');
cierto(!accion_esta_vencida(['estado' => 'hecha', 'fecha_objetivo' => $hoy], date('Y-m-d', strtotime('+1 day'))), 'una acción hecha no se marca vencida');

// ─── Frente de minería (agregado el 2026-11-27) ────────────────────────
// El catálogo de frentes crece con el negocio: minería es el híbrido de
// Ciencia Política y sector privado (relaciones comunitarias, gestión social).
$rutaMineria = sys_get_temp_dir() . '/prueba_acciones_mineria_' . getmypid() . '.sqlite';
@unlink($rutaMineria);
$rutas_temporales[] = $rutaMineria;
$pdoMineria = new PDO('sqlite:' . $rutaMineria);
$pdoMineria->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
migrar_acciones_estrategicas($pdoMineria);
$idMineria = crear_accion([
    'titulo'    => 'Relaciones comunitarias en minería',
    'categoria' => 'experiencia',
    'frente'    => 'mineria',
    'prioridad' => 'Alta',
], $pdoMineria);
$guardadaMineria = obtener_accion_por_id($idMineria, $pdoMineria);
igual('mineria', $guardadaMineria['frente'], 'el frente de minería se acepta');
igual('Minería y gestión social', etiqueta_frente_accion('mineria'), 'etiqueta del frente de minería');

// ─── Cierre ─────────────────────────────────────────────────────────────
$pdo = null;
$pdoOrden = null;
$pdoMigracion = null;
$pdoResumen = null;

foreach ($rutas_temporales as $ruta) {
    @unlink($ruta);
}

if ($fallos === 0) {
    echo "OK: {$total} comprobaciones\n";
    exit(0);
}

echo "FALLARON {$fallos} de {$total} comprobaciones\n";
exit(1);
