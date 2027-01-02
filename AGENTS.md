# AGENTS.md — Procedimientos: instrucciones para agentes

Este es el **fichero de instrucciones canónico** para todos los agentes de
código (GitHub Copilot, Claude Code, Gemini Code Assist, Codex, Aider y otros)
que trabajen en este repositorio. Los demás ficheros de agentes (`CLAUDE.md`)
apuntan aquí.

---

## Qué es este proyecto (y qué NO es)

**Procedimientos** es el repositorio de trabajo de un aplicativo que gestiona
convocatorias —proyectos, programas, redes, concursos— a las que un centro
educativo se inscribe a través de su equipo directivo. En producción se activa
con **Code Snippets** y **WPFront User Role Editor** —este, para ver los roles y
suplantar a alguien al probar; los roles y sus capacidades salen del código—;
dónde, lo dice el `.env` y **no el repositorio**
([ADR-0009](docs/adr/ADR-0009-el-repositorio-se-publica-sin-nada-de-nadie.md)).
El dominio son tres CPT —`prc_procedure`, `prc_application` y `prc_plan_item`,
las acciones del plan de trabajo de una solicitud— y dos taxonomías
—`prc_area`, `prc_course`—. El diseño entero está en la
[SDD-0001](docs/sdd/SDD-0001-arquitectura-del-aplicativo-de-procedimientos.md):
los nombres de ficheros, clases, metas, capacidades, estados, slugs y
shortcodes son los que dice ahí.

- **NO es un plugin de WordPress** instalable en producción. No crees fichero
  principal de plugin, ni `readme.txt`, ni `register_activation_hook()`, ni
  uses `plugin_dir_path()` / `plugin_dir_url()` / `plugins_url()`. Ese
  WordPress no admite despliegue de ficheros: solo pegar código en Code
  Snippets. Todo lo demás sale de ahí.
- Fuente de verdad:
  - `src/Prc/` → código del aplicativo (**editar aquí**);
  - `make bundle` → genera `snippets/prc-procedimientos-app.bundle.php`;
  - `snippets/*.php` → `make sync-snippets` los lleva al entorno local;
    `npm run snippets` (el cliente `@erseco/code-snippets-client`) los lleva al
    sitio de destino, con las credenciales del `.env`;
  - `npm run backup` → copia los datos del sitio de destino en
    `.local/backups/`, **antes de cada despliegue**. Solo lee. Guarda las
    convocatorias, las solicitudes, las acciones del plan de trabajo, los
    ajustes y los datos de usuario del aplicativo; no los ficheros subidos ni
    el **historial del plan**, que son revisiones y la exportación de WordPress
    no las saca (ADR-0055, adenda). El sitio necesita una vez el snippet
    «Copia de datos (solo lectura)», que viene en el paquete del cliente.
- El repo se monta en el contenedor en `wp-content/prc-dev`.
- `.local/` es material de investigación del sistema anterior, con datos
  personales: **no se versiona y no se toca**.

### Lo que sustituye, en una línea cada cosa

Hace falta saberlo para no reinventar los errores de la casa:

| Hoy en producción | Aquí |
|---|---|
| Una convocatoria es una entrada de un formulario de más de cien campos que, por una acción del gestor de formularios, crea una página del constructor de páginas | CPT `prc_procedure`: la página pública es su `single`, pintado entero por `PublicFront/ProcedureView` |
| El estado es un desplegable de siete valores que alguien tiene que acordarse de cambiar, cruzado a mano con la fecha límite para pintar ocho iconos | `Domain/ProcedureState` lo **deriva de las fechas** y de los enlaces; no es un término ni un campo |
| El ámbito es un árbol de términos filtrado por una meta de usuario con dos fragmentos distintos, uno en servidor y otro en navegador | `prc_area` jerárquica en el contenido y la opción de usuario `prc_area`, por sitio, en la persona (ADR-0032); lo decide un único guardián, `Access/ProcedureAccess` |
| La solicitud de un centro es una entrada de otro formulario con la clave «convocatoria · centro» escrita en un campo de texto | CPT `prc_application` con `post_parent` = el procedimiento, **una por centro** (`Applications::find()` antes de crear) |
| El centro de la persona es una meta de usuario que escribe un fragmento al iniciar sesión | `Access/CentreScope` lee la meta cuya clave devuelve `prc_centre_code_meta_key`; sin código válido, fail-closed |
| Las opciones que pide la convocatoria: cuatro pares título/indicaciones, un subformulario y, si no basta, un formulario clonado | Núcleo fijo (`Domain/ApplicationInput`) más hasta cuarenta preguntas en `prc_questions` (`Domain/ProcedureQuestions`) |
| La resolución y los listados son PDF subidos al gestor de formularios | Tres metas con una URL cada una, y una copia privada del PDF para quien gestiona (ADR-0048) |
| El catálogo de centros es un formulario más | El filtro `prc_centres`; en local lo contesta el mu-plugin con centros inventados |
| A qué centros se dirige una convocatoria lo dice su texto, y la titularidad del catálogo no se mira | `prc_ownership`, `prc_centre_types`, `prc_islands` y `prc_allowed_centres`, que decide `ProcedureAccess`; la titularidad se deriva del tipo (ADR-0042) |
| Darse de baja, borrar una inscripción por error, inscribir a un centro que no llegó o «déjenle unos días más» se piden por correo y se hacen a mano en el gestor de formularios, sin rastro | Retirar (papelera), restaurar, la prórroga `prc_late_until` y presentar en nombre de un centro, con su historial en `prc_log` (`Access/ApplicationActions`, ADR-0044) |
| El plan de trabajo que un centro admitido rellena durante el curso se lleva en otra herramienta, con otra cuenta y sin saber quién cambió qué | CPT `prc_plan_item`, hijo de la solicitud: una entrada por acción, con los campos que diga el procedimiento (`prc_plan_spec`) y las revisiones de WordPress como historial (`PublicFront/Plan`, ADR-0055) |
| Quien acompaña a los centros de una zona sigue sus solicitudes en una hoja de consulta que alguien monta a mano por procedimiento | La pantalla `consulta-de-solicitudes` (`PublicFront/Observe`): capacidad `prc_view_applications`, zonas en la meta `prc_zone` y lo que se enseña lo decide el procedimiento (`prc_observable`…); sin DNI ni nota, nunca (ADR-0043) |

