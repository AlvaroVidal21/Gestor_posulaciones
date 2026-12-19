<?php
/**
 * tests/prueba_boveda.php
 * Pruebas de la bóveda de cuentas y contraseñas cifradas
 * (DEC-022 en docs/05_decisiones.md).
 *
 * Uso: php tests/prueba_boveda.php
 *
 * Trabaja sobre bases temporales creadas en el directorio temporal del
 * sistema (sys_get_temp_dir()), nunca sobre database/gestor_postulaciones.sqlite:
 *   - una base vacía donde corre la migración, para probar cifrado y CRUD;
 *   - una base armada desde database/schema.sql, para comprobar que el
 *     esquema también crea las dos tablas.
 * Los archivos y el directorio se borran al terminar.
 *
 * Las funciones del modelo aceptan un PDO explícito (misma convención que
 * tests/prueba_asistente.php), así que la base real nunca se abre.
 */

require_once __DIR__ . '/../app/boveda.php';
require_once __DIR__ . '/../database/migrar_cuentas.php';

$fallos = 0;
$total = 0;

/**
 * Compara dos valores con igualdad estricta.
 */
function igual($esperado, $real, string $mensaje): void {
    global $fallos, $total;
    $total++;
    if ($esperado === $real) {
        return;
    }
    $fallos++;
    echo "FALLA: {$mensaje}\n";
    echo '  esperado: ' . var_export($esperado, true) . "\n";
    echo '  real:     ' . var_export($real, true) . "\n";
}

/**
 * Comprueba que una condición sea verdadera.
 */
function cierto($condicion, string $mensaje): void {
    igual(true, (bool) $condicion, $mensaje);
}

/**
 * Comprueba que una llamada lance InvalidArgumentException.
 */
function lanza_excepcion(callable $fn, string $mensaje): void {
    global $fallos, $total;
    $total++;
    try {
        $fn();
        $fallos++;
        echo "FALLA: {$mensaje} (no lanzó excepción)\n";
    } catch (InvalidArgumentException $e) {
        return;
    } catch (Throwable $e) {
        $fallos++;
        echo "FALLA: {$mensaje} (lanzó " . get_class($e) . ")\n";
    }
}

/**
 * Invierte el primer byte de un valor en base64.
 *
 * Sirve para alterar el tag, el IV o el ciphertext sin cambiar su longitud,
 * y así comprobar que GCM detecta la manipulación.
 */
function alterar_base64(string $valor): string {
    $binario = base64_decode($valor, true);
    if ($binario === false || $binario === '') {
        return $valor . 'x';
    }
    $binario[0] = chr(ord($binario[0]) ^ 0xFF);

    return base64_encode($binario);
}

/**
 * Abre una base SQLite de prueba con los atributos que usa la aplicación.
 */
function abrir_base_prueba(string $ruta): PDO {
    $pdo = new PDO('sqlite:' . $ruta);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    return $pdo;
}

// ─── Preparación de las bases temporales ────────────────────────────────
$directorio = sys_get_temp_dir() . '/prueba_boveda_' . bin2hex(random_bytes(6));
if (!mkdir($directorio, 0700, true) && !is_dir($directorio)) {
    echo "No se pudo crear el directorio temporal de la prueba.\n";
    exit(1);
}
$ruta_base = $directorio . '/boveda.sqlite';
$ruta_esquema = $directorio . '/esquema.sqlite';
$pdo = abrir_base_prueba($ruta_base);

$frase = 'frase maestra correcta 2026';
$frase_incorrecta = 'frase maestra equivocada 2026';
$texto_secreto = 'Clave-#2026/ñandú·8pá$$';

// ─── 1. Migración idempotente ───────────────────────────────────────────
cierto(!existe_tabla_cuentas($pdo, 'cuentas'), 'La base temporal arranca sin la tabla cuentas');
cierto(!existe_tabla_cuentas($pdo, 'boveda_config'), 'La base temporal arranca sin la tabla boveda_config');
igual(true, migrar_cuentas($pdo), 'migrar_cuentas crea las tablas la primera vez');
igual(false, migrar_cuentas($pdo), 'migrar_cuentas es idempotente: la segunda vez no hace nada');
cierto(existe_tabla_cuentas($pdo, 'cuentas'), 'Después de migrar existe la tabla cuentas');
cierto(existe_tabla_cuentas($pdo, 'boveda_config'), 'Después de migrar existe la tabla boveda_config');

