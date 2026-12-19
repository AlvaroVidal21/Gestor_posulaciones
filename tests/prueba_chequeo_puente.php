<?php
/**
 * tests/prueba_chequeo_puente.php
 * Pruebas del puente scripts/guardar_chequeo.php (T4 de
 * odd/tasks/chequeo-empresa.md; S1, S3, S4 y S5).
 *
 * Uso: php tests/prueba_chequeo_puente.php
 *
 * Trabaja sobre una base temporal creada desde database/schema.sql y apunta el
 * puente con GESTOR_DB: nunca escribe en database/gestor_postulaciones.sqlite.
 */

$raiz = dirname(__DIR__);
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

$dir = sys_get_temp_dir() . '/chequeo-puente-' . bin2hex(random_bytes(4));
mkdir($dir, 0775, true);
$base = $dir . '/p.db';
$pdo = new PDO('sqlite:' . $base);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec(file_get_contents($raiz . '/database/schema.sql'));
$pdo->exec("
    INSERT INTO postulaciones
        (id, empresa, puesto, plataforma, url_oferta, fecha_postulacion,
         fecha_ultima_actualizacion, estado, prioridad, notas)
    VALUES
        (1, 'Grupo Recupera', 'Gestor de cobranzas', 'Computrabajo',
         'https://example.com/recupera', '2026-12-01 09:00',
         '2026-12-02 10:30', 'Postulado', 'Normal', 'Remoto según el aviso.'),
        (2, 'Interbank', 'Analista de riesgos', 'LinkedIn',
         NULL, '2026-11-10 08:00', '2026-11-10 08:00', 'Postulado', 'Ideal', NULL)
");

// El puente crea la tabla si falta, con la misma migración que la app.
require_once $raiz . '/database/migrar_chequeo.php';
$pdoMigracion = new PDO('sqlite:' . $base);
$pdoMigracion->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
migrar_chequeo($pdoMigracion);

/** Ejecuta el puente con la base temporal y devuelve [codigo, stdout, stderr]. */
function puente(string $solicitud, string $base, string $raiz): array {
    $proceso = proc_open(
        [PHP_BINARY, $raiz . '/scripts/guardar_chequeo.php'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $tubos,
        $raiz,
        ['GESTOR_DB' => $base, 'PATH' => getenv('PATH') ?: '/usr/bin:/bin']
    );
    fwrite($tubos[0], $solicitud);
    fclose($tubos[0]);
    $fuera = stream_get_contents($tubos[1]);
    $error = stream_get_contents($tubos[2]);
    fclose($tubos[1]);
    fclose($tubos[2]);
    return [proc_close($proceso), $fuera, $error];
}

function contar_chequeos_puente(PDO $pdo): int {
    return (int) $pdo->query('SELECT COUNT(*) FROM chequeos_empresa')->fetchColumn();
}

/** Estado completo de una postulación, para comparar antes y después (S5). */
function estado_postulacion(PDO $pdo, int $id): array {
    $stmt = $pdo->prepare('SELECT estado, prioridad, fecha_ultima_actualizacion FROM postulaciones WHERE id = :id');
    $stmt->execute([':id' => $id]);
    return $stmt->fetch();
}

// ─── Guardar un chequeo (S3: prioridad Normal no bloquea) ───────────────
$antes = estado_postulacion($pdo, 1);
[$codigo, $stdout, $stderr] = puente(
    '{"postulacion_id":1,"planilla":"no","modalidad_real":"no","sede_viable":"si",'
    . '"reputacion":"no_dice","sin_quejas_plata":"no"}',
    $base,
    $raiz
);
igual(0, $codigo, 'guardar un chequeo de una postulación Normal responde con salida 0');
igual('{"ok":true,"id":1,"veredicto":"puente"}', trim($stdout),
    'el puente devuelve el id y el veredicto calculado en stdout');
igual('', trim($stderr), 'un guardado correcto no escribe en stderr');

$fila = $pdo->query('SELECT * FROM chequeos_empresa WHERE id = 1')->fetch();
igual(1, (int) $fila['postulacion_id'], 'se guardó la postulación');
igual('no', $fila['planilla'], 'se guardó planilla');
igual('no', $fila['modalidad_real'], 'se guardó modalidad_real');
igual('si', $fila['sede_viable'], 'se guardó sede_viable');
igual('no_dice', $fila['reputacion'], 'se guardó reputacion');
igual('no', $fila['sin_quejas_plata'], 'se guardó sin_quejas_plata');
cierto(
    is_string($fila['creada']) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $fila['creada']) === 1,
    'creada trae marca de tiempo'
);
cierto(
    is_string($fila['actualizada']) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $fila['actualizada']) === 1,
    'actualizada trae marca de tiempo'
);

// S5: el chequeo es información de apoyo, no toca la postulación.
igual($antes, estado_postulacion($pdo, 1),
    'guardar un chequeo no cambia estado, prioridad ni fecha_ultima_actualizacion (S5)');