**Las solicitudes y los documentos ya presentados no se migran en la fase 1**
(ADR-0024). **No se lee nada del gestor de formularios anterior** ni se añade
dependencia de él.

---

## Mapa del repositorio

| Ruta | Contenido |
|------|-----------|
| `src/Prc/` | Aplicativo (fuente; `make bundle`) |
| `src/Prc/load-order.php` | Orden de carga: lista única, la usan bootstrap y el bundler |
| `src/Prc/bootstrap.php` | Define `PRC_SRC_DIR`, recorre la lista y llama `App::boot()` |
| `snippet-app.json` | Manifiesto del kit con bundle, carga de WordPress, orden de provisión y montaje |
| `snippets/` | Snippets sueltos + bundle generado; sync a Code Snippets |
| `scripts/` | Aprovisionamiento (`wp eval-file` / Playground) |
| `vendor/bin/snippet-app` | CLI del kit de desarrollo para empaquetar y sincronizar con Code Snippets |
| `scripts/mu-plugins/` | mu-plugin solo de desarrollo |
| `tests/` | PHPUnit sobre un WordPress vivo (`tests/unit/`), Vitest sobre los guiones (`tests/js/`) y la confirmación en un navegador (`tests/browser/`) |
| `docs/convenciones.md` | Idiomas, ADR y CI |
| `docs/adr/`, `docs/sdd/` | ADR y SDD |
| `.agents/skills/` | Skills de agentes (`.claude/skills/` lleva una copia) |
| `CHANGELOG.md` | Versión y cambios; `make bundle` lee de ahí el `@version` |
| `.env.dist` | Plantilla de configuración de despliegue (copiar a `.env`); la lee `npm run snippets` |
| `blueprint.json` / `blueprint-local.json` | Playground remoto / local |
| `.wp-env.json` / `Makefile` | Docker / comandos |
| `.local/` | Investigación del sistema anterior. **Ignorado. No lo abras ni lo cites en un commit** |

### Anatomía de `src/Prc/`

Todo son `final class` con métodos `static`. Sin contenedor de inyección, sin
interfaces, sin factorías, sin capa de servicios: es lo que permite
concatenarlo en un fichero. Los módulos `View/*` solo pintan: reciben un array
y devuelven HTML escapado.

