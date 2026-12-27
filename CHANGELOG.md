# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.26.0] - 2026-12-27

### Added

- Sustituciones entre docentes. En «Docentes del curso», «Sustituir» pasa a otra persona lo que tenía quien se ausenta: comparte sus grupos, tutorías, coordinaciones y empresas, y recibe sus jefaturas de familia y los puestos y horas dualizadas de las estancias sin terminar. «Gestionar sustitución» muestra qué se devolverá y permite terminarla. Si el titular no vuelve, al quitarlo del curso el sustituto se queda con todo. La administración del centro no se hereda, y al activar otro curso terminan las que sigan abiertas.

### Fixed

- Un centro creado entre enero y junio empieza en el curso que está en marcha, y no en el siguiente. Desde julio se crea ya el que va a empezar.
- Al parar, reiniciar o actualizar la aplicación, el proceso que envía los correos en segundo plano termina el envío que tenga entre manos antes de cerrarse. Antes se podía cortar, y ese correo llegaba más tarde o repetido. En Ubuntu Server, el script de actualización ajusta el servicio por sí solo; con Docker conviene descargar el `compose.yaml` nuevo, que da más tiempo al proceso para terminar.
- En Linux y macOS, al cerrar la ventana en la que se ejecuta `start.sh` ya no quedan procesos de la aplicación en marcha.

### Security

- Los binarios descargables pasan a FrankenPHP 1.14.2, con PHP 8.6.1 (antes, PHP 8.5.12), que corrige vulnerabilidades del servidor y de PHP, algunas críticas. La imagen Docker sigue con PHP 8.4 y se reconstruye sobre la última imagen base, que ya lleva los mismos parches. En Plesk o en cualquier instalación con el PHP del sistema, actualiza PHP a la 8.4.29 o posterior (8.5.14 o posterior en 8.5).

## [2.25.0] - 2026-12-24

### Added

- Tema oscuro. De partida se sigue la preferencia del dispositivo; cada docente puede fijar el claro o el oscuro en «Mi perfil → Ajustes», y Administración el de partida en los ajustes globales.
- Los puestos se editan en un panel lateral sin salir de la estancia, que se actualiza al guardar. En pantallas pequeñas se abre la página completa, como hasta ahora.
- Encabezado y pie de los informes PDF configurables, para toda la plataforma o por centro: un editor con tablas, campos que rellena la aplicación, dos logotipos y vista previa. Los informes estrenan el encabezado predeterminado, con el centro, el título, el curso y el número de página.
- Verificación en dos pasos opcional: además de la contraseña, un código de una aplicación del móvil, con códigos de recuperación. Viene desactivada; la habilita Administración en los ajustes globales, donde también puede hacerla obligatoria para quienes administran la plataforma o un centro. El comando `app:two-factor:reset` la desactiva en una cuenta que ha perdido el móvil.
- Las estancias se pueden ver en Google Calendar, Apple Calendar, Outlook o el móvil: en el calendario, «Verlo en mi calendario» genera una dirección personal que se puede anular. No incluye datos de estudiantes ni de empresas.
- «Primeros pasos del curso» en Centro educativo: qué falta por preparar en el curso activo, con un enlace a cada tarea. Desaparece al completarla.
- Icono de ayuda en la barra superior, que abre el apartado del manual de la pantalla en la que se está. La variable `APP_HELP_URL` permite usar una copia propia del manual.
- El panel de Administración avisa cuando se publica una versión nueva. El servidor lo consulta en GitHub como mucho una vez al día, sin enviar datos de la instalación, y se puede desactivar con el ajuste global «Avisar de versiones nuevas».
- Al elegir una contraseña se ve qué requisitos cumple mientras se escribe.
- Los formularios de estancias, puestos, empresas y perfil avisan si se va a salir con cambios sin guardar.
- Cambio de contraseña obligatorio en el primer acceso. Se aplica al usuario `admin` inicial, también en las instalaciones ya existentes que conserven la contraseña `admin`, y Administración puede exigirlo a cualquier docente con acceso por contraseña (activado por defecto en las cuentas nuevas).
- La información de contacto de las empresas admite tablas y alineación del texto, con un editor nuevo. Los textos ya guardados se abren igual. Al exportar a Excel, cada fila de una tabla ocupa una línea.

### Changed

- Los empleados de las empresas son de cada centro. Antes, dos centros que registraban a la misma persona compartían sus datos: cada uno veía los del otro y sus cambios. Al actualizar, cada centro se queda con su propia copia y sus puestos conservan el tutor o tutora de empresa. En instalaciones con varios centros se eliminan los empleados que ya no estaban en ninguna empresa ni puesto, porque no se puede saber de qué centro eran.
- En el móvil y la tableta, los botones, desplegables y casillas del detalle de una estancia son más grandes y fáciles de pulsar.
- Cambiar el correo electrónico del perfil exige escribir la contraseña actual, igual que cambiar la contraseña, porque ese correo sirve para restablecerla. No afecta a quienes entran con Séneca.
- Las contraseñas que se ponen desde Administración o al registrar un docente en un centro cumplen las mismas reglas que las que elige cada docente (al menos 12 caracteres y sin el nombre de usuario).

### Fixed

- En los ajustes de un centro y en los personales, «Por defecto» muestra el valor que se aplica de verdad, también si lo ha cambiado la plataforma o el centro.
- Las listas con viñetas de la información de contacto de una empresa se guardaban como listas numeradas. Las que ya se guardaron así no se pueden distinguir y hay que corregirlas a mano.
- El botón de exportar las firmas pendientes a Excel daba un error y vuelve a funcionar.
- La importación de estudiantes fallaba si alguien aparecía en dos filas por estar matriculado en dos unidades; ahora se crea una sola vez y se añade a los dos grupos. Además es más rápida con ficheros grandes.
- Si no se podía eliminar un centro educativo, se quedaba sin su curso activo; ahora no cambia nada.
- Las fechas que no existen (por ejemplo, el 31 de febrero) se rechazan en lugar de desplazarse a otro día.
- El correo y el teléfono de los empleados de una empresa se comprueban al guardarlos.
- Los ficheros de importación cuya vista previa no se confirma se borran del servidor al cabo de un día; antes se quedaban en él.
- En el binario nativo y en Ubuntu Server, un fichero de secretos vacío se vuelve a generar en lugar de arrancar sin protección, y solo puede leerlo su propietario.
- Eliminar a un estudiante con estancias o puestos formativos asignados mostraba un error del servidor; ahora se explica el motivo.
- Los enlaces cortados o mal copiados muestran «página no encontrada» en lugar de un error del servidor.

### Security

- En Ubuntu Server, la instalación y la actualización comprueban la suma SHA-256 del paquete antes de usarlo, y el script de actualización se renueva solo con cada versión. Quien tenga activado el despliegue continuo debe volver a ejecutar `setup-update-timer.sh` una vez: el script se guardaba en una carpeta en la que puede escribir la aplicación, y se ejecuta como administrador del sistema.
- Política de seguridad de contenidos estricta para los scripts, de momento solo en observación: no bloquea nada y deja en el registro del servidor lo que bloquearía. Además, ya no se carga ningún fichero de otros dominios.
- La información de contacto de una empresa ya no puede llevar estilos ocultos: manipulando el formulario se podían guardar y alteraban el aspecto de la ficha y del historial para quien los abriera.
- «Cerrar sesión» y «Acceder como» (la suplantación de los administradores globales) son ahora botones protegidos: otra página web ya no puede cerrarle la sesión a nadie ni activar la suplantación con un enlace. Los enlaces antiguos dejan de funcionar.
- Aislamiento entre centros: la dirección de un centro ya no puede abrir, editar ni eliminar estudiantes de otro conociendo su identificador, ni asignar como tutor o docente de enlace a alguien ajeno al centro. Un estudiante que está en dos centros no se puede eliminar desde uno de ellos.
- La importación de asignaciones de docentes solo busca entre los del curso activo, como indica el manual: antes podía asignar a un grupo a un homónimo de otro centro, que ganaba acceso a sus datos.
- Las pantallas que se actualizan solas (listados de Administración, estancias, ajustes) vuelven a comprobar los permisos en cada actualización. Antes, una página abierta seguía mostrando datos después de perder el permiso, y los ajustes de un centro se podían cambiar tras pasar a otro centro.
- Un docente de enlace ya no puede mover un puesto a una empresa de la que no es enlace.
- Al desactivar una cuenta se cierran las sesiones que tuviera abiertas.
- Los enlaces de restablecimiento de contraseña y de verificación de correo se guardan cifrados con un hash, de modo que una copia de la base de datos no permite usarlos. Los enviados antes de actualizar dejan de valer y hay que pedirlos de nuevo.
- Las exportaciones a Excel nunca contienen fórmulas: un texto que empieza por «=» se exporta como texto.
- La aplicación no se puede incrustar en páginas de otros sitios, y la dirección de vuelta de la ficha del estudiante no puede llevar fuera de ella.
- Actualizados todos los componentes de terceros (Symfony 8.2, Twig 3.32, Doctrine ORM 3.8, OpenSpout 5.16, phpseclib 3.0.60, Tom Select 2.7 y lodash 4.18, entre otros), lo que corrige 148 avisos de seguridad publicados. Al cerrar sesión se borra además la autorización para recibir actualizaciones en tiempo real.

## [2.24.0] - 2026-11-17

### Added

- Copias de seguridad desde Administración (`/admin/sistema`), solo para administradores globales: descargar una copia nueva (opcionalmente cifrada con contraseña), guardarla en la carpeta de copias del servidor y descargar o eliminar las que ya están allí, con las que dejan `app:backup` o SSH. Cada descarga queda en el registro de actividad. Restaurar sigue haciéndose con `app:restore`.
- Copias automáticas: con el ajuste global `backup.auto_enabled` cada noche (02:30) se guarda una copia y se poda según cuántas diarias, semanales y mensuales se quieran conservar (`backup.auto_keep_daily`, `backup.auto_keep_weekly` y `backup.auto_keep_monthly`) y un espacio máximo opcional (`backup.auto_max_size_mb`). Las copias hechas a mano nunca se borran. La pantalla y la tarjeta del panel avisan si la última copia tiene más de 7 días.
- Estado del sistema (`/admin/estado`): señal de vida del proceso de segundo plano (worker), mensajes fallidos con reintento y descarte, correo de prueba a la dirección del propio administrador, comprobación de Mercure (publica un aviso de prueba en el hub y dice si lo acepta o por qué no) y espacio ocupado por la base de datos y las copias.
- Variable `APP_BACKUP_DIR` para la carpeta de copias. En el binario nativo y en Ubuntu Server apunta por defecto a `data/backups`, fuera de `app/`, para que las copias sobrevivan a las actualizaciones.

### Changed

- `app:backup` sin destino deja la copia en la carpeta de copias (`APP_BACKUP_DIR`), que por defecto sigue siendo `var/backups`.

## [2.23.1] - 2026-11-13

### Fixed

- En Docker, `SYMFONY_TRUSTED_PROXIES` no llegaba a la aplicación aunque se definiera en `.env.local`, porque `compose.yaml` no la pasaba al contenedor. Detrás de un proxy inverso, el registro de actividad guardaba siempre la IP del proxy en lugar de la del usuario. Ahora se pasa al contenedor, y el manual explica qué IP indicar.

## [2.23.0] - 2026-11-06

### Added

- Zona horaria de la aplicación (`APP_TIMEZONE`, por defecto `Europe/Madrid`; Canarias: `Atlantic/Canary`). PHP ignora la zona del servidor y la aplicación trabajaba en UTC, así que las horas se veían desplazadas y «hoy» podía cambiar de día a deshoras. Ahora se muestra la hora local y las fechas con hora se siguen guardando en UTC, por lo que no hace falta migrar datos. Las instalaciones existentes (binarios, Ubuntu, Docker) usan el valor por defecto sin tocar nada.

### Security

- Los binarios descargables pasan a FrankenPHP 1.13.5, una versión de seguridad que corrige 17 vulnerabilidades del servidor, la más grave de las cuales permitía ejecutar como PHP un fichero subido que no fuera PHP. Incluye Caddy 2.11.9 y Mercure 1.1.6, con el mismo PHP 8.5.12; el Caddyfile de Nexo FP se ha comprobado con el binario real.

## [2.22.1] - 2026-10-27

### Security

- Los binarios descargables pasan a FrankenPHP 1.13.4, una versión de seguridad que corrige siete vulnerabilidades del servidor, entre ellas una de gravedad alta que afectaba a la 1.13.2 y a la 1.13.3 (las que llevaban las versiones anteriores): una petición sin autenticar que cortaba la conexión antes de ser atendida podía tumbar todo el proceso en modo worker. Lleva el mismo PHP 8.5.12 y el Caddyfile de Nexo FP se ha comprobado con el binario real. La imagen Docker, que se reconstruye sobre la última imagen base, recibe además la corrección de Brotli (CVE-2026-111497).

## [2.22.0] - 2026-10-26

### Added

- Código de centro de la empresa (8 dígitos, opcional) para registrar por separado las empresas que comparten CIF, como los centros educativos de Andalucía. La empresa se identifica por su CIF/NIF y su código dentro del centro educativo: se puede introducir al crearla y al editarla, se ve bajo el CIF en el listado, se puede buscar por él y aparece en el informe de la estancia. El Excel de empresas lo exporta e importa en una columna nueva en cada hoja (los libros antiguos, sin ella, siguen importándose).

## [2.21.0] - 2026-10-24

### Added

- Modo mantenimiento, un ajuste global (`maintenance.enabled`, desactivado por defecto): con él activado solo los administradores globales (también con «Acceder como») pueden usar la aplicación; el resto recibe una página 503 con el estilo de las páginas de error, la pantalla de acceso lo avisa y los administradores ven una franja que se lo recuerda, con un enlace para desactivarlo. Solo siguen abiertos el acceso, la salida y los recursos estáticos.

## [2.20.2] - 2026-10-23

### Fixed

- Los binarios descargables pasan a FrankenPHP 1.13.3. La 1.13.1 (la que llevaba la 2.20.1) no arrancaba con la configuración de Mercure de Nexo FP: el servicio terminaba al iniciarse con «an issuer identifier is required in modern mode», también al actualizar un servidor Ubuntu. La 1.13.3 arranca, lleva el mismo PHP 8.5.12 (sigue corrigiendo **PHP2Shell**) y corrige además el fallo de los binarios de Linux que morían con `status=4/ILL` en CPUs sin SHA-NI.

### Changed

- Vuelve a no publicarse el binario para Mac con procesador Intel, porque FrankenPHP 1.13.3 solo lo ofrece para Apple Silicon.

## [2.20.1] - 2026-10-23

### Fixed

