<?php
/**
 * tests/prueba_fichas_puesto.php
 * Pruebas de la Ficha Conceptual del Puesto / Chuleta de llamada (DEC-020).
 *
 * Uso: php tests/prueba_fichas_puesto.php
 *
 * Trabaja únicamente sobre bases temporales, nunca sobre la base real.
 */

require_once __DIR__ . '/../app/ficha_puesto.php';
require_once __DIR__ . '/../database/migrar_fichas_puesto.php';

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

$rutas = [];
function ruta_temporal(string $nombre): string {
    global $rutas;
    $r = sys_get_temp_dir() . '/prueba_ficha_' . getmypid() . '_' . $nombre . '.sqlite';
    @unlink($r);
    $rutas[] = $r;
    return $r;
}

function pdo_temporal(string $ruta): PDO {
    $pdo = new PDO('sqlite:' . $ruta);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}

$pdo = pdo_temporal(ruta_temporal('general'));
$pdo->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));

// Sembrar 2 postulaciones con fecha fija para verificar que la ficha NO toca postulaciones
$pdo->exec("
    INSERT INTO postulaciones (empresa, puesto, plataforma, fecha_postulacion, fecha_ultima_actualizacion, estado)
    VALUES
        ('IBR Perú', 'Asesor de Cobranzas', 'Computrabajo', '2026-11-01 09:00', '2026-11-01 09:00', 'Postulado'),
        ('Konecta', 'Ejecutivo de Cobranza Temprana', 'Bumeran', '2026-11-05 10:00', '2026-11-05 10:00', 'Postulado')
");
$p1 = 1;
$p2 = 2;

// 1. Alta y lectura
igual(null, obtener_ficha_por_postulacion($p1, $pdo), 'sin ficha devuelve null');

$fid = guardar_ficha_puesto($p1, [
    'resumen_rol'     => 'Gestionar cartera de clientes con deuda para lograr acuerdos de pago.',
    'conceptos_clave' => "- Preventiva: antes del vencimiento\n- Temprana: 1-30 días\n- Tardía: >30 días\n- Castigada: cartera vencida larga",
    'que_hacer'       => "- Escucha activa\n- Registrar promesa de pago\n- Cumplir meta de recupero",
    'preguntas_clave' => '- ¿Cómo manejas un cliente molesto?',
], $pdo);
cierto($fid > 0, 'guardar ficha devuelve id positivo');

$f1 = obtener_ficha_por_postulacion($p1, $pdo);
cierto($f1 !== null, 'ficha creada se puede leer');
igual('manual', $f1['generada_por'], 'generada_por por defecto es manual');

// Verificar que NO modificó fecha_ultima_actualizacion ni estado de postulaciones
$post1 = $pdo->query("SELECT estado, fecha_ultima_actualizacion FROM postulaciones WHERE id = {$p1}")->fetch();
igual('Postulado', $post1['estado'], 'ficha no altera estado de postulación');
igual('2026-11-01 09:00', $post1['fecha_ultima_actualizacion'], 'ficha no renueva fecha_ultima_actualizacion');

// 2. Actualización (upsert sobre misma postulación mantiene 1 sola fila)
$fid2 = guardar_ficha_puesto($p1, [
    'resumen_rol'     => 'Resumen actualizado.',
    'conceptos_clave' => $f1['conceptos_clave'],
    'que_hacer'       => $f1['que_hacer'],
    'preguntas_clave' => null,
    'generada_por'    => FICHA_MODELO_IA,
], $pdo);
igual($fid, $fid2, 'upsert mantiene el mismo id de ficha');
igual('Resumen actualizado.', obtener_ficha_por_postulacion($p1, $pdo)['resumen_rol'], 'resumen actualizado');
igual(FICHA_MODELO_IA, obtener_ficha_por_postulacion($p1, $pdo)['generada_por'], 'modelo OpenCode Go guardado');

// 3. Mapa de IDs con ficha y lista para copiar
$mapa = ids_postulaciones_con_ficha($pdo);
cierto(!empty($mapa[$p1]), 'p1 figura con ficha');
cierto(empty($mapa[$p2]), 'p2 no figura con ficha');

$copiables = listar_fichas_para_copiar($p2, $pdo);
igual(1, count($copiables), 'hay 1 ficha disponible para copiar a p2');
igual('IBR Perú', $copiables[0]['empresa'], 'empresa de origen correcta');

// 4. Copiar ficha de p1 a p2
$fid_copia = copiar_ficha_puesto($p1, $p2, $pdo);
cierto($fid_copia > 0, 'copiar ficha crea nueva fila');
$f2 = obtener_ficha_por_postulacion($p2, $pdo);
igual('copiada', $f2['generada_por'], 'ficha copiada queda marcada como copiada');
igual('Resumen actualizado.', $f2['resumen_rol'], 'contenido copiado coincide');

// 5. Validaciones
lanza_excepcion(fn() => guardar_ficha_puesto(9999, ['resumen_rol' => 'x'], $pdo), 'rechaza postulación inexistente');
lanza_excepcion(fn() => guardar_ficha_puesto($p1, ['resumen_rol' => '   '], $pdo), 'rechaza ficha totalmente vacía');
lanza_excepcion(fn() => copiar_ficha_puesto($p1, $p1, $pdo), 'rechaza copiar sobre sí misma');
lanza_excepcion(fn() => copiar_ficha_puesto(9999, $p2, $pdo), 'rechaza copiar desde origen sin ficha');

// 6. Eliminación manual y borrado en cascada
cierto(eliminar_ficha_puesto($p2, $pdo), 'eliminar ficha devuelve true');
igual(null, obtener_ficha_por_postulacion($p2, $pdo), 'ficha eliminada ya no existe');

$pdo->exec("DELETE FROM postulaciones WHERE id = {$p1}");
igual(null, obtener_ficha_por_postulacion($p1, $pdo), 'ON DELETE CASCADE elimina ficha al borrar postulación');

// 7. Migración idempotente
$pdo_vieja = pdo_temporal(ruta_temporal('migracion'));
$pdo_vieja->exec("
    CREATE TABLE postulaciones (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        empresa TEXT NOT NULL,
        puesto TEXT NOT NULL,
        plataforma TEXT NOT NULL,
        fecha_postulacion TEXT NOT NULL,
        fecha_ultima_actualizacion TEXT NOT NULL,
        estado TEXT NOT NULL
    )
");
igual([], ids_postulaciones_con_ficha($pdo_vieja), 'ids_postulaciones_con_ficha tolera tabla ausente');
igual(true, migrar_fichas_puesto($pdo_vieja), 'primera migración crea fichas_puesto');
igual(false, migrar_fichas_puesto($pdo_vieja), 'segunda migración es idempotente');

foreach ($rutas as $r) {
    @unlink($r);
}

echo "prueba_fichas_puesto: {$total} comprobaciones, {$fallos} fallos.\n";
exit($fallos === 0 ? 0 : 1);
