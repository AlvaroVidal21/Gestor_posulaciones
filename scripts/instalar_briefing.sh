#!/usr/bin/env bash
# scripts/instalar_briefing.sh
# Instala los timers de usuario del brief diario (T5 de
# odd/tasks/brief-diario.md; S3, S10).
#
# Qué hace:
# 1. Copia las cuatro unidades de scripts/systemd/ a ~/.config/systemd/user,
#    reescribiendo la ruta absoluta del repositorio con la raíz real de esta
#    copia del proyecto (así funciona aunque el repo se mueva de carpeta).
# 2. Recarga systemd y habilita los dos timers: 08:00 y 20:00 de America/Lima,
#    con Persistent=true para recuperar la corrida perdida si el equipo estuvo
#    apagado.
# 3. Imprime el estado de los timers y cómo ver el registro de cada corrida.
#
# Uso:
#   ./scripts/instalar_briefing.sh                  # instala y habilita
#   ./scripts/instalar_briefing.sh --sin-activar    # sólo copia las unidades
#
# Es idempotente: se puede correr las veces que haga falta; sobrescribe las
# unidades, recarga systemd y `enable --now` no falla si ya estaba habilitado.
# Los timers son de usuario (no de sistema): corren con tu sesión, y
# Persistent=true recupera la corrida perdida en el siguiente inicio.

set -Eeuo pipefail

readonly SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
readonly PROJECT_ROOT="$(cd -- "$SCRIPT_DIR/.." && pwd -P)"
readonly PLANTILLAS="$SCRIPT_DIR/systemd"
readonly DESTINO="${XDG_CONFIG_HOME:-$HOME/.config}/systemd/user"
readonly PYTHON="/usr/bin/python3"

# Ruta absoluta que traen las unidades del repositorio. Se reemplaza por la
# raíz real de esta copia del proyecto.
readonly RUTA_PLANTILLA="/home/alva/Dev/Projects/GestorPostulaciones"

readonly UNIDADES=(
    briefing-manana.service
    briefing-manana.timer
    briefing-noche.service
    briefing-noche.timer
)

activar=1
for argumento in "$@"; do
    case "$argumento" in
        --sin-activar) activar=0 ;;
        -h|--ayuda)
            sed -n '2,26p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'
            exit 0
            ;;
        *)
            echo "Error: opción desconocida: $argumento" >&2
            echo "Uso: $(basename -- "${BASH_SOURCE[0]}") [--sin-activar]" >&2
            exit 1
            ;;
    esac
done

if [[ ! -x "$PYTHON" ]]; then
    echo "Error: no se encontró $PYTHON. El brief necesita el python3 del sistema." >&2
    exit 1
fi

if [[ ! -f "$SCRIPT_DIR/generar_briefing.py" ]]; then
    echo "Error: falta $SCRIPT_DIR/generar_briefing.py." >&2
    exit 1
fi

for unidad in "${UNIDADES[@]}"; do
    if [[ ! -f "$PLANTILLAS/$unidad" ]]; then
        echo "Error: falta la unidad $PLANTILLAS/$unidad." >&2
        exit 1
    fi
done

if ! command -v systemctl >/dev/null 2>&1; then
    echo "Error: systemctl no está disponible; no se pueden instalar los timers." >&2
    exit 1
fi

mkdir -p "$DESTINO"
for unidad in "${UNIDADES[@]}"; do
    sed "s|$RUTA_PLANTILLA|$PROJECT_ROOT|g" "$PLANTILLAS/$unidad" >"$DESTINO/$unidad"
    chmod 0644 "$DESTINO/$unidad"
done
echo "Unidades instaladas en: $DESTINO"

systemctl --user daemon-reload

if (( activar )); then
    if ! systemctl --user show-environment >/dev/null 2>&1; then
        echo "Error: no hay una sesión de systemd de usuario disponible." >&2
        echo "Las unidades quedaron copiadas; volvé a correr este script en tu sesión gráfica." >&2
        exit 1
    fi
    systemctl --user enable --now briefing-manana.timer briefing-noche.timer
    echo "Timers habilitados: 08:00 y 20:00 de America/Lima (Persistent=true)."
else
    echo "Unidades copiadas sin habilitar (--sin-activar)."
    echo "Para habilitarlas: systemctl --user enable --now briefing-manana.timer briefing-noche.timer"
fi

echo
echo "Estado de los timers:"
systemctl --user list-timers 'briefing-*' --no-pager || true
echo
echo "Registro de cada corrida:"
echo "  journalctl --user -u briefing-manana.service"
echo "  journalctl --user -u briefing-noche.service"
echo "El brief generado se lee en: /briefing.php"
