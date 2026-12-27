#!/usr/bin/env bash
# =============================================================================
# update-ubuntu.sh — Actualiza una instalación de Nexo FP en Ubuntu Server
# (systemd + FrankenPHP + PostgreSQL, ver install-ubuntu.sh) a la última
# versión publicada en GitHub Releases.
#
# Uso (en el servidor, si ya tienes el paquete):
#   sudo bash update-ubuntu.sh [--force]
#
# Uso (descarga y ejecución directa, sin bajar el paquete):
#   curl -fsSL https://raw.githubusercontent.com/reasol-edu/nexo-fp/main/dist/update-ubuntu.sh \
#     | sudo bash -s -- [--force]
#
# --force reinstala aunque la versión publicada parezca igual o anterior a la
# instalada (útil tras una re-release que mueve la misma etiqueta a un commit
# distinto, p. ej. v1.0.0 -f).
#
# Qué hace:
#   1. Comprueba que existe una instalación previa en /opt/nexo-fp
#      (creada con install-ubuntu.sh).
#   2. Consulta la última versión publicada en GitHub Releases y la compara
#      con la instalada (fichero .version). Si coinciden y no se usa
#      --force, no hace nada.
#   3. Si hay una versión más reciente (o se ha pasado --force): descarga el
#      paquete y comprueba su suma SHA-256 contra la de la release (si no
#      coincide, termina sin tocar nada), para los servicios y extrae el
#      paquete nuevo sobre /opt/nexo-fp
#      (data/ y .env.local no forman parte del paquete, así que se conservan
#      intactos), borrando de app/ los ficheros que ya no formen parte del
#      paquete nuevo (p. ej. clases eliminadas en un refactor; var/ se excluye
#      por ser caché y logs en tiempo de ejecución), y vuelve a arrancar los
#      servicios. nexo-start.sh aplica las migraciones pendientes y regenera
#      la caché en el arranque.
#
# Es seguro ejecutarlo repetidamente (p. ej. desde un cron o un systemd
# timer): si ya está en la última versión, no hace nada y termina en 0. Ver
# la guía de despliegue continuo para automatizarlo:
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

# ── argumentos ─────────────────────────────────────────────────────────────────
FORCE=false
for arg in "$@"; do
    case "$arg" in
        --force) FORCE=true ;;
        *)       die "Argumento desconocido: ${arg}. Uso: $0 [--force]" ;;
    esac
done

# ── verificaciones previas ────────────────────────────────────────────────────
[[ $EUID -eq 0 ]] || die "Ejecuta el script como root:  sudo bash $0"

REPO="reasol-edu/nexo-fp"
INSTALL_DIR="/opt/nexo-fp"

# ── comprobación de integridad ────────────────────────────────────────────────
# Cada release publica, junto a los paquetes y a este script, un fichero SHA256SUMS. Nada de lo que se
# descarga se usa sin comprobarlo.
#
# Detecta una descarga corrupta o alterada por el camino. NO protege frente a quien pueda publicar una
# release, porque las sumas viajan con ella: eso requeriría una firma independiente.

# Etiqueta de la última release (p. ej. v2.25.0), o nada si no se puede obtener.
latest_tag() {
    curl -fsSL --max-time 30 "https://api.github.com/repos/${REPO}/releases/latest" 2> /dev/null \
        | grep '"tag_name"' | head -1 | sed 's/.*"tag_name": *"\([^"]*\)".*/\1/'
}

# download_asset <etiqueta> <nombre> <fichero destino>
download_asset() {
    curl -fsSL "https://github.com/${REPO}/releases/download/$1/$2" -o "$3"
}

# verify_file <fichero> <SHA256SUMS> <nombre en SHA256SUMS> → 0 solo si figura y coincide
verify_file() {
    local expected
    expected="$(awk -v f="$3" '{ n = $2; sub(/^\*/, "", n); if (n == f) { print $1; exit } }' "$2")"
    [[ -n "$expected" && "$(sha256sum "$1" | awk '{ print $1 }')" == "$expected" ]]
}