- Los binarios descargables vuelven a FrankenPHP 1.13.1. Los binarios de Linux de la 1.13.2 (la que llevaban la 2.19.1 y la 2.20.0) se compilaron para la CPU del servidor de CI y hacían que el servicio muriera con `status=4/ILL` en cuanto recibía una petición, en CPUs sin instrucciones SHA-NI (habitual en máquinas virtuales). La 1.13.1 lleva el mismo PHP 8.5.12, así que sigue corrigiendo **PHP2Shell**.

### Changed

- Se vuelve a publicar el binario para Mac con procesador Intel, que la 1.13.1 sí ofrece.

## [2.20.0] - 2026-10-23

### Added

- La coordinación de FP dual se asigna por nivel: se puede coordinar solo 2.º de una enseñanza. En la oferta formativa, el panel de la enseñanza sigue ofreciendo un atajo para asignar a todos sus niveles de una vez.
- Una estancia se compone de niveles sueltos (por ejemplo, solo 2.º DAW). El formulario los ofrece agrupados por enseñanza, con un botón «Toda la enseñanza».
- Los listados, fichas, informes y avisos muestran enseñanza y nivel («2.º DAW» o «DAW (1.º y 2.º)»).

### Changed

- Los permisos de las estancias (gestión del alumnado, de los puestos libres y asignados, edición de la ficha y eliminación) se deciden por nivel y no por enseñanza.
- La preferencia temporal de un puesto pasa de «enseñanza preferente» a «nivel preferente». La migración conserva un único nivel por puesto: si la enseñanza preferente tenía varios, se queda con el primero.
- La exportación JSON de la oferta formativa incluye los coordinadores de cada nivel.
- La migración se detiene con un aviso si alguna enseñanza con coordinadores o estancias no tiene niveles, porque no hay a qué asignarlos.
- El listado de estancias carga los niveles de todas las estancias de la página en una sola consulta, en lugar de una por estancia.

### Removed

- El botón «Asignación rápida» del detalle de la estancia. Desde que cada fila ofrece un selector de puesto ordenado por encaje y sugerencias de tutor, mostrar los selectores en todas las filas solo ahorraba un clic y recargaba la pantalla.

### Fixed

- En PostgreSQL, los puestos sin centro de trabajo se ordenaban al final de la estancia; ahora van primero, como en los demás motores.
- La columna `key` de los ajustes va entrecomillada en el mapeo, por ser palabra reservada en MySQL y MariaDB. Las pruebas automáticas se pueden ejecutar ya en PostgreSQL, MySQL y MariaDB, y pasan en los tres.

## [2.19.1] - 2026-10-22

### Security

- Los binarios descargables pasan a FrankenPHP 1.13.2, que lleva PHP 8.5.12, y la imagen Docker se reconstruye siempre sobre la última imagen base de PHP 8.4 (8.4.27 o posterior). Con ello se corrige **PHP2Shell** (CVE-2026-109618 y CVE-2026-109619), dos fallos críticos que permiten ejecutar código en el servidor sin autenticarse. Las versiones anteriores, también las descargables, son vulnerables: actualiza cuanto antes. Cambiar el `php.ini` no lo evita.
- FrankenPHP 1.13.2 corrige además cuatro vulnerabilidades propias, entre ellas una de gravedad alta sobre la extracción de aplicaciones embebidas en un directorio temporal predecible.

### Changed

- Ya no se publica el binario para Mac con procesador Intel: FrankenPHP dejó de ofrecerlo. Quien lo use puede recurrir a Docker o a un servidor; el manual lo explica.
- Las pruebas automáticas se ejecutan con PHP 8.4 y 8.5, porque los binarios llevan ahora PHP 8.5. Los 1596 tests pasan con el propio binario de FrankenPHP 1.13.2 (PHP 8.5.12).
- La configuración del servidor (`Caddyfile` de los binarios y de Docker) declara el modo de compatibilidad de Mercure (`protocol_version_compatibility 8`). Sin esa línea, el Mercure incluido en FrankenPHP 1.13 no arrancaba con el secreto JWT simple que usa Nexo FP, y el servidor no se levantaba.

### Fixed

- Se elimina una llamada a `curl_close()`, sin efecto desde PHP 8.0 y obsoleta en PHP 8.5, en la validación de IdEA de Séneca.

## [2.19.0] - 2026-10-22

### Added

- Al asignar puesto a un estudiante, el desplegable ofrece primero los puestos que encajan con su ficha, con una etiqueta: la empresa que él mismo aporta, su localidad preferente y su localidad de residencia. La comparación ignora mayúsculas y acentos.
- Si a un puesto le falta el tutor docente o el de empresa y otros puestos de la misma empresa en la estancia ya tienen uno, aparece un botón «Usar a …» con el más repetido para asignarlo con un clic.
- Barra de búsqueda en la lista de asignaciones (por estudiante o empresa, sin distinguir acentos) y filtro por grupo. El filtro rápido y el grupo quedan en la dirección de la página; el texto buscado no.
- Los grupos de la lista muestran cuántos estudiantes tienen puesto («5/6 con puesto») y se pueden plegar, uno a uno o todos a la vez; el navegador recuerda los plegados.
- Desde 1024 px de ancho, la barra de búsqueda y filtros y la cabecera de la tabla se quedan fijas al hacer scroll.

### Changed

- Estado del puesto en la lista de asignaciones: una barra de tres tramos con el avance, un único botón con el siguiente paso («Pasar a Séneca», «Registrar en Séneca», «Marcar firmado») y las acciones poco habituales («Volver a borrador», «Quitar firma») en un menú «⋯».
- El estado de la fila se marca con una franja de color a la izquierda (verde si está firmado, ámbar si no) en lugar de colorear toda la fila.
- Lo que falta (tutores sin asignar) se destaca en ámbar y el aviso de tutores que faltan es más corto.
- La casilla de la cabecera de la lista y las acciones masivas solo cuentan las filas que se ven, no las ocultas por un filtro, una búsqueda o un grupo plegado.

## [2.18.0] - 2026-10-21

### Changed

- El aviso de tutores que faltan en el estado del puesto es más corto («Faltan los tutores», «Falta tutor docente», «Falta tutor de empresa»); la explicación completa queda en el tooltip.
- En Centro educativo → Estudiantes, las insignias de la ficha van a continuación del nombre, la columna «Grupos» es más estrecha y la ficha se abre con un botón **Ficha** junto a *Editar*, de modo que las filas recuperan su altura original.
- En el listado de asignaciones de la estancia, las insignias cortas (sin NUSS, no realiza FFEOE, coche, localidad preferente) van a continuación de la localidad de residencia, y la empresa aportada y la actitud en una línea aparte debajo. La columna «Estudiante» es más ancha a costa de «Estado».
- La actitud del estudiante se muestra en el listado de la estancia a quien puede asignarle puesto o editar su ficha.

## [2.17.1] - 2026-10-21

### Fixed

- En la lista de estudiantes de la estancia, en el modo tarjeta (móvil) el tutor/a docente aparecía duplicado.
- Entre 640 y 1279 px de ancho (tabletas y portátiles pequeños) los tutores no se veían o la tabla se cortaba por la derecha. Ahora se resumen bajo la empresa en solo lectura y la columna de tutores, con la asignación en línea, aparece desde 1280 px.

### Changed

- La tabla de la estancia da más espacio al estado: los botones de la fila van en vertical y los de cambio de estado miden todos lo mismo. En móvil siguen al pie de la tarjeta.

## [2.17.0] - 2026-10-21

### Added

- Ficha del estudiante en el curso, con datos que valen solo para ese curso (empieza vacía cada curso): si dispone de **NUSS** (sí / no / sin informar), si **realiza la FFEOE** (con el motivo si no la realiza), si dispone de **coche**, si **aporta empresa** (y cuál), **actitud** de 1 a 5 (opcional), **localidad de residencia** y **localidad preferente**. Se edita en un diálogo desde el lápiz de cada estudiante, con selectores dobles Sí / No. La editan la administración del centro, la coordinación de las enseñanzas del estudiante, la jefatura de su familia y la tutoría de sus grupos; la actitud solo la ven quienes pueden editar la ficha. Un curso anterior es de solo lectura.
- La lista de estudiantes de la estancia destaca solo lo que merece atención: «Sin NUSS» en rojo (si realiza la FFEOE), «No realiza FFEOE» en gris (con el motivo), la empresa aportada, el coche y las localidades. Dos filtros rápidos nuevos, *Sin NUSS* y *No realizan FFEOE*, también en Centro educativo → Estudiantes, y una tarea «Atención ahora» para los estudiantes sin NUSS.
- La importación de estudiantes lee las columnas opcionales `NºSeg.Social` (con valor: dispone de NUSS; vacía: sin NUSS; el número no se guarda) y `Localidad de residencia`; la vista previa avisa de cuántos quedan sin NUSS. Los datos manuales de la ficha no se tocan al reimportar. La plantilla CSV incluye las dos columnas.
- Cuando hay estudiantes que no realizan la FFEOE y siguen en la estancia, un aviso ofrece **quitarlos de la estancia** de una vez (solo a los que no tienen puesto). Al asignar puesto a quien no tiene NUSS se pide confirmación.
- El Excel de la estancia incluye las columnas NUSS, Realiza FFEOE, Coche, Empresa aportada y las dos localidades (nunca la actitud).

### Changed

- Quien no realiza la FFEOE deja de contar como «sin puesto» y sale del avance, la cobertura, los avisos y el reparto de tutorías por docente; no se le puede asignar un puesto mientras no cambie su ficha.
- El NIE ya no se muestra en ningún listado: ni en la lista de la estancia, la matrícula de la estancia, la lista de estudiantes, el selector de estudiante del puesto o la búsqueda global, ni en el Excel de la estancia y el de firmas pendientes. Solo se ve en la ficha del estudiante.
- La tabla de asignaciones de la estancia respira más: los dos tutores comparten columna con su etiqueta, el estado y sus acciones se reparten en horizontal, las columnas ya no tienen anchos fijos que apretaban el nombre y las filas tienen más espacio vertical.

## [2.16.0] - 2026-10-18

### Added

- Nueva variable opcional `APP_EXTERNAL_URL_PROXY` para los servidores que no pueden conectar directamente con Séneca: si no está vacía, la validación IdEA se hace a través de ese proxy (p. ej. `http://proxy.centro.local:3128`). Está documentada en el manual (Despliegue y Acceso a la plataforma) y los scripts de arranque de los binarios y de Ubuntu Server la pasan a la aplicación. Vacía por defecto (conexión directa); en `config/services.yaml` tiene valor por defecto para no romper actualizaciones de despliegues que no la definen.

## [2.15.1] - 2026-10-18

### Fixed

- Filtrar el listado de estancias por familia profesional y por enseñanza a la vez (o combinar la búsqueda con cualquiera de los dos filtros) provocaba un error 500: las subconsultas compartían alias de DQL. Lo mismo ocurría en la pestaña de firmas pendientes. Cada subconsulta usa ahora los suyos y una prueba cubre la combinación.

## [2.15.0] - 2026-10-16

### Changed

- El inicio se rediseña para responder a «¿qué tengo que hacer hoy?»: cabecera con el ámbito de lo que se muestra, «Atención ahora» con tareas accionables ordenadas por urgencia (gravedad escrita y enlace al filtro), «Próximos 30 días», tarjetas por estancia con el avance en cuatro etapas, «Mis tutorías», «Mis empresas», «Mi grupo», avance del proceso, cobertura por enseñanza y datos por completar. Se eliminan las gráficas y las tarjetas de métricas. Todos los datos se cargan con un número fijo de consultas, independiente del número de estancias.

### Fixed

- El inicio ya no muestra cifras ajenas: quien coordina una enseñanza en una estancia compartida solo cuenta a los estudiantes de la suya, el docente de enlace solo ve los puestos de sus empresas y quien imparte en un grupo no ve puestos libres. Quien no tiene responsabilidades en el curso ve una explicación en lugar de «Todo al día».

### Added

- Dos ajustes, globales y por centro, fijan los umbrales de urgencia del inicio: `attention.urgent_days` (por defecto 7) y `attention.soon_days` (por defecto 21).

- La importación de asignaciones de docentes a grupos tiene ahora vista previa, como las de docentes y estudiantes: una fila por asignación indicando si se asignará, ya existía o el docente o el grupo no se han encontrado, con casillas para elegir qué se aplica («Seleccionar todo» y «Seleccionar nada»). Antes se aplicaba directamente al subir el fichero.

- Las pantallas de importación de estudiantes, de docentes del curso y de asignaciones de docentes a grupos ofrecen «Descargar plantilla»: un CSV (UTF-8 con BOM, separado por comas) con las columnas que lee cada importación y dos filas de ejemplo con datos inventados. Una prueba comprueba que la plantilla descargada se puede subir tal cual a su propia importación.

## [2.14.1] - 2026-10-15

### Fixed

- Actualizar una instalación existente de Ubuntu Server o de binario nativo ya no rompe la aplicación por no tener definida `APP_PASSWORD_BREACH_CHECK`: esos despliegues generan `app/.env` en cada arranque con una lista fija de variables (el script de arranque de una instalación previa no se actualiza con el paquete). La variable tiene ahora un valor por defecto (`false`) en `config/services.yaml`, que se aplica cuando no está definida en ningún sitio; si lo está, manda su valor.

## [2.14.0] - 2026-10-15

### Added

- Ajuste de estancia «Calcular asignaciones por docente». Si se activa, el detalle de la estancia muestra una sección **Docentes** entre los estudiantes y los puestos: para cada grupo con estudiantes en la estancia, una casilla con las horas dualizadas de cada docente del grupo, de las que se calcula cuántos estudiantes debería tutorizar cada uno (en proporción a sus horas, con un reparto cuya suma por grupo coincide siempre con el número de estudiantes del grupo en la estancia) frente a cuántos tiene asignados como tutor/a dual docente. Nueva tabla `stay_teacher_hours` y columna `stay.calculate_by_teacher` (migración en las tres plataformas). La estancia compartida de los datos de demostración lo tiene activado.

### Fixed

- Los desplegables de selección (por ejemplo, al asignar grupos a un docente, al elegir centro de trabajo, tutor o estudiante en un puesto, o las enseñanzas de una estancia) ya no los recorta la tarjeta o la tabla que los contiene: se muestran sobre el resto de la página. La auditoría de navegador (`make e2e`) comprueba ahora que ningún desplegable de selección ni popup (campana de notificaciones, estilos del editor de texto) quede recortado.

## [2.13.0] - 2026-10-15

### Added

