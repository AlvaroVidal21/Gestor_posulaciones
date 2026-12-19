<?php
/**
 * app/cuentas.php
 * Cuentas de portales, leídas y guardadas en job-search/credenciales-portales.md
 * (DEC-033).
 *
 * El archivo es la única fuente: lo usa la página Cuentas y lo leen los agentes.
 * Está fuera de git y con permisos 600. Las cuentas viven en la tabla Markdown
 * cuya primera columna es «Portal»; el resto del archivo se conserva tal cual.
 * Sin frase maestra ni cifrado, por decisión del usuario: todo es local.
 */

const CUENTAS_ARCHIVO = __DIR__ . '/../job-search/credenciales-portales.md';
const CUENTAS_COLUMNAS = ['Portal', 'URL', 'Usuario', 'Contraseña', 'Notas', 'Tipo'];
const CUENTAS_CAMPOS = ['portal', 'url', 'usuario', 'clave', 'notas', 'tipo'];
const CUENTAS_TIPOS = ['Postulaciones', 'Cursos'];

/** Divide una fila Markdown en celdas; «\|» es una barra dentro del texto. */
function cuentas_celdas(string $linea): array {
    $linea = preg_replace('/^\s*\||(?<!\\\\)\|\s*$/', '', $linea);
    return array_map(static function (string $celda): string {
        $celda = trim($celda);
        // Un par de acentos graves exteriores solo protege el valor.
        if (strlen($celda) >= 2 && $celda[0] === '`' && $celda[-1] === '`') {
            $celda = substr($celda, 1, -1);
        }
        return str_replace('\|', '|', $celda);
    }, preg_split('/(?<!\\\\)\|/', (string) $linea) ?: []);
}

/** Convierte un valor en celda, sin perder espacios ni barras. */
function cuentas_celda(string $valor): string {
    $protegido = str_replace('|', '\|', $valor);
    $necesita = $valor !== trim($valor)
        || (strlen($valor) >= 2 && $valor[0] === '`' && $valor[-1] === '`')
        || str_ends_with($valor, '\\');
    return $necesita ? '`' . $protegido . '`' : $protegido;
}

/** Tipo de una cuenta que todavía no lo tiene escrito. */
function cuentas_tipo_supuesto(string $portal): string {
    return preg_match('/aula|curso|capacita|campus|enap/i', $portal) === 1 ? 'Cursos' : 'Postulaciones';
}

/** Identificador estable de una cuenta: portal y usuario. */
function cuentas_id(string $portal, string $usuario): string {
    return substr(sha1($portal . "\0" . $usuario), 0, 12);
}

/**
 * Interpreta el archivo: [líneas, primera línea de la tabla, última, cuentas].
 * Si no hay tabla, la primera línea es null.
 */
function cuentas_interpretar(string $contenido): array {
    $lineas = preg_split('/\R/', $contenido) ?: [];
    $inicio = null;
    $fin = null;
    $cuentas = [];
    foreach ($lineas as $i => $linea) {
        if ($inicio === null) {
            if (preg_match('/^\s*\|\s*Portal\s*\|/i', $linea) === 1) {
                $inicio = $fin = $i;
            }
            continue;
        }
        if (!str_starts_with(ltrim($linea), '|')) {
            break;
        }
        $fin = $i;
        if (preg_match('/^[\s|:\-]+$/', $linea) === 1) {
            continue; // Separador de la tabla.
        }
        $celdas = array_pad(cuentas_celdas($linea), count(CUENTAS_CAMPOS), '');
        $cuenta = array_combine(CUENTAS_CAMPOS, array_slice($celdas, 0, count(CUENTAS_CAMPOS)));
        if (!in_array($cuenta['tipo'], CUENTAS_TIPOS, true)) {
            $cuenta['tipo'] = cuentas_tipo_supuesto($cuenta['portal']);
        }
        $cuenta['id'] = cuentas_id($cuenta['portal'], $cuenta['usuario']);
        $cuentas[] = $cuenta;
    }
    return [$lineas, $inicio, $fin, $cuentas];
}

/** Lista las cuentas en el orden del archivo. */
function cuentas_listar(string $archivo = CUENTAS_ARCHIVO): array {
    if (!is_file($archivo)) {
        return [];
    }
    $contenido = file_get_contents($archivo);
    if ($contenido === false) {
        throw new RuntimeException('No se pudo leer el archivo de cuentas.');
    }
    return cuentas_interpretar($contenido)[3];
}

/**
 * Lee, modifica y vuelve a escribir la tabla con el archivo bloqueado.
 * `$cambiar` recibe la lista de cuentas y devuelve la lista nueva.
 */
