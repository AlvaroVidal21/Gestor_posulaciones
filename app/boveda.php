<?php
/**
 * app/boveda.php
 * Bóveda de cuentas y contraseñas cifradas (DEC-022 en docs/05_decisiones.md).
 *
 * Para qué sirve: guardar los accesos a los portales que el usuario usa en su
 * búsqueda (por ejemplo el Certificado Único Laboral, cuyo usuario es el DNI)
 * sin dejar las contraseñas en texto plano dentro del archivo SQLite.
 *
 * Cómo se cifra:
 * - La llave de 32 bytes se deriva de la *frase maestra* con PBKDF2-SHA256 y
 *   600 000 iteraciones, usando una sal aleatoria guardada en boveda_config.
 * - Cada contraseña se cifra con AES-256-GCM y un nonce (IV) aleatorio de 12
 *   bytes por registro, con tag de autenticación de 16 bytes guardado aparte.
 *   Si el tag no valida, descifrar devuelve null: GCM detecta la contraseña
 *   incorrecta y también el dato alterado.
 * - Se usa OpenSSL y no sodium porque esta máquina no tiene la extensión
 *   sodium; AES-256-GCM está disponible en OpenSSL 4.
 *
 * Reglas de seguridad que este archivo sostiene:
 * - La frase maestra nunca se guarda: se recibe en el request, se usa para
 *   derivar la llave y se descarta. No va a la base, ni a la sesión, ni a un
 *   archivo, ni a la URL, ni a un log.
 * - La contraseña en claro sólo existe en memoria durante el request en el que
 *   se guarda o se pide. boveda_listar_cuentas() no devuelve el material
 *   cifrado, así que una página que lista cuentas no puede mostrar la clave.
 * - El texto plano de la contraseña no se escribe nunca en la base.
 * - Todas las consultas usan sentencias preparadas.
 *
 * La llave derivada puede quedar en la sesión del servidor (ver
 * boveda_sesion_abrir() al final del archivo): así, después de escribir la
 * frase una vez, mostrar una clave es un clic. Lo que se guarda es la llave
 * de 32 bytes, nunca la frase, y se borra al cerrar la bóveda o a los 30
 * minutos. La llave vive en el archivo de sesión local del servidor, no en el
 * navegador: la cookie sólo lleva el identificador de sesión.
 *
 * Todas las funciones aceptan un PDO explícito opcional, igual que el resto de
 * app/: así las pruebas corren sobre una base temporal.
 */

require_once __DIR__ . '/config.php';

/** Algoritmo de cifrado autenticado usado para cada contraseña. */
const BOVEDA_CIFRADO = 'aes-256-gcm';

/** Iteraciones de PBKDF2-SHA256 para derivar la llave (decisión en DEC-022). */
const BOVEDA_ITERACIONES = 600000;

/** Longitud en bytes de la llave derivada (AES-256). */
const BOVEDA_LONGITUD_LLAVE = 32;

/** Texto conocido que se cifra como verificador de la frase maestra. */
const BOVEDA_TEXTO_VERIFICADOR = 'boveda-gestor-postulaciones-v1';

/** Prefijo de versión del verificador guardado en boveda_config. */
const BOVEDA_VERSION_VERIFICADOR = 'v1';

/**
 * Lee la fila única de configuración de la bóveda.
 *
 * @param PDO $pdo Conexión a la base
 * @return array|null Fila con sal, verificador e iteraciones, o null si falta
 */
function boveda_leer_config(PDO $pdo): ?array {
    $stmt = $pdo->query('SELECT * FROM boveda_config WHERE id = 1');
    $fila = $stmt->fetch();

    return $fila === false ? null : $fila;
}

/**
 * Crea la configuración de la bóveda si no existe y la devuelve.
 *
 * Es idempotente: usa INSERT OR IGNORE y, si la fila ya existe, no cambia ni
 * la sal ni las iteraciones. El verificador se crea cifrando un texto
 * conocido con la llave derivada de la frase maestra: así se puede comprobar
 * más tarde si una frase es la misma sin guardar la frase.
 *
 * Si se llama sin frase sobre una base nueva, la sal queda creada y el
 * verificador vacío; la primera frase que se use para guardar lo sella.
 *
 * @param string $frase Frase maestra, sólo si es la primera vez (se descarta)
 * @param PDO|null $pdo Conexión opcional; por defecto la de config.php
 * @return array Fila de configuración con sal, verificador e iteraciones
 */
