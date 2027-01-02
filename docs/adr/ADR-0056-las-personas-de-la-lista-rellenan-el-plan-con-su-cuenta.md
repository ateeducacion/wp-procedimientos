---
id: ADR-0056
title: "Las personas de la lista con un papel marcado rellenan el plan de trabajo con su cuenta"
status: Propuesta
date: 2027-01-02
related:
  issues: []
  prs: [173]
  sdds: [SDD-0001]
  adrs: [ADR-0009, ADR-0015, ADR-0016, ADR-0041, ADR-0052, ADR-0053, ADR-0055]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-fable-5-2"
---

# ADR-0056: Las personas de la lista con un papel marcado rellenan el plan de trabajo con su cuenta

## Estado

Propuesta

Amplía el «quién» de la ADR-0055 y matiza la opción 3 de la ADR-0041: no las
sustituye. El aplicativo sigue sin crear cuentas para nadie.

## Contexto

El plan de trabajo de una solicitud (ADR-0055) lo escriben las cuentas del
centro, que son las del equipo directivo: las que llevan su código
(ADR-0016). Pero quien lo rellena de verdad no suele ser la dirección. Son las
personas a las que el centro encarga cada parte, y el centro ya las ha dado de
alta, con su correo y su papel, en la lista de participantes de esa misma
solicitud (ADR-0041).

Dos hechos, medidos sobre un curso completo de un procedimiento de este tipo
(el material de la medición no se versiona):

- **Esas personas cambian durante el curso.** Con el plan ya entregado, del
  orden de una de cada treinta solicitudes sustituye a alguna cada mes.
- **Donde el plan era de la persona y no del centro, el relevo lo rompía.**
  Quien llegaba no veía lo que había hecho quien se iba.

La ADR-0041 descartó dar una cuenta a cada persona de la lista: «quien
participa no entra al aplicativo; crear cuentas es dar acceso».

## Problema

¿Cómo entra a rellenar el plan de su centro una persona que no es del equipo
directivo, sin que nadie tenga que conceder ni retirar permisos cuenta a
cuenta cada vez que el centro la sustituye?

## Factores de decisión

- **El relevo no puede pedir nada a nadie** fuera del centro.
- **Lo mínimo**: esa persona necesita el plan, no la solicitud, ni sus
  documentos, ni la lista con el DNI de sus compañeros.
- **Falla en cerrado**, como los otros tres acotados de `ProcedureAccess`.
- **El aplicativo no crea cuentas ni reparte roles** (ADR-0041, ADR-0015).
- **El repositorio no sabe cómo se entra al sitio** (ADR-0009). De una persona
  con sesión solo puede contar con su cuenta de WordPress.

## Alternativas consideradas

### Opción 1: una capacidad nueva y el código de centro en la cuenta

Como el equipo directivo: un rol con `prc_fill_plan` y el código de centro de
la persona.

- **Pro:** es el patrón de la casa; no depende de ningún dato tecleado.
- **Contra:** alguien tiene que dar el rol cuenta a cuenta, y quitarlo en cada
  relevo; ese alguien es la administración del sitio, no el centro. Y si una
  instalación escribe el código de centro a todo su profesorado, entra todo el
  claustro.

### Opción 2: guardar en la fila de la lista la cuenta de la persona

El centro elige una cuenta al dar de alta a la persona.

- **Contra:** la cuenta puede no existir todavía: hay instalaciones donde se
  crea la primera vez que la persona entra. Y elegirla pide un buscador de
  cuentas para el equipo directivo, que es justo lo que la ADR-0053 cerró.

### Opción 3: un enlace con clave que el centro reparte

- **Contra:** un enlace se reenvía; hay que caducarlo, revocarlo y guardarlo.
  Y el historial diría «alguien con el enlace», no quién.

### Opción 4: el DNI de la cuenta

La lista ya guarda el DNI, que identifica mejor que un correo.

- **Contra:** una cuenta de WordPress no tiene DNI. Sería otra meta de usuario
  con clave configurable, que cada instalación tendría que escribir y que hoy
  ninguna escribe.

### Opción 5: el correo de la cuenta coincide con el de una fila con un papel marcado (elegida)

- **Pro:** el permiso **es** la fila. Lo da y lo retira el centro con lo que
  ya hace, y el relevo es cambiar un correo.
- **Pro:** sin cuentas nuevas, sin roles y sin nada que sincronizar.
- **Contra:** depende de que el correo de una cuenta sea de quien dice ser.
  Abajo, «De qué depende».
- **Contra:** depende de que el centro teclee el correo con el que esa persona
  entra. Si no coincide, no entra, y hasta que alguien lo corrige el plan lo
  rellena el equipo directivo.

## Decisión

### Un papel puede llevar «Rellena el plan de trabajo»

Cada papel de `prc_people_spec` gana `fills_plan`
(`src/Prc/Domain/PeopleSpec.php`). En el panel «Participantes» del taller es
una casilla por papel, al lado de «Exige indicar el grupo»; en el texto que
viaja del panel al dominio, la marca «| plan» detrás del papel, que convive
con «| grupo» en cualquier orden. Un duplicado del procedimiento la conserva
(`Domain/ProcedureCopy::people_spec()` copia cada papel entero).

