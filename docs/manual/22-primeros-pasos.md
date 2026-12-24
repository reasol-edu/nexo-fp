# Primeros pasos

## 1. Crear o activar el curso académico (administrador)

Antes de poder gestionar estancias, el **administrador de centro** debe preparar el curso académico
activo para cada centro educativo. Este capítulo describe la configuración inicial; el recorrido completo
para dejar listo para su uso un curso académico está detallado en el capítulo
[Flujo de trabajo](12-flujo-de-trabajo.md).

Todo en Nexo FP gira en torno al **curso académico activo** de cada centro: al cambiar de curso, cambia
el contexto de trabajo. Desde **Centro Educativo** se gestiona todo su contenido.

!!! danger "Cambia la contraseña por defecto antes de empezar"
    El primer acceso se hace con `admin` / `admin`. Nada más entrar, la aplicación te pide una contraseña
    nueva de **al menos 12 caracteres** y no deja hacer nada más hasta que la cambies. Hazlo antes de que
    nadie más pueda acceder a la instalación.

## 2. Añadir los docentes del curso académico (equipo directivo)

Desde **Centro Educativo → Docentes del curso** se da de alta al personal adscrito al curso activo.
**Este paso es imprescindible antes de estructurar la oferta formativa**: sin personal dado de alta en el
curso no es posible asignar jefaturas de departamento, coordinadores duales, tutores ni docentes a los grupos.

Los docentes pueden añadirse uno a uno o mediante **importación masiva desde CSV de Séneca**.

### Cómo exportar el CSV de Séneca (perfil Dirección)

En Séneca, con el perfil **Dirección**:

**Personal → Personal del centro → Exportar datos** (seleccionar formato **CSV**)

El fichero resultante contiene el `Usuario IdEA`, el nombre del personal del centro y, si está
disponible, su `Cuenta Google/Microsoft`. Si el docente ya existe en el sistema, se añade al curso activo
sin modificar sus datos. Si no existe, se crea automáticamente con autenticación externa (IdEA).

!!! tip "¿No tienes el fichero de Séneca a mano?"
    La pantalla de importación ofrece **Descargar plantilla**: un CSV con las columnas que se leen
    (`Empleado/a` en formato «Apellidos, Nombre», `Usuario IdEA` y `Cuenta Google/Microsoft`) y dos filas de
    ejemplo para sustituir por tus docentes. Como siempre, antes de importar se muestra una vista previa.

Tras subir el fichero, la aplicación muestra una **vista previa** antes de importar nada:

![Vista previa de la importación de docentes con selección, opciones de correo y de retirada del curso](img/docentes-importar-vista-previa.png)

- Una **lista de los docentes del fichero** con una casilla por docente (todos marcados por defecto) y los
  botones **Seleccionar todo** y **Seleccionar nada**. Cada fila indica qué ocurrirá: *Registrar y añadir*
  (docente nuevo), *Añadir al curso* (ya existía pero no estaba en este curso), *Rellenar correo* o *Sin
  cambios* (esos no se pueden marcar).
- **Importar el correo electrónico** (marcada por defecto): si el fichero trae una dirección válida en la
  columna «Cuenta Google/Microsoft», se guarda como correo del docente **solo si todavía no tenía ninguno**;
  un correo ya existente nunca se sobrescribe. Se ignoran los valores que no son una dirección válida.
- **Retirar del curso a los docentes que no figuran en el listado** (desmarcada por defecto): al activarla se
  muestra la lista de docentes del curso que no están en el fichero y **no tienen ninguna vinculación este
  curso** (no imparten ni tutorizan grupos, ni coordinan, ni dirigen una familia, ni administran el centro, ni
  son docentes de enlace de empresas, ni son tutores duales docentes de puestos). Se pueden desmarcar los que
  se quieran conservar. Solo se retiran **de este curso**: los docentes siguen existiendo en el sistema y en
  otros cursos. Quien realiza la importación no se ofrece nunca para retirarse.
- Solo se aplica lo que está marcado al pulsar **Importar la selección**.

## 3. Estructurar la oferta formativa del curso académico (equipo directivo)

La oferta formativa es una estructura jerárquica que se construye de arriba a abajo:

