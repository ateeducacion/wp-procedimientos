---
id: ADR-0055
title: "El plan de trabajo es una entrada por acción, y su historial son las revisiones de WordPress"
status: Propuesta
date: 2027-01-01
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0007, ADR-0018, ADR-0019, ADR-0041, ADR-0044, ADR-0051]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-fable-5-2"
---

# ADR-0055: El plan de trabajo es una entrada por acción, y su historial son las revisiones de WordPress

## Estado

Propuesta

Matiza la ADR-0041 y la ADR-0018: no las sustituye. La lista de personas sigue
siendo una meta de la solicitud; lo que cambia es que el dominio pasa de dos
tipos de contenido a tres.

## Contexto

Hay procedimientos que no terminan al presentar la solicitud. El centro
admitido tiene que entregar después un **plan de trabajo**: una lista de
acciones —qué va a hacer, con quién, cuándo— que rellena durante el curso,
corrige varias veces y completa al final con lo que de verdad hizo. Hoy eso se
lleva fuera del aplicativo, en una herramienta distinta por procedimiento, con
otra cuenta y otra manera de entrar.

Tres hechos condicionan cómo guardarlo:

- **El tamaño.** Está medido sobre un curso completo de un procedimiento de
  este tipo: unas treinta acciones por centro de media, planes de hasta
  trescientas y del orden de veinte mil acciones en total. El material de la
  medición no se versiona.
- **Quién escribe.** No es una persona por centro: son varias, cada una con su
  parte, y a menudo a la vez en las últimas semanas del plazo.
- **Hay que saber quién tocó qué.** Es la condición con la que se aceptó que
  varias cuentas escriban el mismo plan: cada cambio, con su autor y su fecha.

El aplicativo ya tiene una pieza parecida, la lista de personas
(ADR-0041), que se guarda en una meta de la solicitud y anota sus cambios en
el historial de la solicitud (`prc_log`), que tiene un tope de 500 entradas
(`src/Prc/PublicFront/ApplicationLog.php`, `MAX`).

## Problema

¿Dónde se guardan las acciones del plan de trabajo de una solicitud, y de
dónde sale su historial, para que varias cuentas de un centro las escriban a
la vez sin pisarse y quede dicho quién cambió cada una?

## Factores de decisión

- El historial tiene que ser completo: no puede perder los primeros cambios
  de un plan que se corrige durante meses.
- Dos personas que añaden una acción a la vez no pueden perder ninguna de las
  dos.
- Lo menos posible que escribir y que mantener: si WordPress ya lo hace, se
  usa.
- Un solo guardián (`Access/ProcedureAccess`), y ninguna puerta abierta que
  no se haya cerrado a propósito.
- Las solicitudes se leen a cientos en el panel de «Solicitudes»: lo que se
  añada no puede encarecer esa lectura.

## Alternativas consideradas

### Opción 1: una meta de la solicitud con todo el plan

Lo mismo que `prc_people`: un array, escrito de fila en fila con
`Meta/MetaSwap`.

- **Pro:** ninguna pieza nueva; hereda el guardián de la solicitud.
- **Contra:** un plan de trescientas acciones con una decena de campos son
  cientos de kilobytes en una meta que se reescribe entera en cada cambio y
  que viaja en la caché de metas cada vez que se lee la solicitud, también en
  la tabla del panel.
- **Contra:** comparar y cambiar sobre una meta tan grande, con varias
  cuentas escribiendo, es un reintento detrás de otro.
- **Contra:** el historial iría a `prc_log`, que se queda sin sitio: un plan
  con más de 500 cambios perdería los primeros.

### Opción 2: una meta de la solicitud por acción

Una clave repetida, o una clave por fila.

- **Pro:** dos altas son dos `INSERT`; no se pisan.
- **Contra:** siguen en la caché de metas de la solicitud: leer una solicitud
  trae su plan entero.
- **Contra:** el historial sigue sin resolver. Habría que escribir uno propio,
  con su almacén, su tope y su lectura.

