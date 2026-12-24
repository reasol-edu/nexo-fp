#!/usr/bin/env bash
# =============================================================================
# setup-update-timer.sh — Activa el despliegue continuo por sondeo periódico
# (sin webhooks) en una instalación de Nexo FP en Ubuntu Server
# (systemd + FrankenPHP + PostgreSQL, ver install-ubuntu.sh).
#
# Uso (en el servidor):
#   sudo bash setup-update-timer.sh
#
# Uso (descarga y ejecución directa):
#   curl -fsSL https://raw.githubusercontent.com/reasol-edu/nexo-fp/main/dist/setup-update-timer.sh \
#     | sudo bash
#
# Qué hace:
#   1. Descarga update-ubuntu.sh de la última release, comprueba su suma y lo
#      guarda en /usr/local/sbin/nexo-fp-update.
#   2. Crea el servicio systemd nexo-update.service, que lo ejecuta.
#   3. Crea el timer systemd nexo-update.timer, que dispara ese servicio
#      cada 15 minutos (con un margen aleatorio de hasta 60s) y también a los
#      2 minutos de cada arranque del servidor.
#   4. Activa el timer con «systemctl enable --now».
#
# Es idempotente: puede volver a ejecutarse sin duplicar nada. No hace falta
# para renovar el script de actualización, que se renueva solo.
#
# Es la opción de despliegue continuo que NO requiere abrir ningún puerto
# adicional ni configurar un webhook en GitHub — ver la guía completa:
# https://reasol-edu.github.io/nexo-fp/32-despliegue.html#despliegue-continuo
# =============================================================================
set -euo pipefail

# ── colores y helpers ──────────────────────────────────────────────────────────
RED='\033[0;31m'; GREEN='\033[0;32m'; YELLOW='\033[1;33m'
CYAN='\033[0;36m'; BOLD='\033[1m'; NC='\033[0m'

step() { echo -e "\n${CYAN}${BOLD}▶  $*${NC}"; }
ok()   { echo -e "   ${GREEN}✔${NC}  $*"; }
warn() { echo -e "   ${YELLOW}⚠${NC}   $*"; }
die()  { echo -e "\n${RED}✘  Error: $*${NC}" >&2; exit 1; }

# ── verificaciones previas ────────────────────────────────────────────────────
[[ $EUID -eq 0 ]] || die "Ejecuta el script como root:  sudo bash $0"

INSTALL_DIR="/opt/nexo-fp"
# Fuera de INSTALL_DIR a propósito: se ejecuta como root, y en esa carpeta puede escribir la aplicación.
UPDATE_SCRIPT="/usr/local/sbin/nexo-fp-update"
RELEASE_URL="https://github.com/reasol-edu/nexo-fp/releases/latest/download"

[[ -f "${INSTALL_DIR}/frankenphp" ]] \
    || die "No se encuentra ${INSTALL_DIR}/frankenphp. ¿Está instalado Nexo FP? Para una instalación nueva usa install-ubuntu.sh."
id nexofp &> /dev/null \
    || die "No existe el usuario del sistema 'nexofp'. ¿Está instalado Nexo FP? Para una instalación nueva usa install-ubuntu.sh."

# ── descargar el script de actualización ──────────────────────────────────────
step "Descargando el script de actualización"

DOWNLOAD_DIR="$(mktemp -d)"
trap 'rm -rf "$DOWNLOAD_DIR"' EXIT
for file in update-ubuntu.sh SHA256SUMS; do
    curl -fsSL "${RELEASE_URL}/${file}" -o "${DOWNLOAD_DIR}/${file}" || die "No se pudo descargar ${file} de la última versión publicada."
done
(cd "$DOWNLOAD_DIR" && grep -F "  update-ubuntu.sh" SHA256SUMS | sha256sum --check --status) \
    || die "La suma de update-ubuntu.sh no coincide con la publicada."
install -o root -g root -m 755 "${DOWNLOAD_DIR}/update-ubuntu.sh" "$UPDATE_SCRIPT"
ok "Guardado en ${UPDATE_SCRIPT}"

# Las versiones anteriores lo guardaban en la carpeta de la aplicación. El receptor de webhooks puede seguir usándolo.
OLD_SCRIPT="${INSTALL_DIR}/nexo-update.sh"
if grep -qs "$OLD_SCRIPT" /etc/sudoers.d/nexo-update; then
    warn "El webhook sigue usando ${OLD_SCRIPT}. Cambia esa ruta por ${UPDATE_SCRIPT} en ${INSTALL_DIR}/webhook.json y en /etc/sudoers.d/nexo-update, reinicia nexo-webhook y borra la copia antigua."
elif [[ -f "$OLD_SCRIPT" ]]; then
    rm -f "$OLD_SCRIPT"
    ok "Eliminada la copia antigua (${OLD_SCRIPT})"
fi

# ── crear el servicio y el timer de systemd ───────────────────────────────────
step "Creando el servicio y el timer de systemd"

tee /etc/systemd/system/nexo-update.service > /dev/null << UNIT
[Unit]
Description=Nexo FP — actualización automática
After=network-online.target
Wants=network-online.target

[Service]
Type=oneshot
# update-ubuntu.sh para y arranca los servicios systemd y escribe en
# ${INSTALL_DIR} (propiedad de nexofp), así que necesita root — igual que al
# ejecutarlo a mano con «sudo bash».
User=root
ExecStart=${UPDATE_SCRIPT}
StandardOutput=journal
StandardError=journal
UNIT

tee /etc/systemd/system/nexo-update.timer > /dev/null << 'UNIT'
[Unit]
Description=Nexo FP — comprueba actualizaciones cada 15 minutos

[Timer]
OnBootSec=2min
OnUnitActiveSec=15min
RandomizedDelaySec=60

[Install]
WantedBy=timers.target
UNIT

ok "Unidades creadas"

# ── activar el timer ──────────────────────────────────────────────────────────
step "Activando el timer"

systemctl daemon-reload
systemctl enable --now nexo-update.timer
ok "Timer activo"

echo -e "
${GREEN}${BOLD}✔  Despliegue continuo activado${NC}

  El servidor comprobará si hay una versión nueva cada 15 minutos (y 2
  minutos después de cada arranque) y se actualizará solo si la hay.

  Ver el timer:          systemctl list-timers nexo-update.timer
  Forzar una comprobación ahora mismo:
                          sudo systemctl start nexo-update.service
                          journalctl -u nexo-update.service -n 20
"
