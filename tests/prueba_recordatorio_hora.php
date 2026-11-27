<?php
/**
 * tests/prueba_recordatorio_hora.php
 * Comprueba la hora opcional de los recordatorios (DEC-009).
 *
 * Ejecución: php tests/prueba_recordatorio_hora.php
 *
 * Cubre:
 * - Normalización de la hora que llega del formulario: HH:MM válida, vacía
 *   (todo el día) y formatos inválidos rechazados.
 * - Persistencia del campo `hora` al crear y al actualizar.
 * - Orden del mismo día: primero los que tienen hora (ascendente) y después
 *   los de todo el día.
 * - Texto del tiempo restante: agrega la hora cuando existe.
 * - Esquema nuevo con la columna y migración idempotente sobre una copia
 *   temporal de la base, nunca sobre la base real.
 */

require_once __DIR__ . '/../app/recordatorio.php';

$fallos = 0;
$total = 0;

/**
 * Compara el valor obtenido con el esperado y acumula el resultado.
 */
function igual(string $etiqueta, $esperado, $obtenido): void
{
    global $fallos, $total;
    $total++;

    if ($esperado === $obtenido) {
        return;
    }

    $fallos++;
    echo "FALLA {$etiqueta}: esperado=" . var_export($esperado, true)
        . " obtenido=" . var_export($obtenido, true) . "\n";
}

/**
 * Comprueba que una función lance InvalidArgumentException.
 */
function lanza_excepcion(string $etiqueta, callable $fn): void
{
    global $fallos, $total;
    $total++;

    try {
        $fn();
        $fallos++;
        echo "FALLA {$etiqueta}: no lanzó InvalidArgumentException\n";
    } catch (InvalidArgumentException $e) {
        return;
    } catch (Throwable $e) {
        $fallos++;
        echo "FALLA {$etiqueta}: lanzó " . get_class($e) . "\n";
    }
}

// ─── Normalización de la hora ──────────────────────────────────────────
igual('hora válida', '15:00', normalizar_hora_recordatorio('15:00'));
igual('hora con espacios', '09:05', normalizar_hora_recordatorio(' 09:05 '));
igual('hora vacía es todo el día', null, normalizar_hora_recordatorio(''));
igual('hora nula es todo el día', null, normalizar_hora_recordatorio(null));
lanza_excepcion('hora sin cero inicial', fn() => normalizar_hora_recordatorio('9:30'));
lanza_excepcion('hora 24:00', fn() => normalizar_hora_recordatorio('24:00'));
lanza_excepcion('minutos 60', fn() => normalizar_hora_recordatorio('15:60'));
lanza_excepcion('hora con segundos', fn() => normalizar_hora_recordatorio('15:00:00'));
lanza_excepcion('hora de texto', fn() => normalizar_hora_recordatorio('3 pm'));

// ─── Base temporal desde el esquema real ───────────────────────────────
$ruta = sys_get_temp_dir() . '/prueba_recordatorio_hora_' . getmypid() . '.sqlite';
@unlink($ruta);

$pdo = new PDO('sqlite:' . $ruta);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));

$columnas = $pdo->query('PRAGMA table_info(recordatorios)')->fetchAll(PDO::FETCH_COLUMN, 1);
igual('el esquema nuevo trae la columna hora', true, in_array('hora', $columnas, true));

$hoy = date('Y-m-d');
$en3 = date('Y-m-d', strtotime('+3 days'));

lanza_excepcion('crear con hora inválida', fn() => crear_recordatorio([
    'titulo' => 'Hora mala',
    'fecha'  => '2026-12-20',
    'hora'   => '25:00',
], $pdo));

// ─── Alta y actualización ──────────────────────────────────────────────
$idConHora = crear_recordatorio([
    'titulo' => 'Entrevista Atento - Banco Ripley',
    'fecha'  => $hoy,
    'hora'   => '15:00',
], $pdo);
igual('crear guarda la hora', '15:00', obtener_recordatorio_por_id($idConHora, $pdo)['hora']);

$idTodoElDia = crear_recordatorio([
    'titulo' => 'Entrevista Grupo Expro (HITSS / Claro)',
    'fecha'  => $hoy,
    'hora'   => '',
], $pdo);
igual('crear con hora vacía guarda NULL', null, obtener_recordatorio_por_id($idTodoElDia, $pdo)['hora']);

actualizar_recordatorio($idTodoElDia, [
    'titulo' => 'Entrevista Grupo Expro (HITSS / Claro)',
    'fecha'  => $hoy,
    'hora'   => '08:30',
], $pdo);
igual('actualizar guarda la hora', '08:30', obtener_recordatorio_por_id($idTodoElDia, $pdo)['hora']);

actualizar_recordatorio($idTodoElDia, [
    'titulo' => 'Entrevista Grupo Expro (HITSS / Claro)',
    'fecha'  => $hoy,
    'hora'   => '',
], $pdo);
igual('actualizar a hora vacía la borra', null, obtener_recordatorio_por_id($idTodoElDia, $pdo)['hora']);

// ─── Orden del mismo día: con hora primero, todo el día después ────────
crear_recordatorio(['titulo' => 'Sin hora hoy', 'fecha' => $hoy, 'hora' => ''], $pdo);
crear_recordatorio(['titulo' => 'A las 15:00 hoy', 'fecha' => $hoy, 'hora' => '15:00'], $pdo);
crear_recordatorio(['titulo' => 'A las 09:00 hoy', 'fecha' => $hoy, 'hora' => '09:00'], $pdo);

