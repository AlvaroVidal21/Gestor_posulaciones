<?php
/**
 * tests/prueba_tema.php
 * Comprueba el tema claro/oscuro (DEC-010).
 *
 * Ejecución: php tests/prueba_tema.php
 *
 * No hay test runner en el proyecto: esta prueba es estructural (revisa el
 * marcado y el CSS) y de contraste (calcula la relación WCAG de los pares de
 * color del modo oscuro). No abre un navegador.
 */

$raiz = dirname(__DIR__);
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

$header = (string) file_get_contents($raiz . '/public/_header.php');
$footer = (string) file_get_contents($raiz . '/public/_footer.php');
$css    = (string) file_get_contents($raiz . '/public/assets/css/app.css');

// --- Marcado ---
igual('html declara el tema por defecto', 1, preg_match('/<html[^>]*data-bs-theme="light"/', $header));
igual('script anti-destello en el head', 1, preg_match('/document\.documentElement\.dataset\.bsTheme/', $header));
igual('respeta la preferencia del sistema', 1, preg_match('/prefers-color-scheme: dark/', $header));
igual('lee la preferencia guardada', 1, preg_match("/localStorage\.getItem\('tema'\)/", $header));
igual('botón de tema en la navegación', 1, preg_match('/id="boton-tema"/', $header));
igual('el botón se anuncia accesible', 1, preg_match('/aria-label="Cambiar a tema (oscuro|claro)"/', $header));
igual('el botón informa su estado', 1, preg_match('/aria-pressed="false"/', $header));

// --- Comportamiento ---
igual('el botón alterna el tema', 1, preg_match("/dataset\.bsTheme = oscuro \? 'light' : 'dark'/", $footer));
igual('la preferencia se guarda', 1, preg_match("/localStorage\.setItem\('tema'/", $footer));
igual('el botón cambia su etiqueta', 1, preg_match("/Cambiar a tema claro/", $footer));

// --- CSS ---
igual('variables oscuras definidas', 1, preg_match('/\[data-bs-theme="dark"\]\s*\{[^}]*--fondo:[^}]*--superficie:[^}]*--texto:/s', $css));
foreach (['fecha-chip', 'panel', 'metrica-card', 'situacion-badge--cerrado', 'btn-app-ghost'] as $componente) {
    igual(
        "componente con ajuste oscuro: {$componente}",
        1,
        preg_match('/\[data-bs-theme="dark"\][^{]*\.' . preg_quote($componente, '/') . '/', $css)
    );
}

// --- Contraste WCAG del modo oscuro ---
function luminancia(string $hex): float
{
    $hex = ltrim($hex, '#');
    $canales = array_map(static fn(int $i): float => hexdec(substr($hex, $i, 2)) / 255, [0, 2, 4]);
    $lineal = array_map(
        static fn(float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4,
        $canales
    );

    return 0.2126 * $lineal[0] + 0.7152 * $lineal[1] + 0.0722 * $lineal[2];
}

function contraste(string $frente, string $fondo): float
{
    $a = luminancia($frente);
    $b = luminancia($fondo);
    $mayor = max($a, $b);
    $menor = min($a, $b);

    return ($mayor + 0.05) / ($menor + 0.05);
}

$pares = [
    'texto sobre superficie' => ['#e7eef0', '#131f24'],
    'texto suave sobre fondo' => ['#a3b6bc', '#0c1418'],
    'primario sobre superficie' => ['#5cc2cb', '#131f24'],
    'exito sobre superficie' => ['#6ed3a3', '#131f24'],
    'advertencia sobre superficie' => ['#e8b06a', '#131f24'],
    'peligro sobre superficie' => ['#f4909f', '#131f24'],
    'texto de la barra sobre nav' => ['#f4f8f9', '#0a1a1e'],
];

foreach ($pares as $nombre => [$frente, $fondo]) {
    $relacion = contraste($frente, $fondo);
    igual(
        sprintf('%s alcanza AA (%.2f:1)', $nombre, $relacion),
        true,
        $relacion >= 4.5
    );
}

if ($fallos === 0) {
    echo "OK: {$total} comprobaciones\n";
    exit(0);
}

echo "FALLOS: {$fallos} de {$total}\n";
exit(1);
