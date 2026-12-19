<?php
/**
 * tests/prueba_recordatorios.php
 * Pruebas de los recordatorios con fecha (DEC-008).
 *
 * Uso: php tests/prueba_recordatorios.php
 *
 * Trabaja sobre una base temporal creada desde database/schema.sql, nunca
 * sobre database/gestor_postulaciones.sqlite. Todas las funciones probadas
 * aceptan un PDO explícito justamente para esto.
 */

require_once __DIR__ . '/../app/recordatorio.php';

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

// ─── Base temporal desde el esquema real ────────────────────────────────
$ruta = sys_get_temp_dir() . '/prueba_recordatorios_' . getmypid() . '.sqlite';
@unlink($ruta);

$pdo = new PDO('sqlite:' . $ruta);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec(file_get_contents(__DIR__ . '/../database/schema.sql'));

$hoy = date('Y-m-d');
$ayer = date('Y-m-d', strtotime('-1 day'));
$en3 = date('Y-m-d', strtotime('+3 days'));
$en30 = date('Y-m-d', strtotime('+30 days'));
$en60 = date('Y-m-d', strtotime('+60 days')); // Relativa: con una fecha fija la prueba caducaba.

// ─── Aritmética de fechas ───────────────────────────────────────────────
igual(0, dias_hasta_recordatorio($hoy, $hoy), 'hoy son 0 días');
igual(1, dias_hasta_recordatorio(date('Y-m-d', strtotime('+1 day')), $hoy), 'mañana es 1 día');
igual(-1, dias_hasta_recordatorio($ayer, $hoy), 'ayer es -1 día');

// ─── Estado calculado ───────────────────────────────────────────────────
igual('hecho', estado_recordatorio(['fecha' => $ayer, 'hecho' => 1], $hoy), 'hecho manda aunque la fecha pasó');
igual('vencido', estado_recordatorio(['fecha' => $ayer, 'hecho' => 0], $hoy), 'fecha pasada sin marcar = vencido');
igual('hoy', estado_recordatorio(['fecha' => $hoy, 'hecho' => 0], $hoy), 'fecha de hoy = hoy');
igual('proximo', estado_recordatorio(['fecha' => $en3, 'hecho' => 0], $hoy), '+3 días = proximo');
igual('pendiente', estado_recordatorio(['fecha' => $en30, 'hecho' => 0], $hoy), '+30 días = pendiente');

// ─── Validación ─────────────────────────────────────────────────────────
lanza_excepcion(fn() => crear_recordatorio(['fecha' => $hoy], $pdo), 'título vacío se rechaza');
lanza_excepcion(fn() => crear_recordatorio(['titulo' => 'X', 'fecha' => ''], $pdo), 'fecha vacía se rechaza');
lanza_excepcion(fn() => crear_recordatorio(['titulo' => 'X', 'fecha' => '31/02/2026'], $pdo), 'fecha imposible se rechaza');
igual('2026-12-07', normalizar_fecha_recordatorio('07/12/2026'), 'd/m/Y se normaliza a Y-m-d');
igual('2026-12-07', normalizar_fecha_recordatorio('2026-12-07'), 'Y-m-d se conserva');

// ─── Alta y lectura ─────────────────────────────────────────────────────
$id = crear_recordatorio([
    'titulo'   => 'Postular a 095-OGRH-2026',
    'entidad'  => 'MININTER',
    'puesto'   => 'Operador (A) de Atención',
    'url'      => 'https://aplicaciones.mininter.gob.pe/sisconvir/inicio',
    'fecha'    => date('d/m/Y', strtotime($en60)),
    'notas'    => 'Entrar temprano: abre y cierra el mismo día.',
], $pdo);

