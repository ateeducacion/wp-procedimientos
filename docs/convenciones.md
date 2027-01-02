# Convenciones del repositorio

El detalle de las convenciones que resume [AGENTS.md](../AGENTS.md): idiomas, registro de decisiones y CI.
Las demás —permisos, qué no se publica, reglas duras— están enteras allí.

## Idiomas

Qué va en cada idioma. Si algo no está en esta tabla, va en castellano: es lo
que lee una persona.

| Qué | Idioma |
|--|--|
| Identificadores que se llaman: clases, métodos, funciones, nombres de fichero | **inglés** |
| Variables y parámetros locales | **inglés** |
| Slugs, claves de meta y sus valores, roles, opciones y hooks | **inglés** |
| Nombres de test | **inglés** (son funciones) |
| Docblocks (`/** … */`) | **inglés** |
| Comentarios sueltos (`// …`) | **castellano** si explican una regla del dominio o una decisión; inglés si son puramente técnicos |
| Cadenas de la interfaz, etiquetas, mensajes de error y avisos | **castellano** |
| ADR, SDD, requisitos, planes, `CHANGELOG`, `README`, este fichero | **castellano** |
| Mensajes de commit, títulos y descripciones de PR | **castellano** |
| `Makefile`: `help` y comentarios | **castellano** |
| URL de las páginas | **castellano** |

**La raya está entre lo que lee una máquina y lo que lee una persona**: en
inglés los slugs de los tipos de contenido y de las taxonomías, las claves de
meta y sus valores (`prc_review_state`, `admitted`), los roles
(`prc_manager`), las opciones, los hooks y las clases que los reflejan. En
castellano las cadenas, las etiquetas, los rótulos de rol y las URL de las
páginas (`gestion-de-procedimientos`, `mi-centro`), que se comparten y se
teclean.

Los términos de `prc_area` y `prc_course` son **datos**, no identificadores:
sus nombres van en castellano y sus slugs, como los escriba quien los cree.

**Por qué los comentarios del dominio van en castellano:** quien los lee
—persona o agente— tiene que enlazarlos con el requisito y con la cadena que
sale en pantalla, y ambos están en castellano. Los docblocks no: describen la
API, sus etiquetas ya son inglesas y las revisa WPCS.

## Política ADR/SDD

Toda decisión no trivial de IA se registra en `docs/adr/` o `docs/sdd/` con
`ai_assistance` (tool, model). Plantillas e índices en esos directorios; el ID
es `max(existentes) + 1`, con ceros a la izquierda, y nunca se reutiliza.

Una ADR aceptada **no se reescribe**: se le añade una `## Adenda — AAAA-MM-DD`,
o se crea una ADR nueva con `supersedes` / `superseded_by` y se actualiza
`registro.md`.

La raya está en **publicado**. Mientras una ADR no haya salido del repositorio
—sin commit, sin enlace compartido— no es todavía la dirección de nadie y se
corrige en su propio texto; ahí es donde se consolida y se renumera. En cuanto
hay commit, el identificador y el texto se congelan y toda corrección es adenda
o ADR nueva.

Evidencia antes que preferencia: cada afirmación técnica lleva su fuente
verificable (ruta del repo con línea, documentación oficial, experimento
reproducible, PR o ADR previa). Los contras se escriben con la misma dureza
que los pros.

## Workflows y CI

- **Workflows:** `make check` compila el JavaScript de `github-script`, que va
  dentro de una cadena YAML y que si no nadie mira hasta que el job corre. **No**
  valida las expresiones `${{ … }}`: un `if` que lea un contexto inexistente
  —`secrets`, por ejemplo— es YAML válido, pasa aquí, y GitHub rechaza el fichero
  entero al recibirlo: rojo a los cero segundos y sin un job que abrir. Eso solo
  lo dice GitHub.
