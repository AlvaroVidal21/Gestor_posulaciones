    </main>
    <?php require_once __DIR__ . '/_recordatorio_flotante.php'; ?>
    <footer class="container pb-4">
        <p class="text-center mb-0 text-muted" style="font-size:0.78rem">
            Gestor de Postulaciones · homelab local
        </p>
    </footer>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="/assets/js/ventanas.js?v=<?= $asset_version ?>"></script>
    <script>
        // Botón de tema claro/oscuro (DEC-010). La preferencia se guarda en el
        // navegador; el modo inicial lo resuelve el script del <head>.
        (function () {
            var boton = document.getElementById('boton-tema');
            if (!boton) {
                return;
            }

            var raiz = document.documentElement;
            var icono = boton.querySelector('.btn-tema__icono');
            var meta = document.querySelector('meta[name="theme-color"]');

            function pintar() {
                var oscuro = raiz.dataset.bsTheme === 'dark';
                if (icono) {
                    icono.textContent = oscuro ? '\u2600\uFE0F' : '\uD83C\uDF19';
                }
                boton.setAttribute('aria-pressed', oscuro ? 'true' : 'false');
                boton.setAttribute('aria-label', oscuro ? 'Cambiar a tema claro' : 'Cambiar a tema oscuro');
                if (meta) {
                    meta.setAttribute('content', oscuro ? '#0c1418' : '#0f2e32');
                }
            }

            boton.addEventListener('click', function () {
                var oscuro = raiz.dataset.bsTheme === 'dark';
                raiz.dataset.bsTheme = oscuro ? 'light' : 'dark';
                try {
                    localStorage.setItem('tema', oscuro ? 'claro' : 'oscuro');
                } catch (e) {}
                pintar();
            });

            pintar();
        })();
    </script>
</body>
</html>
