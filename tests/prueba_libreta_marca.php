<?php
// Pruebas locales sin ejecutar Codex, publicar ni leer la base de trabajo.
require_once __DIR__ . '/../app/libreta_marca.php';
require_once __DIR__ . '/../database/migrar_marca_personal.php';

$bd = new PDO('sqlite::memory:');
$bd->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
migrar_marca_personal($bd);

function comprobar_libreta(bool $correcto, string $mensaje): void {
    if (!$correcto) throw new Exception($mensaje);
}

function debe_bloquear(callable $accion): void {
    try {
        $accion();
    } catch (InvalidArgumentException $e) {
        return;
    }
    throw new Exception('Se esperaba un bloqueo.');
}

debe_bloquear(fn() => titulo_de_idea(" \n "));
comprobar_libreta(titulo_de_idea("¿Qué pasó?\nSegunda línea") === '¿Qué pasó?', 'Título automático');
$id = crear_tema_marca(['titulo'=>'Prueba', 'idea'=>'Mi idea original'], $bd);
$tema = obtener_tema_marca($id, $bd);
$vacio = crear_pieza_marca(['tema_id'=>$id, 'red'=>'linkedin'], $bd);
$version = guardar_version_ia($tema, 'linkedin', 'Texto inicial', $bd);
comprobar_libreta($vacio === $version, 'Debe reutilizar borradores vacíos');
$segunda = guardar_version_ia($tema, 'linkedin', 'Otro texto', $bd);
comprobar_libreta($segunda !== $version, 'No sobrescribir borradores');
$huella = huella_version(obtener_pieza_marca($version, $bd));
debe_bloquear(fn() => version_para_publicar($version, $huella, $bd));
actualizar_pieza_marca($version, ['borrador'=>'Texto corregido'], $bd);
cambiar_estado_pieza_marca($version, 'aprobado', null, $bd);
$encargo = encargo_borrador($tema, 'x', $bd, 'Preferencia de prueba');
foreach (['Texto corregido','Mi idea original','Preferencia de prueba'] as $frase) {
    comprobar_libreta(str_contains($encargo, $frase), 'Falta contexto de voz');
}
comprobar_libreta(!str_contains($encargo, 'Otro texto'), 'No aprender de borradores');
debe_bloquear(fn() => version_para_publicar($version, $huella, $bd));
$huella = huella_version(obtener_pieza_marca($version, $bd));
$aprobada = version_para_publicar($version, $huella, $bd);
comprobar_libreta(str_contains(orden_publicacion($aprobada), $huella), 'Falta la huella');
cambiar_estado_tema_marca($id, 'archivado', $bd);
debe_bloquear(fn() => version_para_publicar($version, $huella, $bd));
cambiar_estado_tema_marca($id, 'idea', $bd);
cambiar_estado_pieza_marca($version, 'publicado', 'https://example.org/post', $bd);
debe_bloquear(fn() => version_para_publicar($version, $huella, $bd));
echo "Libreta, preferencias y verificación de publicación correctas.\n";