```
src/Prc/
├── load-order.php                          Lista única y ordenada
├── bootstrap.php                           PRC_SRC_DIR + require de la lista + App::boot()
├── Meta/ProcedureMetaKeys.php              Claves de meta y listas cerradas (estados, audiencias, titularidad)
├── Meta/ApplicationMetaKeys.php            Claves de meta, cargos y estados de revisión
├── Domain/DateRange.php                    Rangos de fechas (del aplicativo de eventos)
├── Domain/ProcedureState.php               Estado derivado de las fechas. Puro
├── Domain/QuestionPoints.php               Puntos de «varias opciones» y puntuación. Puro
├── Domain/QuestionGrid.php                 Filas de una rejilla, con su clave. Puro
├── Domain/ProcedureQuestions.php           Preguntas y validación de respuestas. Puro
├── Domain/QuestionChanges.php              Subir, bajar y qué cambios de preguntas se rechazan. Puro
├── Domain/ProcedureInput.php               Valida el alta/edición del procedimiento. Puro
├── Domain/ApplicationInput.php             Valida la solicitud. Puro
├── Domain/PeopleSpec.php                   Lo que pide el procedimiento de la lista de personas y su ventana. Puro
├── Domain/PlanSpec.php                     Lo que pide el procedimiento del plan de trabajo, y la validación, la huella y el nombre de una acción. Puro
├── Domain/ProcedureCopy.php                Qué se lleva un duplicado: cada meta clasificada, claves renumeradas. Puro
├── Domain/ApplicationPeople.php            Valida cada persona de la lista; huella de la fila. Puro
├── Domain/ApplicationFilter.php            El filtro de la tabla de solicitudes por GET, su página y la búsqueda. Puro
├── Domain/ApplicationCompleteness.php      Si a una solicitud le faltan personas o entregas vencidas, y por qué. Puro
├── Domain/SignedReceipt.php               Huella del justificante y qué tiene que llevar el PDF firmado. Puro (ADR-0049)
├── Domain/CentreEligibility.php            Qué centros admite un procedimiento: titularidad, tipo, isla, lista. Puro
├── Domain/CentreCatalog.php                Filtro prc_centres, find/search; titularidad derivada del tipo y zona
├── Access/CentreScope.php                  De qué centro es la persona y con qué códigos solicita (fail-closed)
├── Access/ObserverScope.php                Zonas de quien consulta, sus centros del catálogo y lo que nunca se enseña
├── Access/ProcedureAccess.php              Único guardián: caps, ámbito, centro, zona, map_meta_cap, pre_get_posts
├── Access/SiteRest.php                     Lo del aplicativo que no cuentan las rutas REST del sitio: cuentas, oEmbed y búsqueda (ADR-0053); y que nadie se cambie el correo por ellas (ADR-0056)
├── Access/ApplicationActions.php           Retirar, restaurar, prórroga y en nombre de un centro: las reglas que resuelve map_meta_cap (ADR-0044)
├── Access/ProcedureDeletion.php           Quién borra un procedimiento y cuándo: borrador sin solicitudes; delete_post en map_meta_cap (ADR-0007)
├── Meta/ProcedureMetaRegistration.php      register_post_meta con tipo, sanitize y auth_callback
├── Meta/ApplicationMetaRegistration.php    Ídem para la solicitud
├── Meta/MetaSwap.php                       Escribe una meta solo si sigue como se leyó (comparar y cambiar)
├── PostType/ProcedurePostType.php          CPT prc_procedure
├── PostType/ApplicationPostType.php        CPT prc_application
├── PostType/PlanItemPostType.php           CPT prc_plan_item y su meta revisada, sin ninguna puerta del núcleo (ADR-0055)
├── Taxonomy/ProcedureTaxonomies.php        prc_area (jerárquica), prc_course
├── PublicFront/Assets.php                  Bootstrap 5, iconos y SweetAlert2 desde CDN con SRI
├── PublicFront/ExitSignal.php              Salida limpia tras pintar una pantalla
├── PublicFront/Shell.php                   SLUGS, SHORTCODES y el marco de cada pantalla
├── PublicFront/EditLock.php                Bloqueo de edición de WordPress
├── PublicFront/View/PanelParts.php         Piezas comunes de los paneles
├── PublicFront/CentreColumns.php           Isla, municipio, tipo, titularidad y zona del catálogo para la tabla y el CSV
├── PublicFront/Applications.php            Crear/editar/buscar solicitudes, revisión, CSV
├── PublicFront/ApplicationFiles.php        Documentos privados de una solicitud: política, almacén y descarga (ADR-0028)
├── PublicFront/LinkCopies.php              Copia privada del PDF de cada enlace (sección «Enlaces» de «Datos») y su descarga (ADR-0048)
├── PublicFront/ProcedurePoster.php         El cartel desde «Datos»: sube la imagen a medios sin upload_files y la deja como destacada
├── PublicFront/ApplicationLog.php          Historial de la solicitud: quién, cuándo y qué (ADR-0041)
├── PublicFront/ApplicationOperations.php   Lo que escriben retirar, restaurar, la prórroga, la nota interna y en nombre de un centro
├── PublicFront/ApplicationHistory.php      Qué se anota en el historial, escuchando las acciones, y cómo se lee (ADR-0044)
├── PublicFront/People.php                  La lista de personas: alta, cambio y baja de fila en fila, relee al escribir (ADR-0041)
├── PublicFront/Plan.php                    Las acciones del plan de trabajo: añadir, cambiar y quitar de una en una, y su historial leído de las revisiones (ADR-0055)
├── PublicFront/PeopleExport.php            Las columnas y filas que la lista de personas añade a la exportación
├── PublicFront/ApplicationExport.php       Exportar a medida: columnas, una fila por persona y fichero de alta de usuarios (ADR-0039)
├── PublicFront/ApplicationQuery.php        Las solicitudes de la tabla: censo, contadores, filtro y página, sin leer todas las metas
├── PublicFront/PeopleSpecPanel.php         El panel «Participantes» del taller y la lista en la revisión
├── PublicFront/PlanPanel.php               El panel «Plan de trabajo» del taller: si se pide plan y los campos de cada acción
├── PublicFront/ApplicationsPanel.php       El panel «Solicitudes»: modelo de la tabla, revisión en bloque y qué se exporta
├── PublicFront/ApplicationActionsPanel.php Retirar, restaurar, prórroga y en nombre de un centro desde el panel; su modelo
├── PublicFront/View/HomeView.php           Pinta la portada
├── PublicFront/Home.php                    [prc_home]
├── PublicFront/HelpContent.php             El texto de la ayuda: dos guías y las preguntas frecuentes, como datos
├── PublicFront/View/HelpView.php           Pinta la ayuda
├── PublicFront/Help.php                    [prc_help] y Help::url() para enlazar a un apartado (ADR-0045)
├── PublicFront/View/ProcedureChrome.php    Pinta la ficha pública
├── PublicFront/ProcedureView.php           El single de prc_procedure
├── PublicFront/DraftNotice.php             El aviso de un procedimiento sin publicar, en vez del 404 (ADR-0047)
├── PublicFront/View/WorkspaceView.php      Pinta «Mis procedimientos»
├── PublicFront/Workspace.php               [prc_workspace]
├── PublicFront/View/ExportDialogView.php   Pinta el diálogo de exportar
├── PublicFront/View/ApplicationActionsView.php Pinta retirar, «Retiradas», la prórroga, la nota interna y el historial
├── PublicFront/View/ApplicationsPanelView.php Pinta la tabla de solicitudes: contadores, filtros, páginas y bloque
├── PublicFront/View/AdvancedPanelView.php  Pinta «Avanzado»: qué centros pueden solicitar, la consulta y el código
├── PublicFront/View/ProcedureEditorView.php Pinta el taller y sus paneles
├── PublicFront/ProcedureEditor.php         [prc_editor]
├── PublicFront/AdvancedPanel.php           «Avanzado»: qué secciones ve cada cual, guardar qué centros solicitan y adónde van las pestañas de antes
├── PublicFront/ProcedureDuplicate.php      Duplicar un procedimiento: el borrador nuevo y su aviso
├── PublicFront/ProcedureDelete.php         Borrar un borrador desde el taller: la palabra BORRAR y la papelera
├── PublicFront/View/MeasuredQuestionView.php Pinta las preguntas de número, fecha y rejilla
├── PublicFront/View/PeopleView.php         Pinta la lista de personas: la del centro, la de la revisión y el panel del taller
├── PublicFront/View/PlanView.php           Pinta el plan de trabajo: la pantalla del centro y el panel del taller
├── PublicFront/PrivacyNotice.php           El aviso de protección de datos: ajuste o filtro, y su saneado
├── PublicFront/View/ApplyFormView.php      Pinta la solicitud
├── PublicFront/ApplyForm.php               [prc_apply]
├── PublicFront/WithdrawForm.php            Retirar la propia solicitud desde su pantalla (ADR-0044)
├── PublicFront/ReceiptSignature.php       Firma del justificante: la subida o lo de AutoFirma, el almacén y la descarga; quién, en ProcedureAccess (ADR-0049)
├── PublicFront/View/ReceiptSignatureView.php Pinta la sección de la firma en la solicitud
├── PublicFront/PeopleForm.php              La sección «Participantes» de la solicitud y su POST
├── PublicFront/PlanForm.php                [prc_plan]: la pantalla del plan de trabajo de una solicitud y su POST; sin solicitud, los planes que la cuenta rellena por la lista
├── PublicFront/View/MyCentreView.php       Pinta «Mi centro»
├── PublicFront/MyCentre.php                [prc_mine]
├── PublicFront/ObserveSettings.php         El panel «Consulta» del taller: qué enseña la consulta (ADR-0043)
├── PublicFront/View/ObserveView.php        Pinta la consulta y el panel «Consulta»
├── PublicFront/Observe.php                 [prc_observe]: la consulta de solo lectura por zona y su CSV
├── Notifications/Messages.php              Asunto y cuerpo de cada correo, en texto plano. Puro
├── Notifications/Mailer.php                La única salida de correo; escucha las acciones de las pantallas
├── Admin/ProcedureAdmin.php                Columnas, filtro por ámbito y acotado del listado
├── Admin/Settings.php                      Ajustes y diagnóstico (capacidad prc_manage_app)
└── App.php                                 Idempotente. Registra CPT, taxonomías y el register() de cada módulo
```

