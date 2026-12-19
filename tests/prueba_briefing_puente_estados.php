<?php
/**
 * tests/prueba_briefing_puente_estados.php
 * Invariantes del puente scripts/guardar_briefing.php (S11, S12 de
 * odd/tasks/brief-diario.md): una solicitud rechazada no puede reescribir el
 * brief guardado, y un brief final siempre queda coherente.
 *
 * Uso: php tests/prueba_briefing_puente_estados.php
 * Trabaja sobre una base temporal creada desde database/schema.sql.
 */

$raiz = dirname(__DIR__);
$fallos = 0; $total = 0;
function igual($esperado, $real, string $mensaje): void {
    global $fallos, $total;
    $total++;
    if ($esperado === $real) { return; }
    $fallos++;
    echo "FALLA: {$mensaje}\n  esperado: " . var_export($esperado, true) . "\n  real:     " . var_export($real, true) . "\n";
}

$dir = sys_get_temp_dir() . '/briefing-puente-' . bin2hex(random_bytes(4));
mkdir($dir, 0775, true);
$base = $dir . '/p.db';
$pdo = new PDO('sqlite:' . $base);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec(file_get_contents($raiz . '/database/schema.sql'));

/** Ejecuta el puente con la base temporal y devuelve [codigo, stdout, stderr]. */
function puente(string $solicitud, string $base, string $raiz): array {
    $proceso = proc_open(
        [PHP_BINARY, $raiz . '/scripts/guardar_briefing.php'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $tubos,
        $raiz,
        ['GESTOR_DB' => $base, 'PATH' => getenv('PATH') ?: '/usr/bin:/bin']
    );
    fwrite($tubos[0], $solicitud); fclose($tubos[0]);
    $fuera = stream_get_contents($tubos[1]); $error = stream_get_contents($tubos[2]);
    fclose($tubos[1]); fclose($tubos[2]);
    return [proc_close($proceso), $fuera, $error];
}

// Un brief completo con su payload.
[$codigo] = puente('{"accion":"guardar","fecha":"2026-01-10","periodo":"noche","estado":"completo",'
    . '"resumen":"Resumen","datos_json":{"hechos":{"a":1}},"fuentes_json":[{"nombre":"base_local","estado":"ok","detalle":"x"}]}', $base, $raiz);
igual(0, $codigo, 'el alta del brief completo funciona');

$antes = $pdo->query('SELECT * FROM briefings ORDER BY id')->fetchAll();

// Una finalización rechazada no debe reescribir el brief guardado.
[$codigo3, , $stderr3] = puente('{"accion":"finalizar","id":1,"estado":"parcial",'
    . '"datos_json":{"hechos":{"nuevo":true}}}', $base, $raiz);
igual(1, $codigo3, 'finalizar parcial sin resumen se rechaza con salida 1');
igual('Un brief parcial necesita un resumen.', json_decode($stderr3, true)['error'] ?? null,
    'el error del rechazo es explícito');

$despues = $pdo->query('SELECT * FROM briefings ORDER BY id')->fetchAll();
igual($antes, $despues, 'una solicitud rechazada deja el brief byte-idéntico');

// Un brief final siempre con finalizada, y uno no final sin ella.
$pdo->exec("UPDATE briefings SET estado='en_curso', finalizada=NULL WHERE id=1");
[$codigo4] = puente('{"accion":"finalizar","id":1,"estado":"completo","resumen":"Otra vez"}', $base, $raiz);
igual(0, $codigo4, 'el reintento completo se acepta');
$fila = $pdo->query('SELECT estado, finalizada FROM briefings WHERE id=1')->fetch();
igual('completo', $fila['estado'], 'el estado final queda guardado');
igual(true, $fila['finalizada'] !== null, 'un brief final tiene finalizada');

unlink($base); rmdir($dir);

if ($fallos === 0) { echo "OK: {$total} comprobaciones\n"; exit(0); }
echo "FALLARON {$fallos} de {$total} comprobaciones\n"; exit(1);