- Resumen diario de avisos por correo, opcional: con el ajuste personal o global «Resumen diario de avisos por correo» (`email.digest`), la tutoría asignada, los puestos creados, los cambios en puestos compartidos y el recordatorio de firma se acumulan y llegan juntos en un único correo diario por centro, agrupados por secciones y con enlaces. Se envía a la hora elegida en «Hora del resumen diario» (`email.digest_hour`, 7 por defecto). Nueva tabla `email_digest_item` (migración en las tres plataformas), tarea horaria en el *worker*, reintento si falla el transporte, purga de líneas antiguas, comando `app:send-daily-digests` y tipo «Resumen diario» en el registro de correos.

### Changed

- El manual se reorganiza en tres partes según el perfil de quien lo lee, para que cada persona solo vea lo que le concierne: **Guía del profesorado** (uso diario), **Administración** (lo que se configura desde la aplicación) y **Despliegue y operación** (instalación, correo, copias de seguridad y problemas técnicos). Los capítulos mixtos se dividen (pantallas, notificaciones, ajustes y resolución de problemas), la navegación de la web agrupa las partes y las rutas de los capítulos cambian (`09-despliegue` pasa a `32-despliegue`, etc.).

### Fixed

- En el manual en PDF, los enlaces a títulos numerados, a anclas explícitas (como `#variables-de-entorno-opcionales`) y a capítulos cuyo nombre de fichero no coincide con su título ya apuntan a su destino. El filtro de enlaces construye ahora una tabla con los identificadores reales de los encabezados, y los identificadores dejan de contener bytes inválidos.

## [2.12.3] - 2026-10-15

### Fixed

- El script de actualización de Ubuntu (`update-ubuntu.sh`) deja siempre todo `/opt/nexo-fp` con el propietario `nexofp`: antes copiaba como ese usuario y, si quedaban ficheros de root en la instalación, la copia fallaba o conservaba el propietario antiguo.

## [2.12.2] - 2026-10-15

### Changed

- Los datos de demostración se calculan a partir de la fecha de instalación: el curso activo es el que contiene hoy y cada enseñanza tiene una estancia finalizada, una en curso y una próxima (antes las fechas eran fijas y con el tiempo todo quedaba como pasado). Las estancias pasan a llamarse «(finalizada)», «(en curso)» y «(próxima)».

### Fixed

- Los scripts de capturas y de pruebas de navegador abrían a veces la estancia con un filtro rápido ya aplicado.
- El contador rojo de la campana de notificaciones tenía un contraste insuficiente (3,8:1); ahora cumple WCAG AA.

## [2.12.1] - 2026-10-15

### Added

- La auditoría de navegador (`make e2e`) revisa también las pantallas en móvil (390 px): axe con WCAG 2.2 AA (tamaño de los objetivos táctiles), desbordamiento horizontal y un informe de usabilidad táctil (objetivos pequeños, campos que provocan zoom en iOS).

### Fixed

- Móvil: la página de inicio tenía scroll horizontal por las tablas ocultas de las gráficas, y la cabecera de los docentes del centro desbordaba la pantalla.
- Móvil: los botones de la barra superior y del menú lateral (cambiar de centro y de curso, perfil, cerrar sesión, búsqueda, notificaciones), los botones y enlaces de acción, las migas de pan y los enlaces de las tarjetas miden al menos 44 px de alto, para pulsarlos sin errores.
- Móvil: los campos de formulario miden 16 px para que iOS Safari no amplíe la página al enfocarlos.
- Móvil: en el detalle de la estancia, los estudiantes sin puesto ya no muestran tutores y estado vacíos, lo que alargaba la lista decenas de pantallas.
- Accesibilidad: nombre accesible en el usuario del perfil, en los ajustes personales, en los docentes de enlace de la empresa y en el desplegable de estilos del editor de texto.

## [2.12.0] - 2026-10-15

### Added

- Eliminar un curso académico queda registrado en el registro de actividad (`year.deleted`), con el centro, el curso y el número de elementos eliminados (familias, enseñanzas, niveles, grupos, estancias y puestos).
- Las acciones masivas sobre puestos (estado, firma y tutor/a docente) ofrecen «Deshacer» en el aviso, que devuelve cada puesto a su estado, firma y tutor/a anteriores (hasta 60 puestos por acción).
- Nueva pantalla «Revisión de datos» en Centro educativo, con los datos que conviene completar: docentes activos sin correo, empresas con puestos sin ningún trabajador y estancias en marcha (o a menos de dos semanas) con alumnado cuyo puesto sigue en borrador, cada uno con un enlace para corregirlo.
- Al eliminar un puesto formativo, la estancia ofrece durante unos minutos «Deshacer», que lo vuelve a crear con su centro de trabajo, niveles, preferencia, fechas y observaciones.
- Pruebas de navegador con Playwright (`make e2e`) del JavaScript que PHPUnit no cubre (selección masiva, filtros rápidos, preferencias, diálogo de copias, paleta ⌘K) y auditoría de accesibilidad con axe-core de las pantallas principales, en un entorno aislado. La comprobación de migraciones (`make check-migrations`) prueba ahora también la eliminación de un curso con datos en PostgreSQL, MySQL y MariaDB.

### Changed

- En la lista de cursos de un centro, el botón «Eliminar» ya no aparece en el curso activo (que no se puede eliminar). Los avisos de las acciones masivas concuerdan en número («1 puesto actualizado»), y la pantalla «Revisión de datos» muestra los diez primeros elementos de cada lista y cuántos quedan.
- Accesibilidad: los grises de texto (`gray-400` y `gray-500`) y varios colores de estado (verde, ámbar y rojo) son más oscuros para llegar al contraste mínimo AA; las estancias finalizadas del listado se atenúan con un fondo gris en lugar de con transparencia; y los filtros de familia, enseñanza, grupo, registro de actividad y equipo directivo tienen nombre accesible para lectores de pantalla.
- El aviso que se muestra al ver un curso histórico indica ahora que las estancias y los puestos formativos son de solo lectura, para que se entienda por qué no aparecen los botones de edición.

### Fixed

- Eliminar un curso académico no activo que tiene datos (familias profesionales, enseñanzas, estancias…) provocaba un error 500. Ahora lleva a una pantalla de confirmación que indica qué se perdería (oferta formativa, estancias y puestos) y exige escribir el nombre del curso; al confirmar se elimina el curso con todos sus datos, conservando docentes, alumnado y empresas. Un curso sin oferta ni estancias (aunque tenga docentes asignados) se elimina directamente, como antes
- Al cambiar de curso académico (o volver al activo) desde una página que en el otro curso no existe (404) o no está permitida (403), por ejemplo el detalle de una estancia, ya no se muestra el error: se redirige al Inicio con un aviso. Solo afecta a la primera petición tras el cambio
- Las estancias de un curso académico histórico ya son de solo lectura, también para la administración: no se pueden editar ni eliminar, ni crear, copiar, duplicar, asignar o cambiar de estado sus puestos, ni gestionar su alumnado (antes solo se impedía crear estancias nuevas, y el resto de acciones seguían disponibles al abrir un curso anterior). Los botones desaparecen y las acciones directas dan acceso denegado; la consulta, los informes y las exportaciones siguen funcionando
- Al editar tu propio docente en Administración (nombre, correo, contraseña…) el formulario daba dos errores y no guardaba: las casillas «Administrador global» y «Cuenta activa» salen desactivadas en la propia cuenta, el navegador no las envía y se interpretaba como un intento de quitarlas. Ahora se conservan sus valores actuales y se guarda; seguir sin poder desactivarse ni quitarse el permiso a uno mismo

## [2.11.0] - 2026-10-14

### Added

- El detalle de la estancia permite cambiar el estado de cada puesto (Borrador → Pendiente de Séneca → Registrado en Séneca) y marcar o quitar la firma del convenio sin abrir la ficha del puesto. Si faltan tutores, la fila indica cuál falta en lugar de ofrecer un botón que falla. Los avisos de estos cambios incluyen un botón «Deshacer»
- Acciones masivas sobre puestos: en el detalle de la estancia se pueden marcar varios puestos (o todos) y, desde una barra de acciones, pasarlos a Séneca, registrarlos, marcarlos como firmados, devolverlos a borrador o asignarles el mismo tutor/a dual docente. En la pestaña «Firmas pendientes» se pueden marcar como firmados varios a la vez. Los puestos que no se pueden cambiar (de otra coordinación, sin tutores…) se omiten y el aviso dice cuántos
- Filtros rápidos en el detalle de la estancia («Sin puesto», «Sin tutor/a docente», «Sin tutor/a de empresa», «Sin firmar» y «Puestos libres»), con el número de filas de cada uno. La campana de notificaciones y el bloque «Pendientes» del inicio enlazan ahora al detalle con el filtro correspondiente ya aplicado
- Resumen semanal por correo (los lunes a las 8:00) con las tareas pendientes de cada docente en el curso activo, con un enlace por tarea al detalle de la estancia con el filtro aplicado. No se envía si no hay nada pendiente. Nuevo ajuste `email.notification.weekly_digest` (global, de centro y personal) y comando `app:send-weekly-digest` para lanzarlo a mano
- El detalle de la estancia muestra en la cabecera el avance del proceso (alumnado con puesto, con ambos tutores, registrado en Séneca y firmado) y el siguiente paso recomendado, con un enlace que aplica el filtro rápido correspondiente
- Las importaciones de estudiantes (CSV) y de empresas (Excel) tienen ahora una vista previa con una casilla por estudiante o por empresa (todas marcadas) y botones «Seleccionar todo» y «Seleccionar nada», igual que la de docentes. Una empresa desmarcada se deja fuera con sus centros de trabajo y empleados
- En los docentes del curso, el formulario para añadir un docente va ahora después del listado
- Accesibilidad de las gráficas del inicio: las de familias profesionales llevan una tabla con las mismas cifras para lectores de pantalla, el gráfico circular se marca como decorativo (su leyenda ya tiene los números) y las cifras dentro de las barras tienen contraste suficiente
- En el inicio, el bloque «Pendientes» se muestra ahora lo primero (antes de las métricas y las gráficas), de modo que quien entra ve de inmediato qué requiere atención
- La búsqueda global (⌘K / Ctrl+K) ofrece al abrirse, sin escribir, los últimos resultados elegidos y acciones rápidas según los permisos (nueva estancia, nueva empresa, importar empresas, docentes o estudiantes)
- Estados vacíos con guía: los listados de estudiantes y de docentes del curso ofrecen importar desde Séneca, y una estancia sin puestos propone crear el primero o copiarlos de otra estancia (antes decía que todos estaban asignados)
- En móvil, las tarjetas de los listados tienen botones, enlaces de acción y desplegables de al menos 44 × 44 px, y casillas más grandes, para pulsarlos con el dedo sin errores
- Liberar el puesto de un estudiante ya no pide confirmación: el aviso del cambio ofrece «Deshacer», que devuelve al estudiante y sus tutorías con las mismas comprobaciones de una asignación normal
- Asistente «Preparar curso siguiente» en los cursos académicos de cada centro (administración global): propone el nombre del curso nuevo, copia la oferta formativa del curso activo (con los responsables, coordinaciones, tutorías y profesorado que se elijan), añade al nuevo curso al profesorado actual y, si se pide, lo activa. El alumnado no se copia
- Nueva pantalla «Copiar de otra estancia» (junto a «Nuevo puesto»): crea puestos libres con el mismo centro de trabajo, niveles y observaciones que los de otra estancia del mismo curso, a elegir con casillas. No se copian estudiantes, tutores ni preferencias, y quien solo es docente de enlace copia únicamente los puestos de sus empresas
- «Duplicar puesto» pregunta ahora cuántas copias crear (hasta 20) para ofertar varios puestos iguales de una vez
- El detalle de la estancia recuerda en el navegador el modo de asignación rápida y el filtro «Mis estudiantes», para no tener que activarlos en cada estancia

### Changed

- La pantalla de inicio de sesión muestra la versión de la aplicación junto al nombre también cuando el viewport es pequeño

## [2.10.1] - 2026-10-04

### Fixed

- La tarjeta «Registro de correos» de Centro educativo no mostraba su icono (un sobre), y las cabeceras «Enseñanzas» y «Niveles» de la oferta formativa tampoco, en las instalaciones desplegadas: los iconos no se habían incluido en los locales de la aplicación. Un test comprueba ahora que todo icono usado en las plantillas está incluido

## [2.10.0] - 2026-10-03
### Added

- La importación de docentes desde Séneca muestra ahora una vista previa antes de importar: lista de docentes con una casilla por cada uno (todos marcados por defecto) y botones «Seleccionar todo» y «Seleccionar nada» para elegir cuáles se importan o actualizan
- La importación de docentes lee la columna «Cuenta Google/Microsoft» y, si contiene una dirección válida, la guarda como correo electrónico del docente cuando este no tenía ninguno (nunca sobrescribe un correo existente). Es una opción de la vista previa, marcada por defecto
- Opción de la vista previa para retirar del curso a los docentes que no figuran en el listado y no tienen ninguna vinculación este curso (grupos, coordinación, jefatura de familia, administración del centro, enlace con empresas o tutoría de puestos), con la lista de afectados y una casilla para conservar a quien se quiera. Quienes se retiran siguen existiendo en el sistema y en otros cursos

## [2.9.3] - 2026-10-03

### Fixed

- La insignia de preferencia de enseñanza de un puesto compartido no mostraba su icono (una estrella) en las instalaciones desplegadas, porque no se había incluido en los iconos locales de la aplicación

## [2.9.2] - 2026-10-03

### Fixed

- En la pantalla de oferta formativa (Centro educativo) los contadores de enseñanzas, niveles y grupos de cada familia, enseñanza y nivel salían siempre a 0 en instalaciones con MySQL o MariaDB y con SQLite. Con PostgreSQL funcionaban. No requiere ninguna acción: los datos nunca se habían perdido, solo no se contaban

## [2.9.1] - 2026-10-03

### Fixed

- La actualización a la 2.9.0 fallaba en instalaciones con MySQL o MariaDB al convertir la enseñanza de cada estancia en una lista de enseñanzas («Cannot drop index … needed in a foreign key constraint»). La migración ya elimina primero la clave foránea. Quien hubiera intentado actualizar a la 2.9.0 con MySQL/MariaDB debe volver a ejecutar las migraciones con esta versión; con PostgreSQL y SQLite la 2.9.0 funcionaba correctamente

### Changed

- Las capturas del manual y de la presentación se regeneran ahora con un único comando (`scripts/screenshots/run.sh` o `make screenshots`) en un entorno aislado, y se han refrescado casi todas con la interfaz actual. Las migraciones se pueden probar en PostgreSQL, MySQL y MariaDB reales con `scripts/check-migrations.sh` (`make check-migrations`)

## [2.9.0] - 2026-10-03
### Added