Ni una capa más. Si crees que hace falta otra, escribe la ADR primero.

---

## Qué comando ejecutar

| Situación | Comando |
|-----------|---------|
| Primera vez | `make install && make up` |
| Cambio en `src/Prc/` | `make bundle && make sync-snippets` (+ `make lint` / `make test`) |
| Cambio en un snippet suelto | `make sync-snippets` |
| Comprobar el último contenido sincronizado, con wp-env arrancado | `make check-snippets` (los snippets sobreviven al guardado de Code Snippets) |
| Un test concreto | `make test FILE=tests/unit/test-procedure-access.php` o `make test FILTER=nombre_del_metodo` |
| Cambio en `assets/js/` | `make test-js` (Vitest y jsdom, sin wp-env; cobertura en `artifacts/coverage-js/`) |
| Cambio en una confirmación o en `assets/js/prc-app.js` | `make test-browser` (los tres escalones: SweetAlert2, `confirm()` y sin JavaScript) |
| Ver la cobertura | `make coverage` (reinicia wp-env con Xdebug) |
| Medir el rendimiento o comparar dos ramas | `make profile` y `make profile-compare A=main B=mi-rama` (SPX; skill `profiler`) |
| Entorno raro | `make clean` |
| Empezar de cero | `make destroy && make up` |
| Probar sin Docker | `make playground` |
| Antes de commit/PR | `make check` |
| Comprobar el código como lo revisaría WordPress.org | `make check-plugin` (errores **y avisos**) |
| Ver cómo queda todo después de un cambio | `make capturas` — la CI guarda el informe en el artefacto del PR |
| Publicar una versión | `make release` (tras cerrar el bloque del CHANGELOG) |
| Llevar un snippet al sitio de destino | `npm run backup` y después `npm run snippets -- …`, siguiendo la skill `wp-code-snippets`: `list` → `pull` → `diff` con la versión desplegada, sacada con `git show <revisión>:snippets/…`. La revisión es la etiqueta del `@version` que lleva el bundle del sitio o, si no coincide, la que se encuentre con `git log -- snippets/…`. Si el código del sitio no es igual al de ninguna, **parar y preguntar**: alguien lo ha editado allí. Si coincide, `diff` con la nueva → `push --dry-run` → `push --yes` solo con aprobación expresa → comprobar `active`, `code_error` y que la web responde |

Sitio local: <http://localhost:8698> (`admin` / `password`). Tests en el 8699.

---

## Cuando quien te dirige no viene de desarrollo

Parte del equipo trabaja en este repositorio **a través de un agente**, sin
experiencia previa en desarrollo. Para esa persona está
[`docs/desarrollo-para-empezar.md`](docs/desarrollo-para-empezar.md): instalación
en macOS y en Windows, `git pull` antes de empezar, `make install` / `make up`,
el ciclo rama → `make check` → `gh pr create` → **revisión de otra persona**, y
qué mirar cuando algo falla.

