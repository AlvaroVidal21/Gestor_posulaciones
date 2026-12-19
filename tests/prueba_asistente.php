<?php
/**
 * tests/prueba_asistente.php
 * Pruebas de las postulaciones asistidas (DEC-019 en docs/05_decisiones.md;
 * Regla 13 en docs/02_reglas_negocio.md).
 *
 * Uso: php tests/prueba_asistente.php
 *
 * Trabaja sobre una copia temporal de database/gestor_postulaciones.sqlite
 * hecha en el directorio temporal del sistema. Nunca abre ni modifica la base
 * real: se copia el archivo, se corre la migración sobre la copia y la copia
 * se borra al terminar. Igual que en las pruebas del brief y de los
 * recordatorios, todas las funciones del modelo aceptan un PDO explícito.
 */

require_once __DIR__ . '/../app/asistente.php';
require_once __DIR__ . '/../database/migrar_asistente.php';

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
 * Comprueba que una llamada lance InvalidArgumentException.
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
 * Comprueba que una fecha tenga el formato "YYYY-MM-DD HH:MM".
 */
function cierto_fecha_hora($valor, string $mensaje): void {
    global $fallos, $total;
    $total++;
    if (is_string($valor) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $valor) === 1) {
        return;
    }
    $fallos++;
    echo "FALLA: {$mensaje}\n";
    echo '  real: ' . var_export($valor, true) . "\n";
}

/**
 * Cuenta filas con una consulta ya preparada sobre la copia temporal.
 */
function contar(PDO $pdo, string $sql, array $parametros = []): int {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    return (int) $stmt->fetchColumn();
}

// ─── Copia temporal de la base real (nunca se abre la real) ─────────────
$ruta_copia = sys_get_temp_dir() . '/prueba_asistente_' . getmypid() . '.sqlite';
@unlink($ruta_copia);
if (!copy(__DIR__ . '/../database/gestor_postulaciones.sqlite', $ruta_copia)) {
    echo "FALLA: no se pudo copiar la base a {$ruta_copia}\n";
    exit(1);
}

$pdo = new PDO('sqlite:' . $ruta_copia);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');

// ─── Migración ──────────────────────────────────────────────────────────
// La copia puede traer órdenes reales: se parte sin la tabla para probar el alta.
$pdo->exec('DROP TABLE IF EXISTS postulaciones_asistidas');
igual(true, migrar_asistente($pdo), 'La migración crea la tabla la primera vez');
igual(false, migrar_asistente($pdo), 'La migración es idempotente: la segunda vez no crea nada');

$url_uno = 'https://ejemplo.test/ofertas/analista-datos';
$url_dos = 'https://ejemplo.test/ofertas/asistente-admin';
$url_tres = 'https://ejemplo.test/ofertas/back-office';

// ─── Crear orden válida ─────────────────────────────────────────────────
$id_uno = crear_orden_asistida([
    'vacante_id' => 'demo-001',
    'url'        => $url_uno,
    'empresa'    => 'ACME',
    'puesto'     => 'Analista de Datos',
    'plataforma' => 'LinkedIn Jobs',
], $pdo);

cierto($id_uno > 0, 'crear_orden_asistida devuelve un id positivo');
$orden = obtener_orden_asistida($id_uno, $pdo);
cierto($orden !== null, 'obtener_orden_asistida encuentra la orden creada');
igual('demo-001', $orden['vacante_id'], 'La orden guarda el id de la vacante');
igual($url_uno, $orden['url'], 'La orden guarda la URL de la oferta');
igual('ACME', $orden['empresa'], 'La orden guarda la empresa');
igual('Analista de Datos', $orden['puesto'], 'La orden guarda el puesto');
igual('LinkedIn Jobs', $orden['plataforma'], 'La orden guarda la plataforma');
igual('pendiente', $orden['estado'], 'La orden nace en estado pendiente');
igual(null, $orden['postulacion_id'], 'La orden nace sin postulación enlazada');
cierto_fecha_hora($orden['creada'], 'La orden guarda la fecha de creación con hora');
cierto_fecha_hora($orden['actualizada'], 'La orden guarda la fecha de actualización con hora');
igual($orden['creada'], $orden['actualizada'], 'Al crear, creada y actualizada coinciden');

// ─── Idempotencia por URL ───────────────────────────────────────────────
$id_repetido = crear_orden_asistida([
    'url'        => $url_uno,
    'empresa'    => 'Otra Empresa',
    'puesto'     => 'Otro Puesto',
    'plataforma' => 'Bumeran',
], $pdo);