function boveda_configurar(string $frase = '', ?PDO $pdo = null): array {
    $pdo ??= obtener_conexion();

    $config = boveda_leer_config($pdo);

    if ($config !== null) {
        if (trim((string) $config['verificador']) === '' && $frase !== '') {
            $config = boveda_sellar_verificador($frase, $config, $pdo);
        }

        return $config;
    }

    $sal = base64_encode(random_bytes(16));
    $iteraciones = BOVEDA_ITERACIONES;
    $verificador = $frase === '' ? '' : boveda_crear_verificador($frase, $sal, $iteraciones);

    $stmt = $pdo->prepare(
        'INSERT OR IGNORE INTO boveda_config (id, sal, verificador, iteraciones, creada)
         VALUES (1, :sal, :verificador, :iteraciones, :creada)'
    );
    $stmt->execute([
        ':sal'          => $sal,
        ':verificador'  => $verificador,
        ':iteraciones'  => $iteraciones,
        ':creada'       => date('Y-m-d H:i:s'),
    ]);

    // Si otra ejecución ganó la carrera entre la lectura y el INSERT, manda la
    // fila que ya existe: la sal no se reemplaza nunca.
    return boveda_leer_config($pdo) ?? [
        'id'           => 1,
        'sal'          => $sal,
        'verificador'  => $verificador,
        'iteraciones'  => $iteraciones,
    ];
}

/**
 * Sella el verificador de una configuración que todavía no lo tenía.
 *
 * Sólo escribe si el verificador sigue vacío, para no pisar el de otra
 * ejecución concurrente.
 *
 * @param string $frase Frase maestra (se descarta)
 * @param array $config Fila de configuración con sal e iteraciones
 * @param PDO|null $pdo Conexión opcional
 * @return array Fila de configuración ya sellada
 */
function boveda_sellar_verificador(string $frase, array $config, ?PDO $pdo = null): array {
    $pdo ??= obtener_conexion();

    $verificador = boveda_crear_verificador($frase, (string) $config['sal'], (int) $config['iteraciones']);

    $stmt = $pdo->prepare("UPDATE boveda_config SET verificador = :verificador WHERE id = 1 AND verificador = ''");
    $stmt->execute([':verificador' => $verificador]);

    return boveda_leer_config($pdo) ?? $config;
}

/**
 * Cifra el texto conocido que sirve de verificador.
 *
 * Se guarda como "v1:cifrado:iv:tag", todo en base64, para poder leerlo con
 * una sola columna TEXT.
 *
 * @param string $frase Frase maestra (se descarta)
 * @param string $sal Sal en base64
 * @param int $iteraciones Iteraciones de PBKDF2
 * @return string Verificador listo para guardar
 */
function boveda_crear_verificador(string $frase, string $sal, int $iteraciones): string {
    $llave = boveda_derivar_con_sal($frase, $sal, $iteraciones);
    $datos = boveda_cifrar(BOVEDA_TEXTO_VERIFICADOR, $llave);

    return BOVEDA_VERSION_VERIFICADOR . ':' . $datos['cifrado'] . ':' . $datos['iv'] . ':' . $datos['tag'];
}

/**
 * Deriva la llave a partir de la frase maestra y de una sal conocida.
 *
 * @param string $frase Frase maestra (se descarta)
 * @param string $sal Sal en base64
 * @param int $iteraciones Iteraciones de PBKDF2
 * @return string Llave binaria de 32 bytes
 * @throws RuntimeException Si la sal guardada no es válida
 */
function boveda_derivar_con_sal(string $frase, string $sal, int $iteraciones): string {
    $sal_binaria = base64_decode($sal, true);

    if ($sal_binaria === false || $sal_binaria === '') {
        throw new RuntimeException('La sal de la bóveda está corrupta. Revisá la tabla boveda_config.');
    }

    return hash_pbkdf2('sha256', $frase, $sal_binaria, max(1, $iteraciones), BOVEDA_LONGITUD_LLAVE, true);
}