// ─── 2. schema.sql también crea las dos tablas ──────────────────────────
$pdo_esquema = abrir_base_prueba($ruta_esquema);
$esquema = file_get_contents(__DIR__ . '/../database/schema.sql');
cierto(is_string($esquema) && $esquema !== '', 'schema.sql se puede leer');
$pdo_esquema->exec((string) $esquema);
cierto(existe_tabla_cuentas($pdo_esquema, 'cuentas'), 'schema.sql crea la tabla cuentas');
cierto(existe_tabla_cuentas($pdo_esquema, 'boveda_config'), 'schema.sql crea la tabla boveda_config');
$pdo_esquema = null;
@unlink($ruta_esquema);

// ─── 3. Configuración: sal y verificador se crean una sola vez ──────────
$config = boveda_configurar($frase, $pdo);
cierto(isset($config['sal'], $config['verificador'], $config['iteraciones']), 'La configuración devuelve sal, verificador e iteraciones');
igual(16, strlen((string) base64_decode((string) $config['sal'], true)), 'La sal son 16 bytes aleatorios');
igual(BOVEDA_ITERACIONES, (int) $config['iteraciones'], 'La configuración guarda las iteraciones de PBKDF2');
cierto(trim((string) $config['verificador']) !== '', 'La configuración guarda un verificador de la frase');
igual(1, (int) $pdo->query('SELECT COUNT(*) FROM boveda_config')->fetchColumn(), 'La configuración ocupa una sola fila');

$config_otra_vez = boveda_configurar($frase, $pdo);
igual($config['sal'], $config_otra_vez['sal'], 'La segunda llamada conserva la misma sal');
igual($config['verificador'], $config_otra_vez['verificador'], 'La segunda llamada conserva el mismo verificador');
$config_sin_frase = boveda_configurar('', $pdo);
igual($config['sal'], $config_sin_frase['sal'], 'boveda_configurar() sin frase devuelve la configuración existente');
igual(1, (int) $pdo->query('SELECT COUNT(*) FROM boveda_config')->fetchColumn(), 'Configurar de nuevo no duplica la fila de configuración');

// ─── 4. Derivación de la llave ──────────────────────────────────────────
$llave = boveda_derivar_llave($frase, $pdo);
igual(32, strlen($llave), 'boveda_derivar_llave devuelve 32 bytes binarios');
igual($llave, boveda_derivar_llave($frase, $pdo), 'La derivación es determinista con la misma frase y sal');
cierto($llave !== boveda_derivar_llave($frase_incorrecta, $pdo), 'Otra frase deriva otra llave');

// ─── 5. Verificación de la frase maestra ────────────────────────────────
cierto(boveda_verificar_frase($frase, $pdo), 'La frase correcta valida contra el verificador');
cierto(!boveda_verificar_frase($frase_incorrecta, $pdo), 'Una frase incorrecta no valida');
cierto(!boveda_verificar_frase('', $pdo), 'Una frase vacía no valida');

// ─── 6. Cifrado y descifrado directo ────────────────────────────────────
$cifrado = boveda_cifrar($texto_secreto, $llave);
cierto(isset($cifrado['cifrado'], $cifrado['iv'], $cifrado['tag']), 'boveda_cifrar devuelve cifrado, iv y tag');
igual(12, strlen((string) base64_decode($cifrado['iv'], true)), 'El IV es un nonce de 12 bytes');
igual(16, strlen((string) base64_decode($cifrado['tag'], true)), 'El tag GCM tiene 16 bytes');
igual($texto_secreto, boveda_descifrar($cifrado['cifrado'], $cifrado['iv'], $cifrado['tag'], $llave), 'Descifrar con la llave correcta devuelve el texto exacto');
$cifrado_dos = boveda_cifrar($texto_secreto, $llave);
cierto($cifrado['iv'] !== $cifrado_dos['iv'], 'Cada cifrado usa un IV aleatorio distinto');
cierto($cifrado['cifrado'] !== $cifrado_dos['cifrado'], 'Dos cifrados del mismo texto no producen el mismo ciphertext');

igual(null, boveda_descifrar($cifrado['cifrado'], $cifrado['iv'], alterar_base64($cifrado['tag']), $llave), 'Un tag alterado no descifra');
igual(null, boveda_descifrar(alterar_base64($cifrado['cifrado']), $cifrado['iv'], $cifrado['tag'], $llave), 'Un ciphertext alterado no descifra');
igual(null, boveda_descifrar($cifrado['cifrado'], alterar_base64($cifrado['iv']), $cifrado['tag'], $llave), 'Un IV alterado no descifra');
igual(null, boveda_descifrar($cifrado['cifrado'], $cifrado['iv'], $cifrado['tag'], boveda_derivar_llave($frase_incorrecta, $pdo)), 'Una llave derivada de otra frase no descifra');
igual(null, boveda_descifrar('no-es-base64', $cifrado['iv'], $cifrado['tag'], $llave), 'Un cifrado ilegible devuelve null');

