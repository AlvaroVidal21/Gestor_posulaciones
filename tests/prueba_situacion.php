<?php
/**
 * tests/prueba_situacion.php
 * Comprueba la situación de respuesta calculada desde los seguimientos (DEC-009).
 *
 * Ejecución: php tests/prueba_situacion.php
 *
 * Sólo prueba la función pura `resolver_situacion()`: no toca la base de datos.
 * La vinculación por nombre de empresa se verifica aparte en la aplicación,
 * porque depende de los datos guardados.
 */

require_once __DIR__ . '/../app/seguimiento.php';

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
 * Arma un seguimiento mínimo con lo que mira resolver_situacion().
 */
function seguimiento(string $tipo, string $resultado, string $fecha = '2026-11-26 10:00:00'): array
{
    return ['tipo' => $tipo, 'resultado' => $resultado, 'fecha' => $fecha];
}

function situacion(array $entradas): ?array
{
    $resuelta = resolver_situacion($entradas);
    return $resuelta === null ? null : [$resuelta['situacion'], $resuelta['etiqueta']];
}

// --- Sin historial ---
igual('sin seguimientos', null, situacion([]));

// --- Un solo movimiento ---
igual('contacto sin respuesta', ['sin_respuesta', 'Sin respuesta'], situacion([seguimiento('contacto', 'sin_respuesta')]));
igual('contacto pendiente', ['sin_respuesta', 'Sin respuesta'], situacion([seguimiento('contacto', 'pendiente')]));
igual('contacto interesado', ['respondio', 'Respondió'], situacion([seguimiento('contacto', 'interesado')]));
igual('entrevista pendiente', ['entrevista', 'Entrevista'], situacion([seguimiento('entrevista', 'pendiente')]));
igual('condiciones', ['en_negociacion', 'En negociación'], situacion([seguimiento('condiciones', 'interesado')]));
igual('oferta', ['en_negociacion', 'En negociación'], situacion([seguimiento('oferta', 'interesado')]));
igual('cierre descartado', ['cerrado', 'Cerrado'], situacion([seguimiento('cierre', 'descartado')]));
igual('aceptado sin cierre', ['cerrado', 'Cerrado'], situacion([seguimiento('oferta', 'aceptado')]));

// --- Manda el último movimiento ---
igual(
    'de negociación a cierre',
    ['cerrado', 'Cerrado'],
    situacion([
        seguimiento('contacto', 'interesado', '2026-11-20 09:00:00'),
        seguimiento('oferta', 'interesado', '2026-11-22 09:00:00'),
        seguimiento('cierre', 'descartado', '2026-11-25 09:00:00'),
    ])
);
igual(
    'de sin respuesta a entrevista',
    ['entrevista', 'Entrevista'],
    situacion([
        seguimiento('contacto', 'sin_respuesta', '2026-11-20 09:00:00'),
        seguimiento('entrevista', 'pendiente', '2026-11-24 09:00:00'),
    ])
);
igual(
    'de entrevista a condiciones',
    ['en_negociacion', 'En negociación'],
    situacion([
        seguimiento('entrevista', 'interesado', '2026-11-20 09:00:00'),
        seguimiento('condiciones', 'interesado', '2026-11-24 09:00:00'),
    ])
);
igual(
    'interesado previo no evita sin respuesta actual',
    ['sin_respuesta', 'Sin respuesta'],
    situacion([
        seguimiento('contacto', 'interesado', '2026-11-20 09:00:00'),
        seguimiento('contacto', 'sin_respuesta', '2026-11-24 09:00:00'),
    ])
);

// --- Detalle para el tooltip ---
$detalle = resolver_situacion([seguimiento('entrevista', 'pendiente', '2026-11-26 23:07:49')]);
igual('detalle incluye tipo y fecha', 'entrevista · 26 nov 23:07', $detalle['detalle']);
igual('sin motivo no inventa texto', '', $detalle['motivo']);

$con_motivo = resolver_situacion([[
    'tipo' => 'cierre',
    'resultado' => 'descartado',
    'fecha' => '2026-11-26 16:39:00',
    'detalle' => 'Envié mensaje de cierre por horario y modalidad.',
]]);
igual('motivo del cierre queda disponible', 'Envié mensaje de cierre por horario y modalidad.', $con_motivo['motivo']);
$html_cierre = situacion_badge_html($con_motivo);
igual('el cierre se ve como Cerrado', 1, preg_match('/>Cerrado</', $html_cierre));
igual('el motivo aparece en el tooltip', 1, preg_match('/mensaje de cierre por horario/', $html_cierre));

// --- Normalización de empresa para vincular contactos entrantes ---
igual('normalizar acentos y espacios', 'grupo expro', normalizar_empresa_clave('  Grupo   EXPRO '));
igual('normalizar Perú', 'peru offset', normalizar_empresa_clave('Perú  Offset'));

if ($fallos === 0) {
    echo "OK: {$total} comprobaciones\n";
    exit(0);
}

echo "FALLOS: {$fallos} de {$total}\n";
exit(1);