/**
 * Deriva la llave de la bóveda con la sal y las iteraciones guardadas.
 *
 * @param string $frase Frase maestra (se descarta)
 * @param PDO|null $pdo Conexión opcional
 * @return string Llave binaria de 32 bytes
 */
function boveda_derivar_llave(string $frase, ?PDO $pdo = null): string {
    $config = boveda_configurar('', $pdo);

    return boveda_derivar_con_sal($frase, (string) $config['sal'], (int) $config['iteraciones']);
}

/**
 * Comprueba si una frase maestra es la misma con la que se configuró la bóveda.
 *
 * No guarda la frase: descifra el verificador y compara con hash_equals.
 *
 * @param string $frase Frase maestra (se descarta)
 * @param PDO|null $pdo Conexión opcional
 * @return bool true si la frase coincide
 */
function boveda_verificar_frase(string $frase, ?PDO $pdo = null): bool {
    if ($frase === '') {
        return false;
    }

    $config = boveda_configurar('', $pdo);
    $partes = explode(':', (string) $config['verificador']);

    if (count($partes) !== 4 || $partes[0] !== BOVEDA_VERSION_VERIFICADOR) {
        return false;
    }

    try {
        $llave = boveda_derivar_con_sal($frase, (string) $config['sal'], (int) $config['iteraciones']);
    } catch (RuntimeException $e) {
        return false;
    }

    $texto = boveda_descifrar($partes[1], $partes[2], $partes[3], $llave);

    return $texto !== null && hash_equals(BOVEDA_TEXTO_VERIFICADOR, $texto);
}

/**
 * Cifra un texto con AES-256-GCM y un IV aleatorio.
 *
 * @param string $texto Texto a cifrar (la contraseña)
 * @param string $llave Llave binaria de 32 bytes
 * @return array{cifrado: string, iv: string, tag: string} Los tres valores en base64
 * @throws InvalidArgumentException Si la llave no mide 32 bytes
 * @throws RuntimeException Si OpenSSL no puede cifrar
 */
function boveda_cifrar(string $texto, string $llave): array {
    if (strlen($llave) !== BOVEDA_LONGITUD_LLAVE) {
        throw new InvalidArgumentException('La llave de la bóveda debe tener 32 bytes.');
    }

    $iv = random_bytes(12);
    $tag = '';
    $cifrado = openssl_encrypt($texto, BOVEDA_CIFRADO, $llave, OPENSSL_RAW_DATA, $iv, $tag, '', 16);

    if ($cifrado === false || strlen($tag) !== 16) {
        throw new RuntimeException('No se pudo cifrar la contraseña con AES-256-GCM.');
    }

    return [
        'cifrado' => base64_encode($cifrado),
        'iv'      => base64_encode($iv),
        'tag'     => base64_encode($tag),
    ];
}

/**
 * Descifra un texto cifrado con boveda_cifrar().
 *
 * @param string $cifrado Ciphertext en base64
 * @param string $iv IV en base64
 * @param string $tag Tag de autenticación en base64
 * @param string $llave Llave binaria de 32 bytes
 * @return string|null Texto en claro, o null si el tag no valida (frase
 *   incorrecta, dato alterado o material cifrado ilegible)
 */
function boveda_descifrar(string $cifrado, string $iv, string $tag, string $llave): ?string {
    $cifrado_binario = base64_decode($cifrado, true);
    $iv_binario = base64_decode($iv, true);
    $tag_binario = base64_decode($tag, true);

    if ($cifrado_binario === false || $iv_binario === false || $tag_binario === false) {
        return null;
    }

    // GCM exige un nonce de 12 bytes y un tag de 16: cualquier otra longitud es
    // material alterado, no una contraseña que se pueda intentar.
    if (strlen($llave) !== BOVEDA_LONGITUD_LLAVE || strlen($iv_binario) !== 12 || strlen($tag_binario) !== 16) {
        return null;
    }

    $texto = openssl_decrypt($cifrado_binario, BOVEDA_CIFRADO, $llave, OPENSSL_RAW_DATA, $iv_binario, $tag_binario);

    return $texto === false ? null : $texto;
}