// ─── 7. Guardar y leer una cuenta ───────────────────────────────────────
$datos_cuenta = [
    'portal'     => 'Certificado Único Laboral',
    'url'        => 'https://www.gob.pe/certificado-unico-laboral',
    'usuario'    => '12345678',
    'contrasena' => $texto_secreto,
    'notas'      => 'Ingresar con el DNI. Renovar cada 3 meses.',
];
$id = boveda_guardar_cuenta($datos_cuenta, $frase, $pdo);
cierto($id > 0, 'boveda_guardar_cuenta devuelve el id de la cuenta creada');
igual($texto_secreto, boveda_obtener_clave($id, $frase, $pdo), 'La clave se descifra exactamente con la frase correcta');
igual(null, boveda_obtener_clave($id, $frase_incorrecta, $pdo), 'Una frase incorrecta devuelve null al pedir la clave');
igual(null, boveda_obtener_clave($id, '', $pdo), 'Una frase vacía devuelve null al pedir la clave');
igual(null, boveda_obtener_clave(999999, $frase, $pdo), 'Una cuenta inexistente devuelve null');

$fila = $pdo->query('SELECT * FROM cuentas WHERE id = ' . (int) $id)->fetch();
cierto(is_array($fila), 'La cuenta queda guardada en la tabla');
cierto((string) $fila['secreto_cifrado'] !== $texto_secreto, 'El secreto no se guarda en texto plano');
cierto(strpos((string) $fila['secreto_cifrado'], $texto_secreto) === false, 'El ciphertext no contiene el texto plano');
cierto(base64_decode((string) $fila['secreto_cifrado'], true) !== $texto_secreto, 'El ciphertext decodificado no es el texto plano');
igual(1, preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $fila['creada']), 'creada se guarda como YYYY-MM-DD HH:MM:SS');
igual(1, preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $fila['actualizada']), 'actualizada se guarda como YYYY-MM-DD HH:MM:SS');

// ─── 8. El listado no expone el material cifrado ────────────────────────
$cuentas = boveda_listar_cuentas($pdo);
igual(1, count($cuentas), 'El listado devuelve la única cuenta guardada');
foreach (['secreto_cifrado', 'iv', 'tag'] as $campo_prohibido) {
    cierto(!array_key_exists($campo_prohibido, $cuentas[0]), "boveda_listar_cuentas no devuelve el campo {$campo_prohibido}");
}
igual(true, $cuentas[0]['tiene_clave'], 'El listado marca tiene_clave cuando hay contraseña guardada');
igual('12345678', $cuentas[0]['usuario'], 'El listado devuelve el usuario');
igual('Certificado Único Laboral', $cuentas[0]['portal'], 'El listado devuelve el portal');
cierto(!in_array($texto_secreto, array_map('strval', $cuentas[0]), true), 'El listado no contiene la contraseña en claro');

// ─── 9. Upsert por portal + usuario ─────────────────────────────────────
$id_upsert = boveda_guardar_cuenta([
    'portal'     => 'Certificado Único Laboral',
    'url'        => 'https://www.gob.pe/cul',
    'usuario'    => '12345678',
    'contrasena' => 'Clave-Nueva-2027',
    'notas'      => 'Nota actualizada.',
], $frase, $pdo);
igual($id, $id_upsert, 'El upsert por portal y usuario devuelve el mismo id');
igual(1, count(boveda_listar_cuentas($pdo)), 'El upsert por portal y usuario no duplica la cuenta');
igual('Clave-Nueva-2027', boveda_obtener_clave($id, $frase, $pdo), 'El upsert reemplaza la contraseña anterior');

$fila_upsert = $pdo->query('SELECT * FROM cuentas WHERE id = ' . (int) $id)->fetch();
igual((string) $fila['creada'], (string) $fila_upsert['creada'], 'El upsert conserva la fecha de creación');
igual('https://www.gob.pe/cul', $fila_upsert['url'], 'El upsert actualiza la URL');
igual('Nota actualizada.', $fila_upsert['notas'], 'El upsert actualiza las notas');

boveda_guardar_cuenta([
    'portal'     => 'Certificado Único Laboral',
    'url'        => 'https://www.gob.pe/cul',
    'usuario'    => '12345678',
    'contrasena' => '',
    'notas'      => 'Edición sin tocar la clave.',
], $frase, $pdo);
igual('Clave-Nueva-2027', boveda_obtener_clave($id, $frase, $pdo), 'Editar sin contraseña conserva la clave guardada');
igual(true, boveda_listar_cuentas($pdo)[0]['tiene_clave'], 'Editar sin contraseña mantiene tiene_clave');

