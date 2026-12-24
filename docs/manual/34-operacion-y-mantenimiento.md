# Operación y mantenimiento

Tareas habituales para mantener una instalación de Nexo FP en marcha.

## Copias de seguridad

### Los comandos `app:backup` y `app:restore`

Funcionan igual con SQLite, PostgreSQL y MySQL/MariaDB. Todo lo que guarda Nexo FP vive en la base de
datos, así que su volcado es la copia completa de los datos.

```bash
php bin/console app:backup [carpeta-o-fichero.zip] [--password[=CONTRASEÑA]]
php bin/console app:restore <copia.zip> [--password[=CONTRASEÑA]] [--force]
```

`app:backup` vuelca toda la base de datos a un único ZIP. Sin argumento lo deja en la carpeta de copias
(`var/backups/`, o la que indique `APP_BACKUP_DIR`) con un nombre con la fecha y la hora; también acepta una carpeta de destino o la ruta completa de un `.zip`. El
volcado es lógico e independiente del motor (una tabla por fichero NDJSON, con los valores binarios en
base64 y un `manifest.json` con la versión de la aplicación, el motor y el número de filas de cada
tabla), de modo que una copia hecha con SQLite se puede leer con PostgreSQL y al revés. La cola de correos
y tareas (`messenger_messages`) se excluye a propósito: restaurarla reviviría avisos ya obsoletos.

**Cifrado (opcional).** Con `--password=CONTRASEÑA` el ZIP se cifra entero con AES-256; con `--password`
sin valor la contraseña se pide por consola y se confirma. El archivo cifrado se abre con cualquier
herramienta compatible con AES de WinZip (7-Zip, keka, WinRAR) o con `app:restore`. **Si pierdes la
contraseña, la copia es irrecuperable**: guárdala en un gestor de contraseñas.

!!! warning "La copia no incluye el secreto de la aplicación"
    Sin `--password` la copia **no está cifrada**: contiene los datos de todos los centros y los hashes
    de contraseña de los docentes. En ningún caso incluye el `APP_SECRET` (en `.env.local`, o
    `data/.secret` en el binario nativo): guárdalo aparte.

`app:restore` reemplaza **todos** los datos actuales por los de la copia. Antes de tocar nada muestra la
fecha, la versión de la aplicación y el contenido de la copia y pide confirmación; `--force` la omite
(obligatorio en modo no interactivo). Si el esquema con el que se hizo la copia no coincide con el de la
base de datos actual —hay migraciones pendientes o de más—, se niega salvo que se añada `--force`.

La carga es **transaccional**: si algo falla, la base de datos queda como estaba. Mientras dura, se
suspenden las comprobaciones de clave ajena; en **PostgreSQL** esto requiere conectarse con un rol con
privilegios (el propietario de la base de datos o un superusuario), igual que
`pg_restore --disable-triggers`. En SQLite y MySQL no hace falta nada especial. Tras restaurar,
**reinicia los procesos de la aplicación** (incluido el worker de Messenger) para descartar cualquier dato
en caché.

### Desde la aplicación: copias manuales y automáticas

