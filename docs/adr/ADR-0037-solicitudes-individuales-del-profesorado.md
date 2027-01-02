---
id: ADR-0037
title: "Las solicitudes del profesorado son individuales y usan su cuenta"
status: Propuesta
date: 2026-11-07
related:
  issues: []
  prs: [47]
  sdds: [SDD-0001]
  adrs: [ADR-0015, ADR-0018, ADR-0019, ADR-0028]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Codex"
  model: "GPT-6"
---

# ADR-0037: Las solicitudes del profesorado son individuales y usan su cuenta

## Estado

Propuesta

## Contexto

El modelo ya distingue procedimientos para centros y para profesorado mediante
`prc_audience`, pero el flujo de solicitud se había reservado para centros.
El tipo de contenido `prc_application`, las preguntas configurables, los
compromisos y el almacén privado de documentos ya cubren las piezas comunes.

## Problema

¿Cómo permitir que una persona docente solicite por sí misma sin pedirle datos
de centro ni permitir que elija o suplante a otra persona?

## Factores de decisión

- La persona solicitante debe identificarse por una cuenta autenticada.
- Una cuenta solo debe consultar y editar sus propias solicitudes individuales.
- Las solicitudes de centro existentes deben seguir leyéndose como tales.
- La capacidad de docente no debe permitir solicitar procedimientos para
  centros.
- Preguntas, revisión y documentos deben reutilizar el flujo existente.

## Alternativas consideradas

### Un tipo de contenido distinto para solicitudes docentes

Separaría los dos flujos en el escritorio, pero duplicaría revisión, preguntas,
documentos, listados y permisos.

### Reutilizar `prc_application` con tipo de solicitante

Mantiene las herramientas comunes. La identidad individual queda en
`post_author`; no se guarda una copia del nombre o correo de la cuenta.

## Decisión

Reutilizaremos `prc_application`. Las solicitudes individuales guardan el tipo
`teacher`, el autor como identidad, respuestas y documentos privados. Solo
quien tenga `prc_apply` y `prc_apply_as_teacher` podrá solicitarlas, y solo en
procedimientos publicados con audiencia `teachers`. Cada persona tendrá una
solicitud por procedimiento. El formulario no mostrará código de centro, cargo
ni coordinación. La pantalla «Mis solicitudes» mostrará las solicitudes del
autor. Las solicitudes antiguas sin tipo se interpretan como solicitudes de
centro.

## Consecuencias

### Positivas

- Docentes y centros pueden usar el mismo esquema de preguntas, revisión y
  archivos privados.
- La identidad docente no depende de datos escritos en el formulario.
- El control de acceso sigue comprobando capacidades y propiedad.

### Negativas

- El rol docente necesita asignarse a las cuentas autorizadas por cada
  instalación.
- Este cambio no migra solicitudes ni certificaciones existentes.

### Neutras

- La administración y las personas gestoras mantienen la revisión por ámbito.
- Los perfiles de ejemplo incluyen una cuenta y una solicitud docente.

## Adenda — 2027-01-02: una cuenta docente tiene centro y no solicita por él

Asistencia de IA: Claude Code, `claude-fable-5-2`.

Uno de los factores de esta decisión era que «la capacidad de docente no debe
permitir solicitar procedimientos para centros». Solo se cumplía mientras la
cuenta docente no tuviera código de centro.

El rol docente lleva también `prc_apply`, que es lo que piden las pantallas de
solicitud, y el acotado por centro solo miraba el código
(`Access/CentreScope`). El código lo tiene toda cuenta a la que el sitio se lo
escriba (ADR-0016), no solo la dirección. Así que una cuenta docente con
código de centro presentaba la solicitud de su centro, la leía y la editaba.
Está reproducido: antes de este cambio, en
`test_a_teacher_with_a_school_does_not_apply_for_it`
(`tests/unit/test-procedure-access.php`), `CentreScope::codes_for()` devolvía
el código y `ProcedureAccess::can_apply()` decía que sí. En los datos de
demostración no se veía porque la cuenta docente no tenía centro, y por eso
mismo la cabecera la presentaba como «Equipo directivo · Sin centro asignado».

### Qué cambia

`CentreScope` contesta dos preguntas, que antes eran una:

- **De qué centro es la persona**: `belongs_to()`. Solo lo dice; lo usa la
  cabecera.
- **Con qué códigos solicita**: `code_for()`, `group_code_for()` y
  `codes_for()`. Para una cuenta con `prc_apply_as_teacher`, ninguno.

Es un solo sitio: todo lo que decide por centro —`can_apply()`, de quién es
una solicitud, la ficha, la portada, «Mis solicitudes»— ya leía de ahí. A una
cuenta docente le contesta el motivo que ya estaba escrito: «Este
procedimiento lo presenta la dirección del centro, no cada docente».

La cabecera dice «Docente» y el centro. Sin centro no dice «Sin centro
asignado»: una cuenta docente no lo necesita para solicitar.

### Alternativas

- **Quitar `prc_apply` del rol docente** y abrir el flujo individual solo con
  `prc_apply_as_teacher`. Cada capacidad abriría una cosa y una cuenta podría
  ser dirección y docente a la vez. Obliga a tocar las once comprobaciones de
  `prc_apply` que comparten los dos flujos y a retirar una capacidad de un rol,
  que el snippet de roles no hace nunca. No se hace ahora; es la salida si
  llega el caso de abajo.
- **Comprobarlo en cada regla del guardián.** Las mismas líneas en siete
  sitios, y la siguiente regla que lea el código se lo saltaría.

### Lo que cuesta

- **Una cuenta es docente o dirección, no las dos.** Con las dos capacidades
  manda la docente: no solicita por el centro. Las pantallas ya lo trataban
  así (`MyCentre::model()` le enseña sus solicitudes individuales); el
  guardián, no. Si una dirección tiene que solicitar también a título
  personal, hace falta la primera alternativa.
- En un multisitio el superadministrador tiene todas las capacidades, también
  esta: tampoco solicita por un centro. Es lo que ya dice el snippet de roles
  de la administración.
