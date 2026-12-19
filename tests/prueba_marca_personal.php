<?php
/**
 * tests/prueba_marca_personal.php
 * Pruebas de Marca Personal: temas, piezas por red, imágenes, estados,
 * aprendizaje continuo y migración idempotente (DEC-015).
 *
 * Uso: php tests/prueba_marca_personal.php
 *
 * Trabaja únicamente sobre bases temporales, nunca sobre la base real.
 */

require_once __DIR__ . '/../app/marca_personal.php';
require_once __DIR__ . '/../database/migrar_marca_personal.php';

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

$rutas_temporales = [];

function ruta_temporal(string $nombre): string {
    global $rutas_temporales;
    $ruta = sys_get_temp_dir() . '/prueba_marca_' . getmypid() . '_' . $nombre . '.sqlite';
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

// ─── 1. Conteo UTF-8 sin mbstring ───────────────────────────────────────
igual(0, contar_caracteres_utf8(''), 'cadena vacía tiene 0 caracteres');
igual(0, contar_caracteres_utf8(null), 'null tiene 0 caracteres');
igual(10, contar_caracteres_utf8('Prácticas!'), 'tildes cuentan como 1 carácter');
igual(5, contar_caracteres_utf8('año 🙂'), 'ñ y emoji cuentan como 1 carácter cada uno');

// ─── 2. Alta, lectura y actualización de temas ──────────────────────────
$t1 = crear_tema_marca([
    'titulo'       => 'Mi primera semana postulando al privado',
    'storytelling' => 'estado_a_privado',
    'idea'         => 'Hoy noté lo rápido que responden en privado comparado con los plazos CAS.',
    'angulo'       => 'Contar el contraste sin sonar quejoso',
], $pdo);

$tema1 = obtener_tema_marca($t1, $pdo);
cierto($tema1 !== null, 'el tema creado se puede leer');
igual('estado_a_privado', $tema1['storytelling'], 'storytelling guardado');
igual('idea', $tema1['estado'], 'estado por defecto es idea');
cierto_marca_tiempo($tema1['creada'], 'creada tiene formato ISO');
cierto_marca_tiempo($tema1['actualizada'], 'actualizada tiene formato ISO');

$t2 = crear_tema_marca([
    'titulo'       => 'Armando mi gestor de postulaciones en PHP puro',
    'storytelling' => 'transversal',
    'idea'         => '   ',
    'estado'       => 'en_curso',
], $pdo);
$tema2 = obtener_tema_marca($t2, $pdo);
igual(null, $tema2['idea'], 'idea en blanco se guarda como NULL');
igual('transversal', $tema2['storytelling'], 'storytelling transversal aceptado');

$t3 = crear_tema_marca([
    'titulo'       => 'Qué aprendí de 3 entrevistas de prácticas TI',
    'storytelling' => 'practicas',
    'idea'         => 'Preguntan más por cómo resuelves problemas que por frameworks de moda.',
    'estado'       => 'archivado',
], $pdo);

// Orden: en_curso, luego idea, luego archivado
$todos_temas = listar_temas_marca([], $pdo);
igual(3, count($todos_temas), 'hay 3 temas');
igual($t2, (int) $todos_temas[0]['id'], 'en_curso aparece primero');
igual($t1, (int) $todos_temas[1]['id'], 'idea aparece segundo');
igual($t3, (int) $todos_temas[2]['id'], 'archivado aparece al final');

// Filtros de temas
$solo_practicas = listar_temas_marca(['storytelling' => 'practicas'], $pdo);
igual(1, count($solo_practicas), 'filtro storytelling practicas devuelve 1');
igual($t3, (int) $solo_practicas[0]['id'], 'el tema filtrado es el de prácticas');

cierto(actualizar_tema_marca($t1, ['titulo' => 'Contraste entre sector público y privado'], $pdo), 'actualizar tema devuelve true');
igual('Contraste entre sector público y privado', obtener_tema_marca($t1, $pdo)['titulo'], 'título actualizado');
cierto(cambiar_estado_tema_marca($t1, 'en_curso', $pdo), 'cambiar estado tema a en_curso');
igual('en_curso', obtener_tema_marca($t1, $pdo)['estado'], 'estado de tema cambiado');

// Validaciones de temas
lanza_excepcion(fn() => crear_tema_marca(['titulo' => '   '], $pdo), 'rechaza título vacío');
lanza_excepcion(fn() => crear_tema_marca(['titulo' => 'X', 'storytelling' => 'otro'], $pdo), 'rechaza storytelling fuera de catálogo');
lanza_excepcion(fn() => crear_tema_marca(['titulo' => 'X', 'estado' => 'hecho'], $pdo), 'rechaza estado de tema fuera de catálogo');

// CHECK directo en SQLite para temas_marca
lanza_error_bd(
    fn() => $pdo->exec("INSERT INTO temas_marca (titulo, storytelling, estado, creada, actualizada) VALUES ('T', 'invalido', 'idea', '2026-11-28 12:00:00', '2026-11-28 12:00:00')"),
    'CHECK de SQLite bloquea storytelling inválido'
);

// ─── 3. Alta, imágenes, estados y orden de piezas ───────────────────────
$p1 = crear_pieza_marca([
    'tema_id'     => $t1,
    'red'         => 'x',
    'formato'     => 'post',
    'borrador'    => 'Vengo del Estado y esta semana empecé a postular al privado. Lo primero que choca es el ritmo.',
    'imagen_tipo' => 'pinterest',
    'imagen_ref'  => 'https://pinterest.com/pin/123456',
    'notas'       => 'Estética sobria de escritorio nocturno',
], $pdo);

$pieza1 = obtener_pieza_marca($p1, $pdo);
cierto($pieza1 !== null, 'la pieza creada se puede leer con su tema');
igual('x', $pieza1['red'], 'red x guardada');
igual('borrador', $pieza1['estado'], 'estado inicial es borrador');
igual('pinterest', $pieza1['imagen_tipo'], 'imagen_tipo pinterest guardado');
igual('https://pinterest.com/pin/123456', $pieza1['imagen_ref'], 'imagen_ref guardado');
igual(null, $pieza1['publicada_en'], 'borrador no tiene publicada_en');
igual('estado_a_privado', $pieza1['storytelling'], 'join trae storytelling del tema');

$p2 = crear_pieza_marca([
    'tema_id'     => $t1,
    'red'         => 'linkedin',
    'borrador'    => 'Esta semana di el paso de postular al sector privado...',
    'imagen_tipo' => 'captura',
    'imagen_ref'  => 'marca-media/dashboard.png',
    'estado'      => 'aprobado',
], $pdo);

$p3 = crear_pieza_marca([
    'tema_id' => $t2,
    'red'     => 'tiktok',
    'borrador' => 'Gancho 3s: Construí mi propio gestor sin frameworks.',
], $pdo);
igual('guion_video', obtener_pieza_marca($p3, $pdo)['formato'], 'tiktok usa guion_video por defecto');

// Orden de piezas: aprobado primero, luego borrador
$piezas = listar_piezas_marca([], $pdo);
igual($p2, (int) $piezas[0]['id'], 'pieza aprobada aparece primera en la cola');

// Transición aprobado -> publicado -> reabierto a borrador
cierto(cambiar_estado_pieza_marca($p2, 'publicado', 'https://linkedin.com/posts/abc', $pdo), 'marcar pieza como publicada');
$pieza2_pub = obtener_pieza_marca($p2, $pdo);
igual('publicado', $pieza2_pub['estado'], 'estado pasó a publicado');
igual('https://linkedin.com/posts/abc', $pieza2_pub['url_publicada'], 'url_publicada guardada');
cierto_marca_tiempo($pieza2_pub['publicada_en'], 'publicada_en sellada al publicar');

// Reabrir borra publicada_en
cierto(cambiar_estado_pieza_marca($p2, 'borrador', null, $pdo), 'reabrir pieza a borrador');
igual(null, obtener_pieza_marca($p2, $pdo)['publicada_en'], 'al reabrir publicada_en vuelve a NULL');

// Volver a aprobar p1 y publicar p2 para probar resumen y aprendizaje
cambiar_estado_pieza_marca($p1, 'aprobado', null, $pdo);
cambiar_estado_pieza_marca($p2, 'publicado', 'https://linkedin.com/posts/abc', $pdo);

$resumen = resumen_marca_personal($pdo);
igual(2, $resumen['temas_activos'], '2 temas activos (t1 y t2)');
igual(1, $resumen['borradores'], '1 borrador (p3)');
igual(1, $resumen['aprobadas'], '1 aprobada (p1)');
igual(1, $resumen['publicadas'], '1 publicada (p2)');

$validadas = ultimas_piezas_validadas(5, $pdo);
igual(2, count($validadas), 'ultimas_piezas_validadas devuelve solo aprobadas y publicadas');

// ─── 3b. Invariante: aprobado/publicado exigen texto ────────────────────
// La puerta humana no puede aprobar un borrador vacío: si lo permite, la
// pieza entra en la cola de la IA sin nada que publicar.
$p_vacia = crear_pieza_marca(['tema_id' => $t2, 'red' => 'x'], $pdo);
igual(null, obtener_pieza_marca($p_vacia, $pdo)['borrador'], 'pieza sin borrador queda con borrador NULL');

lanza_excepcion(
    fn() => cambiar_estado_pieza_marca($p_vacia, 'aprobado', null, $pdo),
    'rechaza aprobar una pieza sin texto'
);
igual('borrador', obtener_pieza_marca($p_vacia, $pdo)['estado'], 'el estado queda intacto cuando se rechaza la aprobación');

// Borrador con solo espacios se normaliza a NULL y tampoco se aprueba
$p_blanca = crear_pieza_marca(['tema_id' => $t2, 'red' => 'x', 'borrador' => '   '], $pdo);
igual(null, obtener_pieza_marca($p_blanca, $pdo)['borrador'], 'borrador con solo espacios se guarda como NULL');
lanza_excepcion(
    fn() => cambiar_estado_pieza_marca($p_blanca, 'aprobado', null, $pdo),
    'rechaza aprobar una pieza con solo espacios'
);

// Publicar sin texto también se rechaza
lanza_excepcion(
    fn() => cambiar_estado_pieza_marca($p_vacia, 'publicado', 'https://x.com/i/status/1', $pdo),
    'rechaza publicar una pieza sin texto'
);

// Crear directamente como aprobada sin texto tampoco se permite
lanza_excepcion(
    fn() => crear_pieza_marca(['tema_id' => $t2, 'red' => 'x', 'estado' => 'aprobado'], $pdo),
    'rechaza crear una pieza aprobada sin texto'
);

// Vaciar el texto de una pieza ya aprobada tampoco se permite
lanza_excepcion(
    fn() => actualizar_pieza_marca($p1, ['borrador' => ''], $pdo),
    'rechaza vaciar el texto de una pieza aprobada'
);

// Datos heredados: una fila aprobada con cadena vacía (no NULL) no debe
// contaminar las anclas de estilo que lee la IA.
$pdo->exec("INSERT INTO piezas_marca (tema_id, red, formato, borrador, imagen_tipo, estado, creada, actualizada)
            VALUES ({$t2}, 'x', 'post', '', 'ninguna', 'aprobado', '2026-12-07 10:00:00', '2026-12-07 10:00:00')");
$id_vacia_heredada = (int) $pdo->lastInsertId();
$ids_validas = array_map(fn($p) => (int) $p['id'], ultimas_piezas_validadas(20, $pdo));
cierto(!in_array($id_vacia_heredada, $ids_validas, true), 'ultimas_piezas_validadas excluye una pieza aprobada con borrador vacío');

// Validaciones de piezas
lanza_excepcion(fn() => crear_pieza_marca(['tema_id' => 9999, 'red' => 'x'], $pdo), 'rechaza tema_id inexistente');
lanza_excepcion(fn() => crear_pieza_marca(['tema_id' => $t1, 'red' => 'instagram'], $pdo), 'rechaza red fuera de catálogo');
lanza_excepcion(fn() => crear_pieza_marca(['tema_id' => $t1, 'red' => 'x', 'imagen_tipo' => 'stock'], $pdo), 'rechaza imagen_tipo fuera de catálogo');
lanza_excepcion(fn() => cambiar_estado_pieza_marca($p1, 'programado', null, $pdo), 'rechaza estado de pieza inválido');

// CHECK directo en SQLite para piezas_marca
lanza_error_bd(
    fn() => $pdo->exec("INSERT INTO piezas_marca (tema_id, red, formato, imagen_tipo, estado, creada, actualizada) VALUES ({$t1}, 'x', 'post', 'invalido', 'borrador', '2026-11-28 12:00:00', '2026-11-28 12:00:00')"),
    'CHECK de SQLite bloquea imagen_tipo inválido'
);

// Borrado en cascada: borrar tema elimina sus piezas
cierto(eliminar_tema_marca($t1, $pdo), 'eliminar tema devuelve true');
igual(null, obtener_pieza_marca($p1, $pdo), 'ON DELETE CASCADE elimina pieza p1');
igual(null, obtener_pieza_marca($p2, $pdo), 'ON DELETE CASCADE elimina pieza p2');

// ─── 4. Migración idempotente sobre base sin tablas de marca ────────────
$pdo_vieja = pdo_temporal(ruta_temporal('migracion'));
$pdo_vieja->exec('CREATE TABLE postulaciones (id INTEGER PRIMARY KEY AUTOINCREMENT, empresa TEXT NOT NULL)');

$r1 = migrar_marca_personal($pdo_vieja);
igual(true, $r1['temas_creada'], 'primera migración crea temas_marca');
igual(true, $r1['piezas_creada'], 'primera migración crea piezas_marca');

$id_m = crear_tema_marca(['titulo' => 'Prueba migración', 'storytelling' => 'practicas'], $pdo_vieja);

$r2 = migrar_marca_personal($pdo_vieja);
igual(false, $r2['temas_creada'], 'segunda migración es idempotente en temas_marca');
igual(false, $r2['piezas_creada'], 'segunda migración es idempotente en piezas_marca');
cierto(obtener_tema_marca($id_m, $pdo_vieja) !== null, 'la segunda migración preserva los datos');

// Limpieza de archivos temporales
foreach ($rutas_temporales as $ruta) {
    @unlink($ruta);
}

echo "prueba_marca_personal: {$total} comprobaciones, {$fallos} fallos.\n";
exit($fallos === 0 ? 0 : 1);