cierto($id > 0, 'crear_recordatorio devuelve un id');
$guardado = obtener_recordatorio_por_id($id, $pdo);
igual('Postular a 095-OGRH-2026', $guardado['titulo'], 'el título se guardó');
igual($en60, $guardado['fecha'], 'la fecha se guardó normalizada');
igual(0, (int) $guardado['hecho'], 'nace pendiente');
igual(null, $guardado['postulacion_id'], 'sin vínculo nace en null');

// ─── Próximos: vencidos + horizonte, no lo lejano ───────────────────────
crear_recordatorio(['titulo' => 'Vencido sin marcar', 'fecha' => $ayer], $pdo);
crear_recordatorio(['titulo' => 'Dentro de 3 días', 'fecha' => $en3], $pdo);
$lejano = crear_recordatorio(['titulo' => 'Lejano', 'fecha' => $en30], $pdo);

$proximos = obtener_recordatorios_proximos(RECORDATORIO_HORIZONTE_DIAS, $pdo);
$titulos = array_column($proximos, 'titulo');
cierto(in_array('Vencido sin marcar', $titulos, true), 'el vencido aparece en próximos');
cierto(in_array('Dentro de 3 días', $titulos, true), 'el de +3 días aparece en próximos');
cierto(!in_array('Lejano', $titulos, true), 'el de +30 días no aparece en próximos');
cierto(!in_array('Postular a 095-OGRH-2026', $titulos, true), 'el de +60 días está fuera del horizonte');
igual(2, contar_recordatorios_atencion($pdo), 'la cuenta de atención son el vencido y el de +3 días');

// ─── Marcar cumplido lo saca del aviso ──────────────────────────────────
marcar_recordatorio($lejano, true, $pdo);
igual(1, (int) obtener_recordatorio_por_id($lejano, $pdo)['hecho'], 'marcar deja hecho = 1');
marcar_recordatorio($lejano, false, $pdo);
igual(0, (int) obtener_recordatorio_por_id($lejano, $pdo)['hecho'], 'reabrir deja hecho = 0');

$idVencido = (int) $pdo->query("SELECT id FROM recordatorios WHERE titulo = 'Vencido sin marcar'")->fetchColumn();
marcar_recordatorio($idVencido, true, $pdo);
igual(1, contar_recordatorios_atencion($pdo), 'un vencido marcado deja de contar para el aviso');

// ─── Toma de pantalla: qué dispara el aviso gigante ─────────────────────
$idHoy = crear_recordatorio(['titulo' => 'Es hoy', 'fecha' => $hoy], $pdo);
marcar_recordatorio($idVencido, false, $pdo); // el vencido vuelve a estar pendiente

$toma = recordatorios_para_toma($pdo);
igual(2, count($toma), 'la toma incluye el vencido y el de hoy, no los futuros');
igual('Vencido sin marcar', $toma[0]['titulo'] ?? null, 'la toma ordena el más viejo primero');

marcar_recordatorio($idVencido, true, $pdo);
igual(1, count(recordatorios_para_toma($pdo)), 'sin el vencido queda sólo el de hoy');

marcar_recordatorio($idHoy, true, $pdo);
igual(0, count(recordatorios_para_toma($pdo)), 'marcar el de hoy apaga la toma');