function cuentas_modificar(callable $cambiar, string $archivo = CUENTAS_ARCHIVO): void {
    $mascara = umask(0077);
    $f = @fopen($archivo, 'c+');
    umask($mascara);
    if ($f === false || !flock($f, LOCK_EX)) {
        throw new RuntimeException('No se pudo abrir el archivo de cuentas.');
    }
    try {
        $contenido = (string) stream_get_contents($f);
        [$lineas, $inicio, $fin, $cuentas] = cuentas_interpretar($contenido);
        $cuentas = $cambiar($cuentas);

        $tabla = [
            '| ' . implode(' | ', CUENTAS_COLUMNAS) . ' |',
            '|' . str_repeat(' --- |', count(CUENTAS_COLUMNAS)),
        ];
        foreach ($cuentas as $cuenta) {
            $tabla[] = '| ' . implode(' | ', array_map(
                fn(string $campo): string => cuentas_celda((string) $cuenta[$campo]),
                CUENTAS_CAMPOS
            )) . ' |';
        }

        if ($inicio === null) {
            $previo = trim($contenido) === '' ? '# Credenciales de portales de empleo' : rtrim($contenido);
            $nuevo = $previo . "\n\n" . implode("\n", $tabla) . "\n";
        } else {
            array_splice($lineas, $inicio, $fin - $inicio + 1, $tabla);
            $nuevo = implode("\n", $lineas);
        }

        if (!rewind($f) || fwrite($f, $nuevo) !== strlen($nuevo) || !ftruncate($f, strlen($nuevo)) || !fflush($f)) {
            throw new RuntimeException('No se pudo guardar el archivo de cuentas.');
        }
    } finally {
        flock($f, LOCK_UN);
        fclose($f);
    }
}

/**
 * Crea una cuenta, o actualiza la de `$id`. Devuelve su identificador.
 *
 * @throws InvalidArgumentException si falta el portal, el enlace no es http(s),
 *         hay saltos de línea, la cuenta ya existe o `$id` no está.
 */
function cuentas_guardar(array $datos, string $id = '', string $archivo = CUENTAS_ARCHIVO): string {
    $cuenta = [];
    foreach (CUENTAS_CAMPOS as $campo) {
        $valor = is_string($datos[$campo] ?? null) ? $datos[$campo] : '';
        // La clave se guarda exacta: un espacio también cuenta.
        $cuenta[$campo] = $campo === 'clave' ? $valor : trim($valor);
        if ($campo === 'notas') {
            $cuenta[$campo] = (string) preg_replace('/\s*\R\s*/', ' ', $cuenta[$campo]);
        } elseif (preg_match('/\R/', $cuenta[$campo]) === 1) {
            throw new InvalidArgumentException('Los datos de la cuenta no pueden tener saltos de línea.');
        }
    }
    if ($cuenta['portal'] === '') {
        throw new InvalidArgumentException('Escribe el nombre del portal.');
    }
    if ($cuenta['url'] !== '' && preg_match('#^https?://\S+$#i', $cuenta['url']) !== 1) {
        throw new InvalidArgumentException('El enlace debe empezar con http:// o https://.');
    }
    if (!in_array($cuenta['tipo'], CUENTAS_TIPOS, true)) {
        $cuenta['tipo'] = cuentas_tipo_supuesto($cuenta['portal']);
    }
    $nuevo_id = cuentas_id($cuenta['portal'], $cuenta['usuario']);

    cuentas_modificar(static function (array $cuentas) use ($cuenta, $id, $nuevo_id): array {
        $posicion = null;
        foreach ($cuentas as $i => $existente) {
            if ($id !== '' && $existente['id'] === $id) {
                $posicion = $i;
            } elseif ($existente['id'] === $nuevo_id) {
                throw new InvalidArgumentException('Ya hay una cuenta de ese portal con ese usuario.');
            }
        }
        if ($id !== '' && $posicion === null) {
            throw new InvalidArgumentException('Esa cuenta ya no está en el archivo.');
        }
        $cuentas[$posicion ?? count($cuentas)] = $cuenta;
        return $cuentas;
    }, $archivo);

    return $nuevo_id;
}

/** Elimina una cuenta. Devuelve false si ya no estaba. */
function cuentas_eliminar(string $id, string $archivo = CUENTAS_ARCHIVO): bool {
    $habia = false;
    cuentas_modificar(static function (array $cuentas) use ($id, &$habia): array {
        $quedan = array_values(array_filter($cuentas, fn(array $c): bool => $c['id'] !== $id));
        $habia = count($quedan) < count($cuentas);
        return $quedan;
    }, $archivo);
    return $habia;
}