> Familia profesional → Enseñanza (ciclo) → Nivel (curso) → Grupo

- **Familias profesionales**: cada una con su jefe/a de departamento.
- **Enseñanzas**: los ciclos formativos (CFGM, CFGS…) de cada familia.
- **Niveles**: los cursos dentro de la enseñanza (1.º, 2.º…).
- **Grupos**: dentro de cada nivel, con asignación de **tutor/a** y **docentes**. 
  Para evitar problemas de importación, los nombres de los grupos tienen que ser
  exactamente iguales que los que aparecen en Séneca (por ejemplo, `1º DAW A` o `1DAWA`, `1º DAW-A`, etc.)

### Cómo registrarla, paso a paso

Entra en **Centro Educativo → Oferta formativa**. Toda la oferta se gestiona en **una sola pantalla**
organizada en columnas, de izquierda a derecha: **Familias**, **Enseñanzas**, **Niveles** y **Grupos**.
No hace falta cambiar de página ni guardar entre paso y paso: cada columna se va abriendo al pulsar sobre
un elemento de la columna anterior.

1. **Crea una familia profesional.** En la primera columna, escribe el nombre en la casilla inferior
   («Añadir familia…») y pulsa el botón **+**. La familia aparece en la lista y queda seleccionada.
2. **Añade sus enseñanzas.** Con la familia seleccionada, la segunda columna queda activa: escribe el
   nombre del ciclo y pulsa **+**. Repite para cada enseñanza de esa familia.
3. **Añade los niveles.** Selecciona una enseñanza y, en la tercera columna, añade sus cursos
   (1.º, 2.º…) de la misma forma.
4. **Añade los grupos.** Selecciona un nivel y, en la cuarta columna, añade cada grupo escribiendo su
   nombre **tal cual aparece en Séneca**.
5. **Completa los datos de cada elemento.** Al seleccionar cualquier familia, enseñanza, nivel o grupo,
   a la derecha se abre un panel donde puedes cambiar su nombre, escribir observaciones y asignar al
   personal correspondiente (responsable de familia, coordinadores/as de cada nivel o de toda la
   enseñanza, tutores/as y docentes). Para
   asignar personal, pulsa el desplegable y elige de la lista o escribe unas letras para filtrar; las
   asignaciones de personal **se guardan solas**, y el nombre y las observaciones se confirman con
   **Guardar cambios**.

Para borrar un elemento, selecciónalo y usa el botón de eliminar del panel de la derecha; te pedirá
confirmación. Al borrar una familia, enseñanza o nivel se eliminan también los elementos que cuelgan de
él.