### Opción 3: una tabla propia

- **Pro:** la forma exacta de los datos, con sus índices.
- **Contra:** crear y migrar una tabla desde un Code Snippet, sin activación
  de plugin y quizá en un subsitio de un multisitio; la copia de datos del
  sitio de destino tampoco la conocería. Y el historial, otra tabla.

### Opción 4: una entrada por plan, con sus revisiones

Un tipo de contenido con una entrada por solicitud y todo el plan dentro.

- **Pro:** las revisiones de WordPress dan el historial.
- **Contra:** cada revisión es una copia del plan entero: trescientas acciones
  por cada coma corregida. Y dos cuentas que guardan a la vez se pisan, que es
  lo que había que evitar.

### Opción 5: una entrada por acción, con sus revisiones (elegida)

Un tipo de contenido, `prc_plan_item`, hijo de la solicitud. Cada acción es
una entrada y cada guardado deja una revisión.

- **Pro:** el historial no se escribe: lo escribe WordPress, con autor y
  fecha, y no tiene tope.
- **Pro:** dos altas a la vez son dos entradas.
- **Pro:** el plan no se carga al leer la solicitud.
- **Contra:** es la opción 2 de la ADR-0041, que se rechazó para las personas:
  un tipo de contenido más que guardar por `map_meta_cap`, REST y escritorio,
  y miles de entradas en `wp_posts`. Se contesta abajo.

## Decisión

### Por qué aquí sí, y en la ADR-0041 no

La ADR-0041 descartó un tipo de contenido por persona con cuatro razones. Con
las acciones, tres no valen y la cuarta se paga:

| Razón de la ADR-0041 | En las acciones |
|---|---|
| El DNI de cada persona repartido en `wp_postmeta` | Una acción no lleva datos de personas: sus campos son preguntas sin el tipo «Archivo» |
| Hasta 200 entradas por solicitud, para una lista de pocos kilobytes | La lista de personas cabe en una meta; un plan de trescientas acciones, no |
| La revisión y la exportación pasan de leer una meta a una consulta | El plan tiene pantalla propia; la tabla de solicitudes no lo lee |
| Un tipo más que guardar | Se paga: se registra sin ninguna puerta y se deniega todo lo demás |

Y hay una razón que entonces no existía: el historial de personas cabía en
`prc_log`; el de un plan, no.

### El tipo de contenido

`PostType/PlanItemPostType` registra `prc_plan_item` sin pantalla de
escritorio, sin REST, sin URL, sin búsqueda y sin `query_var`, con un
`capability_type` propio que **ningún rol tiene**. Soporta `title` y
`revisions`, y nada más. `post_parent` es la solicitud.

Lo que guarda va en **una sola meta**, `prc_plan_row`, con tres cosas: el
grupo, las respuestas y si se quitó. Se registra con `revisions_enabled`, que
copia la meta a cada revisión (`register_meta()`, argumento añadido en
WordPress 6.4, `wp-includes/meta.php`). El título de la entrada es la primera
respuesta con texto, para que la lista tenga cómo llamarla.

`wp_prc_plan_item_revisions_to_keep` devuelve `-1`: se guardan todas. Ese
filtro se aplica después de `WP_POST_REVISIONS` y de `wp_revisions_to_keep`
(`wp-includes/revision.php`), así que el historial no depende de cuántas
revisiones guarde el sitio de destino, ni de que las tenga apagadas. Lo
comprueba `test_history_does_not_depend_on_the_revisions_of_the_site`
(`tests/unit/test-plan-items.php`).

### Qué pide el procedimiento

`prc_plan_spec`, en el procedimiento: si pide plan y los campos de cada
acción. Los campos son preguntas (`Domain/ProcedureQuestions`, ADR-0019) sin
el tipo «Archivo», con su propio contador de claves. Se editan en una pestaña
nueva del taller, «Plan de trabajo», con el mismo editor de «Campos
adicionales» y sus mismas reglas (ADR-0051): de un campo que alguna acción
contestó no se cambia el tipo ni se quita.

