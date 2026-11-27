<?php
/**
 * tests/prueba_orden.php
 * Comprueba el orden por importancia del dashboard.
 *
 * Ejecución: php tests/prueba_orden.php
 *
 * Sólo prueba funciones puras (sin base de datos): el orden se calcula al leer.
 */

require_once __DIR__ . '/../app/postulacion.php';

$fallos = 0;
$total = 0;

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
 * Arma una postulación mínima con lo que mira el ordenamiento.
 */
function postulacion(int $id, string $empresa, string $prioridad = 'Normal', string $estado = 'Postulado', string $fecha = '2026-11-20 10:00'): array
{
    return [
        'id' => $id,
        'empresa' => $empresa,
        'prioridad' => $prioridad,
        'estado_real' => $estado,
        'fecha_ultima_actualizacion' => $fecha,
    ];
}

function empresas(array $postulaciones): array
{
    return array_column($postulaciones, 'empresa');
}

// --- Cerradas al final ---
$lista = [
    postulacion(1, 'Cerrada', 'Alta'),
    postulacion(2, 'Abierta', 'Normal'),
];
$situaciones = [1 => ['situacion' => 'cerrado']];
igual('la cerrada pierde contra una abierta de menor prioridad', ['Abierta', 'Cerrada'], empresas(ordenar_por_importancia($lista, $situaciones)));

// --- Rechazada cuenta como cerrada ---
$lista = [
    postulacion(1, 'Rechazada', 'Alta', 'Rechazado'),
    postulacion(2, 'Activa', 'Normal', 'Postulado'),
];
igual('una rechazada va al final', ['Activa', 'Rechazada'], empresas(ordenar_por_importancia($lista)));

// --- Prioridad manual manda entre abiertas ---
$lista = [
    postulacion(1, 'Normal'),
    postulacion(2, 'Media', 'Media'),
    postulacion(3, 'Alta', 'Alta'),
];
igual('Alta, luego Media, luego Normal', ['Alta', 'Media', 'Normal'], empresas(ordenar_por_importancia($lista)));

// --- Con movimiento real antes que sin historial ---
$lista = [
    postulacion(1, 'Sin historial'),
    postulacion(2, 'Negociando'),
    postulacion(3, 'Entrevista'),
];
$situaciones = [
    2 => ['situacion' => 'en_negociacion'],
    3 => ['situacion' => 'entrevista'],
];
igual('negociación, entrevista, sin historial', ['Negociando', 'Entrevista', 'Sin historial'], empresas(ordenar_por_importancia($lista, $situaciones)));

// --- Desempate por fecha más reciente ---
$lista = [
    postulacion(1, 'Vieja', 'Normal', 'Postulado', '2026-11-10 09:00'),
    postulacion(2, 'Reciente', 'Normal', 'Postulado', '2026-11-25 18:30'),
];
igual('la más reciente primero', ['Reciente', 'Vieja'], empresas(ordenar_por_importancia($lista)));

// --- El orden no pierde ni duplica elementos ---
$lista = [
    postulacion(1, 'A', 'Alta'),
    postulacion(2, 'B'),
    postulacion(3, 'C', 'Media', 'Rechazado'),
];
$ordenada = ordenar_por_importancia($lista);
igual('misma cantidad de elementos', 3, count($ordenada));
igual('sin duplicados', 3, count(array_unique(array_column($ordenada, 'empresa'))));

// --- postulacion_cerrada ---
igual('cerrada por historial', true, postulacion_cerrada(['estado_real' => 'Postulado'], 'cerrado'));
igual('cerrada por rechazo', true, postulacion_cerrada(['estado_real' => 'Rechazado'], ''));
igual('abierta en negociación', false, postulacion_cerrada(['estado_real' => 'Postulado'], 'en_negociacion'));
igual('abierta sin historial', false, postulacion_cerrada(['estado_real' => 'Vencido'], ''));

if ($fallos === 0) {
    echo "OK: {$total} comprobaciones\n";
    exit(0);
}

echo "FALLOS: {$fallos} de {$total}\n";
exit(1);