/**
 * Comprueba que una URL sea http o https.
 *
 * @param string $url URL a validar
 * @return bool true si es una URL web válida
 */
function boveda_url_valida(string $url): bool {
    $partes = parse_url($url);

    if (!is_array($partes) || empty($partes['scheme']) || empty($partes['host'])) {
        return false;
    }

    if (!in_array(strtolower((string) $partes['scheme']), ['http', 'https'], true)) {
        return false;
    }

    return filter_var($url, FILTER_VALIDATE_URL) !== false;
}

/**
 * Guarda o actualiza una cuenta de la bóveda.
 *
 * Valida portal y usuario no vacíos y, si viene URL, que sea http o https.
 * Cifra la contraseña sólo si se envía: al editar una cuenta sin escribir una
 * contraseña nueva se conserva la que ya estaba guardada. El upsert es por
 * (portal, usuario), así que guardar dos veces el mismo acceso no lo duplica.
 *
 * La frase maestra se verifica antes de escribir: con una frase distinta a la
 * configurada se rechaza el guardado, porque el secreto quedaría cifrado con
 * una llave que después nadie podría reconstruir.
 *
 * @param array $datos Campos del formulario: portal, url, usuario, contrasena, notas
 * @param string $frase Frase maestra (se descarta)
 * @param PDO|null $pdo Conexión opcional
 * @return int Id de la cuenta guardada
 * @throws InvalidArgumentException Si los datos o la frase no son válidos
 */
function boveda_guardar_cuenta(array $datos, string $frase, ?PDO $pdo = null): int {
    $pdo ??= obtener_conexion();

    $portal = trim((string) ($datos['portal'] ?? ''));
    $usuario = trim((string) ($datos['usuario'] ?? ''));
    $url = trim((string) ($datos['url'] ?? ''));
    $notas = trim((string) ($datos['notas'] ?? ''));
    $contrasena = (string) ($datos['contrasena'] ?? '');

    if ($portal === '') {
        throw new InvalidArgumentException('El portal es obligatorio.');
    }

    if ($usuario === '') {
        throw new InvalidArgumentException('El usuario del portal es obligatorio.');
    }

    if ($url !== '' && !boveda_url_valida($url)) {
        throw new InvalidArgumentException('La URL debe empezar con http:// o https:// y ser una dirección válida.');
    }

    if ($frase === '') {
        throw new InvalidArgumentException('La frase maestra es obligatoria: sin ella no se puede cifrar la contraseña.');
    }

    // Crea la sal si es la primera vez y, si corresponde, sella el verificador
    // con esta frase antes de comprobarla.
    boveda_configurar($frase, $pdo);

    if (!boveda_verificar_frase($frase, $pdo)) {
        throw new InvalidArgumentException('La frase maestra no coincide con la configurada.');
    }

    $secreto = null;
    $iv = null;
    $tag = null;

    if ($contrasena !== '') {
        $cifrado = boveda_cifrar($contrasena, boveda_derivar_llave($frase, $pdo));
        $secreto = $cifrado['cifrado'];
        $iv = $cifrado['iv'];
        $tag = $cifrado['tag'];
    }

    // ON CONFLICT conserva la contraseña anterior cuando el formulario no trae
    // una nueva (COALESCE deja el valor que ya estaba).
    $stmt = $pdo->prepare(
        'INSERT INTO cuentas (portal, url, usuario, notas, secreto_cifrado, iv, tag, creada, actualizada)
         VALUES (:portal, :url, :usuario, :notas, :secreto, :iv, :tag, :creada, :actualizada)
         ON CONFLICT (portal, usuario) DO UPDATE SET
             url             = excluded.url,
             notas           = excluded.notas,
             secreto_cifrado = COALESCE(excluded.secreto_cifrado, cuentas.secreto_cifrado),
             iv              = COALESCE(excluded.iv, cuentas.iv),
             tag             = COALESCE(excluded.tag, cuentas.tag),
             actualizada     = excluded.actualizada'
    );
    $stmt->execute([
        ':portal'      => $portal,
        ':url'         => $url === '' ? null : $url,
        ':usuario'     => $usuario,
        ':notas'       => $notas === '' ? null : $notas,
        ':secreto'     => $secreto,
        ':iv'          => $iv,
        ':tag'         => $tag,
        ':creada'      => date('Y-m-d H:i:s'),
        ':actualizada' => date('Y-m-d H:i:s'),
    ]);

    $stmt_id = $pdo->prepare('SELECT id FROM cuentas WHERE portal = :portal AND usuario = :usuario');
    $stmt_id->execute([':portal' => $portal, ':usuario' => $usuario]);

    return (int) $stmt_id->fetchColumn();
}

