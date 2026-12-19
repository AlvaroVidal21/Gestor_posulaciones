<?php
/**
 * tests/prueba_about_puente.php
 * Pruebas del puente scripts/guardar_about.php (T2 de
 * odd/tasks/about-empresas.md; S4, S6, S7).
 *
 * Uso: php tests/prueba_about_puente.php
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

$dir = sys_get_temp_dir() . '/about-puente-' . bin2hex(random_bytes(4));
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
    VALUES (1, 'Banco de Crédito', 'Analista de riesgos', 'LinkedIn',
            'https://example.com/oferta', '2026-11-01 09:00',
            '2026-11-20 10:30', 'Postulado', 'Ideal', 'Dos entrevistas.')
");

/** Ejecuta el puente con la base temporal y devuelve [codigo, stdout, stderr]. */
function puente(string $solicitud, string $base, string $raiz): array {
    $proceso = proc_open(
        [PHP_BINARY, $raiz . '/scripts/guardar_about.php'],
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

function contar_abouts_puente(PDO $pdo): int {
    return (int) $pdo->query('SELECT COUNT(*) FROM empresas_about')->fetchColumn();
}

// ─── crear ──────────────────────────────────────────────────────────────
[$codigo, $stdout, $stderr] = puente(
    '{"accion":"crear","postulacion_id":1,"empresa":"Banco de Crédito",'
    . '"puesto":"Analista de riesgos","prioridad":"Ideal","modelo":"opencode-go/deepseek-v4.1-flash"}',
    $base,
    $raiz
);
igual(0, $codigo, 'crear responde con salida 0');
igual('{"ok":true,"id":1}', trim($stdout), 'crear devuelve el id en stdout');
igual('', trim($stderr), 'crear no escribe en stderr');

$fila = $pdo->query('SELECT * FROM empresas_about WHERE id = 1')->fetch();
igual('banco de crédito', $fila['empresa_clave'], 'crear guarda la clave normalizada');
igual('empresa_puesto', $fila['alcance'], 'crear deriva el alcance');
igual('profunda', $fila['profundidad'], 'crear deriva la profundidad');
igual('en_curso', $fila['estado'], 'crear deja el about en curso');
igual(1, (int) $fila['version'], 'crear arranca en la versión 1');
igual('opencode-go/deepseek-v4.1-flash', $fila['modelo'], 'crear guarda el modelo');

// About general (sin puesto) y versión nueva del mismo puesto.
[$codigo, $stdout] = puente('{"accion":"crear","empresa":"Banco de Crédito","prioridad":"Ideal"}', $base, $raiz);
igual(0, $codigo, 'crear sin puesto se acepta');
igual(2, (int) json_decode($stdout, true)['id'], 'crear sin puesto devuelve el id nuevo');
$general = $pdo->query('SELECT * FROM empresas_about WHERE id = 2')->fetch();
igual('', $general['puesto'], 'el about general guarda puesto vacío');
igual('empresa', $general['alcance'], 'el about general tiene alcance empresa');
igual(null, $general['postulacion_id'], 'el about puede no tener postulación');

[$codigo, $stdout] = puente(
    '{"accion":"crear","empresa":"Banco de Crédito","puesto":"Analista de riesgos","prioridad":"Alta"}',
    $base,
    $raiz
);
igual(0, $codigo, 'crear la segunda versión del puesto se acepta');
$segunda = $pdo->query('SELECT * FROM empresas_about WHERE id = 3')->fetch();
igual(2, (int) $segunda['version'], 'la segunda generación del puesto es versión 2');
igual('rapida', $segunda['profundidad'], 'Alta deriva profundidad rápida');

// ─── errores de crear ───────────────────────────────────────────────────
$filasAntes = contar_abouts_puente($pdo);

[$codigo, $stdout, $stderr] = puente('{"accion":"crear","empresa":"Interbank","prioridad":"Media"}', $base, $raiz);
igual(1, $codigo, 'crear con prioridad Media se rechaza con salida 1');
igual('', trim($stdout), 'un rechazo no escribe en stdout');
igual('El about sólo se genera para prioridades Alta o Ideal.', json_decode($stderr, true)['error'] ?? null, 'el rechazo explica la prioridad');
igual(false, json_decode($stderr, true)['ok'], 'el error trae ok=false');

[$codigo, , $stderr] = puente('{"accion":"crear","empresa":"   ","prioridad":"Alta"}', $base, $raiz);
igual(1, $codigo, 'crear con empresa vacía se rechaza');
igual('La empresa del about no puede estar vacía.', json_decode($stderr, true)['error'] ?? null, 'el rechazo explica la empresa vacía');

[$codigo, , $stderr] = puente('{"accion":"crear","postulacion_id":999,"empresa":"Interbank","prioridad":"Alta"}', $base, $raiz);
igual(1, $codigo, 'crear con postulación inexistente se rechaza');
igual('La postulación indicada no existe.', json_decode($stderr, true)['error'] ?? null, 'el rechazo explica la postulación');

igual($filasAntes, contar_abouts_puente($pdo), 'las solicitudes rechazadas no dejan filas');

// ─── solicitudes inválidas ──────────────────────────────────────────────
[$codigo, $stdout, $stderr] = puente('{esto no es json}', $base, $raiz);
igual(1, $codigo, 'un JSON mal formado se rechaza con salida 1');
igual('La solicitud no es JSON válido.', json_decode($stderr, true)['error'] ?? null, 'el rechazo explica el JSON');
igual('', trim($stdout), 'un JSON mal formado no escribe en stdout');

[$codigo, , $stderr] = puente('[1,2,3]', $base, $raiz);
igual(1, $codigo, 'una lista JSON se rechaza');
igual('La solicitud debe ser un objeto JSON.', json_decode($stderr, true)['error'] ?? null, 'el rechazo pide un objeto JSON');

[$codigo, , $stderr] = puente('{"accion":"inventada"}', $base, $raiz);
igual(1, $codigo, 'una acción desconocida se rechaza');
igual('La acción del about no es válida.', json_decode($stderr, true)['error'] ?? null, 'el rechazo explica la acción');

[$codigo, , $stderr] = puente('{"id":1}', $base, $raiz);
igual(1, $codigo, 'sin acción se rechaza');
igual('La solicitud necesita una acción válida.', json_decode($stderr, true)['error'] ?? null, 'el rechazo pide una acción');

// ─── en_curso ───────────────────────────────────────────────────────────
// Primero se cierra el about 3 para comprobar que en_curso limpia el cierre.
[$codigo] = puente('{"accion":"finalizar","id":3,"estado":"completo","contenido_md":"## Resumen"}', $base, $raiz);
igual(0, $codigo, 'finalizar completo se acepta');
igual('completo', $pdo->query('SELECT estado FROM empresas_about WHERE id = 3')->fetchColumn(), 'el about 3 queda completo');

[$codigo, $stdout] = puente('{"accion":"en_curso","id":3}', $base, $raiz);
igual(0, $codigo, 'en_curso responde con salida 0');
igual('{"ok":true,"id":3}', trim($stdout), 'en_curso confirma el id');
$reabierto = $pdo->query('SELECT * FROM empresas_about WHERE id = 3')->fetch();
igual('en_curso', $reabierto['estado'], 'en_curso devuelve el about a en curso');
igual(null, $reabierto['finalizada'], 'en_curso limpia finalizada');
igual(null, $reabierto['error'], 'en_curso limpia el error');
igual('## Resumen', $reabierto['contenido_md'], 'en_curso conserva el contenido anterior');

foreach (['{"accion":"en_curso"}', '{"accion":"en_curso","id":"abc"}', '{"accion":"en_curso","id":0}', '{"accion":"en_curso","id":-2}'] as $solicitud) {
    [$codigo, , $stderr] = puente($solicitud, $base, $raiz);
    igual(1, $codigo, 'en_curso con id inválido se rechaza: ' . $solicitud);
    igual('La solicitud necesita un id de about válido.', json_decode($stderr, true)['error'] ?? null, 'el rechazo explica el id: ' . $solicitud);
}

[$codigo, , $stderr] = puente('{"accion":"en_curso","id":999}', $base, $raiz);
igual(1, $codigo, 'en_curso de un id inexistente se rechaza');
igual('El about indicado no existe.', json_decode($stderr, true)['error'] ?? null, 'el rechazo explica el id inexistente');

igual(
    3,
    contar_abouts_puente($pdo),
    'pasar a en_curso no crea filas nuevas'
);

// ─── finalizar ──────────────────────────────────────────────────────────
[$codigo, $stdout] = puente(
    '{"accion":"finalizar","id":1,"estado":"completo",'
    . '"contenido_md":"## Resumen\n\nBanca con foco en riesgos.",'
    . '"datos_json":{"sector":"Banca"},"fuentes_json":[{"titulo":"Memoria","url":"https://example.com/m"}],'
    . '"modelo":"opencode-go/deepseek-v4.1-flash"}',
    $base,
    $raiz
);
igual(0, $codigo, 'finalizar completo responde con salida 0');
igual('{"ok":true,"id":1}', trim($stdout), 'finalizar confirma el id');
$cerrado = $pdo->query('SELECT * FROM empresas_about WHERE id = 1')->fetch();
igual('completo', $cerrado['estado'], 'finalizar guarda el estado completo');
igual("## Resumen\n\nBanca con foco en riesgos.", $cerrado['contenido_md'], 'finalizar guarda el contenido markdown');
igual('{"sector":"Banca"}', $cerrado['datos_json'], 'finalizar acepta datos_json como arreglo');
igual('[{"titulo":"Memoria","url":"https://example.com/m"}]', $cerrado['fuentes_json'], 'finalizar guarda las fuentes');
igual('opencode-go/deepseek-v4.1-flash', $cerrado['modelo'], 'finalizar guarda el modelo');
igual(true, $cerrado['finalizada'] !== null, 'finalizar sella finalizada');

// La variante `datos`/`fuentes` también se acepta.
[$codigo] = puente(
    '{"accion":"finalizar","id":1,"estado":"parcial","contenido_md":"## Parcial",'
    . '"datos":{"origen":"base_local"},"fuentes":[{"titulo":"base_local"}],"error":"Sin web."}',
    $base,
    $raiz
);
igual(0, $codigo, 'finalizar parcial con datos y fuentes se acepta');
$parcial = $pdo->query('SELECT * FROM empresas_about WHERE id = 1')->fetch();
igual('parcial', $parcial['estado'], 'finalizar guarda el estado parcial');
igual('{"origen":"base_local"}', $parcial['datos_json'], 'la variante datos se guarda como datos_json');
igual('[{"titulo":"base_local"}]', $parcial['fuentes_json'], 'la variante fuentes se guarda como fuentes_json');
igual('Sin web.', $parcial['error'], 'el cierre parcial guarda el motivo');

// Errores de finalizar, sobre un about sin contenido previo.
[$codigo, $stdout] = puente(
    '{"accion":"crear","empresa":"Interbank","puesto":"Practicante de datos","prioridad":"Alta"}',
    $base,
    $raiz
);
igual(0, $codigo, 'crear el about para las pruebas de rechazo funciona');
$idRechazos = (int) json_decode($stdout, true)['id'];
$estadoAntes = $pdo->query('SELECT * FROM empresas_about WHERE id = ' . $idRechazos)->fetch();

[$codigo, , $stderr] = puente('{"accion":"finalizar","id":' . $idRechazos . ',"estado":"parcial","datos_json":{"a":1}}', $base, $raiz);
igual(1, $codigo, 'finalizar parcial sin contenido se rechaza');
igual('Un about parcial necesita contenido.', json_decode($stderr, true)['error'] ?? null, 'el rechazo explica el contenido faltante');

[$codigo, , $stderr] = puente('{"accion":"finalizar","id":' . $idRechazos . ',"estado":"completo"}', $base, $raiz);
igual(1, $codigo, 'finalizar completo sin contenido se rechaza');
igual('Un about completo necesita contenido.', json_decode($stderr, true)['error'] ?? null, 'el rechazo explica el contenido faltante');

[$codigo, , $stderr] = puente('{"accion":"finalizar","id":' . $idRechazos . ',"estado":"error"}', $base, $raiz);
igual(1, $codigo, 'finalizar error sin motivo se rechaza');
igual('Un about en error necesita un mensaje de error.', json_decode($stderr, true)['error'] ?? null, 'el rechazo explica el motivo faltante');

[$codigo, , $stderr] = puente('{"accion":"finalizar","id":' . $idRechazos . ',"estado":"en_curso"}', $base, $raiz);
igual(1, $codigo, 'finalizar en en_curso se rechaza');
igual(
    'Sólo se puede finalizar un about en estado completo, parcial o error (recibido: en_curso).',
    json_decode($stderr, true)['error'] ?? null,
    'el rechazo explica el estado no final'
);

[$codigo, , $stderr] = puente('{"accion":"finalizar","id":' . $idRechazos . ',"estado":"completo","contenido_md":"x","datos_json":"{roto"}', $base, $raiz);
igual(1, $codigo, 'finalizar con JSON inválido se rechaza');
igual('El campo datos_json del about debe ser un arreglo JSON válido.', json_decode($stderr, true)['error'] ?? null, 'el rechazo explica el JSON inválido');

igual(
    $estadoAntes,
    $pdo->query('SELECT * FROM empresas_about WHERE id = ' . $idRechazos)->fetch(),
    'una finalización rechazada deja la fila byte-idéntica'
);

[$codigo, , $stderr] = puente('{"accion":"finalizar","id":999,"estado":"completo","contenido_md":"x"}', $base, $raiz);
igual(1, $codigo, 'finalizar un id inexistente se rechaza');
igual('El about indicado no existe.', json_decode($stderr, true)['error'] ?? null, 'el rechazo explica el id inexistente');

// Finalizar como error funciona sin contenido.
[$codigo] = puente('{"accion":"finalizar","id":2,"estado":"error","error":"La IA falló."}', $base, $raiz);
igual(0, $codigo, 'finalizar error con motivo se acepta');
$conError = $pdo->query('SELECT * FROM empresas_about WHERE id = 2')->fetch();
igual('error', $conError['estado'], 'el estado de error queda guardado');
igual('La IA falló.', $conError['error'], 'el motivo queda guardado');
igual(null, $conError['contenido_md'], 'un error puede no tener contenido');

// El puente nunca toca la postulación (S6).
$postulacion = $pdo->query('SELECT * FROM postulaciones WHERE id = 1')->fetch();
igual('Postulado', $postulacion['estado'], 'el estado de la postulación no cambia');
igual('Ideal', $postulacion['prioridad'], 'la prioridad de la postulación no cambia');
igual('2026-11-20 10:30', $postulacion['fecha_ultima_actualizacion'], 'la fecha de última actualización no cambia');

$pdo = null;
unlink($base);
rmdir($dir);

if ($fallos === 0) {
    echo "OK: {$total} comprobaciones\n";
    exit(0);
}

echo "FALLARON {$fallos} de {$total} comprobaciones\n";
exit(1);