# ── renovación del propio script ──────────────────────────────────────────────
# La copia que ejecuta el temporizador se descargó una sola vez y se quedaría sin las correcciones posteriores.
# Se sustituye por la publicada con la última release, comprobada, y se vuelve a lanzar con los mismos argumentos.
# Si algo falla se sigue con la copia actual. Con «curl | bash» no hay fichero que sustituir, y
# NEXO_UPDATE_REEXEC evita repetirlo en la segunda pasada.
SELF="$(readlink -f "${BASH_SOURCE[0]:-}" 2> /dev/null || true)"
if [[ -z "${NEXO_UPDATE_REEXEC:-}" && -n "$SELF" && -f "$SELF" && -w "$SELF" ]]; then
    SELF_TAG="$(latest_tag || true)"
    SELF_SUMS="$(mktemp)"
    # En la misma carpeta, para que el `mv` sea atómico: bash está leyendo el fichero actual.
    NEW_SELF="$(mktemp "${SELF}.new.XXXXXX")"
    if [[ -n "$SELF_TAG" ]] \
        && download_asset "$SELF_TAG" SHA256SUMS "$SELF_SUMS" 2> /dev/null \
        && download_asset "$SELF_TAG" update-ubuntu.sh "$NEW_SELF" 2> /dev/null \
        && verify_file "$NEW_SELF" "$SELF_SUMS" update-ubuntu.sh \
        && bash -n "$NEW_SELF" 2> /dev/null; then
        if ! cmp -s "$NEW_SELF" "$SELF"; then
            chmod --reference="$SELF" "$NEW_SELF"
            mv -f "$NEW_SELF" "$SELF"
            rm -f "$SELF_SUMS"
            ok "Script de actualización renovado a ${SELF_TAG}"
            export NEXO_UPDATE_REEXEC=1
            exec bash "$SELF" "$@"
        fi
    else
        warn "No se pudo comprobar si hay un script de actualización más reciente; se sigue con esta copia."
    fi
    rm -f "$NEW_SELF" "$SELF_SUMS"
fi

# Este script se ejecuta como root: si está en una carpeta en la que puede escribir la aplicación, quien
# tomara el control de ella podría cambiarlo.
if [[ "$SELF" == "${INSTALL_DIR}/"* ]]; then
    warn "Este script está en ${INSTALL_DIR}, donde puede escribir la aplicación. Vuelve a ejecutar setup-update-timer.sh para moverlo a /usr/local/sbin."
fi

[[ -f "${INSTALL_DIR}/frankenphp" ]] \
    || die "No se encuentra ${INSTALL_DIR}/frankenphp. ¿Está instalado Nexo FP? Para una instalación nueva usa install-ubuntu.sh."
id nexofp &> /dev/null \
    || die "No existe el usuario del sistema 'nexofp'. ¿Está instalado Nexo FP? Para una instalación nueva usa install-ubuntu.sh."

ARCH=$(uname -m)
case "$ARCH" in
    x86_64)  ASSET_ARCH="linux-x86_64"  ;;
    aarch64) ASSET_ARCH="linux-aarch64" ;;
    *)       die "Arquitectura no soportada: ${ARCH}. Solo x86_64 y aarch64." ;;
esac

# ── comprobar si hay una versión más reciente ─────────────────────────────────
step "Comprobando la última versión disponible"

REMOTE_TAG="$(latest_tag || true)"
[[ -n "$REMOTE_TAG" ]] || die "No se pudo obtener la última versión desde GitHub."

LOCAL_TAG="$(cat "${INSTALL_DIR}/.version" 2>/dev/null || echo "")"

if [[ -n "$LOCAL_TAG" ]]; then
    ok "Instalada: ${LOCAL_TAG} · Disponible: ${REMOTE_TAG}"
else
    warn "No se encontró ${INSTALL_DIR}/.version; se actualizará de todas formas."
fi

