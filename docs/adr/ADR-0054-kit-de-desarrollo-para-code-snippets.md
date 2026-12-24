---
id: ADR-0054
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

# ADR-0054. El kit de desarrollo prepara los snippets y comprueba su carga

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

## Consecuencias

### Positivas

- `make check-bundles` detecta diferencias entre el código generado y el
  versionado. `make check-provision` comprueba el orden, la opción de
  multisitio y la propagación de los fallos.
- El resumen de CI exige también los artefactos de cobertura y las pruebas de
  navegador. La política de umbrales sigue en `codecov.yml`.

### Negativas

- Para trabajar en local se necesita PHP 8.3 y el kit de `composer.lock`.
- El validador del kit rechaza interpolaciones complejas en cadenas. En
  `CentreCatalogueSync`, `ApplicationQuery` y `Workspace` usamos la forma
  sencilla de interpolar propiedades y variables. Las cuatro consultas
  mantienen los mismos marcadores, argumentos y llamadas a `prepare()`.

### Neutras

- El orden de carga sigue en `src/Prc/load-order.php`. Los recursos de
  `assets/css` y `assets/js` se incluyen en el bundle.
- Los perfiles SPX, la demostración, las capturas y las skills locales siguen
  en este repositorio. El kit distribuye las skills compartidas y sus licencias.

## Adenda — 2026-12-18

Esta adenda recoge los cambios de `64db1965` y `97668746` posteriores a la
propuesta publicada en `8d48d45f`. Se mantiene la decisión de usar el kit solo
en desarrollo. Cambian las comprobaciones y la forma de fijar la versión.

### Referencia del kit y provisión

Hasta que haya una versión compatible, `composer.json:10` fija con
`dev-main#<SHA>` el [commit integrado del kit](https://github.com/ateeducacion/wp-snippet-app-kit/commit/d31c1deb4ebed52a5e88c09f1b371421ce058470e798dbf37f274d201887682b).
Composer avisa de esa referencia al ejecutar `composer validate`. El control
obligatorio pasa de `make check-bundles` a `make check-kit`, que incluye el
anterior y contrasta el lock y la instalación con el workflow y el ZIP de
Playground (`Makefile:5`, `.github/workflows/ci.yml:19-24,50` y
[make/common.mk del kit](https://github.com/ateeducacion/wp-snippet-app-kit/blob/d31c1deb4ebed52a5e88c09f1b371421ce058470e798dbf37f274d201887682b/make/common.mk#L215-L224)).

Los dos blueprints leen `snippet-app.json` al sincronizar y vuelven a leerlo
en otra petición para comprobar los registros antes de preparar los roles
(`blueprint-local.json:22-30` y `blueprint.json:94-110`). El manifiesto
incluye los siete shortcodes de las pantallas (`snippet-app.json:64-72`).
`make check-provision` contrasta la lista con `Shell::SHORTCODES` y verifica
el orden de ambas secuencias (`scripts/check-provision.mjs:236-267`).
La vista previa usa el commit del PR para el manifiesto y los cuatro
directorios (`.github/workflows/playground-preview.yml:28-36`).

### Plugin Check y capturas

En [la CI de la revisión inicial](https://github.com/ateeducacion/wp-procedimientos/actions/runs/49621397747/job/152817390402),
Plugin Check agotó los 256 MiB de PHP. El recuento de avisos de
`6c1abe24:Makefile:264-277` dio la ejecución por buena. En
[la primera prueba del nuevo control](https://github.com/ateeducacion/wp-procedimientos/actions/runs/50235096240/job/154941895107)
el mismo error detuvo el trabajo.

El kit sustituye al envoltorio y al veredicto locales de `64db1965`.
Solo el proceso de WP-CLI que analiza los snippets puede usar hasta
1024 MiB. Se exige que termine bien y que el informe sea válido y esté
libre de errores y avisos (`Makefile:4,60-61` y
[comprobador del kit](https://github.com/ateeducacion/wp-snippet-app-kit/blob/d31c1deb4ebed52a5e88c09f1b371421ce058470e798dbf37f274d201887682b/make/check-plugin.sh#L80-L85)).
El [workflow común](https://github.com/ateeducacion/wp-snippet-app-kit/blob/d31c1deb4ebed52a5e88c09f1b371421ce058470e798dbf37f274d201887682b/.github/workflows/app-ci.yml#L185-L195)
ejecuta `make check-wp-env` tras `make up` y antes de la cobertura.
Las capturas conservan un entorno propio y su informe sigue siendo
obligatorio (`.github/workflows/capturas.yml:42-66` y
`.github/workflows/ci.yml:80-86,143`).

```yaml
ai_assistance:
  tool: "Codex"
  model: "GPT-6"
```

## Adenda — 2026-12-18: nombre temporal para Plugin Check

Composer, el workflow común y el ZIP de Playground pasan al
[commit integrado del kit](https://github.com/ateeducacion/wp-snippet-app-kit/commit/d0bbc6b0cb1f532fc01c765050e65ad9932d7e0e1d57664a3ac95cd19c4dc5ed).
El [cambio de Plugin Check](https://github.com/ateeducacion/wp-snippet-app-kit/pull/85)
añade el prefijo `Snippets - ` al nombre del plugin temporal para admitir
identificadores cortos. Se conserva `prc-procedimientos` en `Makefile:4`.
La [prueba 50324613159](https://github.com/ateeducacion/wp-snippet-app-kit/actions/runs/50324613159)
verificó el archivo y los dos trabajos del consumidor con esa revisión.

```yaml
ai_assistance:
  tool: "Codex"
  model: "GPT-6"
```