Si es tu caso, dos consecuencias para ti:

- **Explica en castellano llano qué has tocado y por qué**, y qué tiene que ver
  en pantalla para comprobarlo. Un resumen que solo entiende quien ya sabe no
  sirve de nada.
- **No propongas ni ejecutes nada que se salte la revisión**: ni `push` a
  `main`, ni fusionar el PR, ni desactivar una comprobación para que `make
  check` pase. Si `make check` está en rojo, se arregla; no se rodea.

---

## Añadir código al aplicativo

**¿Clase o función suelta?** Dominio de procedimientos → `src/Prc/` (acaba
inlineado en el bundle). Helpers que otros snippets puedan usar por su cuenta →
un `snippets/*.php` propio con su cabecero `Snippet Name: PRC — …`. El bundle
llama a los sueltos con `function_exists()`: si el snippet no está desplegado,
degrada en silencio, no peta. Los roles son el caso canónico:
`snippets/roles-and-profiles.php` **no entra en el bundle**.

**Fichero nuevo en `src/Prc/`** → añádelo a `src/Prc/load-order.php`, después
de todo lo que extienda o implemente. Es la única lista; `make bundle` falla si
un fichero de `src/Prc/` no está en ella. Sin esa guarda, el fichero
simplemente no llegaría a producción, en silencio.

**El primer fichero del load-order** tiene que abrir con `namespace`: ahí es
donde el bundler inyecta la guarda `PRC_BUNDLE_LOADED`, que evita que el
segundo `eval()` de Code Snippets muera con «Cannot redeclare class». Es una
constante y no un `class_exists()` a propósito: PHP resuelve pronto las clases
sin padre y `App` ya existiría en la primera pasada.

**El bundle sale sin comentarios**: el empaquetador se los quita con el
analizador léxico de PHP —no con expresiones regulares— para que el snippet sea
más pequeño y manejable en el editor de Code Snippets. Los comentarios se leen
en `src/Prc/`, que es donde están enteros. La **cabecera no se toca**: de ella
salen el nombre, el ámbito y la prioridad del snippet, y el `@version` que mira
`make release`.

**Al bundle solo lo miran sus propios tests** (`tests/unit/test-bundle.php`):
`tests/bootstrap.php` carga los módulos de `src/Prc/` y se salta `*.bundle.php`.
Por eso `make bundle` hace `php -l` del resultado — un `declare(strict_types=1)`
es legal por fichero y **fatal** al concatenar. Por eso también está prohibido.

**Permisos**: toda decisión de «puede o no puede» pasa por
`Access/ProcedureAccess`. Esconder algo en el listado con `pre_get_posts` **no
es protegerlo**: quedan abiertos el enlace directo a `post.php?post=N`, la
edición rápida, la REST API y las acciones en bloque. La capa que protege es
`map_meta_cap`. Se hacen las dos, en ese orden de importancia. Y son tres
acotados, los tres fail-closed: por **ámbito** (la opción de usuario
`prc_area`, por sitio, de quien gestiona), por **centro**
(`Access/CentreScope`, para quien solicita) y por **zona**
(`Access/ObserverScope`, para quien consulta: solo lee, nunca escribe;
ADR-0043).

**Verlo funcionando:** `make bundle && make sync-snippets` y recarga
<http://localhost:8698/gestion-de-procedimientos/>.

---

## Convenciones