Un duplicado del procedimiento se lleva el plan
(`Domain/ProcedureCopy::policy()`): es lo que se quiere al preparar el curso
siguiente.

**Los grupos son los de «Participantes».** Si el procedimiento los tiene,
cada acción va en uno. Es un acoplamiento a propósito: en los procedimientos
que piden plan, las acciones se reparten por las mismas líneas que las
personas, y dos listas de grupos que mantener iguales a mano es peor.

### Quién y cuándo

Lo decide `ProcedureAccess`, y pasa por `map_meta_cap`:

- **Escribe** (`prc_edit_plan`, `can_edit_plan()`) cualquier cuenta del centro
  de la solicitud, con la solicitud presentada y no excluida, y el
  procedimiento publicado y no histórico.
- **Lee** (`can_view_plan()`) el centro y quien revisa el procedimiento. Quien
  revisa no escribe: el plan es del centro.
- Sobre una entrada `prc_plan_item`, `edit_post` y `delete_post` se deniegan
  **a todos**, administración incluida; `read_post` se resuelve con
  `can_view_plan()` sobre su solicitud. La única que escribe es
  `PublicFront/Plan`, que pregunta antes por `prc_edit_plan`.

Todavía no hay ventana de fechas propia: se escribe mientras el procedimiento
no sea histórico. La ventana, la memoria final y «presentar el plan» son de
un PR posterior.

### Escribir, y dos cuentas a la vez

Tres operaciones sobre **una** acción: añadir, cambiar y quitar. Cambiar y
quitar llevan la huella de la fila tal como se pintó
(`Domain/PlanSpec::fingerprint()`); si no coincide con la guardada, no se
escribe y se avisa, igual que en la lista de personas.

Comprobar la huella y escribir **no es atómico**. Si dos guardados de la
misma acción pasan la comprobación a la vez, gana el último. La diferencia
con la opción 1 es que el otro no se pierde: queda como revisión, con su
autor. El código lo deja marcado con su salida (un `UPDATE` condicionado a
`post_modified_gmt`) por si se mide que ocurre.

Un plan tiene un máximo de 300 acciones (`PlanSpec::MAX_ITEMS`), el mayor
de los medidos.

### Quitar no es la papelera

Quitar una acción es marcarla (`removed`) dentro de la meta revisada. La
entrada sigue publicada y deja de salir en la lista.

No se usa la papelera del núcleo por dos razones: `wp_scheduled_delete()` la
vacía sola a los `EMPTY_TRASH_DAYS` días, treinta por defecto
(`wp-includes/functions.php`), y con ella se irían la acción y su historial;
y enviar a la papelera no deja revisión, así que no quedaría dicho quién la
quitó. La ADR-0007 pide que borrar sea reversible y no definitivo; esto lo
cumple sin depender de un plazo que fija el sitio de destino.

Al borrar para siempre una solicitud —que solo hace administración
(ADR-0044)— sus acciones y sus revisiones se borran con ella
(`Plan::on_delete()`).

### El historial

`Plan::history()` recorre las revisiones de una acción y dice de cada una
quién, cuándo y qué: la primera es el alta; de las demás, qué campos cambian
respecto de la anterior, o que se quitó. Se pinta debajo del formulario de la
acción que se edita.

No se anota en `prc_log` ni pasa por `ApplicationHistory`: son historiales de
cosas distintas, y el de la solicitud tiene tope. `Plan` emite
`prc_plan_changed` después de escribir, para lo que venga (avisos, consulta).

### La pantalla

Página propia, `plan-de-trabajo` (`[prc_plan]`, `PublicFront/PlanForm`), a la
que se llega desde «Solicitudes de mi centro». No va dentro de la solicitud
porque un plan son decenas de acciones y se rellena con el plazo de solicitud
ya cerrado.

La pantalla es la lista de acciones y **un** formulario: el de añadir o, al
pulsar «Editar», el de esa acción. Es uno solo para reutilizar los controles
de las preguntas de la solicitud, cuyos `id` salen de la clave del campo.

