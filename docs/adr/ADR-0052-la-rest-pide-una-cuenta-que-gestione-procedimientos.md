---
id: ADR-0052
title: "Lo público lo enseña la web, y la REST pide una cuenta que gestione procedimientos"
status: Propuesta
date: 2026-12-24
related:
  issues: []
  prs: []
  sdds: []
  adrs: [ADR-0011, ADR-0018, ADR-0025]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-6"
---

# ADR-0052: Lo público lo enseña la web, y la REST pide una cuenta que gestione procedimientos

## Estado

Propuesta

## Contexto

`prc_procedure` se registra con `show_in_rest`, y con eso funciona el editor de
bloques. WordPress da entonces por `/wp-json/wp/v2/prc_procedure`, a cualquiera
y sin sesión, todo lo que esté en estado `publish`: no pregunta por `read_post`
(`WP_REST_Posts_Controller::check_read_permission()`).

La ficha publicada es pública también en la web, y ni las metas ni las
solicitudes salían por ahí
([ADR-0018](ADR-0018-la-solicitud-es-un-contenido-del-procedimiento.md)). Pero
es una segunda puerta sin sesión que no usa nadie: nada del aplicativo lee esas
rutas desde las páginas públicas.

## Problema

¿Cómo se deja la web a la vista de cualquiera y la REST solo para quien trabaja
con procedimientos, sin romper el editor de bloques?

## Alternativas consideradas

1. **Dejarlo como está.** Lo publicado ya se ve en la web. Pero la REST da más
   que la web y no pregunta a nadie: es una segunda puerta que hay que vigilar.
2. **`show_in_rest` a `false`.** Es lo más corto, y quita las rutas del todo.
   También quita el editor de bloques, que las usa, y cierra el paso a quien
   gestiona y quiera leer o corregir datos por REST con su sesión.
3. **Exigir sesión en toda la REST del sitio.** Decidiría por el resto del
   sitio, que no es de este aplicativo.
4. **Un filtro sobre las rutas del aplicativo** que pida la capacidad de
   gestionar procedimientos. Las páginas no pasan por él.

## Decisión

La cuarta. `ProcedureAccess::guard_rest_routes()` escucha
`rest_request_before_callbacks` y, en toda ruta que empiece por
`/wp/v2/prc_`, exige `edit_prc_procedures`: sin sesión responde 401, y con una
cuenta que no la tenga, 403. Vale para los tipos de contenido y para las
taxonomías, para leer y para escribir. Detrás siguen los acotados que ya había:
este no abre nada, solo cierra antes.

El filtro corre también con las peticiones agrupadas de `/batch/v1` (comprobado
con WordPress 7.2). La ruta se compara sin distinguir mayúsculas, que es como la
empareja WordPress.

## Consecuencias

**A favor**

- La web decide qué se enseña, y no hay otro camino para quien no ha entrado.
- Un tipo o una taxonomía `prc_` que se añada mañana queda cerrado sin tocar nada.

**En contra**

- Una web de fuera que quisiera leer procedimientos por la REST ya no puede. Hoy no
  hay ninguna. Si aparece, se le hace una ruta propia con lo justo.
- La regla es por tipo de trabajo y no por ámbito: quien gestiona procedimientos
  sigue leyendo por aquí lo publicado de otros ámbitos, como hasta ahora.
- La búsqueda de la REST (`/wp/v2/search`) sigue dando el título y el enlace
  de los procedimientos publicados, que son los de sus fichas.
