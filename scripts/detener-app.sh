#!/usr/bin/env bash
# Cierra el lanzador y el servidor de PHP que él dejó corriendo.

set -Eeuo pipefail

readonly SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
readonly PROJECT_ROOT="$(cd -- "$SCRIPT_DIR/.." && pwd -P)"
readonly STATE_DIR="${XDG_RUNTIME_DIR:-/tmp}/gestor-postulaciones-$(id -u)"
readonly LOCK_FILE="$STATE_DIR/lanzador.lock"
readonly NOMBRE="Gestor de Postulaciones"

avisar() {
    if command -v notify-send >/dev/null 2>&1; then
        notify-send "$NOMBRE" "$1" >/dev/null 2>&1 || true
    fi
}

php_del_proyecto() {
    local pid="$1"
    local comando
    comando="$(ps -p "$pid" -o args= 2>/dev/null || true)"
    [[ "$comando" == *"php"* && "$comando" == *"-S"* && "$comando" == *"127.0.0.1:8000"* && "$comando" == *"${PROJECT_ROOT}/public"* ]]
}

cerrar_php() {
    local pid
    local cerrado=1
    while read -r pid; do
        pid="${pid//[[:space:]]/}"
        [[ "$pid" =~ ^[0-9]+$ ]] || continue
        if php_del_proyecto "$pid"; then
            kill -TERM "$pid" 2>/dev/null || true
            cerrado=0
        fi
    done < <(ps -eo pid=)
    return "$cerrado"
}

cerrado=1

if [[ -r "$LOCK_FILE" ]]; then
    lanzador_pid="$(head -n 1 "$LOCK_FILE" || true)"
    if [[ "$lanzador_pid" =~ ^[0-9]+$ ]]; then
        comando="$(ps -p "$lanzador_pid" -o args= 2>/dev/null || true)"
        if [[ "$comando" == *"iniciar-app.sh"* ]]; then
            kill -TERM "$lanzador_pid" 2>/dev/null || true
            for _intento in $(seq 1 30); do
                kill -0 "$lanzador_pid" 2>/dev/null || break
                sleep 0.1
            done
            cerrado=0
        fi
    fi
fi

if cerrar_php; then
    cerrado=0
fi

if [[ "$cerrado" -eq 0 ]]; then
    avisar "Aplicación cerrada."
else
    avisar "La aplicación no está en ejecución."
fi
