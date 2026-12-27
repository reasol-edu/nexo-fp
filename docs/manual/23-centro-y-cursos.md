# Centro y cursos

Esta sección describe **Centro Educativo**, que reúne la gestión interna de cada centro, y las
herramientas para trabajar con cursos académicos: consultar uno anterior, copiar la oferta al curso
siguiente y eliminar un curso. La preparación inicial, paso a paso, está en
[Primeros pasos](22-primeros-pasos.md).

## Centro Educativo

![Centro educativo: docentes, oferta formativa, estudiantes y ajustes del centro](img/centro-educativo.png)

Mientras falte algo por preparar en el curso activo, la pantalla empieza con la lista **Primeros pasos del
curso**: docentes, oferta formativa, coordinación, tutores, estudiantes, empresas y primera estancia, con un
enlace a cada tarea pendiente. Se actualiza sola a partir de los datos, desaparece al completarla y vuelve a
aparecer al empezar un curso.

Gestión interna del centro. Reúne en un único espacio:

- **Docentes del curso:** alta, baja, importación y [sustitución](#sustituir-a-un-docente) del personal adscrito al
  curso activo.
- **Estudiantes:** alta, edición, baja e importación masiva desde CSV (formato de exportación de Séneca;
  ver [Primeros pasos](22-primeros-pasos.md#formato-del-csv-de-importacion)).
- **Oferta formativa:** estructura jerárquica completa (familias profesionales → enseñanzas → niveles →
  grupos, con asignación de tutor y docentes a cada grupo). Incluye **exportación e importación en JSON**
  para copiar la estructura entre cursos o centros (ver más abajo).
- **Cursos académicos:** crear y activar cursos del centro.
- **Registro de correos:** qué avisos por email se han enviado a los docentes del centro y si el servidor de
  correo los aceptó (ver [Control y registro de correos](26-control-y-registro-de-correos.md#registro-de-correos-enviados)).
- **Revisión de datos:** lista lo que conviene completar para que todo funcione: docentes activos sin correo
  (no reciben avisos ni el resumen semanal), empresas con puestos en el curso pero sin ningún trabajador
  (no se les puede asignar tutor de empresa) y estancias en marcha, o que empiezan en dos semanas, con
  alumnado cuyo puesto sigue en borrador. Cada elemento enlaza con la pantalla donde corregirlo.

  ![Revisión de datos del centro con la lista de docentes sin correo electrónico](img/revision-datos.png)

### Estructurar la oferta formativa

![Oferta formativa: navegación en columnas (familias, enseñanzas, niveles y grupos) con edición en el mismo panel](img/oferta-formativa.png)

La oferta se gestiona en una sola pantalla con **navegación en columnas**: al seleccionar una familia
se muestran sus enseñanzas, al elegir una enseñanza aparecen sus niveles y, dentro de cada nivel, sus
grupos. Cada nueva columna se va rellenando sin recargar la página, y un buscador ayuda a localizar
familias en ofertas grandes.

El elemento seleccionado se **edita en el mismo panel**, sin pasar a otra pantalla: su nombre, sus
observaciones y el personal asociado (responsable de familia, coordinadores/as de FP dual y
tutores/as y docentes de cada grupo). Los cambios de personal se guardan al instante; el resto se
confirma con **Guardar cambios**.

La coordinación de FP dual se asigna **por nivel**: en el panel de un nivel se eligen quienes lo
coordinan (por ejemplo, solo 2.º DAW).

![Panel de un nivel con sus coordinadores/as de FP dual](img/oferta-coordinacion-nivel.png)

El panel de la **enseñanza** funciona como atajo: los coordinadores/as que se indican ahí se asignan a
todos sus niveles de una vez.

![Panel de una enseñanza con el atajo de coordinación para todos sus niveles](img/oferta-coordinacion-ensenanza.png)

### Exportar e importar la oferta formativa

Desde la página principal de **Oferta formativa** están disponibles dos acciones:

- **Exportar JSON** — descarga un fichero `.json` con toda la estructura del curso activo: familias
  profesionales, enseñanzas, niveles, grupos y los nombres de usuario de los docentes asignados
  (responsable de familia, coordinadores de cada nivel, docentes y tutores de cada grupo).
- **Importar JSON** — carga un fichero exportado previamente y crea o actualiza la estructura en el
  curso activo del centro. Si una familia, enseñanza, nivel o grupo con el mismo nombre ya existe, se
  actualiza (no se duplica). Los docentes se buscan por nombre de usuario; si alguno no existe en el
  servidor de destino, su asignación se omite y el mensaje de resultado indica qué usuarios no se
  han encontrado.

El caso de uso habitual es **copiar la oferta de un curso al siguiente**: exporta el curso actual,
activa el nuevo curso académico e importa el fichero.

## Sustituir a un docente

Cuando alguien se da de baja, quien le sustituye puede recibir de una vez todo lo que tenía asignado. Lo hacen la
administración del centro y la global:

1. Si el sustituto o sustituta aún no está en el curso, **añádelo** desde **Docentes del curso**.
2. En la fila del docente que se ausenta, pulsa **Sustituir**.
3. Elige quién le sustituye, revisa lo que va a recibir y pulsa **Empezar la sustitución**.

![Pantalla para sustituir a un docente, con el buscador y la lista de lo que recibirá quien le sustituya](img/docente-sustituir.png)

| Qué | Mientras dura la sustitución |
|-----|------------------------------|
| Docencia y tutoría de grupos, coordinación de FP dual y enlace con empresas | Lo tienen los dos |
| Jefatura de familia profesional | Pasa al sustituto |
| Puestos que tutoriza y horas dualizadas, en estancias sin terminar | Pasan al sustituto |
| Puestos y horas de estancias ya terminadas | No cambian: conservan a quien las siguió |
| Administración del centro | No se hereda. Si hace falta, se asigna a mano |

El listado de docentes indica quién sustituye a quién. No se envía un correo por cada puesto que cambia de tutor.

Cuando vuelva el titular, pulsa **Gestionar sustitución** en su fila. La pantalla muestra qué dejará de tener el
sustituto y qué seguirá teniendo; con **Terminar sustitución**, el titular recupera lo suyo. **Los puestos que se le
hayan asignado directamente al sustituto durante la sustitución siguen siendo suyos**: si le corresponden al titular,
hay que cambiarlos a mano. También sigue a su nombre lo recibido de estancias que hayan terminado entretanto.

- **Si el titular no va a volver**, quítalo del curso con **Quitar del curso**: el sustituto se queda con todo.
- **Si quien se va es el sustituto**, quítalo del curso: la sustitución termina y el titular recupera lo suyo. Después
  se puede elegir a otra persona.
- **Al activar otro curso académico** terminan todas las sustituciones, y no se recuperan al volver al anterior.
- Una misma persona puede sustituir a varias, pero no se puede sustituir a quien ya está sustituyendo a alguien.

## Cambio de curso académico

Las **administraciones de centro y global** pueden visualizar datos de cursos académicos anteriores sin
alterar el curso activo. En la barra lateral, junto al nombre del curso, aparece un icono de calendario;
al pulsarlo se abre el **selector de curso**, que lista todos los cursos del centro. Basta con hacer clic
en el que se desea consultar.

Mientras se visualiza un curso histórico:

- Un **banner ámbar** aparece en la parte superior de cada página recordando qué curso se está viendo y
  ofreciendo un botón de vuelta al curso activo. Indica además que las estancias y los puestos
  formativos son de solo lectura.
- El nombre del curso en la barra lateral se muestra en **color ámbar** para mayor visibilidad.
- El **listado de estancias**, el **panel de inicio** y el **calendario** muestran los datos del curso
  seleccionado, incluyendo sus estancias y puestos formativos.
- Las **acciones de escritura** quedan bloqueadas: no es posible crear, editar ni eliminar estancias,
  estudiantes, docentes del curso ni familias/enseñanzas. Los botones correspondientes desaparecen de
  la interfaz y, si se intenta acceder a esas acciones directamente, la aplicación lo impide mostrando
  un mensaje de acceso denegado.
- Las **acciones de solo lectura** siguen disponibles: ver listados, exportar a Excel o JSON, generar
  informes y navegar por la estructura de enseñanzas del curso histórico.

Para volver al curso activo en cualquier momento: pulsar el botón **«Volver al curso activo»** del
banner, o usar el selector de curso en la barra lateral.

!!! info "El curso activo no cambia"
    Cambiar el curso visualizado es una preferencia de sesión: solo afecta a la propia sesión de quien
    administra y no modifica el curso activo del centro. El resto de docentes siguen viendo el curso
    activo sin ningún cambio.

## Preparar el curso siguiente

![Asistente para preparar el curso siguiente](img/curso-siguiente.png)

Para no hacerlo a mano, la administración global dispone del botón **Preparar curso siguiente** en
**Administración → Centros educativos → (centro) → Cursos académicos**. El asistente propone el nombre del
nuevo curso (por ejemplo, «2025-2026» → «2026-2027») y crea de una vez:

- el **curso nuevo**;
- la **oferta formativa** copiada del curso activo (familias, enseñanzas, niveles y grupos), con o sin los
  responsables de familia, las coordinaciones de enseñanza, las tutorías y el profesorado de cada grupo;
- el **profesorado** del curso actual, añadido también al nuevo.

Opcionalmente activa el curso nuevo al terminar; si no, el curso actual sigue activo y el nuevo se puede
revisar con el selector de curso. El alumnado **no se copia**: se importa de nuevo desde Séneca.

Si hay [sustituciones](#sustituir-a-un-docente) en marcha y se activa el curso nuevo, terminan antes de copiar, así que
el curso nuevo lleva a los titulares. Si no se activa, se copia también lo que tengan los sustitutos.

## Eliminar un curso

Un curso que no es el activo se puede eliminar desde la misma lista. Si no tiene oferta formativa ni
estancias se elimina directamente. Si **tiene datos**, la aplicación muestra una pantalla de confirmación con
lo que se perdería (familias, enseñanzas, niveles, grupos, estancias y puestos con sus asignaciones y firmas)
y pide **escribir el nombre del curso** para continuar. Es irreversible; los docentes, el alumnado y las
empresas no se borran, solo dejan de estar asociados al curso. El curso activo no se puede eliminar (su
botón no aparece). La eliminación queda registrada en el [registro de actividad](24-administracion-global.md#registro-de-actividad).

![Confirmación para eliminar un curso con datos: recuento de lo que se perdería y campo para escribir el nombre del curso](img/eliminar-curso.png)

!!! warning "Haz una copia antes de borrar"
    La eliminación no se puede deshacer. Si quieres conservar los datos del curso, haz antes una copia de
    seguridad (consulta [Operación y mantenimiento](34-operacion-y-mantenimiento.md#copias-de-seguridad)).