igual($id_uno, $id_repetido, 'Crear dos veces la misma URL devuelve la misma orden');
igual(1, contar($pdo, 'SELECT COUNT(*) FROM postulaciones_asistidas WHERE url = :url', [':url' => $url_uno]), 'Crear dos veces la misma URL no duplica filas');
igual('ACME', obtener_orden_asistida($id_uno, $pdo)['empresa'], 'La orden existente conserva sus datos');

// ─── Validaciones ───────────────────────────────────────────────────────
lanza_excepcion(fn() => crear_orden_asistida(['url' => 'ftp://ejemplo.test/x', 'empresa' => 'ACME', 'puesto' => 'X'], $pdo), 'Rechaza una URL que no es http ni https');
lanza_excepcion(fn() => crear_orden_asistida(['url' => 'no es una url', 'empresa' => 'ACME', 'puesto' => 'X'], $pdo), 'Rechaza un texto que no es URL');
lanza_excepcion(fn() => crear_orden_asistida(['url' => '', 'empresa' => 'ACME', 'puesto' => 'X'], $pdo), 'Rechaza una URL vacía');
lanza_excepcion(fn() => crear_orden_asistida(['url' => $url_dos, 'empresa' => '   ', 'puesto' => 'X'], $pdo), 'Rechaza una empresa vacía');
lanza_excepcion(fn() => crear_orden_asistida(['url' => $url_dos, 'empresa' => 'ACME', 'puesto' => ''], $pdo), 'Rechaza un puesto vacío');
igual(1, contar($pdo, 'SELECT COUNT(*) FROM postulaciones_asistidas'), 'Una orden rechazada no deja filas guardadas');

// ─── Marcar enviada: crea la postulación y enlaza ───────────────────────
$total_postulaciones_antes = contar($pdo, 'SELECT COUNT(*) FROM postulaciones');
$postulacion_id = marcar_enviada_asistida($id_uno, $pdo);

cierto($postulacion_id > 0, 'marcar_enviada_asistida devuelve el id de la postulación');
igual($total_postulaciones_antes + 1, contar($pdo, 'SELECT COUNT(*) FROM postulaciones'), 'marcar_enviada_asistida crea exactamente una postulación');

$postulacion = $pdo->query('SELECT * FROM postulaciones WHERE id = ' . (int) $postulacion_id)->fetch();
igual('ACME', $postulacion['empresa'], 'La postulación creada copia la empresa de la orden');
igual('Analista de Datos', $postulacion['puesto'], 'La postulación creada copia el puesto de la orden');
igual('LinkedIn Jobs', $postulacion['plataforma'], 'La postulación creada copia la plataforma de la orden');
igual($url_uno, $postulacion['url_oferta'], 'La postulación creada copia la URL de la oferta');
igual('Postulado', $postulacion['estado'], 'La postulación creada queda en estado Postulado');
igual('Postulación asistida por IA', $postulacion['notas'], 'La postulación creada marca que fue asistida por IA');
cierto_fecha_hora($postulacion['fecha_postulacion'], 'La postulación creada guarda la fecha de postulación con hora');
cierto_fecha_hora($postulacion['fecha_ultima_actualizacion'], 'La postulación creada guarda la última actualización con hora');
igual($postulacion['fecha_postulacion'], $postulacion['fecha_ultima_actualizacion'], 'Al crear, ambas fechas de la postulación coinciden');

$orden_enviada = obtener_orden_asistida($id_uno, $pdo);
igual('enviada', $orden_enviada['estado'], 'La orden queda en estado enviada');
igual($postulacion_id, (int) $orden_enviada['postulacion_id'], 'La orden queda enlazada a la postulación creada');

// ─── Marcar enviada dos veces no duplica ────────────────────────────────
$postulacion_id_otra_vez = marcar_enviada_asistida($id_uno, $pdo);
igual($postulacion_id, $postulacion_id_otra_vez, 'Marcar enviada dos veces devuelve la misma postulación');
igual($total_postulaciones_antes + 1, contar($pdo, 'SELECT COUNT(*) FROM postulaciones'), 'Marcar enviada dos veces no duplica la postulación');
igual(1, contar($pdo, 'SELECT COUNT(*) FROM postulaciones WHERE url_oferta = :url', [':url' => $url_uno]), 'Sólo hay una postulación con esa URL');
igual(1, contar($pdo, 'SELECT COUNT(*) FROM postulaciones_asistidas'), 'Sigue habiendo una sola orden');