// ─── 10. Cuenta sin contraseña ──────────────────────────────────────────
$id_sin_clave = boveda_guardar_cuenta([
    'portal'  => 'Portal de prácticas',
    'usuario' => 'alva@ejemplo.com',
    'notas'   => 'Sólo usuario, sin clave guardada.',
], $frase, $pdo);
$listado = boveda_listar_cuentas($pdo);
igual(2, count($listado), 'Se guardó una segunda cuenta con otro portal');
$cuenta_sin_clave = null;
foreach ($listado as $cuenta_listada) {
    if ((int) $cuenta_listada['id'] === $id_sin_clave) {
        $cuenta_sin_clave = $cuenta_listada;
    }
}
cierto($cuenta_sin_clave !== null, 'La cuenta sin contraseña aparece en el listado');
igual(false, $cuenta_sin_clave['tiene_clave'], 'Una cuenta sin contraseña marca tiene_clave en false');
igual(null, boveda_obtener_clave($id_sin_clave, $frase, $pdo), 'Una cuenta sin contraseña no devuelve clave');

// ─── 11. Validaciones de guardado ───────────────────────────────────────
lanza_excepcion(fn() => boveda_guardar_cuenta(['portal' => '   ', 'usuario' => '123'], $frase, $pdo), 'Un portal vacío se rechaza');
lanza_excepcion(fn() => boveda_guardar_cuenta(['portal' => 'Portal', 'usuario' => '  '], $frase, $pdo), 'Un usuario vacío se rechaza');
lanza_excepcion(fn() => boveda_guardar_cuenta(['portal' => 'Portal', 'usuario' => '123', 'url' => 'ftp://ejemplo.com'], $frase, $pdo), 'Una URL que no es http/https se rechaza');
lanza_excepcion(fn() => boveda_guardar_cuenta(['portal' => 'Portal', 'usuario' => '123', 'url' => 'no es una url'], $frase, $pdo), 'Una URL inválida se rechaza');
lanza_excepcion(fn() => boveda_guardar_cuenta(['portal' => 'Portal', 'usuario' => '123'], '', $pdo), 'Guardar sin frase maestra se rechaza');
lanza_excepcion(fn() => boveda_guardar_cuenta(['portal' => 'Portal', 'usuario' => '123', 'contrasena' => 'x'], $frase_incorrecta, $pdo), 'Guardar con frase maestra incorrecta se rechaza');
igual(2, count(boveda_listar_cuentas($pdo)), 'Ningún guardado rechazado escribe filas nuevas');

boveda_guardar_cuenta(['portal' => 'Portal', 'usuario' => '123', 'url' => 'http://ejemplo.com/x'], $frase, $pdo);
igual(3, count(boveda_listar_cuentas($pdo)), 'Una URL http válida se acepta');
cierto(in_array('http://ejemplo.com/x', array_column(boveda_listar_cuentas($pdo), 'url'), true), 'El listado devuelve la URL http guardada');

// ─── 12. Manipulación del material cifrado guardado ─────────────────────
$pdo->prepare('UPDATE cuentas SET tag = :tag WHERE id = :id')
    ->execute([':tag' => alterar_base64((string) $fila_upsert['tag']), ':id' => $id]);
igual(null, boveda_obtener_clave($id, $frase, $pdo), 'Con el tag alterado en la base no se descifra');

$pdo->prepare('UPDATE cuentas SET tag = :tag, secreto_cifrado = :secreto WHERE id = :id')
    ->execute([':tag' => $fila_upsert['tag'], ':secreto' => alterar_base64((string) $fila_upsert['secreto_cifrado']), ':id' => $id]);
igual(null, boveda_obtener_clave($id, $frase, $pdo), 'Con el ciphertext alterado en la base no se descifra');

$pdo->prepare('UPDATE cuentas SET secreto_cifrado = :secreto WHERE id = :id')
    ->execute([':secreto' => $fila_upsert['secreto_cifrado'], ':id' => $id]);
igual('Clave-Nueva-2027', boveda_obtener_clave($id, $frase, $pdo), 'Al restaurar el material cifrado vuelve a descifrar');

