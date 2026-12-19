<?php
    $pagina_actual = basename($_SERVER['SCRIPT_NAME']);
    // Permite previsualizar un tema con ?tema=claro|oscuro sin tocar la
    // preferencia guardada (útil para capturas y para compartir un enlace).
    $tema_url = in_array($_GET['tema'] ?? '', ['claro', 'oscuro'], true) ? $_GET['tema'] : '';
    $asset_version = '20261219x';
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <script>
        // Tema claro/oscuro (DEC-010). Se aplica antes de pintar para que no
        // haya un destello blanco al cargar en modo oscuro.
        (function () {
            var forzado = <?= json_encode($tema_url, JSON_UNESCAPED_UNICODE) ?>;
            try {
                var guardado = localStorage.getItem('tema');
                var oscuro = forzado
                    ? forzado === 'oscuro'
                    : (guardado
                        ? guardado === 'oscuro'
                        : window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.dataset.bsTheme = oscuro ? 'dark' : 'light';
            } catch (e) {
                document.documentElement.dataset.bsTheme = 'light';
            }
        })();
    </script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0f2e32">
    <title><?= htmlspecialchars(($titulo ?? 'Dashboard') . ' · Gestor de Postulaciones') ?></title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=DM+Serif+Display&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="/assets/css/app.css?v=<?= $asset_version ?>" rel="stylesheet">
    <link href="/assets/css/ventanas.css?v=<?= $asset_version ?>" rel="stylesheet">
    <style>
        /* Crítico: se aplica aunque falle la carga del CSS externo */
        body.app-body { background: #eef2f4; font-family: "DM Sans", system-ui, sans-serif; color: #1a2b33; }
        .app-nav { background: #0f2e32 !important; box-shadow: 0 2px 16px rgba(0,0,0,.18); }
        .metricas-grid { display: grid; grid-template-columns: repeat(2,1fr); gap: .75rem; margin-bottom: 1.25rem; }
        @media (min-width:768px) { .metricas-grid { grid-template-columns: repeat(5,1fr); } }
        .metrica-card { display: block; background: #fff; border: 1px solid #d5dee3; border-radius: 14px; padding: 1rem; text-decoration: none; color: inherit; box-shadow: 0 2px 8px rgba(0,0,0,.05); }
        .metrica-card__valor { display: block; font-size: 1.75rem; font-weight: 700; line-height: 1; }
        .metrica-card__etiqueta { font-size: .72rem; text-transform: uppercase; letter-spacing: .05em; color: #5a6b75; font-weight: 600; }
        .panel { background: #fff; border: 1px solid #d5dee3; border-radius: 14px; box-shadow: 0 2px 8px rgba(0,0,0,.05); margin-bottom: 1.25rem; overflow: hidden; }
        /* Variante oscura de los estilos críticos, por si el CSS externo tarda */
        [data-bs-theme="dark"] body.app-body { background: #0c1418; color: #e7eef0; }
        [data-bs-theme="dark"] .app-nav { background: #0a1a1e !important; box-shadow: 0 2px 16px rgba(0,0,0,.55); }
        [data-bs-theme="dark"] .metrica-card,
        [data-bs-theme="dark"] .panel { background: #131f24; border-color: #26363c; box-shadow: 0 2px 8px rgba(0,0,0,.45); }
        [data-bs-theme="dark"] .metrica-card__etiqueta { color: #a3b6bc; }
    </style>
</head>
<body class="app-body<?= isset($clase_cuerpo) ? " " . htmlspecialchars($clase_cuerpo) : "" ?>">
    <nav class="navbar navbar-expand-lg navbar-dark app-nav mb-4">
        <div class="container">
            <a class="navbar-brand fw-bold" href="/index.php">
                Gestor <span class="brand-accent">Postulaciones</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuNav"
                    aria-controls="menuNav" aria-expanded="false" aria-label="Abrir menú">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="menuNav">
                <?php
                    $grupo_crecimiento = in_array($pagina_actual, ['roadmap.php', 'marca_personal.php', 'acciones.php'], true);
                ?>
                <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
                    <li class="nav-item">
                        <a class="nav-link <?= $pagina_actual === 'index.php' ? 'active' : '' ?>" href="/index.php">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $pagina_actual === 'briefing.php' ? 'active' : '' ?>" href="/briefing.php">Brief</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $pagina_actual === 'negociaciones.php' ? 'active' : '' ?>" href="/negociaciones.php">Negociaciones</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $pagina_actual === 'personas.php' ? 'active' : '' ?>" href="/personas.php">Personas</a>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle <?= $grupo_crecimiento ? 'active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            Crecimiento
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item <?= $pagina_actual === 'roadmap.php' ? 'active' : '' ?>" href="/roadmap.php">Roadmap</a></li>
                            <li><a class="dropdown-item <?= $pagina_actual === 'marca_personal.php' ? 'active' : '' ?>" href="/marca_personal.php">Marca personal</a></li>
                            <li><a class="dropdown-item <?= $pagina_actual === 'acciones.php' ? 'active' : '' ?>" href="/acciones.php">Acciones</a></li>
                        </ul>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $pagina_actual === 'cuentas.php' ? 'active' : '' ?>" href="/cuentas.php">Cuentas</a>
                    </li>
                    <li class="nav-item">
                        <button type="button" id="boton-tema" class="nav-link btn-tema"
                                aria-pressed="false" aria-label="Cambiar a tema oscuro" title="Tema claro u oscuro">
                            <span class="btn-tema__icono" aria-hidden="true">&#127769;</span>
                        </button>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link btn-nav-cta <?= $pagina_actual === 'registrar.php' ? 'active' : '' ?>" href="/registrar.php">+ Nueva</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    <main class="container app-main pb-5">