// ─── Un chequeo por postulación (S4) ────────────────────────────────────
$pdo->exec("UPDATE chequeos_empresa SET actualizada = '2000-01-01 00:00:00' WHERE id = 1");
[$codigo, $stdout] = puente(
    '{"postulacion_id":1,"planilla":"si","modalidad_real":"si","sede_viable":"si",'
    . '"reputacion":"si","sin_quejas_plata":"si"}',
    $base,
    $raiz
);
igual(0, $codigo, 'guardar de nuevo responde con salida 0');
igual('{"ok":true,"id":1,"veredicto":"postular"}', trim($stdout),
    'el segundo guardado reutiliza el id y recalcula el veredicto');
igual(1, contar_chequeos_puente($pdo), 'sigue habiendo un solo chequeo para la postulación (S4)');
$refrescado = $pdo->query('SELECT * FROM chequeos_empresa WHERE id = 1')->fetch();
igual('si', $refrescado['planilla'], 'el segundo guardado reemplaza las señales');
cierto($refrescado['actualizada'] !== '2000-01-01 00:00:00', 'el segundo guardado refresca actualizada');

// ─── Un chequeo con otro veredicto para otra postulación ────────────────
[$codigo, $stdout] = puente(
    '{"postulacion_id":2,"planilla":"no","modalidad_real":"no","sede_viable":"no",'
    . '"reputacion":"no","sin_quejas_plata":"no"}',
    $base,
    $raiz
);
igual(0, $codigo, 'guardar el chequeo de otra postulación responde con salida 0');
igual('{"ok":true,"id":2,"veredicto":"descartar"}', trim($stdout),
    'el puente calcula descartar cuando hay dos o más señales en no');
igual(2, contar_chequeos_puente($pdo), 'cada postulación tiene su propio chequeo');

// ─── Señales inválidas ──────────────────────────────────────────────────
$filasAntes = contar_chequeos_puente($pdo);

[$codigo, $stdout, $stderr] = puente(
    '{"postulacion_id":1,"planilla":"tal_vez","modalidad_real":"si","sede_viable":"si",'
    . '"reputacion":"si","sin_quejas_plata":"si"}',
    $base,
    $raiz
);
igual(1, $codigo, 'una señal inválida se rechaza con salida 1');
igual('', trim($stdout), 'un rechazo no escribe en stdout');
igual('La señal "planilla" sólo acepta si, no o no_dice.', json_decode($stderr, true)['error'] ?? null,
    'el rechazo explica qué acepta la señal planilla');
igual(false, json_decode($stderr, true)['ok'], 'el error trae ok=false');

[$codigo, , $stderr] = puente(
    '{"postulacion_id":1,"planilla":"si","modalidad_real":"si","sede_viable":"si","reputacion":"si"}',
    $base,
    $raiz
);
igual(1, $codigo, 'un chequeo incompleto se rechaza');
igual('El chequeo necesita las cinco señales.', json_decode($stderr, true)['error'] ?? null,
    'el rechazo pide las cinco señales');

[$codigo, , $stderr] = puente(
    '{"planilla":"si","modalidad_real":"si","sede_viable":"si","reputacion":"si","sin_quejas_plata":"si"}',
    $base,
    $raiz
);
igual(1, $codigo, 'un chequeo sin postulación se rechaza');
igual('El chequeo necesita una postulación válida.', json_decode($stderr, true)['error'] ?? null,
    'el rechazo explica la postulación faltante');

[$codigo, , $stderr] = puente(
    '{"postulacion_id":999,"planilla":"si","modalidad_real":"si","sede_viable":"si",'
    . '"reputacion":"si","sin_quejas_plata":"si"}',
    $base,
    $raiz
);
igual(1, $codigo, 'un chequeo de una postulación inexistente se rechaza');
igual('La postulación indicada no existe.', json_decode($stderr, true)['error'] ?? null,
    'el rechazo explica la postulación inexistente');

igual($filasAntes, contar_chequeos_puente($pdo), 'las solicitudes rechazadas no dejan filas');
$intacto = $pdo->query('SELECT * FROM chequeos_empresa WHERE id = 1')->fetch();
igual('si', $intacto['planilla'], 'las solicitudes rechazadas no tocan el chequeo guardado');

// ─── Solicitudes inválidas ──────────────────────────────────────────────
[$codigo, $stdout, $stderr] = puente('{esto no es json}', $base, $raiz);
igual(1, $codigo, 'un JSON mal formado se rechaza con salida 1');
igual('La solicitud no es JSON válido.', json_decode($stderr, true)['error'] ?? null,
    'el rechazo explica el JSON');
igual('', trim($stdout), 'un JSON mal formado no escribe en stdout');

[$codigo, , $stderr] = puente('[1,2,3]', $base, $raiz);
igual(1, $codigo, 'una lista JSON se rechaza');
igual('La solicitud debe ser un objeto JSON.', json_decode($stderr, true)['error'] ?? null,
    'el rechazo pide un objeto JSON');

[$codigo, , $stderr] = puente('', $base, $raiz);
igual(1, $codigo, 'una solicitud vacía se rechaza');
igual('La solicitud debe ser un objeto JSON.', json_decode($stderr, true)['error'] ?? null,
    'una solicitud vacía se explica igual que una lista');

// ─── Cierre: limpiar el directorio temporal de la prueba ────────────────
$pdo = null;
$pdoMigracion = null;
@unlink($base);
@rmdir($dir);

if ($fallos === 0) {
    echo "OK: {$total} comprobaciones\n";
    exit(0);
}

echo "FALLARON {$fallos} de {$total} comprobaciones\n";
exit(1);
