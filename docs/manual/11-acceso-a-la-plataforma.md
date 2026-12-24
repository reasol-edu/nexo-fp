# Acceso a la plataforma

El inicio de sesión es siempre el **mismo formulario** (usuario y contraseña). Lo que cambia es **cómo se
valida la contraseña**, según el **tipo de acceso** que la administración asigna a cada docente:

- **Acceso local.** La contraseña la gestiona Nexo FP (se guarda cifrada). Puedes cambiarla en **Mi perfil
  → Contraseña** y, si la olvidas, usar el enlace **«¿Olvidaste tu contraseña?»** de la pantalla de inicio
  para restablecerla por correo electrónico: recibirás un enlace válido durante 1 hora en la dirección que
  tengas registrada en tu cuenta. La contraseña debe tener **al menos 12 caracteres** y **no puede contener
  tu nombre de usuario**; tanto el formulario de perfil como el de restablecimiento la rechazan si no lo
  cumple (una frase de varias palabras suele cumplirlo todo). Según cómo esté configurada la instalación,
  también puede rechazarse una contraseña que aparezca en filtraciones de datos conocidas. Mientras la
  escribes se marcan los requisitos que ya cumple. Si la administración te ha dado una contraseña provisional,
  la aplicación te pedirá una nueva en tu primer acceso, antes de dejarte continuar.
- **Acceso externo (Séneca/iSéneca).** Entras con tu **usuario y contraseña de Séneca**, que se validan
  contra el servicio **iSéneca** de la Junta de Andalucía. La contraseña no se guarda en Nexo FP, así que
  el restablecimiento por correo **no aplica**: se gestiona desde Séneca. Si el servidor no puede
  conectar directamente con Séneca, quien despliega puede configurar un
  [proxy](32-despliegue.md#proxy-para-iseneca).

Si no sabes qué tipo de acceso tienes o no consigues entrar, pregunta a la persona que administra Nexo FP
en tu centro.

## Verificación en dos pasos

Con ella activada, quien averigüe tu contraseña no puede entrar en tu cuenta: al iniciar sesión se pide
además un código de seis cifras que genera una aplicación de tu móvil. Funciona con los dos tipos de acceso.
Solo está disponible si la [administración](24-administracion-global.md#verificacion-en-dos-pasos) la ha
habilitado, y puede ser obligatoria para quienes administran la plataforma o un centro.

Para activarla:

1. Instala en el móvil una aplicación de autenticación (Google Authenticator, Microsoft Authenticator,
   FreeOTP, Aegis…).
2. En **Mi perfil → Verificación en dos pasos → Gestionar**, escanea el código QR con la aplicación.
3. Escribe el código que muestra y tu contraseña, y pulsa **Activar**.
4. Guarda en un lugar seguro los **diez códigos de recuperación**: no se vuelven a mostrar. Cada uno sirve una
   sola vez para entrar si no tienes el móvil.

En la misma pantalla puedes generar códigos de recuperación nuevos o desactivarla, escribiendo antes un código
actual. Tras cinco códigos incorrectos hay que esperar unos minutos.

Si pierdes el móvil y los códigos, pide a quien administra la plataforma que restablezca tu verificación.

## Si cambias tu correo electrónico

Tu dirección de correo se usa para los [avisos automáticos](14-avisos-por-correo.md) y para recuperar la
contraseña. Cuando la cambias en **Mi perfil**, recibes un mensaje en la **nueva** dirección con un enlace
de verificación válido 24 horas. Con acceso local, para cambiarla hay que escribir también la contraseña
actual, porque ese correo permite restablecerla. El cambio no tiene efecto hasta que lo confirmas; mientras tanto sigue
activa la dirección anterior.

## Qué puedes hacer según tus responsabilidades

Todos los usuarios son docentes, y lo que puedes ver y modificar depende de las responsabilidades que se te
han asignado en el centro (coordinación de FP dual, jefatura de familia, tutoría de grupo, docente de
enlace…). Un docente sin ninguna de ellas solo ve el panel de inicio y su perfil. La tabla completa de
permisos está en [Roles y permisos](21-roles-y-permisos.md).