### Quién entra

`ProcedureAccess::fills_plan( $user_id, $application_id )` dice que sí cuando
se cumple todo esto:

- la solicitud está publicada —una retirada ya no es de nadie—;
- la lista del procedimiento está encendida y tiene algún papel marcado
  (`PeopleSpec::plan_roles()`);
- alguna fila de `prc_people` de **esa** solicitud tiene uno de esos papeles y
  su correo es uno de los de la cuenta.

El correo se compara en minúsculas, que es como la lista lo guarda
(`ApplicationPeople::row()`). Los de la cuenta los da
`ProcedureAccess::account_emails()`: su `user_email` y los que añada el filtro
`prc_account_emails`, para la instalación donde una persona tiene más de una
dirección y el centro teclea la que no es la de la cuenta. Lo que no tiene
forma de correo se cae: una cuenta sin correo no entra en ninguna lista.

**No se pide ninguna capacidad.** Es la única regla de `ProcedureAccess` que
no empieza por una: exigirla devolvería el trabajo de repartirla cuenta a
cuenta, que es lo que se quería evitar. Basta la sesión y la fila.

### Qué abre, y qué no

`fills_plan()` entra en dos reglas y en ninguna más:

- `can_view_plan()`: lee el plan de esa solicitud y su historial.
- `why_not_plan()`, y con ella `can_edit_plan()` y la meta capacidad
  `prc_edit_plan`: lo escribe, con el mismo «cuándo» que el centro
  (`PlanSpec::why_closed()`).

No abre `can_view_application()`: la solicitud, sus respuestas, sus
documentos, su revisión y la lista de personas siguen cerradas para esa
cuenta, y `read_post` sobre la solicitud se le deniega en `map_meta_cap`. La
pantalla del plan enseña el nombre del procedimiento, el del centro y las
acciones; no enseña a nadie de la lista.

Vale lo que diga la lista **en el momento de preguntar**. No se copia a la
cuenta ni se guarda en ningún sitio: al cambiar el correo de la fila, la
persona nueva entra y la anterior deja de entrar en la misma petición.

### Cómo lo encuentra

`Plan::by_list()` busca las solicitudes cuya lista nombra alguno de los
correos de la cuenta y se queda con las que `fills_plan()` acepta. Con alguna,
el menú gana una entrada: «Plan de trabajo», que lleva derecho al plan si solo
hay uno, o «Planes de trabajo», que lleva a la pantalla `plan-de-trabajo` sin
`?solicitud=`, donde están todos. El equipo directivo sigue entrando por
«Solicitudes de mi centro».

### De qué depende: que nadie se ponga un correo que no es suyo

La identidad aquí es el correo de la cuenta, así que la regla vale lo que
valga esa afirmación. Repasadas las puertas del núcleo que lo cambian:

- **El perfil del escritorio** no lo cambia hasta que se confirma desde el
  buzón nuevo (`send_confirmation_on_profile_email()`, enganchada a
  `personal_options_update` en `wp-admin/includes/admin-filters.php`).
- **El alta con registro abierto** manda el enlace para poner la contraseña a
  ese buzón.
- **XML-RPC** (`wp.editProfile`) no toca el correo.
- **La REST sí lo cambiaba sin confirmar nada**: `PUT /wp/v2/users/me` con
  `email` llama a `wp_update_user()` en el acto
  (`WP_REST_Users_Controller::update_item()`). Comprobado antes de cerrarlo:
  una cuenta sin ningún rol del aplicativo recibía un 200. Ahora
  `Access/SiteRest::email()` lo rechaza en `rest_request_before_callbacks`,
  salvo para quien tiene `edit_users`, que ya puede poner cualquier correo
  desde el escritorio (`tests/unit/test-site-rest.php`).

Quedan dos cosas que este repositorio no puede comprobar y que hay que mirar
en cada instalación **antes de marcar un papel**:

- Si se entra con un proveedor de identidad externo, que el correo de la
  cuenta lo afirme el proveedor y no lo escriba la persona.
- Que ningún otro plugin deje cambiar el correo propio sin confirmarlo.

## Consecuencias

### Positivas

- El centro decide quién rellena su plan con la lista que ya gestiona, y el
  relevo no pasa por nadie más.
- Quien rellena ve el plan y nada más. El historial dice qué cuenta tocó cada
  acción (ADR-0055), también cuando son varias personas a la vez.
- Ni cuentas nuevas, ni roles, ni un dato más que mantener en dos sitios.

### Negativas

- **La seguridad de la regla descansa en el correo de la cuenta.** El núcleo
  queda cubierto arriba; un plugin o un inicio de sesión externo que deje a
  una persona elegir su correo la rompe, y este repositorio no lo ve.
- **Es una excepción al patrón de capacidades**: una cuenta sin ninguna
  capacidad del aplicativo puede escribir. Por eso vive en una sola función,
  con nombre, y solo la llaman las dos reglas del plan.
