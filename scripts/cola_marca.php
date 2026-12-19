<?php
/**
 * scripts/cola_marca.php
 * Puente CLI en PHP puro para que la IA interactúe con Marca Personal (DEC-015)
 * sin escribir SQL a mano y respetando la puerta humana de aprobación.
 *
 * Comandos:
 *   php scripts/cola_marca.php temas [--storytelling=...] [--estado=...]
 *   php scripts/cola_marca.php cola [--estado=aprobado] [--red=x|linkedin|tiktok]
 *   php scripts/cola_marca.php ejemplos [--limite=5]
 *   php scripts/cola_marca.php guardar-borrador --tema-id=ID --red=x [--id=PIEZA_ID]
 *       [--formato=post] [--imagen-tipo=ninguna] [--imagen-ref=...] [--notas=...] --borrador="..."
 *   php scripts/cola_marca.php verificar --id=PIEZA_ID --huella=HASH
 *   php scripts/cola_marca.php marcar-publicada --id=PIEZA_ID [--url="https://..."]
 *
 * Opción global:
 *   --bd=/ruta/a/base.sqlite   Usa una base alternativa (útil para pruebas).
 *
 * Reglas de seguridad:
 * - `guardar-borrador` SIEMPRE guarda en estado `borrador` (la IA nunca autoaprueba).
 * - `marcar-publicada` exige que la pieza esté en estado `aprobado`.
 */

require_once __DIR__ . '/../app/libreta_marca.php';

function parsear_opciones_cli(array $argv): array {
    $comando = $argv[1] ?? 'ayuda';
    $opciones = [];
    for ($i = 2; $i < count($argv); $i++) {
        $arg = $argv[$i];
        if (strpos($arg, '--') !== 0) {
            continue;
        }
        $sin_guiones = substr($arg, 2);
        $pos = strpos($sin_guiones, '=');
        if ($pos === false) {
            $opciones[$sin_guiones] = true;
        } else {
            $clave = substr($sin_guiones, 0, $pos);
            $valor = substr($sin_guiones, $pos + 1);
            $opciones[$clave] = $valor;
        }
    }
    return [$comando, $opciones];
}

function abrir_pdo_cli(array $opciones): PDO {
    if (!empty($opciones['bd']) && is_string($opciones['bd'])) {
        $pdo = new PDO('sqlite:' . $opciones['bd']);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    }
    return obtener_conexion();
}

function emitir_json($datos, int $codigo = 0): void {
    echo json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    exit($codigo);
}

[$comando, $op] = parsear_opciones_cli($argv);

if ($comando === 'ayuda' || $comando === '--help' || $comando === '-h') {
    echo "Uso: php scripts/cola_marca.php <comando> [opciones]\n";
    echo "Comandos: temas | cola | ejemplos | guardar-borrador | verificar | marcar-publicada\n";
    exit(0);
}

