<?php
require_once __DIR__ . '/../app/postulacion.php';
session_start();
if (empty($_SESSION['token_vacantes'])) $_SESSION['token_vacantes'] = bin2hex(random_bytes(32));
$archivo = __DIR__ . '/../job-search/jobs.json';
$mensaje = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['token_vacantes'], $_POST['token'] ?? '')) {
        http_response_code(403); exit('Solicitud no válida.');
    }
    $f = @fopen($archivo, 'c+');
    if (!$f || !flock($f, LOCK_EX)) { http_response_code(500); exit('No se pudo actualizar el registro.'); }
    $contenido = stream_get_contents($f);
    $datos = json_decode($contenido, true);
    if (!is_array($datos)) { flock($f, LOCK_UN); fclose($f); http_response_code(500); exit('El registro de vacantes no es válido.'); }
    $encontrada = false;
    foreach ($datos as &$vacante) {
        if (($vacante['id'] ?? '') === ($_POST['id'] ?? '') && ($vacante['status'] ?? '') !== 'closed') {
            $vacante['status'] = 'closed';
            $vacante['checked_on'] = date('Y-m-d');
            $vacante['evidence'][] = 'Marcada como no disponible por el usuario el ' . date('Y-m-d') . '.';
            $encontrada = true; break;
        }
    }
    unset($vacante);
    if ($encontrada) {
        $json = json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        rewind($f); if ($json === false || !ftruncate($f, 0) || fwrite($f, $json . "\n") === false || !fflush($f)) { flock($f, LOCK_UN); fclose($f); http_response_code(500); exit('No se pudo guardar el cambio.'); }
    }
    flock($f, LOCK_UN); fclose($f);
    if ($encontrada) {
        exec('node ' . escapeshellarg(__DIR__ . '/../job-search/export_to_excel.mjs') . ' 2>&1', $salida, $codigo);
        $mensaje = $codigo === 0 ? 'Vacante marcada como no disponible y Excel actualizado.' : 'Vacante marcada como no disponible, pero no se pudo actualizar el Excel.';
    } else { $mensaje = 'La vacante no existe o ya estaba marcada como no disponible.'; }
}
$vacantes = json_decode(@file_get_contents($archivo), true);
$error = !is_array($vacantes); $vacantes = $error ? [] : $vacantes;
// Una ficha sin comprobar en más de 14 días se muestra como «Por verificar» (stale_after_days en config.json).
foreach ($vacantes as &$v) {
    if (($v['status'] ?? '') === 'verified_open' && ($v['checked_on'] ?? '') < date('Y-m-d', strtotime('-14 days'))) $v['status'] = 'lead';
}
unset($v);
$postulaciones_por_url = [];
foreach (obtener_conexion()->query("SELECT id, url_oferta FROM postulaciones WHERE url_oferta IS NOT NULL AND TRIM(url_oferta) <> '' ORDER BY id DESC") as $postulacion) {
    $postulaciones_por_url[$postulacion['url_oferta']] ??= $postulacion['id'];
}
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$campos = ['modality'=>'Modalidad', 'location'=>'Ubicación', 'source'=>'Fuente', 'status'=>'Disponibilidad', 'level'=>'Tipo de oportunidad'];
$estados = ['verified_open'=>'Revisada anteriormente', 'lead'=>'Por verificar', 'closed'=>'No disponible'];
$niveles = ['A'=>'Inserción rápida', 'B'=>'Desarrollo profesional', 'intersection'=>'Inserción rápida y desarrollo profesional'];
$calificaciones = ['a'=>'Posibilidades comparativas de contratación', 'b'=>'Valor para tu desarrollo profesional', 'c'=>'Condiciones del puesto', 'd'=>'Facilidad para postular'];
$titulo = 'Vacantes'; require __DIR__ . '/_header.php';
?>
<h1>Vacantes</h1><p><a href="/buscar.php">Buscar nuevas vacantes</a></p><p>La disponibilidad puede cambiar. Revisa el anuncio antes de postular.</p>
<?php if ($mensaje): ?><div class="alert alert-info"><?= e($mensaje) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger">No se pudo leer el registro de vacantes.</div><?php endif; ?>
<form class="row g-2 mb-4" id="filtros-vacantes" onsubmit="return false">
<div class="col-md-3"><label class="form-label" for="buscar-vacante">Cargo o empresa</label><input class="form-control" id="buscar-vacante" type="search"></div>
<?php foreach ($campos as $campo=>$etiqueta): $opciones = []; foreach ($vacantes as $v) { $valor = $v[$campo] ?? ''; if ($valor !== '') $opciones[$valor] = $campo === 'status' ? ($estados[$valor] ?? 'Desconocida') : ($campo === 'level' ? ($niveles[$valor] ?? 'Desconocido') : $valor); } asort($opciones, SORT_NATURAL | SORT_FLAG_CASE); ?>
<div class="col-md-3"><label class="form-label" for="f-<?= e($campo) ?>"><?= e($etiqueta) ?></label><select class="form-select filtro-vacante" id="f-<?= e($campo) ?>" data-campo="<?= e($campo) ?>"><option value="">Todas</option><?php foreach ($opciones as $valor=>$nombre): ?><option value="<?= e($valor) ?>"><?= e($nombre) ?></option><?php endforeach; ?></select></div>
<?php endforeach; ?><div class="col-md-3 align-self-end"><button type="button" class="btn btn-outline-secondary" id="limpiar-vacantes">Limpiar filtros</button></div></form>
<p class="text-muted">Las valoraciones son estimaciones comparativas, no probabilidades de contratación. Pueden ser provisionales si faltan datos.</p>
<p id="sin-resultados" hidden>No hay vacantes que coincidan con los filtros.</p>
<div id="lista-vacantes">
<?php foreach ($vacantes as $v):
    $cerrada = ($v['status'] ?? '') === 'closed';
    $postulacion_id = null;
    foreach (array_merge([$v['url'] ?? ''], $v['other_source_urls'] ?? []) as $enlace) {
        if (isset($postulaciones_por_url[$enlace])) { $postulacion_id = $postulaciones_por_url[$enlace]; break; }
    }