// ─── Descartar y reabrir ────────────────────────────────────────────────
igual(true, cambiar_estado_asistida($id_uno, 'descartada', null, $pdo), 'cambiar_estado_asistida informa el cambio a descartada');
igual('descartada', obtener_orden_asistida($id_uno, $pdo)['estado'], 'La orden queda descartada');
igual(true, cambiar_estado_asistida($id_uno, 'pendiente', null, $pdo), 'cambiar_estado_asistida reabre una orden descartada');
igual('pendiente', obtener_orden_asistida($id_uno, $pdo)['estado'], 'La orden reabierta vuelve a pendiente');

// ─── Notas y estados inválidos ──────────────────────────────────────────
igual(true, cambiar_estado_asistida($id_uno, 'fallida', 'El formulario no tenía botón de envío', $pdo), 'cambiar_estado_asistida guarda la nota del resultado');
$orden_fallida = obtener_orden_asistida($id_uno, $pdo);
igual('fallida', $orden_fallida['estado'], 'La orden queda fallida');
igual('El formulario no tenía botón de envío', $orden_fallida['notas'], 'La nota del resultado queda guardada');

lanza_excepcion(fn() => cambiar_estado_asistida($id_uno, 'enviado', null, $pdo), 'Rechaza un estado fuera de la lista');
igual('fallida', obtener_orden_asistida($id_uno, $pdo)['estado'], 'Un estado inválido no cambia la orden');
igual(false, cambiar_estado_asistida(999999, 'descartada', null, $pdo), 'cambiar_estado_asistida informa false si la orden no existe');

// Se reabre la orden fallida para las pruebas del contador y del listado.
cambiar_estado_asistida($id_uno, 'pendiente', null, $pdo);
igual('pendiente', obtener_orden_asistida($id_uno, $pdo)['estado'], 'Una orden fallida se puede volver a poner pendiente');
igual('El formulario no tenía botón de envío', obtener_orden_asistida($id_uno, $pdo)['notas'], 'Reabrir la orden no borra la nota del resultado');

// ─── Contador y orden del listado ───────────────────────────────────────
igual(1, contar($pdo, "SELECT COUNT(*) FROM postulaciones_asistidas WHERE estado = 'pendiente'"), 'Queda una orden pendiente');
igual(1, contar_ordenes_pendientes($pdo), 'contar_ordenes_pendientes cuenta sólo las pendientes');

$id_dos = crear_orden_asistida(['url' => $url_dos, 'empresa' => 'Beta', 'puesto' => 'Asistente', 'plataforma' => 'Bumeran'], $pdo);
$id_tres = crear_orden_asistida(['url' => $url_tres, 'empresa' => 'Gamma', 'puesto' => 'Back Office', 'plataforma' => 'Computrabajo'], $pdo);
cambiar_estado_asistida($id_tres, 'en_curso', null, $pdo);
cierto(contar_ordenes_pendientes($pdo) >= 2, 'El contador suma las órdenes pendientes nuevas');

$enviada_dos = marcar_enviada_asistida($id_dos, $pdo);
cierto($enviada_dos > 0, 'Se puede marcar enviada una segunda orden');
igual(1, contar_ordenes_pendientes($pdo), 'Al enviar una orden deja de contar como pendiente');

$listado = obtener_ordenes_asistidas(null, $pdo);
igual(3, count($listado), 'obtener_ordenes_asistidas devuelve todas las órdenes');
igual($id_tres, (int) $listado[0]['id'], 'El listado pone primero las órdenes abiertas (en_curso)');
igual($id_uno, (int) $listado[1]['id'], 'Después de en_curso van las pendientes');
igual($id_dos, (int) $listado[2]['id'], 'Al final queda la orden ya enviada');

$solo_enviadas = obtener_ordenes_asistidas('enviada', $pdo);
igual(1, count($solo_enviadas), 'El filtro por estado devuelve sólo las órdenes de ese estado');
igual($id_dos, (int) $solo_enviadas[0]['id'], 'El filtro por estado devuelve la orden enviada correcta');

lanza_excepcion(fn() => obtener_ordenes_asistidas('inventado', $pdo), 'El filtro por estado rechaza un estado fuera de la lista');

// ─── La orden enlazada sobrevive si se borra la postulación ─────────────
$pdo->exec('DELETE FROM postulaciones WHERE id = ' . (int) $postulacion_id);
igual(null, obtener_orden_asistida($id_uno, $pdo)['postulacion_id'], 'Si se borra la postulación, la orden queda sin enlace');

// ─── Limpieza de la copia temporal ──────────────────────────────────────
$pdo = null;
@unlink($ruta_copia);

echo "\nComprobaciones: {$total}\n";
if ($fallos > 0) {
    echo "Fallos: {$fallos}\n";
    exit(1);
}
echo "OK: todas las comprobaciones pasaron.\n";
