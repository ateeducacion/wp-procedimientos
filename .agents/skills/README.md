# Skills de agentes

Las copias canónicas de las skills viven aquí, y `.claude/skills/` lleva una
**copia** de cada una, no un enlace.

Copia y no enlace por una razón concreta: **en Windows los enlaces simbólicos no
funcionan** salvo que se habiliten a mano —modo desarrollador o privilegio de
creación—, y parte del equipo trabaja ahí. `gh skill` tampoco enlaza: copia. Así
el árbol es el mismo en macOS, Linux y Windows, y quien clone el repositorio ve
las skills sin configurar nada.

## Quién mantiene cada copia

El kit fija nueve skills de terceros con sus licencias y referencias de origen.
Al actualizarlo, ejecuta `make skills-sync` y revisa las dos copias. `make
check-skills` falla si una difiere de la canónica. El proceso de actualización
del kit sustituye al workflow semanal de este repositorio.

`wp-project-triage` se mantiene aquí. Conserva su procedencia en `SKILL.md` y
la licencia GPL-2.0-or-later de WordPress. Al actualizarla desde
[WordPress/agent-skills](https://github.com/WordPress/agent-skills), revisa
el cambio en `.agents/skills/wp-project-triage/` y la licencia antes de
sincronizar. Este índice y las tres skills propias también se editan en
`.agents/skills/` y se copian con `make skills-sync`.

## Añadir una skill propia

```bash
mkdir -p .agents/skills/<nombre>
$EDITOR .agents/skills/<nombre>/SKILL.md
make skills-sync
```

## Las que hay

### Seguridad

| Skill | Léela antes de | Origen |
|---|---|---|
| `wp-plugin-security` | Entrada, salida, nonces, capacidades, formularios, ficheros | [`fernandotellado/ai-skills`](https://github.com/fernandotellado/ai-skills) |
| `github-actions-hardening` | Tocar `.github/workflows/*.yml`: permisos del `GITHUB_TOKEN`, acciones sin fijar, inyección por `pull_request_target` | [`github/awesome-copilot`](https://github.com/github/awesome-copilot) |

Estas dos se leen juntas con la política de permisos de la casa: toda decisión de
«puede o no puede» pasa por `Access/ProcedureAccess`, y esconder algo con
`pre_get_posts` **no es protegerlo** —lo que protege es `map_meta_cap`—.

### WordPress

| Skill | Léela antes de | Origen |
|---|---|---|
| `wp-plugin-development` | Hooks, CPT, admin, shortcodes, capacidades, enqueue — **no** empaquetado | [`WordPress/agent-skills`](https://github.com/WordPress/agent-skills) |
| `wp-performance` | Perfilar consultas, listados y frontal | ídem |
| `wp-wpcli-and-ops` | Escribir o tocar algo de `scripts/`, que corre con `wp eval-file` | ídem |
| `wp-project-triage` | Inspeccionar el repositorio de arriba abajo antes de meterse en algo grande | ídem |
| `blueprint` / `wp-playground` | Editar `blueprint*.json` o usar `make playground` | ídem |

### Pruebas

| Skill | Léela antes de | Origen |
|---|---|---|
| `playwright-cli` | Tocar `tests/browser/` o `make test-browser` | [`microsoft/playwright-cli`](https://github.com/microsoft/playwright-cli) |

### Despliegue

| Skill | Léela antes de | Origen |
|---|---|---|
| `wp-code-snippets` | Leer, comparar o llevar un snippet al sitio de destino con `npm run snippets` | [`erseco/code-snippets-client`](https://github.com/erseco/code-snippets-client) |

### Propias

| Skill | Léela antes de |
|---|---|
| `changelog` | Abrir un bloque de versión en `CHANGELOG.md` y publicar con `make release` |
| `profiler` | Medir el rendimiento con `make profile` y comparar dos ramas con `make profile-compare` |
| `manage-procedures` | Operar el aplicativo desde su interfaz o las API que estén disponibles |

Las skills propias son de la casa: se mantienen aquí y no se actualizan desde
ningún upstream. Describen flujos de este repositorio sin importar instrucciones
ni datos de otros aplicativos.

Recuerda [ADR-0001](../../docs/adr/ADR-0001-repo-entorno-desarrollo-no-plugin.md):
la arquitectura de este repositorio prevalece sobre lo que recomiende una skill
genérica de WordPress. Aquí no se crea un fichero bootstrap de plugin, ni
cabeceras de plugin, ni `readme.txt`, ni hooks de activación, ni se asume que en
producción existan rutas relativas a un plugin.
