<?php
/**
 * public/vencidas.php
 * Vista dedicada a postulaciones vencidas.
 *
 * CU-007: Visualizar Postulaciones Vencidas (docs/04_casos_uso.md)
 *
 * Muestra solo las postulaciones cuyo estado real es "Vencido",
 * permitiendo identificar rápidamente cuáles requieren atención.
 *
 * Nota: también se puede acceder desde el dashboard aplicando
 * el filtro de estado "Vencido" (index.php?estado=Vencido).
 */

require_once __DIR__ . '/../app/postulacion.php';

$postulaciones = buscar_postulaciones(['estado' => 'Vencido']);

$titulo = 'Postulaciones Vencidas';
require_once __DIR__ . '/_header.php';
?>

<header class="page-header">
    <div>
        <h1 class="page-header__titulo">Postulaciones vencidas</h1>
        <p class="page-header__subtitulo">
            Más de 15 días sin actualización — requieren seguimiento o actualización.
        </p>
    </div>
    <a href="index.php?estado=Vencido" class="btn btn-app-ghost d-none d-md-inline-flex">Ver en dashboard</a>
</header>

<?php if (empty($postulaciones)): ?>
    <div class="estado-vacio">
        <div class="estado-vacio__icono">✓</div>
        <p class="estado-vacio__titulo">Todo al día</p>
        <p class="estado-vacio__texto">No hay postulaciones vencidas. ¡Buen trabajo!</p>
        <a href="index.php" class="btn btn-app-primary">Ir al dashboard</a>
    </div>
<?php else: ?>
    <div class="resultados-encabezado">
        <p class="resultados-encabezado__titulo">Requieren atención</p>
        <span class="resultados-encabezado__conteo"><?= count($postulaciones) ?> vencidas</span>
    </div>
    <div class="d-none d-md-block tabla-envoltorio mb-4">
        <table class="table table-hover">
            <thead class="table-dark">
                <tr>
                    <th>Empresa</th>
                    <th>Puesto</th>
                    <th>Plataforma</th>
                    <th>Última actualización</th>
                    <th>Días sin actualizar</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($postulaciones as $p): ?>
                    <?php
                        $fecha_act = parsear_fecha_hora((string) $p['fecha_ultima_actualizacion']);
                        $dias = $fecha_act === null ? 0 : $fecha_act->diff(new DateTime())->days;
                    ?>
                    <tr>
                        <td><?= htmlspecialchars($p['empresa']) ?></td>
                        <td><?= htmlspecialchars($p['puesto']) ?></td>
                        <td><?= badge_plataforma_html($p['plataforma']) ?></td>
                        <td><span class="fecha-chip"><?= htmlspecialchars(formatear_fecha_hora($p['fecha_ultima_actualizacion'])) ?></span></td>
                        <td><span class="estado-badge estado-badge--vencido"><?= $dias ?> días</span></td>
                        <td>
                            <a href="editar.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-action btn-action-edit btn-action-text">
                                <span aria-hidden="true">✎</span>
                                <span>Actualizar</span>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="resultados-tarjetas d-md-none">
        <?php foreach ($postulaciones as $p): ?>
            <?php
                $fecha_act = parsear_fecha_hora((string) $p['fecha_ultima_actualizacion']);
                $dias = $fecha_act === null ? 0 : $fecha_act->diff(new DateTime())->days;
            ?>
            <article class="postulacion-card">
                <div class="postulacion-card__encabezado">
                    <h2 class="postulacion-card__titulo"><?= htmlspecialchars($p['empresa']) ?></h2>
                    <p class="postulacion-card__puesto"><?= htmlspecialchars($p['puesto']) ?></p>
                </div>

                <div class="postulacion-card__datos">
                    <div class="postulacion-card__fila">
                        <span class="postulacion-card__etiqueta">Plataforma</span>
                        <span class="postulacion-card__valor"><?= badge_plataforma_html($p['plataforma']) ?></span>
                    </div>
                    <div class="postulacion-card__fila">
                        <span class="postulacion-card__etiqueta">Última actualización</span>
                        <span class="postulacion-card__valor"><span class="fecha-chip"><?= htmlspecialchars(formatear_fecha_hora($p['fecha_ultima_actualizacion'])) ?></span></span>
                    </div>
                    <div class="postulacion-card__fila">
                        <span class="postulacion-card__etiqueta">Sin actualizar</span>
                        <span class="postulacion-card__valor">
                            <span class="estado-badge estado-badge--vencido"><?= $dias ?> días</span>
                        </span>
                    </div>
                </div>

                <div class="postulacion-card__acciones">
                    <a href="editar.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-action btn-action-edit btn-action-text w-100">
                        <span aria-hidden="true">✎</span>
                        <span>Actualizar</span>
                    </a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="mt-3">
    <a href="index.php" class="btn btn-app-ghost">Volver al dashboard</a>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>

<?php
/**
 * Renderiza un badge visual para plataforma.
 *
 * @param string $plataforma Nombre de plataforma
 * @return string HTML seguro del badge
 */
function badge_plataforma_html(string $plataforma): string {
    $color = obtener_color_plataforma($plataforma);
    return '<span class="plataforma-badge plataforma-badge--' . htmlspecialchars($color) . '">'
        . htmlspecialchars($plataforma)
        . '</span>';
}
?>