// ─── 13. Eliminar ───────────────────────────────────────────────────────
cierto(boveda_eliminar_cuenta($id, $pdo), 'boveda_eliminar_cuenta devuelve true al borrar');
igual(2, count(boveda_listar_cuentas($pdo)), 'La cuenta eliminada sale del listado');
igual(null, boveda_obtener_clave($id, $frase, $pdo), 'La cuenta eliminada ya no devuelve clave');
cierto(!boveda_eliminar_cuenta($id, $pdo), 'Eliminar una cuenta que ya no existe devuelve false');

// ─── 14. Sesión de la bóveda: llave derivada en la sesión del servidor ──
// Las pruebas corren por CLI, así que $_SESSION es un arreglo común: alcanza
// para comprobar el ciclo abrir → usar → vencer → cerrar sin abrir sesión real.
$_SESSION = [];
igual(null, boveda_sesion_llave(), 'Sin nada en la sesión, la bóveda está cerrada');

igual(false, boveda_sesion_abrir($frase_incorrecta, $pdo), 'boveda_sesion_abrir rechaza una frase incorrecta');
igual(null, boveda_sesion_llave(), 'Una frase incorrecta no deja llave disponible');
cierto(!isset($_SESSION['boveda_llave']), 'Una apertura fallida no escribe la llave en la sesión');
cierto(!isset($_SESSION['boveda_expira']), 'Una apertura fallida no escribe el vencimiento');

$antes_de_abrir = time();
cierto(boveda_sesion_abrir($frase, $pdo), 'boveda_sesion_abrir acepta la frase correcta');
igual(boveda_derivar_llave($frase, $pdo), boveda_sesion_llave(), 'La sesión guarda la misma llave que deriva la frase');
igual(32, strlen((string) boveda_sesion_llave()), 'La llave de la sesión son los 32 bytes de AES-256');
cierto((int) ($_SESSION['boveda_expira'] ?? 0) >= $antes_de_abrir + 1800, 'La llave vence 30 minutos después de abrir la bóveda');
cierto((int) ($_SESSION['boveda_expira'] ?? 0) <= time() + 1800, 'El vencimiento no se estira más allá de los 30 minutos');
cierto(strpos((string) serialize($_SESSION), $frase) === false, 'La frase maestra no queda guardada en la sesión');

// Vencida: el vencimiento en el pasado se detecta y se limpia solo.
$_SESSION['boveda_expira'] = time() - 1;
igual(null, boveda_sesion_llave(), 'Una llave vencida devuelve null');
cierto(!isset($_SESSION['boveda_llave']), 'Al vencer se borra la llave de la sesión');
cierto(!isset($_SESSION['boveda_expira']), 'Al vencer se borra el vencimiento de la sesión');

// Cerrar borra la llave aunque todavía no haya vencido.
boveda_sesion_abrir($frase, $pdo);
cierto(boveda_sesion_llave() !== null, 'Después de reabrir la bóveda la llave vuelve a estar disponible');
$_SESSION['token_cuentas'] = 'token-de-la-pagina';
boveda_sesion_cerrar();
igual(null, boveda_sesion_llave(), 'Cerrar la bóveda borra la llave');
cierto(!isset($_SESSION['boveda_llave']) && !isset($_SESSION['boveda_expira']), 'Cerrar borra también el vencimiento');
igual('token-de-la-pagina', $_SESSION['token_cuentas'], 'Cerrar no toca el resto de la sesión');

// La llave de la sesión descifra sin volver a pedir la frase maestra.
$id_sesion = boveda_guardar_cuenta([
    'portal'     => 'CUL',
    'url'        => 'https://www.empleosperu.gob.pe/',
    'usuario'    => '12345678',
    'contrasena' => $texto_secreto,
], $frase, $pdo);
cierto(boveda_sesion_abrir($frase, $pdo), 'La bóveda se abre para la cuenta recién guardada');
$llave_sesion = (string) boveda_sesion_llave();
igual($texto_secreto, boveda_clave_con_llave($id_sesion, $llave_sesion, $pdo), 'La llave de la sesión descifra la clave guardada');
igual(null, boveda_clave_con_llave($id_sesion, str_repeat('x', 32), $pdo), 'Una llave distinta no descifra');
igual(null, boveda_clave_con_llave($id_sesion, 'llave-corta', $pdo), 'Una llave de longitud inválida no descifra');
igual(null, boveda_clave_con_llave(999999, $llave_sesion, $pdo), 'Una cuenta inexistente no devuelve clave');

// ─── Limpieza ───────────────────────────────────────────────────────────
$pdo = null;
@unlink($ruta_base);
@rmdir($directorio);

echo "\nComprobaciones: {$total}\n";
if ($fallos > 0) {
    echo "Fallos: {$fallos}\n";
    exit(1);
}
echo "OK: todas las comprobaciones pasaron.\n";