- Una estancia puede reunir varias enseñanzas (por ejemplo DAW y DAM). Cada coordinación gestiona solo a su propio alumnado —lo inscribe, le asigna puesto y designa sus tutores—, pero ve todo el alumnado de la estancia y todas las asignaciones, aunque no sean suyos (el NIE del alumnado ajeno no se muestra). Los puestos formativos se pueden ofertar a niveles de varias de las enseñanzas de la estancia y, en cuanto se asignan a un estudiante, dejan de estar disponibles para cualquier otro. Los puestos libres son compartidos: cualquier coordinación de la estancia puede crearlos, editarlos o eliminarlos. Una estancia solo la elimina quien gestiona todas sus enseñanzas y no se puede quitar una enseñanza con alumnado inscrito o puestos ofertados. Requiere ejecutar las migraciones al actualizar
- Si dos coordinaciones intentan asignar a la vez el mismo puesto compartido, la segunda recibe un aviso con el nombre de quien se ha adelantado, en lugar de un error y una recarga de la página
- Aviso por correo a las coordinaciones de las demás enseñanzas cuando se asigna un puesto compartido que también se les ofertaba, o se elimina un puesto libre compartido (ajuste personal, de centro y global «Email por cambios en puestos compartidos»)
- Preferencia temporal de enseñanza en un puesto: hasta una fecha (inclusive) solo se puede asignar a alumnado de la enseñanza preferente; después se abre a todas las enseñanzas a las que se oferta
- En las estancias con varias enseñanzas, panel de reparto por enseñanza (estudiantes, estudiantes sin puesto y puestos libres disponibles), botón «Mis estudiantes» para filtrar la lista y columna «Enseñanza» en la exportación a Excel
- Escenario de demostración con una estancia compartida entre DAW y SMR en el IES Ada Lovelace

### Changed

- Al asignar un puesto se comprueba también en el servidor que esté ofertado al nivel del estudiante y que no esté reservado por una preferencia vigente a otra enseñanza
- Los recordatorios de firma de una estancia con varias enseñanzas llegan a la coordinación y la jefatura de las enseñanzas del estudiante, no a las de toda la estancia
- Las estadísticas por familia profesional del inicio cuentan cada estudiante y cada puesto en la familia de sus enseñanzas dentro de la estancia

## [2.8.0] - 2026-10-03

### Security

- La sesión se cierra sola tras un rato sin actividad (dos horas por defecto), para que un equipo compartido que se deja abierto no quede utilizable por otra persona. Se configura, o se desactiva con 0, en los ajustes globales (ajuste «Cierre de sesión por inactividad»), y la pantalla de inicio de sesión explica por qué se ha cerrado. Requiere ejecutar las migraciones al actualizar
- La sesión ya no conserva el acceso a un centro cuando se le retira al docente (o al administrador que pierde el rol): se comprueba en cada petición y, si ya no corresponde, vuelve al selector de centro en lugar de seguir viendo los datos hasta cerrar la sesión
- El cambio de curso solo redirige a páginas de la propia aplicación (antes aceptaba rutas como `//otro.sitio`, que el navegador interpreta como otro dominio), y el enlace «Volver» de la pantalla de cursos ya no admite direcciones `javascript:`
- La respuesta del servicio de autenticación de Séneca se procesa de forma más estricta: ya no se sustituyen entidades XML externas, lo que podría haber permitido leer ficheros del servidor ante una respuesta hostil o suplantada
- El aviso «Tu cuenta está desactivada» solo aparece si la contraseña es correcta; con una contraseña errónea se muestra el mensaje genérico de credenciales no válidas, para que no se pueda averiguar qué usuarios existen o están desactivados
- Una contraseña nueva ya no puede contener el propio nombre de usuario. Además, la administración puede activar con `APP_PASSWORD_BREACH_CHECK=true` (desactivado por defecto) que tampoco pueda figurar en filtraciones de datos conocidas: consulta el servicio externo «Have I Been Pwned» con k-anonimato, sin enviar nunca la contraseña, y se omite en pocos segundos si el servidor no tiene salida a Internet

### Fixed

- El script de actualización de Ubuntu Server (`update-ubuntu.sh`) deja ahora la carpeta de instalación con sus permisos originales (antes podía quedar con permisos 700), comprueba que el paquete descargado tiene la estructura esperada antes de tocar nada y no borra el `.env` que genera el arranque
- Un identificador de centro o de curso mal formado en la sesión (una cookie de una versión anterior, una sesión truncada) provocaba un error 500; ahora se ignora y se vuelve a elegir el centro
- Los coordinadores de enseñanza que no imparten en ningún grupo del centro no lo veían en el selector de centros; ahora sí, en coherencia con los permisos que ya tienen sobre estancias y empresas
- Al asignar puestos formativos a varios estudiantes con la asignación rápida (o dos personas a la vez), si a un mismo estudiante le llegaban dos asignaciones seguidas se producía un error 500 y la pantalla quedaba sin actualizar aunque el primer puesto sí se había guardado. Ahora se mantiene un único puesto por estudiante y estancia, y la pantalla avisa cuando un puesto ya no está disponible, cuando el estudiante ya tiene puesto o cuando otra persona se ha adelantado

### Added

- Registro de correos enviados: la aplicación deja constancia de cada correo que intenta enviar (tutoría asignada, puestos creados, recordatorio de firma, restablecer contraseña y verificar correo) con destinatario, asunto, fecha y resultado, incluido el motivo si el servidor de correo lo rechazó. Los administradores del centro lo consultan desde Centro educativo y los administradores globales desde Administración, con búsqueda y filtros por tipo de aviso, resultado y fechas. No guarda el contenido de los mensajes y se limpia solo a los 90 días (ajuste global «Conservación del registro de correos»). Requiere ejecutar las migraciones al actualizar
- Copias de seguridad desde la consola: el comando `app:backup` vuelca toda la base de datos a un único ZIP (en `var/backups`, o en la carpeta o el `.zip` que se indique), con cifrado AES-256 opcional (`--password`), y `app:restore` la restaura reemplazando los datos actuales tras pedir confirmación. Funciona igual con SQLite, PostgreSQL y MySQL/MariaDB, y una copia hecha con un motor se puede restaurar en otro. La copia nunca incluye el `APP_SECRET`
- Importación de empresas desde un libro Excel (`.xlsx`): desde el listado de empresas, el botón «Importar Excel» permite crear y actualizar empresas, sus centros de trabajo y sus empleados a partir de un libro con hojas «Empresas», «Centros de trabajo» y «Empleados». Las empresas se identifican por su CIF/NIF, una celda vacía no borra datos existentes y nunca se elimina nada. Antes de guardar se muestra un resumen, y si hay errores no se importa nada y se indica la hoja y la fila. Incluye una plantilla descargable con una hoja de instrucciones

### Changed

- La barra lateral marca la sección en la que estás con una franja de acento (y la anuncia a los lectores de pantalla), el logotipo y el nombre de la aplicación llevan al inicio, y las migas de pan de las pantallas de cada sección empiezan con un icono de inicio. Las cabeceras de las tablas indican a los lectores de pantalla que son de columna y la aplicación se puede instalar con los metadatos habituales de aplicación web en dispositivos móviles
- Los informes en PDF usan ahora la tipografía Source Sans Pro, más estrecha y legible, y un tamaño de letra mayor (las tablas pasan de 5,5 a 7,5 puntos) sin que el informe ocupe más páginas
- La exportación de empresas a Excel pasa a ser un libro editable y reimportable: separa el nombre y los apellidos del representante, e incluye los centros de trabajo, los empleados, la información de contacto y las observaciones en hojas propias. Ya no incluye los recuentos de centros y empleados, y el botón pasa a llamarse «Exportar Excel» (antes ponía «Exportar CSV»)

## [2.7.1] - 2026-10-03

### Fixed

- La actualización a la versión con registro de actividad fallaba en instalaciones con MySQL por un tipo de columna incompatible; ya se completa correctamente
- Al eliminar una estancia que tenía puestos formativos se producía un error 500 en instalaciones con PostgreSQL o MySQL. La estancia y sus puestos ahora se eliminan correctamente. Requiere ejecutar las migraciones al actualizar

## [2.7.0] - 2026-09-20

### Added

- Las búsquedas y filtros por texto (docentes, empresas, estancias, puestos formativos, centros educativos, familias profesionales y alumnado) ya no distinguen tildes en PostgreSQL: buscar «Jose» encuentra también a «José». No requiere ninguna acción manual — se activa sola al actualizar, y si por algún motivo no puede activarse (permisos insuficientes en el servidor de base de datos), la aplicación sigue funcionando con normalidad, simplemente sin esta mejora. No aplica a instalaciones que usen SQLite

### Fixed

- La búsqueda de alumnado (buscador global y listado de Administración) ya no distingue mayúsculas de minúsculas, igual que el resto de búsquedas de la aplicación

## [2.6.1] - 2026-09-13

### Added

- Scripts `dist/update-ubuntu.sh` y `dist/setup-update-timer.sh` para actualizar una instalación en Ubuntu Server con un solo comando (`curl | sudo bash`), incluyendo limpieza de ficheros huérfanos tras un refactor y despliegue continuo por sondeo periódico

### Changed

- Simplificada la guía de actualización y despliegue continuo de Ubuntu Server en el manual, apoyándose en los nuevos scripts descargables en vez de instrucciones para crearlos a mano

## [2.6.0] - 2026-09-13

### Added

- Nuevo ajuste **«Prefijo del asunto de los emails»** (configurable a nivel global y de centro, vacío por defecto) que se antepone al asunto de los correos de notificación de estancias (tutoría asignada, puestos creados, recordatorio de firma)

## [2.5.2] - 2026-08-26

### Fixed

- El **buscador global** (⌘K) ya encuentra las secciones de la aplicación (Estancias, Empresas, Calendario, Centro educativo, Administración…) además de estancias, empresas, estudiantes y docentes
- Las etiquetas truncadas de las tarjetas de **Estancias** («Estudiantes con puesto asignado», «Puestos sin asignar»…) muestran el texto completo al pasar el ratón por encima
- El **calendario de estancias** muestra un mensaje con enlace a Estancias cuando el mes no tiene ninguna programada, y una leyenda con el color de cada familia profesional cuando sí las tiene
- La tipografía Inter se **autoaloja** en vez de cargarse desde Google Fonts, evitando que la carga de la página dependa de una red externa
- Los filtros de **Estancias** se apilan en una sola columna en móvil en lugar de compartir fila y cortar sus textos
- Los avisos flash de éxito y error se **pausan** al pasar el ratón o el foco por encima, y dan más tiempo a los mensajes de error antes de desaparecer

## [2.5.1] - 2026-06-23

### Changed

- Los desplegables de personal (responsable de familia, coordinadores/as, tutores/as y docentes) de la pantalla de oferta formativa vuelven a la **búsqueda remota bajo demanda**: cargan las opciones al escribir (mínimo 2 caracteres) en lugar de enviar la lista completa, ya que un centro puede tener cientos de docentes

### Fixed

- Corregida la **sincronización en vivo** de los desplegables de personal del panel de oferta formativa: al añadir o quitar responsables, coordinadores/as, tutores/as o docentes, el cambio se guardaba en la base de datos pero no se reflejaba en pantalla hasta recargar; ahora la selección se reconstruye desde un atributo `data-selected` que sobrevive al morphing del DOM
- El instalador de Ubuntu entrecomilla `DATABASE_URL` en el `.env.local` generado: el `&` sin comillas hacía que bash lo interpretara como operador de segundo plano al cargar la configuración, dejando la variable vacía e impidiendo el arranque de FrankenPHP
- Corregida en el instalador de Ubuntu la sentencia `CREATE DATABASE` (no incluía el nombre de la base de datos) y la URL de descarga del binario (faltaba el prefijo `v` en el nombre del paquete); se añade además la asignación de propiedad del esquema `public`, necesaria en PostgreSQL 15+ para que las migraciones puedan crear tablas
- En la documentación de despliegue continuo, el script de actualización descarga el paquete a una ruta fija dentro del directorio de instalación en lugar de un temporal aleatorio, porque `sudo` rechaza los comodines en los argumentos de las reglas de sudoers

## [2.5.0] - 2026-06-22

### Changed

- Rediseñada la gestión de la **oferta formativa** en una única pantalla con **navegación en columnas** (familias → enseñanzas → niveles → grupos): al seleccionar un elemento se despliega la columna siguiente sin recargar la página, con un buscador para localizar familias en ofertas grandes
- El elemento seleccionado se **crea, edita y elimina en el mismo panel**: las asignaciones de personal (responsable de familia, coordinadores/as, tutores/as y docentes) se guardan al instante, y el nombre y las observaciones se confirman con «Guardar cambios»; el borrado pide confirmación en dos pasos
- En el detalle de grupo, las observaciones pasan al final del formulario, los tutores/as ocupan su lugar junto al nombre y los docentes disponen de una línea propia
- Los desplegables de personal del panel filtran sobre la lista local (muestran todas las opciones y filtran desde la primera letra); se corrige el texto de ayuda, que antes indicaba un mínimo de dos caracteres propio de la búsqueda remota de las pantallas anteriores

### Removed

- Eliminadas las pantallas independientes de alta y edición de familias, enseñanzas, niveles y grupos, ahora redundantes con la edición integrada en la pantalla de oferta formativa

## [2.4.5] - 2026-06-21

### Fixed

- Los desplegables TomSelect del registro de actividad y del listado de estancias se renderizan ahora en `<body>` (`dropdownParent: "body"`) para evitar que los contenedores con `overflow-hidden` los recorten
- El filtro de búsqueda del listado de estancias ocupa un tercio del espacio junto a los desplegables de familia profesional y enseñanza (proporción 1:1:1); se corrige además la anchura de los desplegables TomSelect que no respetaban el contenedor flex

## [2.4.4] - 2026-06-21

### Added

- Botón para exportar a Excel el listado de puestos formativos pendientes de firma desde la pestaña «Firmas pendientes», respetando los filtros activos (búsqueda, familia profesional, enseñanza y período)

### Fixed

- Los desplegables de filtro del registro de actividad (Centro, Curso y Tipo de acción) y del listado de estancias (Familia profesional y Enseñanza) ahora usan TomSelect, unificando su aspecto con el resto de selectores de la aplicación

## [2.4.3] - 2026-06-21

### Changed

- La imagen Docker oficial se publica en `reasoledu/nexo-fp` (Docker Hub); `compose.yaml` la usa directamente, por lo que `docker compose up` ya no requiere compilar la imagen localmente

## [2.4.2] - 2026-06-21

### Changed

- Eliminada la variable de entorno `APP_PAGE_SIZE` de todos los scripts de despliegue y ficheros de configuración; el tamaño de página ya se gestiona exclusivamente desde los ajustes de la aplicación (base de datos)
- Añadidas `APP_LOG` y `APP_LOG_RETENTION_DAYS` al `.env` generado por los scripts del binario nativo (`start.sh`, `start.bat`, `start.ps1`) y del instalador Ubuntu, donde faltaban