// ─── Cancelar: deja de avisar sin contar como cumplido (DEC-036) ────────
$idCancelar = crear_recordatorio(['titulo' => 'Para cancelar', 'fecha' => $ayer], $pdo);
lanza_excepcion(fn() => cancelar_recordatorio($idCancelar, 'otro', $pdo), 'motivo fuera de catálogo se rechaza');
igual(1, count(recordatorios_para_toma($pdo)), 'un motivo inválido no cierra nada');
cancelar_recordatorio($idCancelar, 'plazo_vencido', $pdo);
$cancelado = obtener_recordatorio_por_id($idCancelar, $pdo);
igual('cancelado', estado_recordatorio($cancelado, $hoy), 'cancelado no es hecho ni vencido');
igual('Cancelado', texto_dias_recordatorio($cancelado, $hoy), 'el texto dice Cancelado');
igual(0, count(recordatorios_para_toma($pdo)), 'cancelar apaga la toma');
cierto(!in_array($idCancelar, array_map('intval', array_column(obtener_recordatorios(false, $pdo), 'id')), true), 'cancelado sale de los pendientes');
lanza_excepcion(fn() => cancelar_recordatorio($idCancelar, 'no_sigo', $pdo), 'cancelar dos veces falla');
lanza_excepcion(fn() => cancelar_recordatorio(999999, 'no_sigo', $pdo), 'cancelar un id inexistente falla');
marcar_recordatorio($idCancelar, false, $pdo);
igual('vencido', estado_recordatorio(obtener_recordatorio_por_id($idCancelar, $pdo), $hoy), 'reabrir borra el motivo y vuelve a avisar');
cancelar_recordatorio($idCancelar, 'no_sigo', $pdo);
lanza_error_bd(fn() => $pdo->exec("UPDATE recordatorios SET motivo_cancelacion = 'otro' WHERE id = {$idCancelar}"), 'la base rechaza otros motivos');

// ─── Actualizar ─────────────────────────────────────────────────────────
actualizar_recordatorio($id, ['titulo' => 'Postular a 107-OGRH-2026', 'fecha' => '2026-12-14'], $pdo);
$editado = obtener_recordatorio_por_id($id, $pdo);
igual('Postular a 107-OGRH-2026', $editado['titulo'], 'actualizar cambia el título');
igual('2026-12-14', $editado['fecha'], 'actualizar cambia la fecha');
lanza_excepcion(fn() => actualizar_recordatorio(999999, ['titulo' => 'X', 'fecha' => $hoy], $pdo), 'actualizar un id inexistente falla');

// ─── CHECK de la base ───────────────────────────────────────────────────
lanza_error_bd(function () use ($pdo) {
    $pdo->exec("INSERT INTO recordatorios (titulo, fecha, hecho) VALUES ('Check', '2026-12-01', 2)");
}, 'hecho sólo admite 0 o 1');

// ─── ON DELETE SET NULL: el recordatorio sobrevive a la postulación ─────
$pdo->exec("
    INSERT INTO postulaciones (empresa, puesto, plataforma, fecha_postulacion, fecha_ultima_actualizacion, estado)
    VALUES ('Entidad de prueba', 'Puesto de prueba', 'Portal de prueba', '2026-11-27 10:00', '2026-11-27 10:00', 'Postulado')
");
$postulacionId = (int) $pdo->lastInsertId();
$idVinculado = crear_recordatorio([
    'titulo'         => 'Con postulación vinculada',
    'fecha'          => $en3,
    'postulacion_id' => $postulacionId,
], $pdo);
igual($postulacionId, (int) obtener_recordatorio_por_id($idVinculado, $pdo)['postulacion_id'], 'el vínculo se guarda');

$pdo->exec("DELETE FROM postulaciones WHERE id = {$postulacionId}");
$trasBorrar = obtener_recordatorio_por_id($idVinculado, $pdo);
cierto($trasBorrar !== null, 'el recordatorio sobrevive al borrado de la postulación');
igual(null, $trasBorrar['postulacion_id'], 'el vínculo queda en null');

// ─── Eliminar ───────────────────────────────────────────────────────────
eliminar_recordatorio($idVinculado, $pdo);
igual(null, obtener_recordatorio_por_id($idVinculado, $pdo), 'eliminar borra el registro');
lanza_excepcion(fn() => eliminar_recordatorio($idVinculado, $pdo), 'eliminar dos veces falla');

// ─── Cierre ─────────────────────────────────────────────────────────────
$pdo = null;
@unlink($ruta);

if ($fallos === 0) {
    echo "OK: {$total} comprobaciones\n";
    exit(0);
}

echo "FALLARON {$fallos} de {$total} comprobaciones\n";
exit(1);