## Consecuencias

### Positivas

- El historial no es código del aplicativo, y no tiene tope.
- Dos cuentas que añaden a la vez no se pisan.
- Leer una solicitud no trae su plan.
- El editor de campos del taller y los controles de la solicitud se
  reutilizan: el plan no trae tipos de pregunta ni validación propios.

### Negativas

- **Un tercer tipo de contenido**, con lo que eso obliga a vigilar: cualquier
  plugin que recorra tipos de contenido lo encuentra. Se registra cerrado y
  sus capacidades se deniegan, pero es una puerta más que comprobar en cada
  cambio del guardián.
- **Volumen en `wp_posts`.** Un procedimiento grande son unas veinte mil
  entradas más sus revisiones, varias por acción. No está medido en el
  aplicativo nuevo; hay que medirlo con datos inventados antes de abrirlo.
- **Dos cambios simultáneos a la misma acción**: gana el último, y el otro
  solo queda en las revisiones.
- **El panel del taller lee todas las acciones del procedimiento** para saber
  qué campos están contestados. Es una lectura de miles de entradas al abrir
  una pestaña que se usa poco; está marcado en el código.
- **La copia de datos del sitio de destino no conoce este tipo.** Hay que
  añadirlo antes de desplegar algo que lo use.
- **Una acción quitada no se restaura desde ninguna pantalla.** Está guardada,
  pero recuperarla hoy es volver a escribirla.
- **Los grupos dependen de «Participantes»**: quitar allí un grupo con
  acciones no está impedido.
- **Requiere WordPress 6.4** o posterior, por las revisiones de metas.

### Neutras

- Las acciones no se migran de ningún sitio en este PR. El importador es un
  PR aparte.
- Quien coordina sin ser equipo directivo todavía no entra: el acceso por
  lista de personas es el PR siguiente.

## Adenda — 2027-01-02 (#172)

Cuatro cosas que la primera revisión del PR encontró y que cambian lo dicho
arriba.

**Dos guardados a la vez pueden perder uno del historial.** Arriba se dice que
el guardado que pierde «no se pierde: queda como revisión, con su autor». No
está garantizado. WordPress hace la revisión después de escribir, y le copia
la meta que la entrada tiene guardada en ese momento
(`wp_save_revisioned_meta_fields()`, `wp-includes/revision.php`), no la que
escribió esa petición. Si el otro guardado cae entre la escritura y la
revisión, la revisión del primero lleva los datos del segundo, y el segundo
ya no deja la suya porque no encuentra diferencias. Queda una sola línea en
el historial, con los datos de quien ganó a nombre de quien perdió. La
ventana son los milisegundos que separan las dos cosas dentro de una
petición; el remedio sigue siendo el `UPDATE` condicionado, y sigue sin
hacerse.

**Borrar una cuenta ya no se lleva el historial, pero sí el nombre.** Las
revisiones son del tipo `revision`, que el núcleo registra con
`delete_with_user`: `wp_delete_user()` borra las de la cuenta, o las pasa a
nombre de quien herede su contenido. `Plan::on_delete_user()` escucha
`delete_user` —y `remove_user_from_blog`, para un multisitio— y antes deja sin
autor las acciones y las revisiones de esa cuenta. El historial conserva qué
y cuándo, y de quién dice «Una cuenta que ya no existe», igual que el de la
solicitud. Dos contras: es la única consulta directa a la base de datos del
aplicativo, porque el núcleo no busca revisiones por el tipo de su entrada; y
el camino del multisitio no lo ejercita ninguna prueba, que corren en un
sitio único. En un multisitio, además, quitar una cuenta de ese sitio sin
borrarla también le quita el nombre en el historial.

**El historial lo lee quien lee el plan.** Arriba se dice que se pinta debajo
del formulario de la acción que se edita, lo que dejaba sin historial a quien
revisa y, con el plan cerrado, también al centro. Ahora quien no escribe
tiene en cada acción un enlace «Ver el historial». Y la pantalla lista las
acciones quitadas, con cuándo se quitó cada una y quién: antes quedaba
guardado y no se veía en ningún sitio. Restaurarlas sigue sin poderse.

