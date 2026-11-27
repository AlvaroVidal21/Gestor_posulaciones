#!/usr/bin/env bash
# Arranca el servidor de PHP y abre el navegador.
#
# El proceso se queda vivo a propósito: al hacer doble clic, el escritorio
# cierra la sesión del lanzador enseguida. Si este script terminara, el
# servidor moriría con él. Ignora SIGHUP y solo sale con SIGTERM
# (scripts/detener-app.sh) o si PHP se cae.

set -Eeuo pipefail

readonly SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
readonly PROJECT_ROOT="$(cd -- "$SCRIPT_DIR/.." && pwd -P)"
readonly HOST="127.0.0.1"
readonly PORT=8000
readonly URL="http://${HOST}:${PORT}"
readonly STATE_DIR="${XDG_RUNTIME_DIR:-/tmp}/gestor-postulaciones-$(id -u)"
readonly LOCK_FILE="$STATE_DIR/lanzador.lock"
readonly LOG_FILE="$STATE_DIR/servidor.log"
readonly NOMBRE="Gestor de Postulaciones"

php_pid=""
salir_pedido=0

avisar() {
    local urgencia="$1"
    local mensaje="$2"
    if command -v notify-send >/dev/null 2>&1; then
        notify-send --urgency="$urgencia" "$NOMBRE" "$mensaje" >/dev/null 2>&1 || true
    fi
}

servidor_responde() {
    php -r '
        $contexto = stream_context_create([
            "http" => ["timeout" => 0.4, "ignore_errors" => true],
        ]);
        $cuerpo = @file_get_contents("http://127.0.0.1:8000/", false, $contexto);
        exit($cuerpo === false ? 1 : 0);
    '
}

abrir_navegador() {
    if ! command -v xdg-open >/dev/null 2>&1; then
        avisar critical "No encuentro xdg-open. Abre ${URL} en el navegador."
        return 0
    fi
    xdg-open "$URL" >/dev/null 2>&1 &
}

esperar_servidor() {
    local _intento
    for _intento in $(seq 1 50); do
        if servidor_responde; then
            return 0
        fi
        if [[ -n "$php_pid" ]] && ! kill -0 "$php_pid" 2>/dev/null; then
            return 1
        fi
        sleep 0.1
    done
    return 1
}

limpiar() {
    if [[ -z "$php_pid" ]]; then
        return 0
    fi
    if ! kill -0 "$php_pid" 2>/dev/null; then
        return 0
    fi
    local comando
    comando="$(ps -p "$php_pid" -o args= 2>/dev/null || true)"
    if [[ "$comando" != *"php"* || "$comando" != *"${PROJECT_ROOT}/public"* ]]; then
        return 0
    fi
    kill -TERM "$php_pid" 2>/dev/null || true
    wait "$php_pid" 2>/dev/null || true
}

preparar_base() {
    if [[ -f "$PROJECT_ROOT/database/gestor_postulaciones.sqlite" ]]; then
        return 0
    fi
    if ! php "$PROJECT_ROOT/database/init.php" >>"$LOG_FILE" 2>&1; then
        avisar critical "No pude crear la base de datos. Revisa ${LOG_FILE}"
        exit 1
    fi
}

trap '' HUP

if ! command -v php >/dev/null 2>&1; then
    avisar critical "No encuentro PHP. Instálalo para abrir la aplicación."
    exit 1
fi

if ! php -m | grep -qi '^pdo_sqlite$'; then
    avisar critical "PHP no tiene la extensión PDO SQLite."
    exit 1
fi

mkdir -p "$STATE_DIR"
chmod 700 "$STATE_DIR"

# Abrir en modo append para no borrar el PID si otra instancia ya tiene el candado.
exec 9>>"$LOCK_FILE"
if ! flock -n 9; then
    if esperar_servidor; then
        abrir_navegador
        exit 0
    fi
    avisar critical "La aplicación todavía no está disponible. Revisa ${LOG_FILE}"
    exit 1
fi

printf '%s\n' "$$" >"$LOCK_FILE"
trap 'salir_pedido=1; exit 0' TERM INT
trap limpiar EXIT

preparar_base

if servidor_responde; then
    abrir_navegador
    exit 0
fi

: >"$LOG_FILE"
php -S "${HOST}:${PORT}" -t "$PROJECT_ROOT/public" >>"$LOG_FILE" 2>&1 &
php_pid=$!

if ! esperar_servidor; then
    avisar critical "No pude iniciar el servidor. Revisa ${LOG_FILE}"
    exit 1
fi

abrir_navegador
wait "$php_pid" || true

if [[ "$salir_pedido" -eq 0 ]]; then
    avisar critical "El servidor se detuvo. Revisa ${LOG_FILE}"
    exit 1
fi