/**
 * Lista las cuentas de la bóveda.
 *
 * Nunca devuelve `secreto_cifrado`, `iv` ni `tag`: la lista sólo dice si hay
 * una contraseña guardada (`tiene_clave`). La clave se pide aparte, cuenta por
 * cuenta, con boveda_obtener_clave().
 *
 * @param PDO|null $pdo Conexión opcional
 * @return array Cuentas ordenadas por portal y usuario
 */
function boveda_listar_cuentas(?PDO $pdo = null): array {
    $pdo ??= obtener_conexion();

    $stmt = $pdo->query(
        "SELECT id, portal, url, usuario, notas, creada, actualizada,
                CASE WHEN secreto_cifrado IS NOT NULL AND secreto_cifrado <> '' THEN 1 ELSE 0 END AS tiene_clave
         FROM cuentas
         ORDER BY portal COLLATE NOCASE, usuario COLLATE NOCASE"
    );
    $cuentas = $stmt->fetchAll();

    foreach ($cuentas as &$cuenta) {
        $cuenta['tiene_clave'] = (bool) $cuenta['tiene_clave'];
    }
    unset($cuenta);

    return $cuentas;
}

/**
 * Descifra la contraseña de una cuenta puntual.
 *
 * Si la frase maestra no coincide con la configurada, devuelve null sin tocar
 * el material cifrado. La contraseña en claro queda sólo en memoria del
 * request que la pidió.
 *
 * @param int $id Id de la cuenta
 * @param string $frase Frase maestra (se descarta)
 * @param PDO|null $pdo Conexión opcional
 * @return string|null Contraseña en claro, o null si no se puede descifrar
 */
function boveda_obtener_clave(int $id, string $frase, ?PDO $pdo = null): ?string {
    $pdo ??= obtener_conexion();

    if ($id <= 0 || $frase === '') {
        return null;
    }

    if (!boveda_verificar_frase($frase, $pdo)) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT secreto_cifrado, iv, tag FROM cuentas WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch();

    if ($fila === false || trim((string) $fila['secreto_cifrado']) === '') {
        return null;
    }

    try {
        $llave = boveda_derivar_llave($frase, $pdo);
    } catch (RuntimeException $e) {
        return null;
    }

    return boveda_descifrar((string) $fila['secreto_cifrado'], (string) $fila['iv'], (string) $fila['tag'], $llave);
}

/**
 * Elimina una cuenta de la bóveda.
 *
 * @param int $id Id de la cuenta
 * @param PDO|null $pdo Conexión opcional
 * @return bool true si se borró una fila, false si la cuenta no existía
 */
function boveda_eliminar_cuenta(int $id, ?PDO $pdo = null): bool {
    $pdo ??= obtener_conexion();

    if ($id <= 0) {
        return false;
    }

    $stmt = $pdo->prepare('DELETE FROM cuentas WHERE id = :id');
    $stmt->execute([':id' => $id]);

    return $stmt->rowCount() > 0;
}

/**
 * Descifra la contraseña de una cuenta usando una llave ya derivada.
 *
 * Es la variante de boveda_obtener_clave() para cuando la llave viene de la
 * sesión del servidor y no hace falta volver a pedir la frase maestra. No
 * acepta la frase: recibe la llave, valida que mida 32 bytes y delega en GCM,
 * que devuelve null si la llave es otra o el dato fue alterado.
 *
 * Nunca devuelve el material cifrado: eso queda dentro de app/.
 *
 * @param int $id Id de la cuenta
 * @param string $llave Llave binaria de 32 bytes (por ejemplo la de la sesión)
 * @param PDO|null $pdo Conexión opcional
 * @return string|null Contraseña en claro, o null si no se puede descifrar
 */
