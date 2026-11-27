<?php
require_once __DIR__ . '/../app/config.php';
session_start();
if (empty($_SESSION['token_busqueda'])) $_SESSION['token_busqueda'] = bin2hex(random_bytes(32));
$pdo = obtener_conexion();
$pdo->exec("CREATE TABLE IF NOT EXISTS busquedas (id INTEGER PRIMARY KEY AUTOINCREMENT, tipo TEXT NOT NULL, consulta TEXT NOT NULL, estado TEXT NOT NULL, detalle TEXT NOT NULL DEFAULT '', resultado TEXT, creada TEXT NOT NULL, finalizada TEXT)");
$columnas = $pdo->query('PRAGMA table_info(busquedas)')->fetchAll();
if (!in_array('modelo', array_column($columnas, 'name'), true)) $pdo->exec('ALTER TABLE busquedas ADD COLUMN modelo TEXT');
$modelos = ['gpt-6-luna' => 'Luna 6 · razonamiento alto', 'gpt-6.1-terra' => 'Terra 6.1 · razonamiento medio'];
$tipos = ['general'=>'Búsqueda general', 'back office'=>'Back office', 'call center'=>'Call center y atención', 'tecnología de la información'=>'Tecnología de la información', 'análisis de datos'=>'Análisis de datos', 'logística privada'=>'Logística privada', 'personalizada'=>'Otra búsqueda'];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tipo = $_POST['tipo'] ?? ''; $consulta = trim($_POST['consulta'] ?? ''); $modelo = $_POST['modelo'] ?? ''; 
    if (!hash_equals($_SESSION['token_busqueda'], $_POST['token'] ?? '')) { http_response_code(403); exit('Solicitud no válida.'); }
    if (!isset($tipos[$tipo]) || !isset($modelos[$modelo]) || strlen($consulta) > 2000 || ($tipo === 'personalizada' && $consulta === '')) $error = 'Elige un tipo y escribe qué buscas si seleccionaste otra búsqueda (máximo 500 caracteres).';
    else {
        $pdo->exec('BEGIN IMMEDIATE');
        if ($pdo->query("SELECT COUNT(*) FROM busquedas WHERE estado IN ('pendiente','en_curso')")->fetchColumn()) { $pdo->exec('ROLLBACK'); $error = 'Ya hay una búsqueda en curso. Espera a que termine.'; }
        else {
            $stmt = $pdo->prepare("INSERT INTO busquedas (tipo, consulta, estado, creada, modelo) VALUES (?, ?, 'pendiente', ?, ?)");
            $stmt->execute([$tipo, $consulta, date('Y-m-d H:i:s'), $modelo]); $id = (int)$pdo->lastInsertId(); $pdo->exec('COMMIT');
            $comando = 'nohup python3 ' . escapeshellarg(__DIR__ . '/../scripts/buscar_vacantes.py') . ' ' . $id . ' >/dev/null 2>&1 &';
            exec($comando);
            header('Location: buscar.php'); exit;
        }
    }
}
$busquedas = $pdo->query('SELECT * FROM busquedas ORDER BY id DESC LIMIT 30')->fetchAll();
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$titulo = 'Buscar trabajo'; require __DIR__ . '/_header.php';
?>
<h1>Buscar trabajo</h1><p>Elige qué tipo de trabajo quieres buscar. Codex revisará vacantes y guardará los resultados; tú decides si postular.</p>
<?php if ($error): ?><div class="alert alert-warning"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="panel p-3 mb-4"><input type="hidden" name="token" value="<?= e($_SESSION['token_busqueda']) ?>"><label for="tipo" class="form-label">¿Qué trabajo buscas?</label><select id="tipo" class="form-select mb-3" name="tipo"><?php foreach ($tipos as $valor=>$nombre): ?><option value="<?= e($valor) ?>"><?= e($nombre) ?></option><?php endforeach; ?></select><label for="consulta" class="form-label">Más detalles (opcional)</label><input id="consulta" class="form-control mb-3" name="consulta" maxlength="500" placeholder="Por ejemplo: remoto, Excel o atención por chat"><label for="modelo" class="form-label">Modelo de búsqueda</label><select id="modelo" class="form-select mb-3" name="modelo"><?php foreach ($modelos as $valor=>$nombre): ?><option value="<?= e($valor) ?>"><?= e($nombre) ?></option><?php endforeach; ?></select><button class="btn btn-primary">Buscar vacantes</button></form>
<h2 class="h4">Historial de búsquedas</h2>
<?php if (!$busquedas): ?><p>Aún no hay búsquedas.</p><?php endif; ?>
<?php foreach ($busquedas as $b): $activas = in_array($b['estado'], ['pendiente','en_curso'], true); ?>
<article class="panel p-3"><h3 class="h5"><?= e($tipos[$b['tipo']] ?? $b['tipo']) ?><?= $b['consulta'] ? ' — '.e($b['consulta']) : '' ?></h3><p><?= e($b['creada']) ?> · <?= e($modelos[$b['modelo'] ?? ''] ?? 'Modelo no registrado') ?> · <strong><?= e(['pendiente'=>'Preparando', 'en_curso'=>'Buscando', 'finalizada'=>'Finalizada', 'error'=>'No se pudo completar'][$b['estado']] ?? $b['estado']) ?></strong></p><?php if ($b['detalle']): ?><details <?= $b['estado'] === 'error' ? 'open' : '' ?>><summary>Ver detalle</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere"><?= e($b['detalle']) ?></pre></details><?php endif; ?><?php if ($b['resultado']): $resultados = json_decode($b['resultado'], true); ?><p><?= count($resultados ?: []) ?> vacantes nuevas o actualizadas. <a href="vacantes.php">Ver vacantes actuales</a></p><?php if (!empty($resultados)): ?><details><summary>Ver resultados de esta búsqueda</summary><ul><?php foreach ($resultados as $resultado): ?><li><?= e($resultado['title'] ?? 'Vacante') ?> — <?= e($resultado['company'] ?? 'Empresa desconocida') ?></li><?php endforeach; ?></ul></details><?php endif; ?><?php endif; ?></article>
<?php endforeach; ?>
<?php if (array_filter($busquedas, fn($b) => in_array($b['estado'], ['pendiente','en_curso'], true))): ?><script>setTimeout(() => location.reload(), 10000);</script><?php endif; ?>
<?php require __DIR__ . '/_footer.php'; ?>