**Quien revisa lee el plan de un procedimiento histórico.** Un histórico ya
no se revisa (`ProcedureAccess::can_review()`), y `can_view_plan()` preguntaba
por eso: el taller seguía enlazando el plan y el enlace llevaba a «no
existe». Leer el plan pide ahora la capacidad de revisar y el ámbito, sin el
cierre. Escribirlo sigue cerrado para todos.

Asistencia de IA: Claude Code, claude-fable-5-2.

## Adenda — 2027-01-02 (#172, lo que quedaba de la revisión)

**Una solicitud retirada sigue protegiendo sus campos.** Arriba se dice que de
un campo que alguna acción ya contestó no se cambia el tipo ni se quita. La
cuenta solo miraba las solicitudes presentadas: al retirar la única que había
contestado un campo, quien gestiona podía quitarlo o cambiarle el tipo, y al
restaurarla (ADR-0044) su plan volvía con respuestas que ya no cuadraban con
nada. `Plan::answers_of_procedure()` cuenta ahora también las retiradas. El
contra: un campo contestado solo por una solicitud retirada que nadie va a
restaurar se queda sin poder quitarse, y el panel lo cuenta entre las que lo
han contestado sin decir que está retirada.

Dos arreglos más de esa revisión, que no cambian ninguna decisión: el panel
«Plan de trabajo» repinta lo que se mandó cuando rechaza un envío, y al
formulario de acceso se va con la solicitud o el procedimiento de la pantalla,
para volver a la misma.

Asistencia de IA: Claude Code, claude-fable-5-2.

## Adenda — 2027-01-02 (#172, segunda revisión)

**El historial de una acción quitada también se lee.** La primera adenda dejó
la lista de acciones quitadas con cuándo se quitó cada una y quién, pero sin
sus revisiones anteriores. Cada línea lleva ahora «Ver el historial», que
enseña el de esa acción entero, a quien escribe el plan y a quien solo lo lee.
Una acción quitada no se edita ni se restaura: mirarla no pinta su formulario.

**Borrar una cuenta desde la administración de la red puede no pasar por
aquí.** La primera adenda dice que el camino del multisitio no lo ejercita
ninguna prueba. Es más que eso. `wpmu_delete_user()`
(`wp-admin/includes/ms.php`) corre en la petición de la administración de la
red: cambia a cada sitio de la cuenta, la quita de él y borra todo lo que
firmaba allí. `Plan::on_delete_user()` solo escucha si el código del
aplicativo está cargado en esa petición, y `switch_to_blog()` no carga el de
otro sitio. Con el aplicativo activo solo en su subsitio, ese borrado no
avisa a nadie y se lleva las acciones y las revisiones de la cuenta.

No tiene arreglo desde el aplicativo, que no está donde ocurre. Y no es solo
del plan: por el mismo camino se van las solicitudes que firmaba esa cuenta,
que son un tipo de contenido propio y no pasan por la papelera. Es una regla
de operación para un destino multisitio: una cuenta que ha usado el
aplicativo se quita desde su sitio, no se borra desde la red, salvo que el
código esté activo para toda la red.

Asistencia de IA: Claude Code, claude-fable-5-2.

## Adenda — 2027-01-02 (repaso de la decisión de usar las revisiones)

Se ha vuelto a mirar si las revisiones de WordPress son la forma más sencilla
de llevar el historial del plan. La decisión se mantiene. Esto es lo que el
repaso ha encontrado y arriba no estaba, o estaba mal.