?>
<article class="panel p-3 vacante" data-busqueda="<?= e(($v['title'] ?? '') . ' ' . ($v['company'] ?? '')) ?>" <?php foreach ($campos as $campo=>$etiqueta): ?>data-<?= e($campo) ?>="<?= e($v[$campo] ?? '') ?>" <?php endforeach; ?>>
<h2 class="h5"><?= e($v['title'] ?? '') ?> — <?= e($v['company'] ?? '') ?></h2><p><?= e($v['location'] ?? 'Ubicación desconocida') ?> · <?= e($v['modality'] ?? 'Modalidad desconocida') ?> · <?= e($v['source'] ?? '') ?></p><p><strong><?= e($estados[$v['status'] ?? ''] ?? 'Disponibilidad desconocida') ?></strong> · Última revisión: <?= e($v['checked_on'] ?? 'desconocida') ?><?php if ($postulacion_id !== null): ?> · <span class="badge text-bg-success">Postulado</span><?php endif; ?></p>
<details><summary>Ver valoración y motivos</summary><ul><?php foreach ($calificaciones as $clave=>$etiqueta): ?><li><strong><?= e($etiqueta) ?>:</strong> <?= isset($v['scores'][$clave]) ? e($v['scores'][$clave]) . ' de 100' : 'Sin información suficiente' ?><?php if (!empty($v['score_notes'][$clave])): ?> — <?= e($v['score_notes'][$clave]) ?><?php endif; ?></li><?php endforeach; ?></ul>
<?php foreach (['evidence'=>'Evidencia','gaps'=>'Aspectos por verificar','warnings'=>'Advertencias'] as $clave=>$etiqueta): if (!empty($v[$clave]) && is_array($v[$clave])): ?><strong><?= e($etiqueta) ?></strong><ul><?php foreach ($v[$clave] as $texto): ?><li><?= e($texto) ?></li><?php endforeach; ?></ul><?php endif; endforeach; ?></details>
<div class="d-flex gap-3 align-items-center flex-wrap mt-3"><?php $url = $v['url'] ?? ''; if (filter_var($url, FILTER_VALIDATE_URL) && in_array(parse_url($url, PHP_URL_SCHEME), ['http','https'], true)): ?><a href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer">Ver oferta</a><?php endif; ?>
<?php if ($postulacion_id !== null): ?><a class="btn btn-outline-success btn-sm" href="/editar.php?id=<?= e($postulacion_id) ?>">Ver mi postulación</a><?php else: ?><a class="btn btn-primary btn-sm" href="/registrar.php?<?= e(http_build_query(['empresa'=>$v['company'] ?? '', 'puesto'=>$v['title'] ?? '', 'plataforma'=>$v['source'] ?? '', 'url_oferta'=>$url, 'desde_vacante'=>'1'])) ?>">Ya postulé</a><?php endif; ?>

<?php if (!$cerrada): ?><form method="post"><input type="hidden" name="token" value="<?= e($_SESSION['token_vacantes']) ?>"><input type="hidden" name="accion" value="cerrar"><input type="hidden" name="id" value="<?= e($v['id'] ?? '') ?>"><button class="btn btn-outline-secondary btn-sm">Ya no está disponible</button></form><?php else: ?><span class="text-muted">Esta vacante ya no está disponible.</span><?php endif; ?></div></article>
<?php endforeach; ?></div>
<script>
const texto = document.getElementById('buscar-vacante');
const filtros = [...document.querySelectorAll('.filtro-vacante')];
const tarjetas = [...document.querySelectorAll('.vacante')];
function filtrarVacantes() {
  const consulta = texto.value.trim().toLocaleLowerCase('es');
  let visibles = 0;
  tarjetas.forEach(tarjeta => {
    const coincide = tarjeta.dataset.busqueda.toLocaleLowerCase('es').includes(consulta) && filtros.every(f => !f.value || tarjeta.dataset[f.dataset.campo] === f.value);
    tarjeta.hidden = !coincide; if (coincide) visibles++;
  });
  document.getElementById('sin-resultados').hidden = visibles !== 0;
}
texto.addEventListener('input', filtrarVacantes);
filtros.forEach(f => f.addEventListener('change', filtrarVacantes));
document.getElementById('limpiar-vacantes').addEventListener('click', () => {
  texto.value = '';
  filtros.forEach(f => { f.value = ''; });
  filtrarVacantes();
});
</script>
<?php require __DIR__ . '/_footer.php'; ?>
