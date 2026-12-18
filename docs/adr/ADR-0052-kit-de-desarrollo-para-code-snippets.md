---
id: ADR-0052
title: "El kit de desarrollo prepara los snippets y comprueba su carga"
status: Propuesta
date: 2026-12-18
related:
  issues: []
  prs: []
  sdds: []
  adrs: [ADR-0001, ADR-0002, ADR-0004, ADR-0027, ADR-0046]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Codex"
  model: "GPT-6"
---

# ADR-0052. El kit de desarrollo prepara los snippets y comprueba su carga

## Estado

Propuesta

## Contexto

En `6c1abe24`, `build/pack-snippet.php` prepara el bundle. Los guiones
`scripts/sync-snippets.php` y `scripts/lib/snippet-sync.php` comparan los
campos gestionados antes de guardar cada snippet (ADR-0027). El guardado
vuelve a ejecutar su código (ADR-0046). La comprobación de ese segundo paso
era un comando aparte en el `Makefile`.

[wp-snippet-app-kit](https://github.com/ateeducacion/wp-snippet-app-kit)
ofrece estas operaciones a través de un manifiesto. WordPress recibe un bundle
y tres snippets independientes, como pide la ADR-0001.

En [la CI de la revisión de partida](https://github.com/ateeducacion/wp-procedimientos/actions/runs/49621397747/job/152817390402),
Plugin Check agotó los 256 MiB de PHP al analizar el bundle. El guion dio
por buena la ejecución porque solo buscaba hallazgos en la salida de texto.
En [la primera prueba del nuevo control](https://github.com/ateeducacion/wp-procedimientos/actions/runs/50235096240/job/154941895107)
el mismo error detuvo el trabajo.

## Problema

¿Cómo compartir las herramientas y conservar el orden de arranque, las
comprobaciones de acceso y la posibilidad de pegar el resultado en Code Snippets?

## Factores de decisión

- Los roles se cargan con prioridad 5 y la aplicación con prioridad 15.
  Bootstrap y SweetAlert se cargan en el frontal con prioridad 20 (`snippets/`).
- `scripts/setup-pages.php` necesita los shortcodes y `scripts/seed-demo.php`
  necesita los tipos de contenido y el vocabulario.
- La CI genera informes de cobertura de PHP y JavaScript, comprueba los permisos
  mediante PHPUnit y prueba la interfaz en Chromium (ADR-0004 y `tests/`).

## Alternativas consideradas

### Mantener las copias

Evita coordinar versiones. Obliga a probar por separado cada cambio en el
empaquetado, la sincronización y la doble ejecución.

### Adoptar el kit como herramienta de desarrollo

Permite retirar esas copias y aprovechar las pruebas de sincronización del
kit. Exige mantener alineados Composer, el workflow común y Playground.

## Decisión

Instalamos el kit en `require-dev` y declaramos en `snippet-app.json` el
bundle, los registros esperados y la secuencia de provisión. `make
sync-snippets` comprueba la carga en otra ejecución de WordPress. Las pruebas
de `tests/unit/test-bundle.php` siguen verificando el resultado generado.

El vocabulario, los permisos, los plazos, los adjuntos, los formularios y las
pruebas de esos comportamientos siguen en el aplicativo. La publicación de
la galería lee únicamente el índice y las imágenes de la ejecución que tomó
las capturas. Su código procede de la rama principal y se ejecuta en otra
máquina alojada por GitHub (`.github/workflows/capturas-publicar.yml`).

Los dos blueprints consultan el manifiesto antes de sincronizar y vuelven
a leerlo en otra petición para comprobar la carga de WordPress. Esto
incluye los siete shortcodes de `Shell::SHORTCODES`. El kit prepara el
envoltorio temporal de Plugin Check y exige un informe válido sin errores ni
avisos. Solo ese proceso de WP-CLI usa hasta 1024 MiB. El workflow común
ejecuta `make check-wp-env` tras `make up` y antes de iniciar la cobertura.
Las capturas tienen un entorno independiente.

## Consecuencias

### Positivas

- `make check-kit` comprueba el bundle y las referencias de Composer, la
  CI y Playground. `make check-provision` comprueba el orden de los pasos
  de Make y Playground, el multisitio y la propagación de los fallos.
- El resumen de CI exige también los artefactos de cobertura y las pruebas de
  navegador. La política de umbrales sigue en `codecov.yml`.

### Negativas

- Para trabajar en local se necesita PHP 8.3 y el kit de `composer.lock`.
- Hasta que se publique una versión compatible, se fija temporalmente un
  commit ya integrado con `dev-main#<SHA>`. Composer avisa de este uso.
- El validador del kit rechaza interpolaciones complejas en cadenas. En
  `CentreCatalogueSync`, `ApplicationQuery` y `Workspace` usamos la forma
  sencilla de interpolar propiedades y variables. Las cuatro consultas
  mantienen los mismos marcadores, argumentos y llamadas a `prepare()`.

### Neutras

- El orden de carga sigue en `src/Prc/load-order.php`. Los recursos de
  `assets/css` y `assets/js` se incluyen en el bundle.
- Los perfiles SPX, la demostración, las capturas y las skills locales siguen
  en este repositorio. El kit distribuye las skills compartidas y sus licencias.