!!! tip "¿Ya tienes la oferta en otro curso o centro?"
    No hace falta teclearla de nuevo: desde la página de **Oferta formativa** puedes **exportarla a un
    fichero** e **importarla** en otro curso o centro. Consulta
    [Exportar e importar la oferta formativa](23-centro-y-cursos.md#exportar-e-importar-la-oferta-formativa).

!!! info
    Los roles de coordinación de FP dual, jefatura de familia profesional y tutoría se asignan a
    **personas concretas**: de esas asignaciones se derivan los permisos de cada docente
    (consulta [Roles y permisos](21-roles-y-permisos.md)).

## 4. Asignar tutores y docentes a los grupos (equipo directivo)

Para cada grupo se designan el tutor/a del mismo (puede seleccionarse más de uno) y los docentes
que imparten clase en él. Estas asignaciones determinan qué estancias podrá ver cada docente.

Las asignaciones pueden hacerse manualmente —seleccionando el grupo en la columna **Grupos** y
eligiendo el personal en el panel de la derecha, como se explica en el paso anterior— o mediante
**importación masiva desde CSV de Séneca**.

### Cómo exportar el CSV de asignaciones de Séneca (perfil Dirección)

En Séneca, con el perfil **Dirección**:

**Personal → Personal del centro → Materia y grupos → Unidad: Cualquiera → Exportar datos** (seleccionar formato **CSV**)

El fichero contiene la columna `Unidad` (nombre del grupo) y `Profesor/a` (apellidos y nombre). El
grupo se busca por nombre exacto entre los grupos del curso activo, y el docente por nombre y apellidos
exactos entre los del curso activo — razón por la que el paso 2 (importar docentes) debe completarse
antes.

La pantalla de importación ofrece también **Descargar plantilla**: un CSV con las columnas `Unidad` y
`Profesor/a` y dos filas de ejemplo que sustituyes por tus asignaciones.

Tras subir el fichero, la aplicación muestra una **vista previa** antes de aplicar nada, con una fila por
asignación y casillas para elegir cuáles se importan (**Seleccionar todo** y **Seleccionar nada**). Cada fila
indica qué ocurrirá: *Asignar al grupo* (la única que se puede marcar), *Ya está en el grupo*, *Docente no
encontrado* o *Grupo no encontrado*. Las filas repetidas se unen en una. Solo se aplica lo marcado al pulsar
**Importar la selección**.

## 5. Dar de alta a los estudiantes (equipo directivo)

Desde **Centro Educativo → Estudiantes** se dan de alta los estudiantes, manualmente o mediante
**importación masiva por CSV desde Séneca**, y se distribuyen en sus grupos. El listado permite
búsqueda por nombre, filtro por grupo y por ficha (sin NUSS, no realizan FFEOE) y **exportación a Excel**.

### Cómo exportar el CSV de Séneca (perfil Dirección)

En Séneca, con el perfil **Dirección**:

**Alumnado → Alumnado del centro → (seleccionar curso/unidad o dejar en blanco para todos) → Exportar datos** (seleccionar formato **CSV**)

### Formato del CSV de importación

La importación está pensada para el fichero que **exporta Séneca** con el alumnado matriculado. La
**primera fila** debe contener los encabezados de columna y el fichero debe incluir, al menos, estas
columnas (los nombres deben coincidir exactamente). Si prefieres partir de un fichero de ejemplo, la
pantalla de importación ofrece **Descargar plantilla**: un CSV con estas columnas y dos filas de ejemplo que
sustituyes por tu alumnado.

| Columna | Uso en Nexo FP |
|---------|----------------|
| `Estado Matrícula` | Filtra las filas: solo se importan las que tienen este campo **vacío** (matrícula activa). Las filas con cualquier valor (baja, traslado, anulada…) se omiten. |
| `Nº Id. Escolar` | Identificador del estudiante (NIE). **Obligatorio**; es la clave para no duplicar. |
| `Nombre` | Nombre del estudiante. |
| `Primer apellido` | Primer apellido (obligatorio). |
| `Segundo apellido` | Segundo apellido (opcional; se une al primero). |
| `Unidad` | Grupo al que pertenece. Debe coincidir con un grupo del curso activo (sin distinguir mayúsculas). |
| `NºSeg.Social` | **Opcional.** Si trae valor, el estudiante dispone de NUSS; si está vacía, se marca **sin NUSS** (no podrá realizar la estancia). El número no se guarda, solo si existe. |
| `Localidad de residencia` | **Opcional.** Se guarda en la ficha del estudiante en el curso. |

Notas sobre el comportamiento:

- Los estudiantes que ya existen (mismo `Nº Id. Escolar`) se **actualizan**; los nuevos se **crean**. Si
  el fichero trae las columnas `NºSeg.Social` o `Localidad de residencia`, también se actualiza esa parte de
  su [ficha del curso](12-flujo-de-trabajo.md#ficha-del-estudiante-en-el-curso); los demás datos de la ficha
  (FFEOE, coche, empresa, actitud, localidad preferente) no se tocan. La vista previa avisa de cuántos
  estudiantes quedan sin NUSS.
- Si la `Unidad` no coincide con ningún grupo del curso, el estudiante se importa **sin grupo** y al
  final se muestra la lista de unidades no reconocidas. Por eso es importante que los grupos se llamen
  **exactamente** igual que en Séneca (ver el paso 3).
- El fichero puede estar codificado en UTF-8 o Windows-1252 (se detecta automáticamente).
- Antes de importar se muestra una **vista previa** con los grupos y la **lista de estudiantes**, cada uno con
  su casilla (todos marcados) y los botones **Seleccionar todo** y **Seleccionar nada**. Marcar o desmarcar
  un grupo marca o desmarca a todo su alumnado; solo se importa lo que queda marcado.

Con el curso configurado, el centro está listo para registrar empresas y crear estancias.
