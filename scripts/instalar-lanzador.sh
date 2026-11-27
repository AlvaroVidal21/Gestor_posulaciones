#!/usr/bin/env bash
# Copia el acceso directo al menú de aplicaciones y al escritorio.

set -Eeuo pipefail

readonly SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
readonly PROJECT_ROOT="$(cd -- "$SCRIPT_DIR/.." && pwd -P)"
readonly APPLICATIONS_DIR="${XDG_DATA_HOME:-$HOME/.local/share}/applications"
readonly APP_ENTRY="$APPLICATIONS_DIR/gestor-postulaciones.desktop"
readonly PLANTILLA="$SCRIPT_DIR/gestor-postulaciones.desktop.in"

if ! command -v php >/dev/null 2>&1; then
    echo "Error: PHP no está instalado." >&2
    exit 1
fi

mkdir -p "$APPLICATIONS_DIR"
sed "s|@PROJECT_ROOT@|$PROJECT_ROOT|g" "$PLANTILLA" >"$APP_ENTRY"
chmod +x "$APP_ENTRY" \
    "$SCRIPT_DIR/iniciar-app.sh" \
    "$SCRIPT_DIR/detener-app.sh" \
    "$SCRIPT_DIR/instalar-lanzador.sh"

escritorio=""
if command -v xdg-user-dir >/dev/null 2>&1; then
    escritorio="$(xdg-user-dir DESKTOP 2>/dev/null || true)"
fi

if [[ -n "$escritorio" && -d "$escritorio" ]]; then
    acceso="$escritorio/Gestor de Postulaciones.desktop"
    cp "$APP_ENTRY" "$acceso"
    chmod +x "$acceso"
    if command -v gio >/dev/null 2>&1; then
        gio set "$acceso" metadata::trusted true >/dev/null 2>&1 || true
        gio set "$APP_ENTRY" metadata::trusted true >/dev/null 2>&1 || true
    fi
    echo "Acceso directo creado en: $acceso"
fi

if command -v update-desktop-database >/dev/null 2>&1; then
    update-desktop-database "$APPLICATIONS_DIR" >/dev/null 2>&1 || true
fi

echo "Listo. Abre Gestor de Postulaciones desde el escritorio o el menú de aplicaciones."
