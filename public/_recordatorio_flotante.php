<?php
/**
 * public/_recordatorio_flotante.php
 * Aviso flotante de recordatorios (DEC-008).
 *
 * Dos formas, según la fecha:
 * - Burbuja fija abajo a la derecha mientras haya algo pendiente dentro del
 *   horizonte. Es una atajo a la página de recordatorios.
 * - Toma de pantalla completa cuando la fecha llegó (hoy o vencida): no deja
 *   seguir usando el gestor hasta marcar el recordatorio como cumplido o cancelarlo (DEC-036).
 *
 * "Lo hago más tarde" sólo oculta la toma en la página actual (sessionStorage),
 * no marca nada: al navegar a otra página vuelve a aparecer. El único camino
 * para que desaparezca de verdad es cerrar el recordatorio.
 */

require_once __DIR__ . '/../app/recordatorio.php';

$toma = recordatorios_para_toma();
// Para la burbuja se usan TODOS los pendientes, no sólo los del horizonte:
// el usuario quiere ver el flotante siempre, con el más próximo a la vista.
$proximos = obtener_recordatorios(false);
$volver = '/' . basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
?>

<?php if (!empty($toma)): ?>
    <div class="toma-pantalla" id="tomaRecordatorio" role="dialog" aria-modal="true"
         aria-labelledby="toma-titulo">
        <div class="toma-pantalla__caja">
            <p class="toma-pantalla__kicker">Hoy toca</p>

            <?php foreach ($toma as $indice => $r): ?>
                <div class="<?= $indice > 0 ? 'toma-pantalla__extra' : '' ?>">
                    <h2 class="toma-pantalla__titulo" id="<?= $indice === 0 ? 'toma-titulo' : '' ?>">
                        <?= htmlspecialchars($r['titulo']) ?>
                    </h2>
                    <p class="toma-pantalla__meta">
                        <?= htmlspecialchars($r['fecha']) ?><?php if (!empty($r['hora'])): ?><span class="recordatorio-hora"> · <?= htmlspecialchars($r['hora']) ?></span><?php endif; ?>
                        <?php if (!empty($r['entidad'])): ?> · <?= htmlspecialchars($r['entidad']) ?><?php endif; ?>
                        <?php if (!empty($r['puesto'])): ?> · <?= htmlspecialchars($r['puesto']) ?><?php endif; ?>
                        <span class="badge <?= clase_badge_recordatorio($r) ?> ms-1">
                            <?= htmlspecialchars(texto_dias_recordatorio($r)) ?>
                        </span>
                    </p>
                    <?php if (!empty($r['notas'])): ?>
                        <p class="toma-pantalla__notas"><?= nl2br(htmlspecialchars($r['notas'])) ?></p>
                    <?php endif; ?>
                    <?php if (!empty($r['url'])): ?>
                        <p class="mb-3">
                            <a class="toma-pantalla__enlace" href="<?= htmlspecialchars($r['url']) ?>"
                               target="_blank" rel="noopener">Abrir el portal de postulación</a>
                        </p>
                    <?php endif; ?>

                    <form method="POST" action="/recordatorios.php" class="toma-pantalla__form">
                        <input type="hidden" name="accion" value="completar">
                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                        <input type="hidden" name="volver" value="<?= htmlspecialchars($volver) ?>">
                        <button type="submit" class="btn btn-lg btn-app-primary">
                            Ya lo hice
                        </button>
                    </form>
                    <form method="POST" action="/recordatorios.php" class="toma-pantalla__cancelar">
                        <input type="hidden" name="accion" value="cancelar">
                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                        <input type="hidden" name="volver" value="<?= htmlspecialchars($volver) ?>">
                        <?php foreach (RECORDATORIO_MOTIVOS_CANCELACION as $motivo => $texto_motivo): ?>
                            <button type="submit" class="btn btn-app-ghost" name="motivo" value="<?= $motivo ?>"><?= htmlspecialchars($texto_motivo) ?></button>
                        <?php endforeach; ?>
                    </form>
                </div>
            <?php endforeach; ?>

            <div class="toma-pantalla__acciones">
                <a href="/recordatorios.php" class="toma-pantalla__secundario">Ver todos los recordatorios</a>
                <button type="button" class="toma-pantalla__diferir" id="diferirToma">
                    Lo hago más tarde
                </button>
            </div>
        </div>
    </div>

    <script>
        // Sólo para esta página: no marca nada, y al navegar vuelve a aparecer.
        (function () {
            // Todos los ids: si aparece un recordatorio nuevo, la toma vuelve.
            var ids = '<?= implode(',', array_map('intval', array_column($toma, 'id'))) ?>';
            var clave = 'toma-recordatorio-diferida';
            var toma = document.getElementById('tomaRecordatorio');
            if (!toma) { return; }
            if (sessionStorage.getItem(clave) === ids) {
                toma.classList.add('toma-pantalla--oculta');
            }
            var boton = document.getElementById('diferirToma');
            if (boton) {
                boton.addEventListener('click', function () {
                    sessionStorage.setItem(clave, ids);
                    toma.classList.add('toma-pantalla--oculta');
                });
            }
        })();
    </script>

<?php elseif (!empty($proximos)): ?>
    <?php $primero = $proximos[0]; ?>
    <a class="burbuja-recordatorio" href="/recordatorios.php"
       title="Tenés <?= count($proximos) ?> recordatorio(s) pendiente(s)">
        <span class="burbuja-recordatorio__icono" aria-hidden="true">⏰</span>
        <span class="burbuja-recordatorio__texto">
            <span class="burbuja-recordatorio__tiempo"><?= htmlspecialchars(texto_dias_recordatorio($primero)) ?></span>
            <span class="burbuja-recordatorio__titulo"><?= htmlspecialchars($primero['titulo']) ?></span>
        </span>
        <?php if (count($proximos) > 1): ?>
            <span class="burbuja-recordatorio__contador">+<?= count($proximos) - 1 ?></span>
        <?php endif; ?>
    </a>
<?php endif; ?>