if [[ "$LOCAL_TAG" == "$REMOTE_TAG" ]]; then
    if [[ "$FORCE" == true ]]; then
        warn "Ya estás en la última versión (${REMOTE_TAG}), pero se reinstala por --force."
    else
        ok "Ya estás en la última versión (${REMOTE_TAG}). Nada que hacer."
        exit 0
    fi
fi

# ── descargar ─────────────────────────────────────────────────────────────────
step "Descargando Nexo FP ${REMOTE_TAG} (${ASSET_ARCH})"

TARBALL_NAME="nexo-fp-${REMOTE_TAG}-${ASSET_ARCH}.tar.gz"
TMP_FILE="$(mktemp)"
SUMS_FILE="$(mktemp)"
STAGE_DIR=""
trap 'rm -f "$TMP_FILE" "$SUMS_FILE"; [[ -n "$STAGE_DIR" ]] && rm -rf "$STAGE_DIR"' EXIT

download_asset "$REMOTE_TAG" "$TARBALL_NAME" "$TMP_FILE" || die "No se pudo descargar ${TARBALL_NAME}."
ok "Descargado"

# Antes de parar los servicios: si falla, la instalación sigue funcionando como estaba.
download_asset "$REMOTE_TAG" SHA256SUMS "$SUMS_FILE" \
    || die "La versión ${REMOTE_TAG} no publica SHA256SUMS o no se puede descargar: no se puede comprobar el paquete. No se ha tocado la instalación."
verify_file "$TMP_FILE" "$SUMS_FILE" "$TARBALL_NAME" \
    || die "La suma de ${TARBALL_NAME} no coincide con la publicada: la descarga está corrupta o ha sido manipulada. No se ha tocado la instalación."
ok "Suma de verificación correcta"

# ── parada ordenada del worker ────────────────────────────────────────────────
# Las instalaciones anteriores a la 2.26.0 paran el worker con una señal, y el php-cli de
# FrankenPHP se cae al recibirla, cortando lo que esté haciendo. Se añade a su servicio la
# misma línea ExecStop que ya trae install-ubuntu.sh (ver allí el porqué), antes de pararlo:
# systemd la aplica desde esta misma actualización.
if ! systemctl cat nexo-fp-worker 2> /dev/null | grep 'messenger:stop-workers' > /dev/null; then
    step "Configurando la parada ordenada del worker"
    mkdir -p /etc/systemd/system/nexo-fp-worker.service.d
    cat > /etc/systemd/system/nexo-fp-worker.service.d/parada-ordenada.conf << 'UNIT'
# Añadido por update-ubuntu.sh
[Service]
ExecStop=-/bin/bash -c 'if [[ -n "$$MAINPID" ]]; then /opt/nexo-fp/frankenphp php-cli /opt/nexo-fp/app/bin/console messenger:stop-workers --quiet && timeout 45 tail --pid="$$MAINPID" -f /dev/null; fi'
UNIT
    systemctl daemon-reload
    ok "Servicio nexo-fp-worker actualizado"
fi

# ── parar, extraer y arrancar ─────────────────────────────────────────────────
step "Deteniendo los servicios"
systemctl stop nexo-fp-worker nexo-fp
ok "Servicios detenidos"

step "Extrayendo sobre ${INSTALL_DIR}"
# Se extrae primero a un directorio de preparación, propiedad de "nexofp", en
# vez de directamente sobre ${INSTALL_DIR}: así se puede comparar qué había
# antes con lo que trae el paquete nuevo y borrar lo que ya no exista (ver más
# abajo), algo que un `tar` directo no puede hacer.
#
# El fichero temporal lo crea `mktemp` con permisos 600, propiedad de root, así
# que "nexofp" no puede abrirlo por su cuenta aunque se le hiciera legible
# (p. ej. si /tmp tiene un ACL por defecto que anula el bit "other"). En vez de
# depender de eso, root abre aquí el fichero (la redirección la resuelve el
# propio bash, que ya se ejecuta como root) y le pasa el descriptor ya abierto
# al `tar` que corre como "nexofp": no hace falta reabrir el fichero con otra
# identidad.
STAGE_DIR="$(mktemp -d)"
chown nexofp:nexofp "$STAGE_DIR"
sudo -u nexofp tar xzf - -C "$STAGE_DIR" --strip-components=1 < "$TMP_FILE"