try {
    $pdo = abrir_pdo_cli($op);

    switch ($comando) {
        case 'temas':
            $filtros = [];
            if (!empty($op['storytelling'])) {
                $filtros['storytelling'] = (string) $op['storytelling'];
            }
            if (!empty($op['estado'])) {
                $filtros['estado'] = (string) $op['estado'];
            }
            emitir_json([
                'ok'    => true,
                'temas' => listar_temas_marca($filtros, $pdo),
            ]);
            break;

        case 'cola':
            $filtros = [
                'estado' => !empty($op['estado']) ? (string) $op['estado'] : 'aprobado',
            ];
            if (!empty($op['red'])) {
                $filtros['red'] = (string) $op['red'];
            }
            if (!empty($op['storytelling'])) {
                $filtros['storytelling'] = (string) $op['storytelling'];
            }
            emitir_json([
                'ok'     => true,
                'piezas' => listar_piezas_marca($filtros, $pdo),
            ]);
            break;

        case 'ejemplos':
            $limite = isset($op['limite']) ? (int) $op['limite'] : 5;
            emitir_json([
                'ok'       => true,
                'guia_voz' => 'docs/marca_voz.md',
                'ejemplos' => ultimas_piezas_validadas($limite, $pdo),
            ]);
            break;

        case 'guardar-borrador':
            $pieza_id = isset($op['id']) ? (int) $op['id'] : 0;
            if ($pieza_id > 0) {
                $actual = obtener_pieza_marca($pieza_id, $pdo);
                if ($actual === null) {
                    throw new InvalidArgumentException("No existe la pieza #{$pieza_id}.");
                }
                if ($actual['estado'] === 'publicado') {
                    throw new InvalidArgumentException("La pieza #{$pieza_id} ya está publicada y no puede sobrescribirse.");
                }
                $cambios = ['estado' => 'borrador'];
                $estado_anterior = (string) $actual['estado'];
                foreach (['borrador', 'formato', 'imagen_tipo' => 'imagen-tipo', 'imagen_ref' => 'imagen-ref', 'notas', 'red'] as $campo => $clave_cli) {
                    if (is_int($campo)) {
                        $campo = $clave_cli;
                    }
                    if (array_key_exists($clave_cli, $op)) {
                        $cambios[$campo] = (string) $op[$clave_cli];
                    }
                }
                actualizar_pieza_marca($pieza_id, $cambios, $pdo);
                $salida = ['ok' => true, 'accion' => 'actualizada', 'pieza' => obtener_pieza_marca($pieza_id, $pdo)];
                if ($estado_anterior === 'aprobado') {
                    $salida['aviso'] = "La pieza #{$pieza_id} estaba en 'aprobado': al guardar el borrador volvió a 'borrador' y hay que re-aprobarla en la interfaz antes de publicarla.";
                }
                emitir_json($salida);
            } else {
                $nuevo_id = crear_pieza_marca([
                    'tema_id'     => (int) ($op['tema-id'] ?? 0),
                    'red'         => (string) ($op['red'] ?? ''),
                    'formato'     => (string) ($op['formato'] ?? (((string) ($op['red'] ?? '')) === 'tiktok' ? 'guion_video' : 'post')),
                    'borrador'    => isset($op['borrador']) ? (string) $op['borrador'] : null,
                    'imagen_tipo' => (string) ($op['imagen-tipo'] ?? 'ninguna'),
                    'imagen_ref'  => isset($op['imagen-ref']) ? (string) $op['imagen-ref'] : null,
                    'notas'       => isset($op['notas']) ? (string) $op['notas'] : null,
                    'estado'      => 'borrador',
                ], $pdo);
                emitir_json(['ok' => true, 'accion' => 'creada', 'pieza' => obtener_pieza_marca($nuevo_id, $pdo)]);
            }
            break;

        case 'verificar':
            $pieza = version_para_publicar((int) ($op['id'] ?? 0), (string) ($op['huella'] ?? ''), $pdo);
            emitir_json(['ok' => true, 'pieza' => array_intersect_key($pieza, array_flip([
                'id', 'red', 'formato', 'borrador', 'imagen_tipo', 'imagen_ref',
            ]))]);
            break;

        case 'marcar-publicada':
            if (isset($op['huella'])) {
                version_para_publicar((int) ($op['id'] ?? 0), (string) $op['huella'], $pdo);
                if (!filter_var($op['url'] ?? '', FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $op['url'])) {
                    throw new InvalidArgumentException('Falta el enlace real de la publicación.');
                }
            }
            $pieza_id = isset($op['id']) ? (int) $op['id'] : 0;
            $actual = obtener_pieza_marca($pieza_id, $pdo);
            if ($actual === null) {
                throw new InvalidArgumentException("No existe la pieza #{$pieza_id}.");
            }
            if ($actual['estado'] !== 'aprobado') {
                throw new InvalidArgumentException(
                    "Bloqueado: la pieza #{$pieza_id} está en estado '{$actual['estado']}'. Solo se pueden publicar piezas en estado 'aprobado'."
                );
            }
            $url = isset($op['url']) ? (string) $op['url'] : null;
            cambiar_estado_pieza_marca($pieza_id, 'publicado', $url, $pdo);
            emitir_json(['ok' => true, 'pieza' => obtener_pieza_marca($pieza_id, $pdo)]);
            break;

        default:
            emitir_json(['ok' => false, 'error' => "Comando no reconocido: {$comando}"], 1);
    }
} catch (Throwable $e) {
    emitir_json(['ok' => false, 'error' => $e->getMessage()], 1);
}