- **Cerrar el correo en la REST cambia algo del sitio entero**, no solo del
  aplicativo: un cliente que lo cambiara por ahí para la propia cuenta deja de
  poder. Desde el perfil se sigue cambiando.
- **Un correo mal tecleado deja fuera a la persona sin decírselo a nadie.**
  Ella ve que no tiene ningún plan; el centro no ve nada. No hay todavía un
  aviso «esta persona no ha entrado nunca».
- **Buscar las solicitudes de una cuenta es un `LIKE` sobre la lista
  serializada**, en cada página que pinta el menú a alguien con sesión. Está
  sin medir con volumen real; el remedio, si pesa, es una meta por correo en
  la solicitud.
- **Apagar la lista de un procedimiento cierra el plan a todas esas
  personas**, aunque sus filas sigan guardadas. Es el lado que falla en
  cerrado; el equipo directivo sigue escribiendo.

### Neutras

- La persona de la lista puede tener además otro papel en el sitio —docente,
  gestión—: la regla no lo mira.
- No se avisa por correo a la persona cuando el centro la da de alta. El aviso
  de cambios en la lista sigue yendo a los contactos del procedimiento
  (ADR-0041).

## Adenda — 2027-01-02 (#173)

Tres cosas que la revisión del PR encontró y que cambian lo dicho arriba.

**La casilla ya no viaja como «| plan» en el texto del papel.** Arriba se dice
que del panel al dominio va una marca «| plan» detrás del rótulo, como la de
«| grupo». Daba un permiso por una coincidencia de texto: un papel que alguien
hubiese llamado «Coordinación | plan» se pintaba con la casilla marcada y, al
guardar el panel sin tocar nada, sus personas pasaban a rellenar el plan. La
casilla va ahora aparte, por el número de la línea del papel
(`PeopleSpec::from_input()`, clave `plan`), y un rótulo es solo un rótulo. «|
grupo» sigue siendo una marca de texto: no da ningún permiso, y así estaba
antes de este PR.

**El cierre del correo en la REST solo mira la cuenta propia.** Comparaba el
correo enviado con el de la cuenta de la ruta, fuese de quien fuese. Con la
cuenta de otra persona, acertar su correo devolvía el rechazo del núcleo y
fallarlo devolvía el del aplicativo: la diferencia decía de quién es una
dirección. El correo de otra cuenta solo lo cambia quien tiene `edit_users`,
y eso ya lo decide el núcleo; `SiteRest::email()` no pregunta por ella.

**Buscar los planes de una cuenta ya no tiene tope.** Se miraban las cien
solicitudes más recientes que nombran el correo y después se comprobaba cuáles
cuentan. Cien listas en las que la persona está con un papel que no rellena el
plan habrían escondido del menú un plan más antiguo que sí rellena. Ahora se
comprueban todas. El contra es el que ya estaba escrito, un poco peor: el
trabajo por página crece con el número de listas en que aparece un correo, y
sigue sin medir.

Asistencia de IA: Claude Code, claude-fable-5-2.

## Adenda — 2027-01-02 (#173, segunda revisión)

La adenda anterior arregló una cosa y abrió otra. Dos correcciones.

**El cierre del correo ya no mira de qué cuenta habla la petición.** La adenda
anterior lo dejó mirando solo la cuenta propia, y la cuenta la leía del número
de la ruta. WordPress no cambia siempre esa: un `id` mandado en el cuerpo o en
la consulta gana al de la ruta (`WP_REST_Request::get_parameter_order()`,
`wp-includes/rest-api/class-wp-rest-request.php`). Una petición a la ruta de
otra cuenta, con el `id` propio y un correo nuevo, pasaba el cierre como «no es
la mía» y WordPress cambiaba el correo propio sin confirmarlo: justo lo que el
cierre existe para impedir. Lo reproduce
`test_an_id_sent_apart_from_the_route_does_not_get_around_the_email_guard`.

La regla es ahora más corta y no depende de cómo resuelva WordPress la cuenta:
quien no tiene `edit_users` solo puede mandar por esas rutas el correo que ya
tiene su cuenta. Tampoco dice de quién es una dirección, porque la respuesta
solo depende de datos que ya conoce quien pregunta. El contra: un correo
distinto mandado a la cuenta de otra persona recibe el rechazo del aplicativo
y no el del núcleo, que habría llegado después.

La guarda de las cuentas de la ADR-0053 (`SiteRest::user()`) tenía la misma
causa y estaba así desde antes de este PR: pedir la ficha de una cuenta que sí
se ve, con el `id` de otra en la consulta, enseñaba la otra. Lee ya la cuenta
que WordPress va a leer.

**Las casillas van por el número de línea del texto tal como llegó.** La
adenda anterior las emparejaba por el número de línea, pero el texto de
papeles se recortaba antes de contar: con la primera fila en blanco —el
primer papel, quitado— cada casilla subía una fila, y «Rellena el plan de
trabajo» acababa en el papel de debajo. El texto de papeles ya no se recorta.
De paso, un papel renombrado en su misma fila conserva su clave también
cuando se quita el primero, que antes pasaba por nuevo.

Asistencia de IA: Claude Code, claude-fable-5-2.