# El `cp -a` final copia también los permisos del directorio de preparación
# (700, de mktemp) sobre ${INSTALL_DIR}: se igualan antes a los actuales.
chmod --reference="$INSTALL_DIR" "$STAGE_DIR"

# Si el paquete no tiene la estructura esperada (descarga truncada, un asset
# equivocado) se aborta antes de borrar o copiar nada sobre la instalación.
[[ -f "${STAGE_DIR}/app/bin/console" ]] \
    || die "El paquete descargado no tiene la estructura esperada (falta app/bin/console). No se ha tocado la instalación; los servicios siguen detenidos: arráncalos con 'sudo systemctl start nexo-fp nexo-fp-worker'."

# tar (y cp) solo añaden y sobrescriben: un fichero eliminado del código en una
# versión (p. ej. una clase renombrada en un refactor o una migración retirada)
# se quedaría huérfano en el servidor para siempre, y Symfony puede fallar al
# arrancar si encuentra uno bajo app/src/ o app/config/. Se compara el app/
# instalado con el del paquete nuevo y se borra lo que ya no exista en este
# último. Se excluyen var/ (caché y logs en tiempo de ejecución) y .env, que
# genera nexo-start.sh en cada arranque y no forma parte del código fuente.
if [[ -d "${INSTALL_DIR}/app" ]]; then
    REMOVED=0
    while IFS= read -r -d '' rel; do
        [[ "$rel" == "var" || "$rel" == var/* || "$rel" == ".env" ]] && continue
        # Ya borrado junto con su carpeta.
        [[ -e "${INSTALL_DIR}/app/${rel}" || -L "${INSTALL_DIR}/app/${rel}" ]] || continue
        if [[ ! -e "${STAGE_DIR}/app/${rel}" && ! -L "${STAGE_DIR}/app/${rel}" ]]; then
            rm -rf -- "${INSTALL_DIR}/app/${rel}"
            REMOVED=$((REMOVED + 1))
        fi
    done < <(cd "${INSTALL_DIR}/app" && find . -mindepth 1 -printf '%P\0' 2>/dev/null)
    (( REMOVED == 0 )) || ok "Eliminados ${REMOVED} ficheros o carpetas que ya no forman parte de la aplicación"
fi

# data/ llega vacío dentro del paquete: copiar sobre un directorio existente no
# borra su contenido, así que la base de datos, los secretos y .env.local (que
# no está en el paquete) se conservan.
#
# La copia la hace root (no "nexofp") para que no falle si en la instalación
# quedaron ficheros o carpetas de root (p. ej. un `sudo php bin/console` que
# creó var/cache, o una instalación antigua extraída como root). Pero `cp`
# sobre un fichero existente conserva su propietario, así que después se fija
# explícitamente: todo el árbol debe ser de "nexofp", que es quien ejecuta los
# servicios y necesita escribir en data/ y app/var/.
cp -a "${STAGE_DIR}/." "$INSTALL_DIR"
chown -R nexofp:nexofp "$INSTALL_DIR"
ok "Nexo FP actualizado a ${REMOTE_TAG}"

step "Arrancando los servicios"
systemctl start nexo-fp nexo-fp-worker
ok "Servicios activos"

echo -e "
${GREEN}${BOLD}✔  Actualización a ${REMOTE_TAG} completada${NC}

  data/ (base de datos, secretos, caché) y .env.local se han conservado
  intactos: no forman parte del paquete descargado.

  Comprobar estado:  sudo systemctl status nexo-fp nexo-fp-worker
  Ver logs:          sudo journalctl -u nexo-fp -f
"