- **Idiomas:** ver [más abajo](#idiomas); en corto, identificadores en
  **inglés** y todo lo que lee una persona en **castellano**.
- **Prefijo:** `prc_` / `PRC_`; namespace `Prc`; snippets `PRC — …`.
- **Estilo:** WPCS (`wp-coding-standards/wpcs`, `<rule ref="WordPress">`),
  tabuladores, Yoda conditions, escape de salida. `make lint` / `make fix`.
  Cubre `src/`, `snippets/`, `scripts/` y `tests/`.
- **`declare(strict_types=1)` está prohibido** (ver arriba).
- **Aplicativo:** editar solo `src/Prc/`; no editar a mano
  `snippets/*.bundle.php` (regenerar con `make bundle`).
- **Librerías de terceros:** en producción desde **jsDelivr con SRI**
  (`cdn.jsdelivr.net/npm/<paquete>@<versión>/…`, con `integrity` y
  `crossorigin`); en desarrollo y en los tests desde **`node_modules`**, que el
  mu-plugin reescribe. Van en `package.json` con la versión **exacta**, y esa
  versión es la misma en los tres sitios: `package.json`, la URL y el `$ver` del
  encolado. **Nunca se inlinean en el bundle.** El CDN **no** es un problema en
  este proyecto: es el camino
  ([ADR-0006](docs/adr/ADR-0006-librerias-de-terceros-desde-cdn-con-sri.md)).
- **Scripts de `scripts/`:** idempotentes, **sin `WP_CLI`** (corren también
  bajo Playground), raíz con `dirname( __DIR__ )`, y lanzan `RuntimeException`
  cuando algo falla, para que `make provision` se caiga en vez de seguir a
  medias.
- **Listas cerradas en código, no en taxonomía:** los estados, las audiencias
  (`schools`, `teachers`) y la titularidad (`public`, `private`) viven en
  `Meta/ProcedureMetaKeys.php`; los cargos y los estados de revisión
  (`submitted`, `amend`, `admitted`, `excluded`) en
  `Meta/ApplicationMetaKeys.php`, y los ocho tipos de pregunta —`text`,
  `single`, `multiple`, `yesno`, `file`, `number`, `date`, `grid`— en
  `Domain/ProcedureQuestions.php`
  ([ADR-0040](docs/adr/ADR-0040-numero-fecha-rejilla-y-puntos-amplian-las-preguntas.md)).
  Solo el ámbito y el curso son taxonomías
  ([ADR-0012](docs/adr/ADR-0012-una-taxonomia-por-dimension.md)).
- **Una meta nueva del procedimiento dice si se duplica.** Al añadirla a
  `Meta/ProcedureMetaKeys.php` y a su registro, se clasifica en
  `Domain/ProcedureCopy::policy()`: se copia, se transforma o nunca. Si no,
  `tests/unit/test-procedure-copy.php` se pone en rojo.
- **Toda escritura va por POST** con nonce y comprobación de capacidad, patrón
  «POST → redirect → GET» con el aviso en la URL (`?aviso=`). Borrar es enviar
  a la papelera (ADR-0007).
- **Workflows, CI y protección de `main`:** lee [docs/convenciones.md](docs/convenciones.md#workflows-y-ci)
  antes de tocar `.github/workflows/`. `main` solo recibe PR con el CI en verde.

### Idiomas

**Lo que lee una máquina, en inglés; lo que lee una persona, en castellano.** En inglés: clases, métodos,
variables, ficheros, slugs, claves de meta y sus valores, roles, opciones, hooks, tests y docblocks. En
castellano: la interfaz, los mensajes, las URL de las páginas, la documentación, los commits y los PR, y
los comentarios que explican una regla del dominio. La tabla completa está en
[docs/convenciones.md](docs/convenciones.md#idiomas).

---

## Política ADR/SDD

Toda decisión no trivial de IA se registra en `docs/adr/` o `docs/sdd/` con `ai_assistance` (tool, model)
y una fuente verificable para cada afirmación técnica. El ID es `max(existentes) + 1` y nunca se reutiliza.
Una ADR con commit **no se reescribe**: adenda, o ADR nueva con `supersedes` / `superseded_by` y
`registro.md` al día. El detalle está en [docs/convenciones.md](docs/convenciones.md#política-adrsdd).

---

## Este repositorio se publica en abierto

Va a ser **software libre**, así que **nada de lo que se versiona puede decir
de quién es el despliegue, dónde está, qué infraestructura usa ni cómo era por
dentro el sistema que se sustituye**
([ADR-0009](docs/adr/ADR-0009-el-repositorio-se-publica-sin-nada-de-nadie.md)).

Lo que **no** se escribe en `src/`, `docs/`, `scripts/`, `tests/`, `README.md`
ni en este fichero:

| Qué | Dónde va |
|---|---|
| URL de analítica, de avisos de cookies o de servicios de una organización, y sus identificadores | Configuración: el filtro `prc_chrome`, vacío por defecto |
| El nombre, el escudo, el rótulo o los enlaces legales de una organización | Lo mismo |
| El nombre de la red, del sitio o del subsitio de destino | El `.env`, que no se sube. `.env.dist` los trae **vacíos** |
| Cómo era la instalación anterior por dentro: sus formularios, vistas, campos, fragmentos de código y sus números | `.local/`, que está en el `.gitignore` |
| El nombre de las metas de usuario del sitio de destino (la del código de centro, la del ámbito) | El filtro `prc_centre_code_meta_key` y la configuración de cada instalación; aquí solo `prc_area` y `prc_centre_code` |
| El catálogo de centros real, o cualquier centro real | El filtro `prc_centres`; en local, centros **inventados** |
| Cuánta gente hay, en qué ámbitos y con qué rol | `.local/`, o se escribe la decisión con la cifra redondeada y sin nombres |
| El nombre de otro repositorio del equipo, sus rutas, sus opciones o sus prefijos | `.local/`. **Son privados**: citarlos publica código de otro |
| Rutas absolutas de un portátil | En ningún sitio |

**La razón de una decisión se queda; el dato que la sostenía puede irse.** Se
puede escribir por qué se eligió algo sin publicar el inventario de una
instalación ajena. Vale igual para el argumento de autoridad: «se hace así en
tal repositorio» no es una razón, es una cita —**y además privada**—; lo que
convence es el motivo, escrito entero aquí. Cuando una ADR se apoye en una
medición, se dice que está medida y se deja el material en `.local/`.

**Se comprueba**, no se confía: `make check-public` recorre lo que git
versionaría y falla con el motivo escrito. Las reglas genéricas están en
`scripts/check-public.mjs`; las que nombran lo que no puede salir, en
`.check-public-rules`, que no se versiona, y en CI en el secret
`PRC_PUBLIC_RULES`. Una regla nueva va a las dos:
`gh secret set PRC_PUBLIC_RULES < .check-public-rules`.

---

## Reglas duras

- **No convertir el repo en plugin de producción.** Ni cabecera, ni
  `readme.txt`, ni hooks de activación, ni rutas de plugin.
- **Código del aplicativo en `src/Prc/`** → bundle → Code Snippets. No dejar
  cambios solo en el admin de Snippets.
- **Nada de `declare(strict_types=1)`.**
- **No tocar nada del WordPress de producción.** Este repositorio es de solo
  escritura hacia dentro: lo que se escribe, se escribe aquí.
- **No versionar ni citar `.local/`**: son datos personales reales y el mapa
  del sistema anterior.
- **Nada de ninguna organización concreta en lo que se versiona** (ADR-0009):
  ni marca, ni infraestructura, ni destino de despliegue, ni catálogo de
  centros real. `make check-public`.
- `prc_application` **sí** se registra: una solicitud es un contenido que
  cuelga de su procedimiento, una por centro (ADR-0018). El centro **no** es
  un tipo de contenido ni una taxonomía: es un código en una meta de la
  persona y una entrada del catálogo que contesta un filtro (ADR-0016,
  ADR-0017).
- El estado **no se guarda**: se deriva (ADR-0013). Lo único que se escribe es
  `prc_archived`, y solo desarchiva administración (ADR-0023).
- **Un documento aportado en una solicitud NO es un adjunto de WordPress**
  (ADR-0028): no se llama a `wp_insert_attachment()`, `media_handle_upload()`
  ni `media_handle_sideload()`, no se guardan IDs de adjunto y **no se
  instalan filtros** para esconder la biblioteca de medios, la REST de medios
  ni las páginas de adjunto. Vive en `PublicFront/ApplicationFiles`, con
  nombre físico opaco y descarga autorizada por `ProcedureAccess`. El
  contenido público del sitio sigue por el camino normal de WordPress.
- **Las personas de una solicitud son una meta de la solicitud, no un tipo
  de contenido** (ADR-0041): `prc_people`, escrita de fila en fila por
  `PublicFront/People`, que escribe con `Meta/MetaSwap` (solo si nadie
  escribió entremedias) y rechaza un cambio sobre una fila que cambió desde
  que se pintó. Sin lista escrita, ni historial ni aviso. Quién y cuándo, siempre
  `ProcedureAccess::can_edit_people()`. Tocarla no devuelve la solicitud a
  «presentada», y el DNI no va nunca en un correo.
- **Un centro que no está en el catálogo no crea solicitud en un
  procedimiento acotado** (ADR-0042): con titularidad, tipos o islas, el
  código tiene que estar en el catálogo; con la lista cerrada sola, basta estar
  en ella (sin distinguir mayúsculas); sin acotados, solicita igual; con el
  catálogo entero vacío, la titularidad no cierra. La elegibilidad se mira al
  crear: la solicitud ya presentada se sigue editando. Todo en
  `ProcedureAccess`. El catálogo se construye una vez por petición
  (`CentreCatalog::flush()` lo vacía). La
  titularidad se deriva del tipo (`prc_private_centre_types`, vacío por
  defecto); la zona es el código de otro centro del catálogo, `zone` en el
  código —su rótulo, del filtro `prc_zone_label`— y nunca el nombre que le dé
  una instalación. Isla, tipo y zona se leen del catálogo al pintar
  (`PublicFront/CentreColumns::attributes()`); la solicitud solo guarda código y
  nombre.
- **Ser de un centro no es solicitar por él** (ADR-0037, adenda): el código
  de centro lo tiene toda cuenta a la que el sitio se lo escriba, docentes
  incluidos. Lo que una cuenta puede hacer como su centro —presentar, leer y
  editar su solicitud— se pregunta siempre con `CentreScope::code_for()` o
  `codes_for()`, que a una cuenta con `prc_apply_as_teacher` no le dan
  ninguno; lo que hace quien revisa, también en nombre de un centro, va por
  su permiso de revisión. `CentreScope::belongs_to()` solo dice de qué centro
  es, para la cabecera y el diagnóstico de los ajustes, y **no decide ningún
  permiso**.
- **La consulta por zona solo lee** (ADR-0043): `prc_view_applications` da
  `read_post` sobre las solicitudes de los centros de sus zonas en un
  procedimiento publicado con `prc_observable`, y nada más; ni editar, ni
  borrar, ni el taller. Lo decide `ProcedureAccess::can_observe()` y
  `can_observe_application()`; los centros de cada zona se leen del catálogo
  al decidir, no se copian. **La consulta solo enseña columnas de una lista
  cerrada** (`ObserverScope::ALLOWED_COLUMNS`, más las preguntas): ni el DNI
  o NIE ni la nota de revisión están, y una columna nueva de la exportación
  no entra hasta añadirla a mano. Lo mismo vale para su CSV, sus documentos
  y el aviso de personas a la zona. Un
  procedimiento que no admite consulta responde igual que uno que no existe.
  Ni el nombre con que una instalación llama a la zona ni a quien consulta se
  escriben aquí: «zona» y «consulta».
- **Una acción del plan de trabajo es una entrada `prc_plan_item`, y solo la
  escribe `PublicFront/Plan`** (ADR-0055). El tipo no tiene escritorio, REST,
  URL ni búsqueda, y sobre sus entradas `edit_post` y `delete_post` se
  deniegan a todos en `map_meta_cap`: quién y cuándo, siempre
  `ProcedureAccess::can_edit_plan()` —las cuentas del centro de la solicitud—
  y `can_view_plan()`. **El historial son las revisiones de WordPress**: no se
  anota en `prc_log` ni se escribe otro. Quitar una acción es marcarla en su
  meta revisada (`removed`), nunca `wp_trash_post()`: la papelera del núcleo
  se vacía sola y no deja revisión. Sus campos son preguntas sin «Archivo», y
  no llevan datos de personas.
- **La lista de personas da un solo permiso, y solo sobre el plan**
  (ADR-0056): la cuenta cuyo correo está en una fila con un papel marcado
  «Rellena el plan de trabajo» lee y escribe el plan de esa solicitud, sin
  ninguna capacidad. Lo decide `ProcedureAccess::fills_plan()`, que solo
  llaman `can_view_plan()` y `why_not_plan()`: **no se añade a
  `can_view_application()` ni a ninguna otra regla**, y nada más se abre por
  estar en la lista. Vale lo que diga la lista al preguntar; no se copia a la
  cuenta. La regla descansa en que nadie se pone un correo que no es suyo:
  por eso `Access/SiteRest::email()` cierra el cambio de correo por la REST, y
  no se quita.
- **Una solicitud se retira, no se borra** (ADR-0044): quien solicita la
  envía a la papelera en plazo o en su prórroga; quien revisa, con motivo. Se
  restaura desde «Retiradas» si el centro no tiene otra. Ningún borrado
  definitivo desde el aplicativo, y la revisión en bloque no retira. Las
  reglas, en `Access/ApplicationActions`, resueltas en `map_meta_cap`.
- **El historial escucha acciones** (ADR-0044): una operación nueva sobre una
  solicitud emite su acción después de escribir y `ApplicationHistory` la
  anota; ninguna pantalla llama a `ApplicationLog::add()` por su cuenta. Solo
  lo ve quien revisa. **La nota interna** (`prc_internal_note`) no sale nunca
  hacia quien solicita ni hacia quien consulta, ni en un correo, y no entra en
  `ObserverScope::ALLOWED_COLUMNS`.
- El mu-plugin de `scripts/mu-plugins/` es solo desarrollo.
- Diffs pequeños y enfocados. No inventar ficheros que nadie ha pedido.

---

## Definición de hecho

1. `make lint` sin errores.
2. `make test` sin fallos, y `make check-plugin` sin errores de Plugin Check.
3. `make bundle` genera un bundle que pasa `php -l`, y `make check-snippets`
   pasa con el entorno arrancado.
4. `make up` / provisión OK (<http://localhost:8698>, `admin` / `password`).
5. Docs actualizadas si aplica; ADR/SDD con `ai_assistance` si hubo decisión.

---

## Referencia de herramientas

- `make help` lista los objetivos del aplicativo y los del kit instalado
  con Composer (PHP 8.3 como mínimo). La referencia es el `Makefile` y su
  `include` de `vendor/ateeducacion/wp-snippet-app-kit/make/common.mk`.
- Para cambiar de versión del kit, coordina Composer, el workflow reutilizable
  y Playground según [el README](README.md#kit-y-comprobaciones-del-pr).
  Ejecuta `make check-kit` y revisa los cambios del bundle y las dos copias de las skills.
- wp-env: **Code Snippets + WPFront User Role Editor + SQL Buddy**
  (ningún gestor de formularios). Puertos `8698` / `8699`.
- `.wp-env.json` fija `WP_MEMORY_LIMIT` en `256M`. Guardar el bundle en Code
  Snippets lo valida troceándolo entero, y eso solo ya pide unos 50 MB: con
  128 MB, `make sync-snippets` se queda sin memoria al actualizarlo. **El sitio
  de destino necesita el mismo margen**; compruébalo antes de un `push`.
- El destino en producción **puede ser un subsitio de un multisitio**, a
  diferencia del entorno local, que es un sitio único. Cualquier cosa que
  construya el nombre de una tabla o invoque `wp eval-file` sin `--url=` merece
  una mirada antes de darla por buena.

---

## Skills (`.agents/skills/`)

Viven en:

- `.agents/skills/` — GitHub Copilot, Codex, Cursor y el resto de agentes que
  comparten esa ruta
- `.claude/skills/` — Claude Code

El kit proporciona nueve skills de terceros con sus licencias. Aquí se
mantienen `wp-project-triage`, el índice y las propias en `.agents/skills/`.
Ejecuta `make skills-sync` al actualizarlas y `make check-skills` para verificar
las dos copias. Se usan copias para que funcionen también en Windows.
Consulta [el índice de procedencia](.agents/skills/README.md).

| Para | Skills |
|---|---|
| Seguridad | `wp-plugin-security`, `github-actions-hardening` |
| WordPress | `wp-plugin-development`, `wp-performance`, `wp-wpcli-and-ops`, `wp-project-triage`, `wp-playground`, `blueprint` |
| Pruebas | `playwright-cli` |
| Despliegue | `wp-code-snippets` |
| Propias | `changelog`, `profiler` y `manage-procedures` |

Mantén las de terceros con su procedencia y licencia. Las que vienen del kit
se actualizan con él. No las reformatees ni ejecutes `gh skill update --all`
en este repositorio.

### Compatibilidad de skills

Las skills genéricas de WordPress orientan la implementación, pero este
repositorio **no es un plugin distribuible**. La arquitectura del repositorio
siempre prevalece sobre las recomendaciones de una skill:

- No crear un fichero bootstrap de plugin ni cabeceras de plugin ni
  `readme.txt`.
- El código del aplicativo pertenece a `src/Prc/`.
- Los artefactos de producción son Code Snippets generados con `make bundle`.
- No introducir hooks de activación/desactivación de plugin.
- No asumir rutas o URL relativas a un plugin (`plugin_dir_path()`,
  `plugin_dir_url()`, `plugins_url()`, `register_activation_hook()`).

`wp-plugin-development` se usa para **patrones de desarrollo WordPress**
(hooks, CPT, admin, shortcodes, capabilities, enqueue), no para packaging ni
estructura de plugin.