Los administradores globales también pueden descargar y guardar copias desde **Administración →
Copias de seguridad**, y activar las **copias automáticas** nocturnas con un ajuste global (consulta
[Administración global](24-administracion-global.md#copias-de-seguridad)). Todas usan el mismo formato que
`app:backup`, así que se restauran con `app:restore`, y comparten una carpeta: `var/backups/` por defecto,
o la que indique la variable `APP_BACKUP_DIR`.

La carpeta tiene que **sobrevivir a las actualizaciones**, o las copias se perderían con ellas:

- **Docker:** `var/` es un volumen (`./data/var`), así que la carpeta por defecto ya sobrevive.
- **Binario nativo y Ubuntu Server:** los scripts la apuntan a `data/backups/`, fuera de `app/`, que es lo
  que se sustituye al actualizar.
- **Otros despliegues:** define `APP_BACKUP_DIR` con una ruta fuera del código (otro disco, un recurso
  montado, si quieres).

Las copias automáticas las hace el *worker* de Messenger con su planificador
(`messenger:consume async scheduler_default`): si no está en marcha, no se hacen. **Administración →
Estado del sistema** lo comprueba con una señal de vida que el *worker* escribe cada 5 minutos en
`var/state/`.

### Copia directa de los ficheros o de la base de datos

- **Binario nativo (SQLite):** todo lo generado en tiempo de ejecución se guarda en el directorio
  `data/` del paquete. Para hacer una copia de seguridad basta con **copiar ese directorio** (incluye la
  base de datos `data/nexo-fp.db` y el secreto `data/.secret`).
- **Docker (PostgreSQL):** la base de datos está en `./data/postgres/`. Para una copia consistente, usa
  `pg_dump` sobre el contenedor de la base de datos (servicio `database`, con el usuario y la base
  `nexo` que define `compose.yaml`):
  ```bash
  docker compose exec -T database pg_dump -U nexo nexo > backup.sql
  ```
  Para restaurarla en una instalación limpia:
  ```bash
  docker compose exec -T database psql -U nexo nexo < backup.sql
  ```

## Correos en cola (Messenger)

Los emails se entregan de forma asíncrona (consulta
[Configuración del correo](33-configuracion-del-correo.md)). Si un envío falla, se reintenta hasta 3 veces;
agotados los reintentos, el mensaje pasa al transporte `failed`. Para inspeccionarlos y gestionarlos:

```bash
php bin/console messenger:failed:show              # listar mensajes fallidos
php bin/console messenger:failed:retry             # reintentar (interactivo)
php bin/console messenger:failed:remove <id>       # descartar un mensaje
```

El *worker* que procesa la cola debe estar en ejecución. Consume el transporte de correos (`async`) y el
de la programación automática (`scheduler_default`):

```bash
php bin/console messenger:consume async scheduler_default --time-limit=3600 --memory-limit=128M
```

En los despliegues con **Docker Compose** (servicio `worker`) y con **binario nativo** (scripts de
arranque) el consumidor se lanza y se mantiene automáticamente; el comando anterior solo es necesario en
ejecuciones manuales o de desarrollo.

## Sincronización en vivo (Mercure)

La actualización en vivo de la pantalla de estancia se apoya en un **hub de Mercure embebido en
FrankenPHP**, tanto en Docker como en el binario nativo. No es un servicio aparte que haya que
arrancar, supervisar ni respaldar: vive dentro del mismo proceso del servidor de aplicaciones.
En despliegues con **Plesk** (PHP-FPM estándar) esta función no está disponible; la aplicación
funciona con normalidad sin ella.

Lo único que persiste es el secreto que firma los avisos: en el binario nativo se genera en el primer
arranque y se guarda en `data/.mercure_secret` (incluido, por tanto, en la copia de seguridad del
directorio `data/`); en Docker es la variable `MERCURE_JWT_SECRET`. Consulta los detalles y la
resolución de problemas en [Sincronización en vivo](32-despliegue.md#sincronizacion-en-vivo-mercure) y
[Resolución de problemas](36-resolucion-de-problemas.md#la-pantalla-de-estancia-no-se-actualiza-sola).

## Recordatorios de firma

El aviso diario de puestos registrados sin firmar se **programa automáticamente** con Symfony Scheduler y
lo dispara el *worker* anterior (transporte `scheduler_default`) una vez al día a las 8:00. **No es
necesario configurar cron**: basta con que el *worker* esté en marcha. La programación es *stateful*, así
que recupera el último disparo perdido si el *worker* estuvo detenido, y el control de idempotencia diaria
evita reenvíos.

Si se prefiere un disparo externo (o para una ejecución puntual), puede lanzarse el comando
[`app:send-reminders`](35-comandos-de-consola.md#appsend-reminders) manualmente o desde cron:

```cron
# Alternativa al Scheduler: todos los días a las 8:00
0 8 * * * cd /ruta/a/nexo-fp && php bin/console app:send-reminders
```

## Actualización

- **Docker:** `docker compose pull` (o `build`) y `docker compose up -d`. Las migraciones se aplican
  solas al arrancar.
- **Binario nativo:** descarga el nuevo paquete y conserva el directorio `data/` de la instalación
  anterior; al arrancar, aplicará las migraciones pendientes sobre la base de datos existente.
- **Ubuntu Server 26.04:** descarga el nuevo paquete y extráelo sobre `/opt/nexo-fp/`; el directorio
  `data/` y el fichero `.env.local` se conservan al no estar incluidos en el paquete. Las migraciones
  se aplican automáticamente al reiniciar los servicios:
  ```bash
  sudo systemctl stop nexo-fp-worker nexo-fp
  sudo -u nexofp tar xzf nexo-fp-X.Y.Z-linux-x86_64.tar.gz -C /opt/nexo-fp --strip-components=1
  sudo systemctl start nexo-fp nexo-fp-worker
  ```
- **Plesk:** `git pull` (o sube los archivos nuevos), después por SSH:
  ```bash
  composer install --no-dev --optimize-autoloader
  php bin/console doctrine:migrations:migrate --no-interaction
  php bin/console cache:clear
  ```

!!! danger "Actualizaciones de seguridad de PHP"
    El **binario nativo** (y el paquete de Ubuntu Server) lleva su propio PHP dentro, y la **imagen Docker** el
    de su imagen base: ninguno se actualiza con el PHP del sistema. Cuando PHP publica un parche de
    seguridad, se incorpora en una versión nueva de Nexo FP, y hay que instalarla (en Docker, con
    `docker compose pull`). Un caso reciente es **PHP2Shell** (CVE-2026-109618 y CVE-2026-109619, de
    octubre de 2026), que permite ejecutar código sin autenticarse: están corregidos desde la versión **2.19.1**
    (PHP 8.5.12 en los binarios, 8.4.27 en la imagen Docker) y cambiar el `php.ini` no lo evita. En Plesk
    o en cualquier instalación con el PHP del sistema, actualiza PHP a 8.4.27 o posterior (8.5.12 o posterior en 8.5).

    Si en Linux el servicio se detiene con `status=4/ILL` («instrucción ilegal») en cuanto recibe una petición,
    tienes el binario de la 2.19.1 o la 2.20.0 en una CPU sin las instrucciones SHA-NI (habitual en máquinas
    virtuales). Si el servicio no arranca y el registro dice `an issuer identifier is required in modern mode`,
    tienes el de la 2.20.1. En ambos casos actualiza a la 2.20.2 o posterior, que usa un FrankenPHP sin esos
    defectos y con el mismo PHP corregido.

## Protección de datos (RGPD)

Nexo FP almacena **datos personales** de alumnado (nombre, NIE) y profesorado, así como información de
las empresas colaboradoras. El **centro educativo es el responsable del tratamiento** de esos datos; conviene tenerlo
en cuenta al operar la aplicación:

- **Acceso mínimo necesario.** Los permisos están diseñados para que cada docente vea solo los datos que
  necesita (consulta [Roles y permisos](21-roles-y-permisos.md)). Revisa periódicamente quién tiene rol
  de administrador global o de centro.
- **Copias de seguridad.** Las copias contienen datos personales: guárdalas en un lugar seguro, cifradas
  si es posible, y elimínalas cuando dejen de ser necesarias.
- **Conservación y borrado.** Da de baja al alumnado y elimina los cursos académicos que ya no deban
  conservarse según la política de tu centro. Al desmontar una instalación, borra el directorio `data/`
  (binario) o el volumen `./data/postgres/` (Docker) para no dejar datos residuales.
- **Comunicaciones.** Los emails automáticos incluyen enlaces a la aplicación y nombres de personas;
  asegúrate de configurar un remitente y un servidor de correo del propio centro
  (consulta [Configuración del correo](33-configuracion-del-correo.md)).
- **Acceso por red.** En instalaciones accesibles desde Internet, usa siempre **HTTPS** y contraseñas
  robustas (mínimo 12 caracteres, que es lo que pide el propio formulario); nunca dejes el usuario
  `admin` / `admin` por defecto. Valora exigir la
  [verificación en dos pasos](24-administracion-global.md#verificacion-en-dos-pasos) a quienes administran. Los modos de despliegue Docker, binario nativo y Plesk añaden por
  defecto las cabeceras de seguridad HTTP recomendadas (HSTS, `X-Content-Type-Options: nosniff`,
  `Referrer-Policy` y `Permissions-Policy`).