function boveda_clave_con_llave(int $id, string $llave, ?PDO $pdo = null): ?string {
    $pdo ??= obtener_conexion();

    if ($id <= 0 || strlen($llave) !== BOVEDA_LONGITUD_LLAVE) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT secreto_cifrado, iv, tag FROM cuentas WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch();

    if ($fila === false || trim((string) $fila['secreto_cifrado']) === '') {
        return null;
    }

    return boveda_descifrar((string) $fila['secreto_cifrado'], (string) $fila['iv'], (string) $fila['tag'], $llave);
}

/* ─── Sesión de la bóveda ───────────────────────────────────────────────
   La llave derivada vive en la sesión del servidor (archivo de sesión local,
   del lado del servidor) durante 30 minutos, para que «Ver clave» sea un
   clic. La frase maestra no se guarda nunca: se recibe, se verifica, se
   deriva la llave y se descarta. */

/** Nombre de la clave de sesión donde vive la llave derivada (en base64). */
const BOVEDA_SESION_LLAVE = 'boveda_llave';

/** Nombre de la clave de sesión donde vive el vencimiento de la llave. */
const BOVEDA_SESION_EXPIRA = 'boveda_expira';

/** Minutos que la llave derivada sigue sirviendo dentro de la sesión. */
const BOVEDA_SESION_MINUTOS = 30;

/**
 * Verifica la frase maestra y guarda la llave derivada en la sesión.
 *
 * Si la frase no coincide con la configurada no guarda nada y devuelve false.
 * La llave se guarda en base64 dentro de $_SESSION y vence a los 30 minutos
 * (BOVEDA_SESION_MINUTOS). La frase maestra no se guarda en ningún lado.
 *
 * @param string $frase Frase maestra (se descarta)
 * @param PDO|null $pdo Conexión opcional
 * @return bool true si la frase era la correcta y la bóveda quedó abierta
 */
function boveda_sesion_abrir(string $frase, ?PDO $pdo = null): bool {
    if ($frase === '' || !boveda_verificar_frase($frase, $pdo)) {
        return false;
    }

    try {
        $llave = boveda_derivar_llave($frase, $pdo);
    } catch (RuntimeException $e) {
        return false;
    }

    $_SESSION[BOVEDA_SESION_LLAVE] = base64_encode($llave);
    $_SESSION[BOVEDA_SESION_EXPIRA] = time() + BOVEDA_SESION_MINUTOS * 60;

    return true;
}

/**
 * Devuelve la llave de la bóveda guardada en la sesión.
 *
 * Si no hay llave, si venció o si el valor guardado no es una llave válida,
 * borra lo que haya en la sesión y devuelve null.
 *
 * @return string|null Llave binaria de 32 bytes, o null si la bóveda está cerrada
 */
function boveda_sesion_llave(): ?string {
    $guardada = $_SESSION[BOVEDA_SESION_LLAVE] ?? null;
    $expira = (int) ($_SESSION[BOVEDA_SESION_EXPIRA] ?? 0);

    if (!is_string($guardada) || $guardada === '') {
        return null;
    }

    if ($expira <= time()) {
        boveda_sesion_cerrar();
        return null;
    }

    $llave = base64_decode($guardada, true);

    if ($llave === false || strlen($llave) !== BOVEDA_LONGITUD_LLAVE) {
        boveda_sesion_cerrar();
        return null;
    }

    return $llave;
}

/**
 * Cierra la bóveda: borra la llave y su vencimiento de la sesión.
 *
 * No toca el resto de la sesión (por ejemplo el token de la página).
 *
 * @return void
 */
function boveda_sesion_cerrar(): void {
    unset($_SESSION[BOVEDA_SESION_LLAVE], $_SESSION[BOVEDA_SESION_EXPIRA]);
}
