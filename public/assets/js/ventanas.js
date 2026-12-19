/**
 * Ventanas flotantes apilables (DEC-026).
 *
 * Contrato por atributos, sin dependencias:
 *   data-ventana-abrir="id"        abre el .drawer con ese id.
 *   data-ventana-plantilla="id"    copia el <template> con ese id en el
 *     data-ventana-en="id"         cuerpo del .drawer indicado (que debe tener
 *     data-ventana-titulo="..."    un [data-ventana-cuerpo] y un [data-ventana-titulo]).
 *   data-drawer-cerrar             dentro de un .drawer: lo cierra.
 * Abrir una ventana sobre otra las apila; Escape cierra solo la de arriba.
 * API para otros scripts: window.Ventanas.abrir(id) / cerrar(id).
 */
(function () {
    var pila = [];

    function repintar() {
        pila.forEach(function (ventana, indice) {
            var detras = pila.length - 1 - indice;
            ventana.style.setProperty('--nivel', indice);
            ventana.style.setProperty('--profundidad', detras);
            ventana.classList.toggle('drawer--detras', detras > 0);
        });
        document.body.classList.toggle('drawer-abierto', pila.length > 0);
    }

    function abrir(id) {
        var ventana = typeof id === 'string' ? document.getElementById(id) : id;
        if (!ventana) { return; }
        pila = pila.filter(function (v) { return v !== ventana; });
        pila.push(ventana);
        ventana.classList.add('drawer--abierto');
        ventana.setAttribute('aria-hidden', 'false');
        repintar();
        var foco = ventana.querySelector('[data-ventana-foco]');
        if (foco) { foco.focus(); }
    }

    function cerrar(id) {
        var ventana = typeof id === 'string' ? document.getElementById(id) : id;
        if (!ventana) { return; }
        pila = pila.filter(function (v) { return v !== ventana; });
        ventana.classList.remove('drawer--abierto', 'drawer--detras');
        ventana.setAttribute('aria-hidden', 'true');
        repintar();
    }

    function abrirDesdePlantilla(disparador) {
        var plantilla = document.getElementById(disparador.getAttribute('data-ventana-plantilla'));
        var destino = document.getElementById(disparador.getAttribute('data-ventana-en'));
        if (!plantilla || !destino) { return; }
        var cuerpo = destino.querySelector('[data-ventana-cuerpo]');
        var titulo = destino.querySelector('[data-ventana-titulo]');
        if (cuerpo) { cuerpo.innerHTML = plantilla.innerHTML; }
        if (titulo && disparador.getAttribute('data-ventana-titulo')) {
            titulo.textContent = disparador.getAttribute('data-ventana-titulo');
        }
        abrir(destino);
    }

    document.addEventListener('click', function (evento) {
        var plantilla = evento.target.closest('[data-ventana-plantilla]');
        if (plantilla) {
            // Un enlace o botón dentro del disparador conserva su propio efecto.
            var interior = evento.target.closest('a, button, input, select, label');
            if (!interior || interior === plantilla || !plantilla.contains(interior)) {
                abrirDesdePlantilla(plantilla);
            }
            return;
        }
        var apertura = evento.target.closest('[data-ventana-abrir]');
        if (apertura) { abrir(apertura.getAttribute('data-ventana-abrir')); return; }
        var cierre = evento.target.closest('[data-drawer-cerrar]');
        if (cierre) { cerrar(cierre.closest('.drawer')); }
    });

    document.addEventListener('keydown', function (evento) {
        if (evento.key === 'Escape' && pila.length > 0) {
            cerrar(pila[pila.length - 1]);
        } else if (evento.key === 'Enter' && evento.target.matches && evento.target.matches('[data-ventana-plantilla][tabindex]')) {
            abrirDesdePlantilla(evento.target);
        }
    });

    // Ventanas que el servidor entrega ya abiertas (p. ej. formulario con errores).
    document.querySelectorAll('.drawer.drawer--abierto').forEach(function (ventana) {
        pila.push(ventana);
    });
    repintar();

    window.Ventanas = { abrir: abrir, cerrar: cerrar };
})();