$delDia = array_values(array_filter(
    obtener_recordatorios(false, $pdo),
    fn($r) => $r['fecha'] === $hoy
));
igual(
    'orden del día en el listado',
    [
        'A las 09:00 hoy',
        'Entrevista Atento - Banco Ripley',
        'A las 15:00 hoy',
        'Entrevista Grupo Expro (HITSS / Claro)',
        'Sin hora hoy',
    ],
    array_column($delDia, 'titulo')
);

$proximosDelDia = array_values(array_filter(
    obtener_recordatorios_proximos(RECORDATORIO_HORIZONTE_DIAS, $pdo),
    fn($r) => $r['fecha'] === $hoy
));
igual(
    'orden del día en próximos',
    [
        'A las 09:00 hoy',
        'Entrevista Atento - Banco Ripley',
        'A las 15:00 hoy',
        'Entrevista Grupo Expro (HITSS / Claro)',
        'Sin hora hoy',
    ],
    array_column($proximosDelDia, 'titulo')
);

// ─── Texto del tiempo restante ─────────────────────────────────────────
igual('texto hoy con hora', 'Hoy · 15:00', texto_dias_recordatorio(
    ['fecha' => $hoy, 'hora' => '15:00', 'hecho' => 0], $hoy
));
igual('texto hoy sin hora', 'Hoy', texto_dias_recordatorio(
    ['fecha' => $hoy, 'hora' => null, 'hecho' => 0], $hoy
));
igual('texto en 3 días con hora', 'En 3 días · 09:00', texto_dias_recordatorio(
    ['fecha' => $en3, 'hora' => '09:00', 'hecho' => 0], $hoy
));
igual('texto vencido con hora', 'Venció hace 2 día(s) · 08:30', texto_dias_recordatorio(
    ['fecha' => date('Y-m-d', strtotime('-2 days')), 'hora' => '08:30', 'hecho' => 0], $hoy
));

$pdo = null;
@unlink($ruta);

// ─── Migración idempotente, siempre sobre una copia temporal ───────────
$carpeta = sys_get_temp_dir() . '/prueba_migracion_hora_recordatorio_' . getmypid();
@mkdir($carpeta . '/app', 0777, true);
@mkdir($carpeta . '/database', 0777, true);

copy(__DIR__ . '/../app/config.php', $carpeta . '/app/config.php');
copy(__DIR__ . '/../database/migrar_hora_recordatorio.php', $carpeta . '/database/migrar_hora_recordatorio.php');

// Base "anterior": la tabla sin la columna hora.
$rutaVieja = $carpeta . '/database/gestor_postulaciones.sqlite';
$vieja = new PDO('sqlite:' . $rutaVieja);
$vieja->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$vieja->exec('
    CREATE TABLE recordatorios (
        id              INTEGER PRIMARY KEY AUTOINCREMENT,
        titulo          TEXT    NOT NULL,
        entidad         TEXT,
        puesto          TEXT,
        url             TEXT,
        fecha           TEXT    NOT NULL,
        postulacion_id  INTEGER,
        notas           TEXT,
        hecho           INTEGER NOT NULL DEFAULT 0 CHECK (hecho IN (0, 1))
    )
');
$vieja->exec("INSERT INTO recordatorios (titulo, fecha) VALUES ('Recordatorio anterior', '2026-12-07')");
$vieja = null;

$ejecutar = fn(): string => (string) shell_exec(
    'php ' . escapeshellarg($carpeta . '/database/migrar_hora_recordatorio.php') . ' 2>&1'
);

$hash_antes_estado = md5_file($rutaVieja);
$estado = (string) shell_exec(
    'php ' . escapeshellarg($carpeta . '/database/migrar_hora_recordatorio.php') . ' --estado 2>&1'
);
$hash_estado = md5_file($rutaVieja);
igual('--estado sólo diagnostica', 1, preg_match('/falta la columna/i', $estado));
$primera = $ejecutar();
$hash_primera = md5_file($rutaVieja);
igual('--estado no modifica el archivo', $hash_antes_estado, $hash_estado);

$migrada = new PDO('sqlite:' . $rutaVieja);
$migrada->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$columnas = $migrada->query('PRAGMA table_info(recordatorios)')->fetchAll(PDO::FETCH_COLUMN, 1);
$horaVieja = $migrada->query('SELECT hora FROM recordatorios')->fetchColumn();
$migrada = null;

$segunda = $ejecutar();
$hash_segunda = md5_file($rutaVieja);

igual('la primera migración agrega la hora', true, in_array('hora', $columnas, true));
igual('la primera migración lo informa', 1, preg_match('/hora.*agregada/i', $primera));
igual('el registro anterior queda sin hora', null, $horaVieja);
igual('la segunda migración informa que ya existe', 1, preg_match('/ya existe/i', $segunda));
igual('la segunda migración no cambia el archivo', $hash_primera, $hash_segunda);

array_map('unlink', glob($carpeta . '/{app,database}/*', GLOB_BRACE));
@rmdir($carpeta . '/app');
@rmdir($carpeta . '/database');
@rmdir($carpeta);

if ($fallos === 0) {
    echo "OK: {$total} comprobaciones\n";
    exit(0);
}

echo "FALLOS: {$fallos} de {$total}\n";
exit(1);
