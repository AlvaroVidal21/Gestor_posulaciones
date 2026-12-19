<?php
/**
 * tests/prueba_cuentas.php
 * Lectura y guardado de cuentas (DEC-033) sobre un archivo temporal con datos
 * ficticios: nunca abre job-search/credenciales-portales.md.
 */
require_once __DIR__ . '/../app/cuentas.php';

$total = 0;
$fallos = 0;
function igual($esperado, $real, string $mensaje): void {
    global $total, $fallos;
    $total++;
    if ($esperado !== $real) {
        $fallos++;
        echo "FALLA: $mensaje\n  esperado: " . var_export($esperado, true) . "\n  real:     " . var_export($real, true) . "\n";
    }
}
function rechaza(callable $accion, string $mensaje): void {
    try {
        $accion();
        igual('excepción', 'sin excepción', $mensaje);
    } catch (InvalidArgumentException $e) {
        igual(true, true, $mensaje);
    }
}

$archivo = tempnam(sys_get_temp_dir(), 'cuentas_');
register_shutdown_function(fn() => @unlink($archivo));
$antes = "# Título\n\nTexto de arriba.\n\n";
$despues = "\n\n## Portales sin cuenta\n\nTexto | con barra.\n";
file_put_contents($archivo, $antes . "| Portal | URL | Usuario | Contraseña | Notas |\n| --- | --- | --- | --- | --- |\n"
    . "| Entidad — CAS | https://uno.test/ | 111 | clave-1 | nota |\n| Aula Virtual X | https://dos.test/ | a@b.test | `x y` |  |" . $despues);

$c = cuentas_listar($archivo);
igual(2, count($c), 'lee la tabla de cinco columnas');
igual(['Postulaciones', 'Cursos'], array_column($c, 'tipo'), 'supone el tipo si no está escrito');
igual('x y', $c[1]['clave'], 'quita los acentos graves que protegen la clave');

foreach (['a|b', ' con espacios ', '`acentos`', 'fin\\', 'c\\|d', 'ñ€<b>"\'', '||', '`', 'a`|`b'] as $i => $clave) {
    $id = cuentas_guardar(['portal' => "P$i", 'usuario' => 'u|1', 'clave' => $clave, 'notas' => "uno\ndos", 'tipo' => 'Cursos'], '', $archivo);
    $leida = array_column(cuentas_listar($archivo), null, 'id')[$id] ?? [];
    igual($clave, $leida['clave'] ?? null, "la clave especial $i vuelve exacta");
    igual('u|1', $leida['usuario'] ?? null, "el usuario $i vuelve exacto");
    igual('uno dos', $leida['notas'] ?? null, "las notas $i quedan en una línea");
}

$texto = (string) file_get_contents($archivo);
igual(true, str_starts_with($texto, $antes) && str_ends_with($texto, $despues), 'el resto del archivo se conserva');
igual('clave-1', cuentas_listar($archivo)[0]['clave'], 'las cuentas previas no cambian');

$nuevo = cuentas_guardar(['portal' => 'Entidad', 'usuario' => '222', 'clave' => 'z', 'tipo' => 'Cursos'], $c[0]['id'], $archivo);
igual(['Entidad', '222', 'z', 'Cursos'], array_values(array_intersect_key(cuentas_listar($archivo)[0], array_flip(['portal', 'usuario', 'clave', 'tipo']))), 'editar cambia la fila en su sitio');
igual(11, count(cuentas_listar($archivo)), 'editar no duplica');

rechaza(fn() => cuentas_guardar(['portal' => 'Entidad', 'usuario' => '222'], '', $archivo), 'rechaza una cuenta repetida');
rechaza(fn() => cuentas_guardar(['portal' => ' '], '', $archivo), 'exige el portal');
rechaza(fn() => cuentas_guardar(['portal' => 'X', 'url' => 'javascript:alert(1)'], '', $archivo), 'rechaza enlaces que no son http');
rechaza(fn() => cuentas_guardar(['portal' => 'X', 'clave' => "a\nb"], '', $archivo), 'rechaza saltos de línea en la clave');
rechaza(fn() => cuentas_guardar(['portal' => 'X'], 'noexiste', $archivo), 'rechaza editar una cuenta que no está');

igual(true, cuentas_eliminar($nuevo, $archivo), 'elimina');
igual(false, cuentas_eliminar($nuevo, $archivo), 'eliminar dos veces avisa');
igual(10, count(cuentas_listar($archivo)), 'elimina solo esa');

unlink($archivo);
igual([], cuentas_listar($archivo), 'sin archivo no hay cuentas');
cuentas_guardar(['portal' => 'ENAP', 'usuario' => 'u'], '', $archivo);
igual('Cursos', cuentas_listar($archivo)[0]['tipo'], 'crea el archivo si falta');
igual('0600', substr(sprintf('%o', fileperms($archivo)), -4), 'el archivo nuevo es privado');

echo $fallos === 0 ? "OK: $total comprobaciones\n" : "FALLARON $fallos de $total comprobaciones\n";
exit($fallos === 0 ? 0 : 1);