## [2.4.1] - 2026-06-21

### Added

- Páginas de error personalizadas (404, 403, 500 y fallback genérico) con diseño coherente con la guía de estilo de la aplicación: fondo oscuro plum, orbes decorativos con efecto parallax que siguen el puntero del ratón. La 404 presenta el logotipo inscrito en el «0» con un anillo de gradiente animado; la 403 muestra un escudo que se repele al acercar el cursor; la 500 aplica un efecto de glitch al logotipo

### Fixed

- Añadidos los iconos `arrow-left.svg` y `user-circle.svg` al repositorio (se usaban en plantillas pero no estaban versionados, lo que causaba fallos en `ux:icons:warm-cache` en instalaciones limpias)
- PHPStan (nivel 8): corregidas las anotaciones de tipo `array` sin valor genérico en la entidad, mensaje, servicio y suscriptor del registro de actividad, y en `StudentController::buildImportFlash()` y `OfertaFormativaImporter::uniqueUsernames()`; eliminado el `assert(instanceof Teacher)` redundante en `ActivityLogController`
- Tests de unidad: sustituidos `createMock()` por `createStub()` en los repositorios de `OfertaFormativaExporterTest` e `OfertaFormativaImporterTest` que no configuraban expectativas; añadido `expects(self::once())` en las llamadas `with()` que lo requerían; añadido `#[AllowMockObjectsWithoutExpectations]` en `OfertaFormativaImporterTest` para los mocks de uso mixto. La suite de 1004 tests termina ahora sin notices ni deprecaciones

## [2.4.0] - 2026-06-21

### Added

- Los **administradores globales y de centro** pueden visualizar datos de cursos académicos anteriores sin cambiar el curso activo: en la barra lateral aparece un icono de calendario junto al nombre del curso que abre un selector. Durante la sesión, el panel de inicio, el listado de estancias, el calendario y la búsqueda global muestran los datos del curso histórico seleccionado. Un banner ámbar recuerda en todo momento qué curso se está viendo y permite volver al activo con un clic. El cambio es de sesión y no afecta al resto de docentes
- Todas las **operaciones de escritura** (crear, editar, eliminar, importar) quedan bloqueadas cuando se visualiza un curso histórico: los botones desaparecen de la interfaz y cualquier acceso directo devuelve un error de acceso denegado. Afecta a estancias, estudiantes, docentes del curso y familias/enseñanzas; las acciones de solo lectura (ver, exportar, informes) siguen disponibles
- **Registro de auditoría de actividad**: los administradores globales pueden consultar un historial de acciones desde la sección Administración. Se registran inicios y cierres de sesión, suplantaciones de usuario, operaciones de escritura y exportaciones de datos. Cada entrada incluye fecha/hora, IP, usuario activo, usuario real (en suplantaciones) y centro/curso afectados. El listado dispone de filtros en tiempo real (rango temporal con accesos rápidos, autocompletar de usuario, centro, curso y tipo de acción), columnas ordenables y paginación. La captura es asíncrona para no penalizar el rendimiento. Las entradas se purgan automáticamente cada semana según el período de retención configurable (`APP_LOG_RETENTION_DAYS`, 90 días por defecto)

## [2.3.10] - 2026-06-20

### Fixed

- Seguridad: el listado de estancias aceptaba UUIDs de familia profesional y de enseñanza con formato válido pero ajenos al centro activo. La consulta los filtraba por año académico (no había leak de datos), pero servía como **oráculo de confirmación** sobre IDs concretos. Ahora `StayListComponent::mount()` valida que el UUID exista en el centro activo (vía `ProfessionalFamilyRepository::findByYearAndId` y `ProgrammeRepository::findByAcademicYearAndId`) y, si no, lo limpia. Cambiar de familia también limpia la enseñanza si ya no coincide

## [2.3.9] - 2026-06-20

### Added

- Política mínima de contraseña: el cambio desde Mi perfil y el restablecimiento por email exigen **al menos 12 caracteres**, con pista visible en el formulario y mensaje de error explícito (centralizado en el servicio `PasswordPolicy`)
- Cabeceras de seguridad HTTP en los tres despliegues (Docker/Caddy, binario nativo y Apache/Plesk): `Strict-Transport-Security`, `X-Content-Type-Options`, `Referrer-Policy` y `Permissions-Policy`; también se elimina la cabecera `Server` (y `X-Powered-By` en Apache)

### Changed

- Accesibilidad: pestañas «Estancias» / «Firmas pendientes» implementan el patrón WAI-ARIA (`tablist`/`tab`/`tabpanel`, `aria-selected`, `aria-controls`, roving `tabindex`); las cabeceras ordenables de la tabla de firmas pendientes declaran `aria-sort` y un texto de ayuda para lectores de pantalla; el botón de mostrar/ocultar contraseña en el login y en el restablecimiento incluye `aria-label`/`aria-pressed`/`aria-controls` y el controlador Stimulus mantiene `aria-pressed` sincronizado con el estado visible
- Mensajes flash (éxito/error y *toasts* de acciones en vivo en el detalle de estancia) anunciados a lectores de pantalla con `role="status"` y `aria-live` (assertive si hay error, polite en el resto), `aria-atomic="true"`
- Enlace de cerrar sesión: incluye el token CSRF en la URL (`csrf_token('logout')`) para alinearse con `csrf_protection.stateless_token_ids: [logout]` activado en `csrf.yaml`
- El secreto del hub Mercure (`MERCURE_JWT_SECRET`) deja de tener un valor por defecto inseguro en `.env`. En desarrollo local hay que añadirlo a `.env.local` (un comando listo para copiar en el manual); en los despliegues de binario y Docker se sigue generando automáticamente. Plesk ya requería configurarlo
- Refactor menor en `StayListComponent.html.twig`: las macros `sortIcon`/`ariaSort` se mueven al inicio del template para que su ámbito quede claro

### Fixed

- Seguridad: enumeración de cuentas por timing en `POST /contrasena/recuperar`. El envío síncrono del correo de restablecimiento permitía distinguir «usuario existe» (latencia de SMTP) de «no existe» (retorno inmediato) pese al mensaje neutro. Ahora ambas ramas tardan un mínimo común (900 ms en prod, 0 en tests) midiendo el tiempo y rellenando con `usleep`; el parámetro `app.password_reset.request_min_duration_us` controla el umbral
- Seguridad: el cambio de email en Mi perfil rechaza la dirección si ya la usa otra cuenta como email principal o como `pendingEmail` (comparación insensible a mayúsculas). Antes el `flush` dejaba dos docentes con el mismo correo, rompiendo notificaciones y verificación

## [2.3.8] - 2026-06-20

### Fixed

- Seguridad: XSS almacenado en el historial de empresas. El campo «Observaciones» (`exceptional_circumstances`) se renderizaba con `|raw` en la pestaña Historial de cambios pese a ser un textarea de texto plano (sin sanitizado HTML). Un usuario con permiso de edición de empresa podía inyectar JavaScript que se ejecutaba al abrir el historial por cualquier otro editor de esa empresa. Ahora se renderiza escapado como cualquier otro campo de texto

## [2.3.7] - 2026-06-20

### Added

- Documentación de **despliegue continuo (CD)** en Ubuntu Server: script de actualización automática compatible con etiquetas reescritas (`git push --force`), y dos estrategias de activación — sondeo periódico con systemd timer (sin puertos extra) y webhook de GitHub (actualización instantánea al publicar una release), con instrucciones para proxy inverso sobre el puerto 443 existente

## [2.3.6] - 2026-06-20

### Added

- Pestaña **Firmas pendientes** en el listado de estancias: muestra los puestos formativos registrados en Séneca que aún no tienen el convenio firmado, ordenados por fecha fin ascendente (el más urgente primero). Los mismos filtros de búsqueda (incluyendo nombre de grupo), familia profesional, enseñanza y período que el listado de estancias se aplican a esta pestaña. Una insignia numérica indica cuántos puestos están pendientes con los filtros activos. Los resultados respetan los permisos por rol del usuario; en pantallas pequeñas se presentan como tarjetas. La fecha fin se colorea en rojo (≤ 7 días) o ámbar (≤ 30 días) para priorizar de un vistazo

## [2.3.5] - 2026-06-20

### Added

- Soporte de despliegue en servidores Apache/Plesk: fichero `.htaccess` estándar de Symfony incluido en el repositorio (vía `symfony/apache-pack`) para que el enrutamiento funcione sin configuración adicional de servidor
- Documentación de despliegue: secciones «Actualizar a una nueva versión» añadidas para el modo binario nativo y para desarrollo local, completando la cobertura de todos los modos de despliegue

### Changed

- Datos de demostración mejorados: Audiología Protésica (AP) sustituye a Cuidados Auxiliares de Enfermería; dos apellidos en todos los estudiantes y trabajadores; grupos de mañana y tarde en DAW (1ºDAW-M, 1ºDAW-T, 2ºDAW-M, 2ºDAW-T con menos alumnos por la tarde); una posición sin tutor docente para ilustrar el bloque «Pendientes»; posición con fecha próxima a vencer para la campana de notificaciones; información de contacto enriquecida en varias empresas

## [2.3.4] - 2026-06-20

### Changed

- Manual de usuario revisado: introducción reescrita para centrar el objetivo de la aplicación (planificación y asignación de puestos formativos) y dejar claro que el acceso es exclusivo para el profesorado; eliminada la mención al framework en el primer párrafo; corregidas todas las referencias a exportación («CSV») por «Excel» en el texto, las tablas de permisos, el glosario de acciones y la presentación
- Presentación revisada: eliminados nombres de tecnologías internas de las diapositivas de funcionalidad; mención al modo de despliegue Ubuntu Server añadida en la diapositiva de sincronización en tiempo real
- Mejoras de estilo en el manual: eliminadas expresiones poco naturales, repeticiones léxicas cercanas y calcos del inglés («con un enfoque en»)

## [2.3.3] - 2026-06-20

### Added

- Exportación de listados a Excel (`.xlsx`): los botones de «Exportar» en empresas y en la pantalla de estancia generan ahora un fichero Excel real en lugar de CSV; la fila de cabecera aparece en negrita y el fichero es directamente abrible en Excel, Numbers y LibreOffice Calc sin pasos adicionales

### Changed

- Importación de estudiantes en dos pasos: al subir el CSV ahora se muestra una pantalla de vista previa con el recuento de altas, actualizaciones y omisiones (y aviso de grupos no encontrados) antes de confirmar; el fichero se guarda temporalmente y se enlaza a la sesión mediante un UUID para evitar doble envío o manipulación. La vista previa incluye checkboxes para seleccionar qué grupos se importan (todos marcados por defecto); los estudiantes sin grupo reconocido se incluyen siempre
- Aviso de exportación cambiado de «Generando el archivo CSV…» a «Generando el archivo Excel…»
- Pantalla de edición de estancia adaptable a móvil: el listado de estudiantes se transforma en tarjetas apiladas en pantallas pequeñas (igual que el resto de listados del sistema); en tarjeta se muestran todas las columnas (empresa, tutor docente, tutor laboral, estado), los desplegables de asignación rápida siguen funcionando y la sincronización en tiempo real no se ve afectada

## [2.3.2] - 2026-06-19

### Added

- Exportación e importación de la oferta formativa en JSON: familias profesionales, enseñanzas, niveles y grupos, con los nombres de usuario de los docentes asignados. La importación es idempotente (actualiza por nombre, no duplica), permite elegir con checkboxes qué asignaciones de docentes importar (jefes/as de departamento, docentes y tutores de grupo) y notifica los usuarios no encontrados en el servidor de destino
- Tests unitarios completos para `OfertaFormativaExporter` y `OfertaFormativaImporter`

### Changed

- Eliminada la exportación CSV de estudiantes (no era necesaria)

## [2.3.1] - 2026-06-19

### Changed

- Enlace al repositorio añadido en la documentación web

## [2.3.0] - 2026-06-19

### Added

- Admonitions en la documentación: avisos tipo `tip`, `info`, `warning`, `danger`, `note` y `question` en el manual de usuario, tanto en la web (MkDocs Material) como en el PDF (Pandoc + Paged.js). El filtro Lua `pandoc-admonitions.lua` convierte la sintaxis de MkDocs al HTML estructurado que consume el CSS de impresión; los tipos colapsables (`???`) se renderizan expandidos en PDF
- Iconos/emoji en los admonitions del PDF: cada tipo muestra un icono identificativo (💡 tip, 📝 note, ℹ️ info, ⚠️ warning, 🚨 danger, ❓ question) mediante pseudo-elementos CSS `::before`
- Logo de la aplicación en la portada de la documentación web (MkDocs) y en la portada de la presentación Marp

### Changed

- Capturas de diapositivas 9 y 12 retomadas a 1024 px de viewport para que las imágenes de docentes y estudiantes muestren los botones de importación sin recorte

## [2.2.1] - 2026-06-17

### Added

- Ordenación por columna en los listados de estudiantes, empresas y centros: las cabeceras de las columnas ordenables son ahora botones que alternan ascendente/descendente y reinician la paginación, con indicación accesible de la dirección de orden (`aria-sort`) y un icono de estado
- «Ir a la página» en la paginación de los listados: junto a los botones de navegación se añade un campo numérico para saltar directamente a una página; el valor se ajusta automáticamente al rango válido (1 … última página)
- Aviso de generación al exportar a CSV: al pulsar «Exportar» se muestra una notificación no bloqueante («Generando CSV…») que confirma que la descarga se está preparando y desaparece sola
- Foco visible global coherente: enlaces y botones muestran un anillo de foco con la paleta «plum» al navegar con teclado (`:focus-visible`), respetando la preferencia de movimiento reducido

### Changed

- Listados adaptables a móvil: las tablas de estudiantes, empresas, puestos, centros y docentes se transforman en tarjetas apiladas en pantallas pequeñas (cada celda muestra su etiqueta), eliminando el desplazamiento horizontal y manteniendo pulsables las acciones por fila
- Conflicto de edición no destructivo: cuando otra persona modifica un puesto formativo mientras se edita, el formulario conserva los datos tecleados y muestra un aviso en línea con la opción de descartar los cambios y cargar la versión actual, en lugar de redirigir descartando lo escrito
- Tras un error de validación, el foco salta automáticamente al primer campo inválido y se desplaza hasta él; los campos con error se marcan con `aria-invalid` y su mensaje se asocia mediante `aria-describedby`
- Diálogo de confirmación de borrado accesible: el aviso de confirmación se presenta como diálogo modal (`role="dialog"`, foco atrapado, cierre con Escape o clic fuera y retorno del foco al elemento que lo abrió)
- Mejora de contraste del texto secundario y de los estados deshabilitados en listados y paginación, para cumplir el nivel AA de las pautas de accesibilidad (WCAG)
- Realimentación de carga en los listados en vivo: durante las recargas se aplica una animación de pulso atenuado a la zona afectada, respetando la preferencia de movimiento reducido