**La copia de datos sí se lleva las acciones; lo que no se lleva es su
historial.** En «Negativas» se dice que la copia de datos del sitio de destino
no conoce este tipo. No es así: la copia busca los tipos de contenido por el
prefijo del aplicativo y descarga de cada uno la exportación nativa de
WordPress, así que `prc_plan_item` entra solo, con su meta. Lo que no entra
son las revisiones. El núcleo registra el tipo `revision` con `can_export` en
falso (`wp-includes/post.php`), y la exportación de un tipo solo saca las
entradas de ese tipo (`export_wp()`, `wp-admin/includes/export.php`). Está
comprobado en el entorno local: con 7 acciones y 11 revisiones guardadas, la
exportación de `prc_plan_item` trae 7 entradas y ninguna revisión. Restaurar
desde esa copia devolvería cada acción como está, sin quién la cambió: el
historial solo está en la copia de la base de datos del sitio. Se arregla en
la herramienta de copia y no aquí, porque `export_wp()` no tiene un filtro
para añadir entradas.

**Una limpieza de revisiones se lleva el historial.** Para WordPress, las
revisiones del plan son revisiones como las de cualquier página. Una
herramienta que las limpia para aligerar la base de datos —un plugin de
optimización, una orden de WP-CLI— borra también estas, sin aviso y sin que
el aplicativo se entere. `wp_prc_plan_item_revisions_to_keep` protege de los
ajustes del sitio, no de quien borra a propósito. Es una regla de operación:
en el sitio de destino no se limpian revisiones sin excluir las de
`prc_plan_item`. Un historial propio en una meta no tendría este riesgo; es
el precio de no escribirlo.

**Por qué no la pantalla de revisiones de WordPress.** El núcleo trae una que
compara dos revisiones. Aquí no sirve por tres razones: está en el
escritorio, y quien rellena un plan no entra en él; pide `edit_post` sobre la
entrada, que este tipo deniega a todos a propósito; y compara título,
contenido y extracto, así que la fila, que va en una meta, no saldría.
`Plan::history()` son unas veinte líneas que leen esas mismas revisiones y
dicen quién, cuándo y qué campos. Del núcleo queda a mano, si se pide,
enseñar el antes y el después de un campo (`wp_text_diff()`) y devolver una
acción a una versión anterior (`wp_restore_post_revision()`, que restaura
también las metas revisadas).

**Por qué siguen siendo dos historiales.** El de la solicitud (`prc_log`,
ADR-0044) anota hechos con su motivo —se retiró, se pidió subsanar, se dio
una prórroga—, que no son versiones de un contenido. Y una revisión de la
solicitud copiaría en cada guardado sus metas, entre ellas la lista de
personas con su DNI, que es lo que la ADR-0041 quiso evitar. El del plan son
versiones de una fila sin datos de personas, y no caben en un registro con
tope.

Asistencia de IA: Claude Code, claude-fable-5-2.

## Adenda — 2027-01-02 (la copia de datos ya se lleva el historial)

La adenda anterior dejó anotado que la copia de datos no se llevaba el
historial del plan y que el arreglo iba en la herramienta de copia. Está
hecho: desde la versión 0.4.0 del cliente de Code Snippets, la copia guarda
las revisiones de las entradas del aplicativo en un fichero aparte,
`revisions.json`, porque la exportación de WordPress sigue sin sacarlas. De
cada revisión van su entrada, quién la hizo, las fechas, el contenido y todas
sus metas. Los autoguardados se quedan fuera.

Medido en el entorno local, con los mismos datos de la medida anterior: 7
acciones y 11 revisiones guardadas. La copia trae las 7 entradas y las 11
revisiones, todas con su `prc_plan_row`, que es lo que lee `Plan::history()`.

Dos condiciones, las dos del sitio de destino y no de este repositorio:

- El snippet «Copia de datos (solo lectura)» instalado allí tiene que ser el
  de la 0.4.0 o posterior. Con uno anterior la copia se hace igual, sin las
  revisiones, y lo avisa en `omitted`.
- Nada restaura la copia sola. Devolver un historial a un sitio es volver a
  insertar esas revisiones con su meta.

Lo de la limpieza de revisiones no cambia: sigue siendo una regla de
operación.

Asistencia de IA: Claude Code, claude-fable-5-2.