## [2.2.0] - 2026-06-17

### Added

- Sincronización en vivo de la pantalla de estancia: cuando varias personas trabajan a la vez sobre los puestos formativos de una misma estancia (crear, asignar estudiante, asignar tutor docente o laboral, cambiar de estado, firmar o eliminar), todas las pantallas abiertas de esa estancia se actualizan solas en menos de un segundo, sin necesidad de recargar. Se apoya en Mercure y sigue un diseño «aviso + re-render»: el canal solo transporta una señal vacía de cambio; cada navegador vuelve a pedir al servidor el contenido, que se renderiza aplicando de nuevo los permisos de cada usuario. Así nunca viajan datos ni HTML por el canal y no hay fugas de información entre roles
- Resaltado visual de los cambios externos: al actualizarse la pantalla por la acción de otra persona, las filas cuyo contenido ha cambiado (o las nuevas) se marcan con una animación breve para dar contexto de qué se ha modificado; respeta la preferencia del sistema de movimiento reducido
- Bloqueo optimista en los puestos formativos: el formulario de edición a página completa detecta si otra persona guardó cambios mientras se editaba y avisa en lugar de sobrescribir silenciosamente, pidiendo revisar los datos actualizados antes de volver a guardar

### Changed

- El hub de Mercure va embebido en FrankenPHP en ambos despliegues (Docker y binario nativo); no hace falta ningún servicio ni contenedor adicional. Se añaden las variables `MERCURE_URL`, `MERCURE_PUBLIC_URL` y `MERCURE_JWT_SECRET`; en el binario nativo el secreto se genera automáticamente en el primer arranque (`data/.mercure_secret`)

## [2.1.0] - 2026-06-16

### Added

- Aviso diario de firma pendiente, multi-destinatario: por cada puesto formativo en estado «Registrado en Séneca» que aún no esté firmado y cuya estancia comience dentro de los próximos X días, se envía un recordatorio a todas las personas con responsabilidad sobre el puesto —el tutor dual docente, la coordinación de FP dual de la enseñanza y la jefatura de la familia profesional—. El mensaje se personaliza y agrupa por persona (un único correo diario), listando las estancias y, por estancia, sus estudiantes con el centro de trabajo y los tutores asignados. El alcance depende del rol: quien es solo tutor ve únicamente sus estudiantes; coordinación y jefatura de familia ven todos los de su área de responsabilidad
- Nuevo ajuste configurable `email.notification.signature_reminder.days` (global y por centro, valor por defecto 7, rango 1–365) que fija los días de antelación con los que se empieza a avisar
- Programación automática del aviso mediante el componente Symfony Scheduler (disparo diario a las 8:00), ejecutado por el mismo worker de Messenger que ya envía los correos, tanto en Docker como en el binario nativo. Ya no es necesario configurar un cron externo del sistema operativo
- Seguimiento del último aviso enviado por estancia (`last_signature_reminder_sent_at`), que además garantiza la idempotencia diaria: si el planificador recupera un disparo perdido, las estancias ya avisadas hoy no se vuelven a notificar

### Changed

- El recordatorio de firma pasa de basarse en la fecha de fin de la estancia (un único aviso a los tutores) a basarse en la fecha de inicio, con avisos diarios hasta que el puesto se firme —incluso si la estancia ya ha comenzado— para priorizar que todo esté firmado antes de empezar
- El comando `app:send-reminders` se mantiene para ejecución manual y usa el ajuste por centro; la opción `--days` ahora es opcional y, si se indica, sobre-escribe ese valor

## [2.0.3] - 2026-06-16

### Changed

- Guía rápida en el README para usuarios sin conocimientos técnicos: un párrafo antes de «Documentación» que explica cómo descargar el binario, arrancarlo con datos de ejemplo y acceder a la aplicación, enlazando al paso a paso del manual
- Captura del panel de inicio del manual (`docs/manual/img/inicio.png`) regenerada con la versión actual

## [2.0.2] - 2026-06-16

### Changed

- Mejora general de la documentación: se corrigen los enlaces entre secciones del manual en PDF; se añaden los capítulos de resolución de problemas (FAQ) y glosario; se documenta el acceso con Séneca/iSéneca, el formato del CSV de importación de estudiantes, la nota de protección de datos (RGPD) y la referencia unificada de variables de entorno; se incorpora el aviso de cambio de la contraseña por defecto `admin`/`admin`; se añaden capturas al capítulo de flujo de trabajo, insignias y captura destacada al README; y se corrige la numeración de los pasos y se añaden las URLs de recursos en la presentación

### Fixed

- En el despliegue con Docker, el contenedor calentaba la caché (`cache:warmup`) pero no la regeneraba, y al persistir en el volumen `./data/var` quedaba obsoleta tras actualizar la imagen
- En el despliegue con Docker no se entregaban los correos asíncronos (verificación de email y notificaciones de tutoría/firma): el `compose.yaml` no incluía ningún consumidor de la cola, por lo que los mensajes quedaban encolados sin enviarse. Se añade un servicio `worker` dedicado que ejecuta `messenger:consume` de forma continua y se reinicia automáticamente
- Eliminado un aviso de obsolescencia de Symfony 8.1 al arrancar: los rate limiters de recuperación de contraseña y de búsqueda se inyectaban confiando solo en el nombre del parámetro; ahora se seleccionan con el atributo `#[Target]`

## [2.0.1] - 2026-06-16

### Added

- Scripts de demostración en el paquete del binario nativo (`demo.sh`, `demo.command`, `demo.bat` y `demo.ps1`) que arrancan la aplicación con los datos de ejemplo ya cargados, equivalentes a los `start.*` con `LOAD_FIXTURES=true`. En macOS, `demo.command` puede abrirse con doble clic desde el Finder
- Guía «Prueba rápida en tu ordenador (sin conocimientos técnicos)» en el capítulo de despliegue del manual, con una tabla de qué archivo descargar según el equipo, tres pasos para arrancar con datos de ejemplo, capturas de la página de Releases y de la pantalla de inicio de sesión, e instrucciones detalladas para el aviso de Gatekeeper en macOS

### Fixed

- El script de arranque de Windows (`start.bat`) no cargaba los datos de demostración aunque se definiera `LOAD_FIXTURES=true`: le faltaba el paso que ejecuta las fixtures, presente en `start.sh` y `start.ps1`

## [2.0.0] - 2026-06-14

### Added

- Manual de usuario completo redactado en Markdown (`docs/manual/`) como fuente única de verdad: instalación y requisitos, primeros pasos, roles y permisos, flujo de trabajo, referencia de cada sección de la aplicación, notificaciones por email, ajustes, comandos de consola, despliegue y operación
- Generación automática de la documentación a partir de los mismos ficheros Markdown, en dos formatos: PDF (pandoc + pagedjs-cli) y web navegable con buscador (MkDocs Material), mediante los objetivos `make docs-pdf`, `make docs-web`, `make docs-serve` y `make docs`
- Publicación automática de la web del manual en GitHub Pages (<https://reasol-edu.github.io/nexo-fp/>), restringida a la última versión estable: los tags de prelanzamiento y los re-etiquetados de versiones anteriores no despliegan
- Presentación de introducción a Nexo FP para profesorado, escrita en Marp (`docs/slides/`) y exportable a PDF con `make slides`
- Capturas de pantalla del entorno de demostración en la referencia de secciones del manual
- La documentación (PDF del manual, PDF de la presentación y ZIP de la web navegable) se construye en CI y se adjunta a cada GitHub Release con el número de versión en el nombre
- Cada empresa puede registrar un representante (nombre, apellidos y DNI) y su cargo (por ejemplo, «Administrador»); todos los campos son opcionales. Sus datos se indican tanto al crear como al editar la empresa y aparecen también en la exportación CSV de empresas

### Changed

- Reordenadas las tarjetas de la sección «Centro educativo»: Docentes, Oferta formativa, Estudiantes y Ajustes
- Los tutores/as y docentes de grupo ven el detalle de las estancias de sus enseñanzas y los puestos formativos de sus estudiantes, pero ya no ven los puestos formativos sin asignar (puestos libres): ese bloque queda reservado a quienes gestionan la estancia (administración, coordinación o jefatura de departamento) y a los docentes de enlace de las empresas implicadas, tanto en el detalle como en el informe PDF y en la exportación CSV
- Rediseñado el informe PDF de la estancia: el contenido se muestra más compacto para que quepan más datos por página (manteniendo el tamaño del encabezamiento y del pie), y la columna «Empresa / Centro de trabajo» incluye ahora el CIF y el representante (nombre, DNI y cargo) y la de «Tutor/a dual de empresa» muestra el DNI del tutor
- Unificada la terminología de la interfaz con la de la sección «Estancias»: el panel de inicio y las notificaciones usan ahora «puesto/puestos» (en lugar de «plaza/plazas»), «estudiantes» (en lugar de «alumnos») y los estados «Pendiente de Séneca» y «Registrado en Séneca» (en lugar de «Pendiente» y «Completada»); las notificaciones hablan de «tutor dual docente» y «tutor dual de empresa»
- Trasladados a los ficheros de traducción los textos que estaban fijados en plantillas y comandos (tooltips de las gráficas del panel y del listado de estancias, pie de página del informe PDF y descripción del comando `app:setup`), de modo que toda la interfaz sea traducible
- Rediseñado el panel de inicio: la gráfica «Estado de los puestos» pasa a tener cuatro categorías —Borrador, Pendiente de Séneca, Registrado en Séneca (registrado pero sin firmar) y Firmado (registrado y firmado)—, con una paleta de colores coherente con el resto de la aplicación. Se ha sustituido la estadística de firmas por mes por dos gráficas de barras por familia profesional, visibles solo para administradores globales y de centro: «Estudiantes por familia profesional» (clasificados por estado del puesto: sin asignar, borrador, pendiente, registrado y firmado) y «Puestos por familia profesional» (total, ocupados y firmados)
- La configuración del despliegue con Docker pasa a `.env.local` (ignorado por Git) en lugar del `.env` versionado, siguiendo la convención de Symfony: ahora se copia `.env.example` a `.env.local` y se indica a Docker Compose que lo lea con `COMPOSE_ENV_FILES=.env.local` (o `--env-file .env.local`). Así los secretos no se versionan y el `.env` del proyecto queda intacto

### Fixed

- El despliegue con Docker Compose (`docker compose up -d`) solo arrancaba el contenedor de base de datos: el overlay de desarrollo se cargaba automáticamente también en producción (al llamarse `compose.override.yaml`) y dejaba el servicio de aplicación tras el perfil `production`. Ahora ese overlay es `compose.dev.yaml` y se combina explícitamente con `-f` solo en desarrollo, de modo que en producción `docker compose up -d` levanta la aplicación y la base de datos, y deja de exponer el puerto de PostgreSQL en el host
- El mensaje de error al marcar un puesto como firmado citaba un estado inexistente («Completado»); ahora indica el estado correcto («Registrado en Séneca»)
- Al desvincular un empleado de una empresa se mostraba siempre el mensaje de éxito aunque el empleado no estuviera vinculado a esa empresa; ahora solo se confirma cuando realmente se desvincula y, en caso contrario, se avisa con un mensaje de error
- Corregidas erratas ortográficas y etiquetas inconsistentes en la interfaz: «sobreescribir» → «sobrescribir», «Correo-e profesional» → «Email profesional», «Alumnos» → «Estudiantes» y un saludo de bienvenida en forma inclusiva
- Al desasignar un puesto formativo ahora se borran también el tutor/a dual docente y el tutor/a dual de empresa antes de devolverlo a la lista de puestos sin asignar
- En el detalle de la estancia no aparecía el desplegable para elegir tutor/a dual de empresa en los puestos en borrador con estudiante asignado y sin mentor; la consulta que cargaba los empleados por empresa no resolvía los identificadores UUID y devolvía siempre una lista vacía
- Con Docker, establecer `LOAD_FIXTURES=true` en el `.env` no cargaba los datos de demostración porque la variable no se reenviaba al contenedor; ahora se declara en el bloque `environment:` del servicio `app` de `compose.yaml`
- En la pantalla de inicio de sesión, el tabulador desde el campo de usuario salta ahora directamente a la contraseña: el enlace «¿Olvidaste tu contraseña?» se ha movido en el orden de tabulación a continuación del campo de contraseña sin perder su accesibilidad (sigue siendo enlazable y enfocable por teclado)

## [1.6.1] - 2026-06-13

### Changed

- Las transiciones de estado de los puestos formativos (borrador → pendiente de Séneca → registrado) se gestionan ahora con una máquina de estados (Symfony Workflow), que centraliza las transiciones permitidas y la guarda de que un puesto solo puede salir de borrador cuando tiene asignados el tutor dual docente y el tutor dual de empresa

## [1.6.0] - 2026-06-13

### Security

- El aviso de cambio de correo pendiente en el perfil escapaba el correo introducido por el usuario con `|raw`, lo que permitía inyectar HTML/JavaScript a través de un correo con partes locales entrecomilladas (`"<script>"@dominio`) aceptadas por `FILTER_VALIDATE_EMAIL`; ahora el correo se escapa antes de insertarse y solo el marcado fijo del mensaje se renderiza sin escapar
- Protección contra fuerza bruta en el inicio de sesión (`login_throttling`): máximo 5 intentos fallidos por usuario e IP cada 15 minutos
- Límite de peticiones en la solicitud de recuperación de contraseña (5 cada 15 minutos por IP) para evitar el bombardeo de correos y la enumeración de usuarios por tiempo de respuesta
- Límite de peticiones en la búsqueda global ⌘K (60 por minuto y usuario)
- Cookie de sesión endurecida con `cookie_secure: auto`, `cookie_httponly: true` y `cookie_samesite: lax`
- El controlador de búsqueda exige explícitamente el rol `ROLE_TEACHER` (defensa en profundidad)

### Added

- Envío de correos en segundo plano mediante Messenger: la verificación de cambio de correo y las notificaciones de tutoría/firma se encolan en un transporte asíncrono (`doctrine://`) con 3 reintentos; la recuperación de contraseña sigue siendo síncrona por ser urgente (token de 1 hora). Los ejecutables binarios lanzan el consumidor (`messenger:consume`) desde sus scripts de arranque y lo detienen al finalizar
- Nueva migración de la tabla `messenger_messages` (SQLite, PostgreSQL y MySQL) creada con `auto_setup=0` para evitar DDL durante una petición
- Protección frente al doble envío de formularios: un controlador Stimulus deshabilita el botón al enviar (creación/edición de estancias, puestos y gestión de estudiantes)
- En instalaciones SQLite se activan los PRAGMA `journal_mode=WAL` y `busy_timeout` para reducir la contención de escritura entre el servidor web y el consumidor de la cola

### Changed

- La desasignación de un puesto formativo pide confirmación mediante el mismo patrón de modal que el resto de acciones destructivas
- El listado de estancias muestra un botón «Limpiar filtros» cuando una búsqueda no devuelve resultados
- Los meses del calendario de estancias dejan de estar codificados en español y se obtienen de las traducciones
- Mejoras de accesibilidad: `aria-label` en botones de solo icono, `aria-current="page"` en la navegación activa, migas de pan completas en las páginas de creación e indicador de carga al navegar entre meses del calendario
- El campo de enseñanza del formulario de estancia indica que es obligatorio, el cuadro de búsqueda ⌘K limita la entrada a 100 caracteres, los nombres largos se truncan en tarjetas y detalle, y los formularios muestran un resumen de errores de validación
- Los trabajadores de las empresas se precargan en una sola consulta en el detalle de estancia, eliminando una consulta por puesto (N+1)

### Fixed

- El detalle de una estancia inexistente devolvía un error 500 (`RuntimeException`) en lugar de una página 404
- Al solicitar una página posterior a la última del listado de estancias se mostraba una lista vacía; ahora se ajusta automáticamente a la última página válida

## [1.5.2] - 2026-06-12

### Fixed

- Las gráficas de rosco del listado de estancias se mostraban vacías cuando un segmento cubría el 100% del círculo: al aplicar `stroke-dasharray` con la longitud del arco igual a la circunferencia del SVG y `stroke-dashoffset` igual a esa misma circunferencia, el camino completo caía en la zona de hueco del patrón y no se pintaba nada; cuando un segmento es el único presente (100%), se sustituye el truco de `stroke-dasharray` por un círculo sólido sin patrón de trazos

## [1.5.1] - 2026-06-12

### Changed

- Las tarjetas de estancia muestran dos gráficas de rosco SVG en lugar de las cuatro filas de texto: la primera representa el estado de inscripción de estudiantes (con y sin puesto) y la segunda el estado de los puestos formativos (sin asignar, borrador/pendiente, registrado y firmado); en el hueco central se mantienen los indicadores numéricos de siempre
- Las barras del gráfico de plazas por familia profesional en el panel incluyen ahora el número de plazas dentro de cada segmento, y las barras de cada fila se unen con esquinas rectas en lugar de redondeadas

### Fixed

- El desplegable de asignación de puesto formativo a estudiante no se abría al hacer clic: el script del componente buscaba el elemento raíz con `querySelector('[data-controller~="live"]')`, que devolvía el componente `NotificationBellComponent` (renderizado antes en la cabecera) en lugar del propio `StayDetailComponent`; la delegación de eventos y la inicialización de TomSelect se ejecutaban sobre el elemento incorrecto
- Al asignar un puesto formativo a un estudiante aparecía por defecto un tutor dual docente: los datos de demostración creaban puestos en estado borrador y sin alumno ya con `academicTutor` asignado, lo que no refleja el flujo real; esos puestos sin estudiante ya no tienen tutor predefinido

## [1.5.0] - 2026-06-12

### Added
- Recuperación de contraseña olvidada para usuarios con acceso local: el usuario introduce su nombre de usuario y recibe un enlace por el correo que tiene configurado en su cuenta; el enlace es válido 1 hora, expira al usarse y no revela si el usuario existe; los usuarios con acceso externo (Séneca/IdEA) no pueden usar este flujo

### Changed

- Los filtros del listado de estancias (búsqueda, familia profesional, programa y periodos) se recuerdan por centro en el navegador: al volver al listado se restauran automáticamente y el botón de limpiar filtros también borra el estado guardado
- Campana de notificaciones en la cabecera con las tareas pendientes del docente: firmas próximas a vencer (estancias que terminan en los próximos 14 días), puestos sin estudiante, sin tutor académico o sin mentor laboral, y estudiantes sin puesto; cada elemento enlaza con su estancia
- Nuevas gráficas en el panel: barras horizontales con el total, ocupación y firma de plazas por familia profesional, y diagrama de columnas con la evolución mensual de firmas del curso; generadas en el servidor como SVG sin dependencias JavaScript adicionales
- Nueva página de calendario mensual de estancias (LiveComponent): navegación mes a mes, barras de estancia con colores por familia, gestión de carriles para estancias solapadas y badge ámbar con el número de plazas sin firmar al final de cada estancia
- Paleta de búsqueda global accesible con ⌘K / Ctrl+K desde cualquier página: busca estancias, empresas, estudiantes y docentes aplicando los mismos permisos que la barra lateral; resultados en tiempo real con debounce de 250 ms; navegación por teclado con ↑ ↓ Enter y cierre con Esc

### Fixed

- Los jefes/as de departamento de familia profesional ya pueden crear estancias de las enseñanzas de su familia: el botón «Nueva estancia» aparece en el listado y el formulario muestra las enseñanzas correspondientes; el Voter, el repositorio y la plantilla se han actualizado en consecuencia

## [1.4.1] - 2026-06-12

### Fixed

- Los ejecutables binarios fallaban al arrancar porque los scripts de inicio no definían las variables de entorno `MAILER_DSN` y `MAILER_FROM`, requeridas desde la introducción de las notificaciones por email; ahora se definen con valores por defecto (correo desactivado) y pueden sobreescribirse desde el entorno
- En instalaciones SQLite, los ajustes guardados no persistían: la migración original sembraba los IDs de `setting_definition` como texto RFC 4122, pero Doctrine los serializa como binario de 16 bytes al hacer bind vía PDO; el JOIN fallaba silenciosamente y la página siempre mostraba «Por defecto»

## [1.4.0] - 2026-06-11

### Added

- Los ajustes guardados a nivel global o de centro pueden bloquearse para impedir que los niveles inferiores los sobreescriban; al activar el candado, el valor queda fijo para todos los niveles inferiores y aparece deshabilitado en su página de ajustes, indicando qué nivel lo ha bloqueado
- Cuando un ajuste está bloqueado por un nivel superior, el control del nivel inferior muestra el valor fijado por el nivel bloqueante aunque el nivel inferior tenga guardado un valor propio distinto
- Makefile con targets de desarrollo (`fixtures`, `migrate`, `setup`, `test`) para estandarizar los comandos habituales en entorno local

### Fixed

- Las migraciones de MySQL / MariaDB definían las columnas UUID como `CHAR(36)` en lugar de `BINARY(16)`, lo que provocaba un error al insertar datos (`Incorrect string value`) porque Doctrine almacena los UUID en binario de 16 bytes en ese motor
- Error «Valor no válido» intermitente al seleccionar «Por defecto» en los ajustes booleanos, causado por la conversión de tipos de los parámetros de Stimulus («true» llegaba al servidor como «1»)
- Un ajuste bloqueado en su propio nivel ya no puede restablecerse al valor por defecto ni vaciarse

## [1.3.0] - 2026-06-11

### Added

- Sistema de ajustes configurables a tres niveles (global, centro educativo y personal): ajuste de tamaño de página, interruptor maestro de notificaciones por email y configuración individual de cada tipo de notificación; los valores se resuelven en cascada (personal > centro > global > predeterminado)
- Página de ajustes en el perfil del docente (`/perfil/ajustes`), en el hub del centro (`/mi-centro/ajustes`) y en la administración global (`/admin/ajustes`)
- Los ajustes de tipo entero y cadena pueden tener límites de rango (`min_value` / `max_value`); el tamaño de página admite entre 5 y 100 elementos
- Verificación de email con enlace temporal (24 h) al cambiar de dirección de correo: los docentes no administradores reciben un correo al nuevo buzón y el cambio solo se aplica al hacer clic en el enlace; los administradores globales guardan el cambio directamente
- Soporte para MySQL 8 y MariaDB como motor de base de datos, además de PostgreSQL y SQLite; se incluyen migraciones para las tres plataformas

### Changed

- Un grupo puede tener más de un tutor/a dual docente asignado (relación many-to-many); los tutores del grupo pueden gestionarse desde la sección «Centro educativo»
- Las notificaciones por email pueden habilitarse o deshabilitarse individualmente —por tipo de notificación, por docente y por centro— mediante el sistema de ajustes; la variable de entorno `APP_PAGE_SIZE` ya no está en uso (el tamaño de página se configura en los ajustes)

## [1.2.0] - 2026-06-10

### Added

- Dashboard accionable: bloque «Pendientes» con las estancias activas que requieren atención (estudiantes sin puesto, puestos libres, sin tutorías o finalizados sin firmar), accesos rápidos según permisos y tarjetas de métricas enlazadas a sus secciones
- Exportación a CSV (compatible con Excel) de estudiantes, empresas y puestos de estancia, respetando los filtros activos y los permisos de cada rol
- Modo de asignación rápida en el detalle de estancia: muestra los selectores de asignación en todas las filas sin recargas
- Notificaciones de confirmación (toasts) tras las acciones en vivo del detalle de estancia
- Estados vacíos con botón de acción directa en el detalle de estancia y en los listados de estancias y empresas
- Notificaciones por email: aviso al tutor/a dual docente al asignarle un puesto y a los docentes de enlace al crear puestos de su empresa; desactivadas por defecto (`MAILER_DSN=null://null`)
- Comando `app:send-reminders` para enviar recordatorios de puestos pendientes de firma en estancias próximas a finalizar, pensado para cron diario

### Changed

- El README documenta las nuevas características y la configuración del envío de correo

## [1.1.0] - 2026-06-10

### Added

- Los fixtures de demostración incluyen nombres completos de los ciclos formativos (con prefijo CFGM/CFGS)
- Los fixtures generan tres estancias por enseñanza: una pasada (sept. 2025–ene. 2026), una activa (mar.–jun. 2026) y una futura (sept. 2026–ene. 2027), con estudiantes matriculados sin puesto asignado
- Variable de entorno `LOAD_FIXTURES=true` en los scripts de arranque Docker y binario para pre-cargar los datos de demostración automáticamente al iniciar la aplicación

### Changed

- El contador de estudiantes del dashboard muestra únicamente los alumnos de las enseñanzas accesibles al usuario según su rol (administrador global y de centro ven todos; coordinadores, jefes de familia y docentes de grupo ven solo los de sus enseñanzas)

## [1.0.4] - 2026-06-09

### Added

- Los docentes de enlace pueden añadir puestos de formación en las estancias de las empresas a las que están asignados como enlace
- Al editar un docente en el contexto de un centro educativo, se pueden seleccionar los grupos en los que imparte clase mediante un desplegable con autocompletar
- El árbol de oferta académica muestra el número de alumnos y docentes de cada grupo mediante insignias de colores

### Fixed

- Los docentes de enlace solo ven en el listado las estancias en las que su empresa tiene puestos asignados
- Corregidos los permisos del docente de enlace al consultar estancias que tienen alumnos sin puesto asignado

## [1.0.3] - 2026-06-08

### Changed

- Los componentes de listado (estancias, docentes, alumnos, empresas, familias profesionales…) muestran un indicador de carga mientras se actualiza el contenido
- Las tablas de listados de administración permiten desplazamiento horizontal en pantallas estrechas
- Los diálogos de confirmación de borrado se muestran como un panel integrado en lugar del diálogo nativo del navegador
- Los mensajes de notificación se ocultan automáticamente pasados 4 segundos y pueden cerrarse manualmente con el botón ×

### Fixed

- La confirmación de borrado enviaba el formulario de forma inmediata sin esperar a que el usuario confirmara

## [1.0.2] - 2026-06-08

### Added

- Los administradores pueden impersonar a cualquier docente desde el listado de docentes con el botón «Acceder como»
- Los docentes marcados como equipo directivo del centro pueden acceder a la sección «Centro educativo» y gestionar toda su configuración (estudiantes, docentes del curso, familias profesionales)

### Changed

- El desplegable de enseñanzas del filtro de estancias muestra solo las relacionadas con el docente (responsable de familia, tutor de grupo o docente asignado a un grupo); el equipo directivo y los administradores siguen viendo todas
- El desplegable de familias profesionales del filtro de estancias muestra solo las familias de las enseñanzas visibles para el docente; el equipo directivo y los administradores siguen viendo todas

### Fixed

- El autocompletado del docente responsable de una familia profesional ya muestra los docentes del centro al equipo directivo
- El enlace «Volver al usuario original» del sidebar ahora aparece correctamente al impersonar a un usuario
- El enlace «Centro educativo» del sidebar solo se muestra a docentes con acceso a esa sección (administradores globales o equipo directivo del centro activo)
- Los docentes del equipo directivo ya pueden acceder a las páginas de gestión del centro educativo (los componentes Twig de cada sección bloqueaban el acceso con `ROLE_ADMIN` aunque el voter lo concediera)

## [1.0.1] - 2026-06-08

### Fixed

- La página de edición de un empleado ya no falla al intentar cargarse

### Changed

- El número de identificación (DNI, NIE, pasaporte u otro documento) de los empleados se muestra enmascarado en el listado de la empresa, mostrando únicamente los cuatro dígitos centrales según las directrices de la AEPD

## [1.0.0] - 2024-06-07

### Added

- `feat`: Nuevo rol de coordinador de FP dual: puede crear y gestionar las estancias de las enseñanzas que coordina, y tiene acceso a la sección Empresas
- `feat`: El panel de inicio muestra estadísticas del curso: estancias abiertas, puestos formativos y estado de las asignaciones
- `feat`: Pantalla de edición del perfil del docente, accesible desde el menú de usuario
- `feat`: Al crear un administrador desde la consola, la contraseña puede introducirse de forma interactiva si no se especifica en el comando
- `feat`: Generación de informe PDF de estancias
- `feat`: Vista de detalle de estancia como SPA con Symfony UX Live Components: asignar/desasignar puesto y tutores duales actualiza la página sin recarga completa; los diálogos de confirmación de borrado también funcionan tras cada rerender del componente
- `feat`: Asignación rápida de tutores duales desde la fila del alumno: al hacer hover sobre una fila con puesto asignado pero sin tutor dual docente o de empresa, aparecen selectores con autocompletar que asignan el tutor y recargan la página
- `feat`: Asignación rápida de puesto desde la fila del alumno: al hacer clic en «Sin puesto asignado» se despliega un selector filtrado por nivel del alumno con empresa, centro de trabajo y observaciones; al seleccionar, se asigna el puesto y se recarga la página
- `fix`: Añadir `autofocus` al campo centro de trabajo en el formulario de edición de puesto, igual que en los formularios de alta
- `fix`: Pasar la etiqueta «Mostrar:» del filtro de período por el sistema de traducciones
- `feat`: Confirmación de borrado inline (panel con «Sí, eliminar» / «Cancelar») en lugar del diálogo nativo `confirm()` del navegador, tanto para eliminar estancia como para eliminar puesto
- `refactor`: Reordenar campos en el formulario de edición de puesto: estado y firmado suben antes de observaciones para reflejar su mayor frecuencia de uso operativo
- `feat`: Botón «Seleccionar todos / Deseleccionar todos» global en la página de gestión de estudiantes, que actúa sobre todos los grupos visibles (respeta el filtro de búsqueda activo y los estudiantes bloqueados)
- `feat`: Badge de alerta en las cards del índice cuando hay estudiantes inscritos en la estancia sin puesto formativo asignado
- `feat`: Columna «Niveles» en la tabla de puestos formativos de la vista de detalle, con badges por nivel; oculta en pantallas pequeñas
- `feat`: Botón «Limpiar filtros» en el índice de estancias, visible solo cuando hay algún filtro activo (texto, familia, enseñanza o período); resetea todos los filtros en una sola acción
- `fix`: Añadir indicador `*` de campo obligatorio en nombre y fechas de los formularios de estancia, para consistencia con el campo de enseñanza
- `fix`: Restricción dinámica de la fecha de fin: su `min` se sincroniza con la fecha de inicio seleccionada en los formularios de nueva y edición de estancia
- `feat`: Eliminación de puesto formativo individual desde la tabla de puestos, con confirmación y protección CSRF
- `fix`: Eliminar `overflow-hidden` de las tarjetas de formulario en alta de estancia y alta de puesto; el atributo recortaba los dropdowns de Tom Select que usan `position: absolute`
- `feat`: Restricción de firma: el campo «Firmado» solo está disponible cuando el estado del puesto es «Completado»; validación en servidor y deshabilitación dinámica en cliente
- `refactor`: Vista de detalle de estancia rediseñada: sección de alumnado al inicio agrupada por grupo con color de fila (rojo=sin puesto, ámbar=sin firmar, verde=firmado) y badges de advertencia en cabecera; sección de puestos sin asignar al final con columna de observaciones amplia; eliminada la sección de «Estudiantes sin puesto asignado»
- `feat`: Edición de puesto formativo dentro de una estancia: empresa/centro de trabajo (autocompletar con jerarquía empresa/centro), niveles, estudiante (autocompletar con nombre, NIE y grupo), tutor dual docente (autocompletar restringido a docentes que imparten en algún grupo de la enseñanza), tutor dual de empresa (autocompletar filtrado dinámicamente por la empresa del centro de trabajo seleccionado), observaciones, estado y firma
- `feat`: Autocompletar con jerarquía visual empresa/centro de trabajo en el formulario de nuevo puesto formativo: empresa en primer plano (negrita) y centro de trabajo con localidad como subtítulo; la búsqueda indexa empresa, nombre del centro y localidad; el punto indicador de nivel seleccionado cambia a verde con `peer-checked`
- `feat`: Eliminación de estancia con confirmación; se borran primero los puestos formativos (y sus niveles asociados) y luego la inscripción de estudiantes antes de eliminar la estancia
- `feat`: Edición de estancia (nombre, fechas de inicio y fin) para usuarios con permiso de gestión; la enseñanza se muestra como campo de solo lectura y no puede modificarse una vez creada la estancia
- `feat`: Gestión de estudiantes inscritos en una estancia: alta y baja masiva desde una página dedicada, con búsqueda en tiempo real y agrupación por nivel y grupo; solo se pueden inscribir estudiantes de los grupos del programa de la estancia; los estudiantes con puesto formativo asignado no pueden darse de baja
- `feat`: Vista de detalle de la estancia con cabecera (nombre, familia, fechas, badge de estado), franja de estadísticas (estudiantes con puesto, empresas, puestos ocupados/libres) y tabla de puestos formativos (empresa/centro de trabajo, estudiante, tutor dual docente, tutor dual de empresa, estado, firmado)
- `feat`: Sección de estudiantes sin puesto asignado en la vista de detalle, visible solo cuando existe alguno
- `feat`: Alta de puestos formativos en la vista de detalle: empresa/centro de trabajo (obligatorio), niveles (obligatorio, multi-selección), observaciones (opcional) y número de copias a crear; botón visible solo para usuarios con permiso de gestión
- `feat`: Unicidad del nombre de estancia por curso académico (restricción de base de datos + validación en formulario)
- `feat`: Sección «Estancias» con listado en cards, búsqueda por nombre/enseñanza, filtros por familia profesional, enseñanza y período (En curso / Próximas / Pasadas), y formulario de alta
- `feat`: Fechas de inicio y fin en las estancias; las cards muestran las fechas, un badge de estado (En curso, Próxima, Finalizada) y las estancias pasadas aparecen con opacidad reducida
- `feat`: Estadísticas por estancia en las cards: estudiantes con puesto asignado, empresas con puestos, puestos asignados y puestos sin asignar, con porcentajes y código de color
- `feat`: Radio buttons «Acceso por contraseña» / «Acceso vía usuario IdEA (Séneca)» en los formularios de alta y edición de docentes — reemplazan el checkbox de acceso externo y ocultan el campo de contraseña en tiempo real
- `feat`: Importación de docentes de un centro educativo desde CSV de Séneca (columna `Empleado/a` para nombre y `Usuario IdEA` para el usuario); upsert por nombre de usuario; docentes importados marcados como externos por defecto
- `feat`: Importación de asignaciones docente↔grupo desde CSV de Séneca (columnas `Unidad` y `Profesor/a`); informa de docentes o grupos no encontrados
- `fix`: Eliminar opción de administrador global en el alta de docentes desde la sección Centro educativo (fallo de seguridad)
- `feat`: Sección «Docentes del centro» en el hub Centro educativo para gestionar qué docentes pertenecen al curso académico activo
- `feat`: Formulario de alta de docente desde la sección «Docentes del centro» — si el nombre de usuario introducido no existe, redirige a un formulario de registro pre-rellenado que crea al docente y lo añade al curso en una sola operación; nuevo docente marcado como externo por defecto
- `feat`: Listado de docentes del curso con columnas de usuario, correo, badges de roles (Equipo directivo, Admin, Inactivo, Externo) y paginación con búsqueda en tiempo real
- `feat`: Relación ManyToMany entre `Teacher` y `AcademicYear` (tabla `teacher_academic_year`) para asociar docentes a cursos académicos
- `feat`: Nuevo alias de autocomplete `teacher_centre` que filtra los docentes por el año académico activo del centro; los formularios de la sección «Oferta formativa» usan este alias en lugar de `teacher_admin`
- `feat`: Sección «Estudiantes» en el hub Centro educativo con CRUD completo, listado paginado con búsqueda por NIE/nombre/apellidos y filtro por grupo
- `feat`: Importación masiva de estudiantes desde CSV exportado de Séneca (mapeo de columnas por nombre, detección de codificación Windows-1252, upsert por NIE, omisión de filas con matrícula no activa)
- `feat`: Columna de grupo en el listado de estudiantes, filtrada al curso activo
- `feat`: Página hub «Centro educativo» (`/mi-centro`) como punto de entrada con tarjetas para las secciones del centro activo
- `feat`: Vista árbol colapsable con `<details>/<summary>` para la sección «Oferta formativa» (familias → enseñanzas → niveles → grupos), con búsqueda en tiempo real vía Live Component
- `feat`: CRUD completo de familias profesionales, enseñanzas, niveles y grupos anidado bajo el centro educativo activo
- `feat`: Filtrado en tiempo real y paginación sin recarga en los listados de empresas, docentes y centros educativos
- `refactor`: Componentes Twig anónimos (Form/Field, Form/Textarea) y Live Components (WorkcenterForm, WorkerForm) en la sección Empresas
- `feat`: Selector de docentes de enlace filtrado por equipo directivo y docentes de grupos del centro
- `feat`: Sección Empresas con CRUD de empresas y centros de trabajo, paginación y Voter de seguridad por roles
- `feat`: CIF/NIF obligatorio y único por centro educativo en las empresas
- `feat`: Gestión de empleados asociados a la empresa con vinculación por DNI/NIE
- `feat`: Creación automática de centro de trabajo «Sede Principal» al crear una empresa
- `feat`: Acceso a la sección Empresas para docentes de enlace y jefes de familia profesional
- `feat`: Implementación inicial de paginación
- `feat`: El campo de contraseña se oculta dinámicamente al activar la autenticación externa en el formulario de docente
- `feat`: No es necesario especificar contraseña al crear un docente con autenticación externa activada
- `feat`: Un administrador no puede eliminarse, desactivarse ni quitarse los permisos de administrador a sí mismo
- `feat`: Se puede entrar en la aplicación con el usuario IdEA de Séneca/Pasen
- `feat`: Ahora se puede añadir al equipo directivo en la administración de centros
- `feat:` Sección Administración de docentes
- `feat`: Sección Administración con CRUD de centros educativos y cursos académicos
- `feat`: Usar logo SVG propio en todas las plantillas en lugar del icono genérico
- `feat`: Cambiar de centro activo desde el sidebar si se tiene acceso a más de uno
- `fix`: Especificar tipo 'uuid' explícito en setParameter para búsquedas por ID
- `fix`: Evitar proxy lazy de AcademicYear cargando activeAcademicYear con JOIN
- `feat`: Selección de centro educativo al iniciar sesión con persistencia en sesión
- `feat`: Crear curso académico automáticamente al crear un centro educativo
- `feat`: Dashboard con barra de navegación lateral y soporte de suplantación
- `feat`: Exponer nombre y versión de la app como parámetros y globales Twig
- `refactor(i18n)`: Separar messages.es.yaml en dominios login y dashboard
- `chore(migrations)`: Rehacer migración con el modelo de datos actual
- `feat(i18n)`: Extraer todas las cadenas de plantillas al dominio messages
- `feat`: Pantalla de login con Tailwind CSS, Asset Mapper y Symfony UX
- `feat`: Sustituir Gedmo Loggable por auditoría propia en Company
- `fix`: Corregir 50 errores de tipado detectados por PHPStan
- `feat`: Instalar PHPStan nivel 6 con extensiones Symfony y Doctrine
- `feat(model)`: Añadir requireActiveAcademicYear() a EducationalCentre
- `feat(model)`: Curso académico activo en EducationalCentre
- `feat(command)`: Comando para crear un centro educativo
- `feat(model)`: Añadir localidad a EducationalCentre
- `feat(model)`: Añadir código de centro a EducationalCentre
- `feat(i18n)`: Traducir cadenas del comando app:create-admin
- `feat(command)`: Comando para crear administrador global
- `feat(model)`: Añadir email opcional a Teacher
- `feat(model)`: Company pertenece a EducationalCentre
- `feat(model)`: AcademicYear pertenece a EducationalCentre
- `feat(model)`: Gedmo Loggable en Company, eliminar audit-trail-bundle
- `feat(model)`: Unique constraint stay+student en TrainingPosition
- `feat(model)`: OrphanRemoval en Stay -> TrainingPosition
- `feat(model)`: Los estudiantes pueden pertenecer a más de un grupo
- `feat(model)`: La estancia centraliza las ofertas de puestos formativos
- `feat(model)`: Usar UUIDv7 como identificador en las entidades
- `feat`: Activados lazy objects nativos en el ORM
- `feat`: Incluida fecha inicio y de finalización de un puesto formativo
- `feat`: Activada auditoría de entidades
- `feat`: Modelo de datos inicial
- `docs`: Añadido README.md
- `core`: Añadido componente webprofiler y debug
- `core`: Añadido componente de migraciones de bases de datos y maker-bundle

### Changed

- `chore`: La lista de docentes de enlace de una empresa muestra ahora el nombre y apellidos del docente
- `chore`: Mejorada la apariencia de la página de inicio de sesión
- `chore`: Renombrado el apartado de «Familias profesionales» a «Oferta formativa» en toda la UI y traducciones
- `refactor`: Breadcrumbs de oferta formativa actualizados para reflejar la jerarquía «Centro educativo → Oferta formativa → …»
- `refactor`: Enlace a oferta formativa movido desde la barra lateral directamente al hub «Centro educativo»
- `chore`: Eliminar hook commit-msg para actualizar CHANGELOG
- `refactor`: Inyectar repositorio tipado y usar métodos named
- `refactor(model)`: Eliminar academicYear de Teacher
- `refactor(model)`: Sustituir roles dinámicos por columna admin en Teacher
- `refactor(model)`: Fusionar User en Teacher como entidad de seguridad
- `refactor(model)`: Embeddable PersonName en Teacher, Worker y Student
- `refactor(model)`: Poner id de solo lectura en todas las entidades
- `refactor(model)`: Fetch EXTRA_LAZY en todas las colecciones
- `refactor(model)`: Los estudiantes no se excluyen
- `refactor(model)`: Eliminar tipo de comentario
- `chore(deps)`: Actualizar componentes a Symfony 8.1
- `chore(deps)`: Instalado componente de auditoría rcsofttech/audit-trail-bundle
- `chore`: Actualizados componentes a la última versión

### Fixed

- `fix`: Los docentes podían ver y acceder a estancias de enseñanzas en las que no tenían ninguna atribución
- `fix`: Los responsables de familia profesional no podían gestionar las estancias de las enseñanzas de su familia
- `fix`: El curso académico activo podía no seleccionarse correctamente al iniciar sesión
- `fix`: Los iconos de la interfaz no se mostraban en la instalación nativa
- `fix`: Los scripts de inicio de la instalación nativa no arrancaban correctamente en algunos sistemas
- `fix`: Las estadísticas de puestos y estudiantes en las cards y en la vista de detalle de estancia no reflejaban los datos reales; causa: `WHERE stay IN (:array)` genera un único `IN (?)` que Doctrine no expande correctamente para UUIDs binarios en MySQL; corregido con condiciones OR individuales (`stay.id = :sid_N`) y tipo `'uuid'` explícito por parámetro
- `fix`: Las fechas de inicio y fin de una estancia son obligatorias (columnas `NOT NULL` en base de datos)
- `fix`: Terminología unificada: «tutor dual docente» (tutor académico) y «tutor dual de empresa» (workplaceMentor) en toda la sección de estancias
- `fix`: Botones «Editar» en la vista árbol no navegaban al usar `preventDefault` en el wrapper del botón; corregido con `stopPropagation`
- `fix`: Sección «Administración» se marcaba activa en el sidebar al navegar por oferta formativa; corregido con matching explícito de prefijos de ruta por ítem de navegación
- `fix`: Eliminar centros de trabajo en cascada al eliminar una empresa
- `fix`: Localidad obligatoria en centros de trabajo (migración y modelo)
- `fix(i18n)`: Corregidas algunas traducciones
- `fix(docs)`: Indicar correctamente que se usa Symfony 8.1
- `fix(model)`: Corregida errata en atributo. Rehechas las migraciones
- `fix`: Actualizar dependencias y corregir mapeo UUID tras rebase
