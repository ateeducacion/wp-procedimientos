---
id: REGISTRO-ADR
title: "Índice de estados de las ADR"
status: Aceptada
date: 2026-09-15
related:
  issues: []
  prs: []
  adrs: [ADR-0001, ADR-0002, ADR-0003, ADR-0004, ADR-0005, ADR-0006, ADR-0007, ADR-0008, ADR-0009, ADR-0010, ADR-0011, ADR-0012, ADR-0013, ADR-0014, ADR-0015, ADR-0016, ADR-0017, ADR-0018, ADR-0019, ADR-0020, ADR-0021, ADR-0022, ADR-0023, ADR-0024, ADR-0025, ADR-0026, ADR-0027, ADR-0028, ADR-0029, ADR-0030, ADR-0031, ADR-0032, ADR-0033, ADR-0034, ADR-0035, ADR-0036, ADR-0037, ADR-0038, ADR-0039, ADR-0040, ADR-0041, ADR-0042, ADR-0043, ADR-0044, ADR-0045, ADR-0046, ADR-0047, ADR-0048, ADR-0049, ADR-0050, ADR-0051, ADR-0052, ADR-0053]
  sdds: [SDD-0001]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-fable-5-1"
---

# Índice de ADR

La tabla es el registro único de estados; no se duplican listas por estado.
Ver la [guía](README.md) y la [plantilla](plantilla.md).

Las veinticuatro primeras se redactaron el 2026-09-15, sobre la foto del sistema
anterior tomada ese mismo día —material de investigación que vive en `.local/`
y no se versiona— y sobre el esqueleto del aplicativo de eventos, del que este
repositorio parte ([ADR-0010](ADR-0010-se-parte-del-esqueleto-del-aplicativo-de-eventos.md)).
Están en `Propuesta` porque fijan la arquitectura **antes** de que haya nada
desplegado ni revisado por una persona: el sitio de destino sigue funcionando
exactamente como lo describe ese material. Mientras el repositorio no tenga
historia, se corrigen en su propio texto; después del primer commit, toda
corrección es adenda o ADR nueva.

La ADR-0025 y la ADR-0026 son del 2026-09-16 y salen del calco de la interfaz
del sistema que se sustituye: al reproducir sus pantallas aparecieron dos datos
que el modelo del día anterior no recogía.

La ADR-0027, del 2026-09-19, es un porte a mano de la corrección equivalente
en el aplicativo de eventos —tal y como prevé la
[ADR-0010](ADR-0010-se-parte-del-esqueleto-del-aplicativo-de-eventos.md)—: la
sincronización de snippets deja de guardar los que no han cambiado,
comparando un fingerprint SHA-256 de su estado gestionado en vez de la
versión global del aplicativo.

La ADR-0040 amplía el alcance de la
[ADR-0019](ADR-0019-la-solicitud-es-nucleo-fijo-mas-preguntas.md) sin
sustituirla: la decisión de núcleo fijo más preguntas cerradas sigue en pie, y
la 0040 añade los tipos número, fecha y rejilla, los puntos de «varias
opciones», sube el máximo a cuarenta y bloquea cambiar el tipo de una pregunta
con respuestas. Para saber qué tiene hoy una pregunta se leen las dos.

La ADR-0041 añade a la solicitud una lista de personas que el centro gestiona
con su propia ventana, fuera del núcleo de la
[ADR-0019](ADR-0019-la-solicitud-es-nucleo-fijo-mas-preguntas.md), y matiza la
[ADR-0020](ADR-0020-la-subsanacion-es-un-plazo-y-un-estado.md) y la
[ADR-0023](ADR-0023-el-estado-historico-cierra-la-edicion.md) con una adenda
en cada una: la lista no sigue el plazo de la solicitud, y el histórico la
cierra igual. También lleva adenda la
[ADR-0039](ADR-0039-la-exportacion-a-medida-y-el-fichero-de-usuarios-viven-en-el-aplicativo.md):
la exportación y el fichero de usuarios ganan la lista de personas.

La ADR-0042 corrige un defecto —todo centro sincronizado se leía público— y
cambia una regla: un centro que no está en el catálogo ya no crea solicitud
en un procedimiento acotado por titularidad, tipo o isla. Llevan
adenda la [ADR-0016](ADR-0016-el-centro-de-la-persona-es-una-meta-configurable.md),
la [ADR-0017](ADR-0017-el-catalogo-de-centros-no-se-versiona.md), la
[ADR-0029](ADR-0029-el-catalogo-de-centros-es-externo-y-se-cachea-localmente.md)
y la [ADR-0031](ADR-0031-quien-coordina-una-agrupacion-rural-solicita-por-el-centro-o-por-la-agrupacion.md).

La ADR-0043 añade un tercer acotado, por zona, a los del ámbito
([ADR-0014](ADR-0014-el-ambito-es-un-alcance-no-un-rol.md)) y el centro
([ADR-0016](ADR-0016-el-centro-de-la-persona-es-una-meta-configurable.md)),
y una capacidad de solo lectura a las de la
[ADR-0015](ADR-0015-el-aplicativo-comprueba-capacidades-no-roles.md); las tres
llevan una adenda que remite a ella.

La ADR-0044 desarrolla, para las solicitudes, la auditoría que la
[ADR-0005](ADR-0005-politica-de-edicion-y-auditoria.md) dejó por escribir, y
añade cuatro actuaciones: retirar, restaurar, la prórroga y presentar en
nombre de un centro. Llevan adenda la ADR-0005, la
[ADR-0007](ADR-0007-borrar-es-enviar-a-la-papelera.md) —una solicitud ya se
envía a la papelera desde el aplicativo—, la
[ADR-0018](ADR-0018-la-solicitud-es-un-contenido-del-procedimiento.md), la
[ADR-0020](ADR-0020-la-subsanacion-es-un-plazo-y-un-estado.md) y la
[ADR-0023](ADR-0023-el-estado-historico-cierra-la-edicion.md).

| ID | Título | Estado | Fecha |
|----|--------|--------|-------|
| [ADR-0001](ADR-0001-repo-entorno-desarrollo-no-plugin.md) | El repositorio es un entorno de desarrollo, no un plugin | Propuesta | 2026-09-15 |
| [ADR-0002](ADR-0002-sincronizacion-snippets-eval-file.md) | Sincronización de snippets con `wp eval-file` | Propuesta | 2026-09-15 |
| [ADR-0003](ADR-0003-identificadores-internos-en-ingles.md) | Identificadores internos en inglés, lo que lee una persona en castellano | Propuesta | 2026-09-15 |
| [ADR-0004](ADR-0004-ci-y-politica-de-pruebas.md) | CI y política de pruebas | Propuesta | 2026-09-15 |
| [ADR-0005](ADR-0005-politica-de-edicion-y-auditoria.md) | Política de edición y auditoría | Propuesta | 2026-09-15 |
| [ADR-0006](ADR-0006-librerias-de-terceros-desde-cdn-con-sri.md) | Librerías de terceros desde CDN con SRI | Propuesta | 2026-09-15 |
| [ADR-0007](ADR-0007-borrar-es-enviar-a-la-papelera.md) | Borrar es enviar a la papelera | Propuesta | 2026-09-15 |
| [ADR-0008](ADR-0008-bloqueo-de-edicion-con-el-de-wordpress.md) | Bloqueo de edición con el de WordPress | Propuesta | 2026-09-15 |
| [ADR-0009](ADR-0009-el-repositorio-se-publica-sin-nada-de-nadie.md) | El repositorio se publica sin nada de nadie | Propuesta | 2026-09-15 |
| [ADR-0010](ADR-0010-se-parte-del-esqueleto-del-aplicativo-de-eventos.md) | Se parte del esqueleto del aplicativo de eventos | Propuesta | 2026-09-15 |
| [ADR-0011](ADR-0011-el-procedimiento-es-un-tipo-de-contenido.md) | El procedimiento es un tipo de contenido, no una entrada de formulario más una página | Propuesta | 2026-09-15 |
| [ADR-0012](ADR-0012-una-taxonomia-por-dimension.md) | Una taxonomía por dimensión: ámbito y curso; el estado no es un término | Propuesta | 2026-09-15 |
| [ADR-0013](ADR-0013-el-estado-del-procedimiento-se-deriva-de-las-fechas.md) | El estado del procedimiento se deriva de las fechas | Propuesta | 2026-09-15 |
| [ADR-0014](ADR-0014-el-ambito-es-un-alcance-no-un-rol.md) | El ámbito es un alcance asignado a la persona, no un rol | Propuesta | 2026-09-15 |
| [ADR-0015](ADR-0015-el-aplicativo-comprueba-capacidades-no-roles.md) | El aplicativo comprueba capacidades; los roles del sitio de destino no se nombran | Propuesta | 2026-09-15 |
| [ADR-0016](ADR-0016-el-centro-de-la-persona-es-una-meta-configurable.md) | El centro de la persona es una meta de usuario con clave configurable | Propuesta | 2026-09-15 |
| [ADR-0017](ADR-0017-el-catalogo-de-centros-no-se-versiona.md) | El catálogo de centros no se versiona: lo contesta un filtro | Propuesta | 2026-09-15 |
| [ADR-0018](ADR-0018-la-solicitud-es-un-contenido-del-procedimiento.md) | La solicitud es un contenido que cuelga del procedimiento, una por centro | Propuesta | 2026-09-15 |
| [ADR-0019](ADR-0019-la-solicitud-es-nucleo-fijo-mas-preguntas.md) | La solicitud es un núcleo fijo más preguntas configurables | Propuesta | 2026-09-15 |
| [ADR-0020](ADR-0020-la-subsanacion-es-un-plazo-y-un-estado.md) | La subsanación es un plazo del procedimiento y un estado de la solicitud | Propuesta | 2026-09-15 |
| [ADR-0021](ADR-0021-la-resolucion-y-los-listados-son-enlaces.md) | La resolución y los listados son enlaces, no copias | Propuesta | 2026-09-15 |
| [ADR-0022](ADR-0022-las-pantallas-son-paginas-pintadas-enteras.md) | Las pantallas son páginas de WordPress pintadas enteras por código | Propuesta | 2026-09-15 |
| [ADR-0023](ADR-0023-el-estado-historico-cierra-la-edicion.md) | El estado histórico cierra la edición | Propuesta | 2026-09-15 |
| [ADR-0024](ADR-0024-las-solicitudes-de-hoy-no-se-migran.md) | Las solicitudes y los documentos de hoy no se migran en la fase 1 | Propuesta | 2026-09-15 |
| [ADR-0025](ADR-0025-un-procedimiento-puede-tener-varios-ambitos.md) | Un procedimiento puede tener varios ámbitos convocantes | Propuesta | 2026-09-16 |
| [ADR-0026](ADR-0026-el-aspecto-del-procedimiento-es-un-dato-con-paleta-cerrada.md) | El aspecto del procedimiento es un dato con paleta cerrada | Propuesta | 2026-09-16 |
| [ADR-0027](ADR-0027-sincronizacion-de-snippets-por-contenido.md) | Sincronización de snippets por contenido | Propuesta | 2026-09-19 |
| [ADR-0028](ADR-0028-los-adjuntos-de-una-solicitud-son-ficheros-privados.md) | Los adjuntos de una solicitud son ficheros privados, no medios de WordPress | Propuesta | 2026-09-19 |
| [ADR-0029](ADR-0029-el-catalogo-de-centros-es-externo-y-se-cachea-localmente.md) | El catálogo de centros educativos es un dato maestro externo y se cachea localmente | Aceptada | 2026-09-20 |
| [ADR-0030](ADR-0030-editor-y-ambitos-jerarquicos.md) | Editor y ámbitos organizativos jerárquicos | Propuesta | 2026-09-20 |
| [ADR-0031](ADR-0031-quien-coordina-una-agrupacion-rural-solicita-por-el-centro-o-por-la-agrupacion.md) | Quien coordina una agrupación de escuelas rurales solicita por su centro o por la agrupación | Propuesta | 2026-10-14 |
| [ADR-0032](ADR-0032-el-ambito-de-la-persona-se-guarda-por-sitio.md) | El ámbito de la persona se guarda por sitio | Propuesta | 2026-11-17 |
| [ADR-0033](ADR-0033-los-documentos-pueden-tener-un-plazo-de-entrega-propio.md) | Los documentos pueden tener un plazo de entrega propio | Propuesta | 2026-11-06 |
| [ADR-0034](ADR-0034-ampliar-el-cierre-de-entregas-sin-editar-las-preguntas.md) | Ampliar el cierre de entregas sin editar las preguntas | Sustituida | 2026-11-06 |
| [ADR-0035](ADR-0035-cierre-manual-de-solicitudes-conservando-plazos.md) | Cierre manual de solicitudes sin cambiar los plazos | Propuesta | 2026-11-07 |
| [ADR-0036](ADR-0036-codigo-adicional-por-procedimiento.md) | El código adicional se limita a la ficha pública del procedimiento | Propuesta | 2026-11-06 |
| [ADR-0037](ADR-0037-solicitudes-individuales-del-profesorado.md) | Las solicitudes del profesorado son individuales y usan su cuenta | Propuesta | 2026-11-07 |
| [ADR-0038](ADR-0038-una-sola-salida-de-correo-en-texto-plano.md) | Una sola salida de correo, en texto plano, que escucha acciones | Propuesta | 2026-11-10 |
| [ADR-0039](ADR-0039-la-exportacion-a-medida-y-el-fichero-de-usuarios-viven-en-el-aplicativo.md) | La exportación a medida y el fichero de alta de usuarios viven en el aplicativo | Propuesta | 2026-11-10 |
| [ADR-0040](ADR-0040-numero-fecha-rejilla-y-puntos-amplian-las-preguntas.md) | Número, fecha, rejilla y opciones con puntos amplían las preguntas | Propuesta | 2026-11-10 |
| [ADR-0041](ADR-0041-las-personas-de-la-solicitud-son-una-lista-que-gestiona-el-centro.md) | Las personas de la solicitud son una lista que gestiona el centro, con su propia ventana | Propuesta | 2026-11-10 |
| [ADR-0042](ADR-0042-la-titularidad-se-deriva-del-tipo-y-el-procedimiento-acota-que-centros-solicitan.md) | La titularidad se deriva del tipo, la zona es otro centro del catálogo y el procedimiento acota qué centros solicitan | Propuesta | 2026-11-10 |
| [ADR-0043](ADR-0043-la-consulta-de-solo-lectura-se-acota-por-zona.md) | La consulta de solo lectura se acota por zona con una capacidad y una meta, y la decide el procedimiento | Propuesta | 2026-11-10 |
| [ADR-0044](ADR-0044-actuar-sobre-una-solicitud-y-su-historial.md) | Actuar sobre una solicitud —retirarla, restaurarla, prorrogarla o presentarla en nombre de un centro— y su historial | Propuesta | 2026-11-10 |
| [ADR-0045](ADR-0045-la-ayuda-es-una-pantalla-del-aplicativo-con-el-contenido-en-codigo.md) | La ayuda es una pantalla del aplicativo, con el contenido en código y la ayuda técnica en configuración | Propuesta | 2026-11-10 |
| [ADR-0046](ADR-0046-el-bundle-protege-cada-declaracion-de-clase.md) | El bundle protege cada declaración de clase | Propuesta | 2026-11-06 |
| [ADR-0047](ADR-0047-un-procedimiento-en-borrador-avisa-en-vez-de-dar-404.md) | Un procedimiento en borrador avisa en vez de dar 404 | Propuesta | 2026-11-17 |
| [ADR-0048](ADR-0048-copia-privada-del-pdf-de-la-resolucion-y-los-listados.md) | El aplicativo guarda una copia privada del PDF de la resolución y los listados | Propuesta | 2026-11-18 |
| [ADR-0049](ADR-0049-firma-electronica-del-justificante-con-autofirma.md) | El procedimiento puede pedir la firma electrónica del justificante, con AutoFirma o subiéndolo firmado | Propuesta | 2026-11-19 |
| [ADR-0050](ADR-0050-todo-se-edita-hasta-historico.md) | Todo se edita hasta histórico | Propuesta | 2026-11-23 |
| [ADR-0051](ADR-0051-lo-contestado-no-se-descoloca.md) | Lo contestado no se descoloca al editar los campos | Propuesta | 2026-11-24 |
| [ADR-0052](ADR-0052-la-rest-pide-una-cuenta-que-gestione-procedimientos.md) | Lo público lo enseña la web, y la REST pide una cuenta que gestione procedimientos | Propuesta | 2026-12-24 |
| [ADR-0053](ADR-0053-las-rutas-de-wordpress-no-cuentan-quien-firma-un-procedimiento.md) | Las rutas de WordPress no cuentan quién firma un procedimiento ni cómo se clasifica | Propuesta | 2026-12-24 |
| [ADR-0054](ADR-0054-kit-de-desarrollo-para-code-snippets.md) | El kit de desarrollo prepara los snippets y comprueba su carga | Propuesta | 2026-12-18 |
| [ADR-0055](ADR-0055-el-plan-de-trabajo-es-una-entrada-por-accion-con-sus-revisiones.md) | El plan de trabajo es una entrada por acción, y su historial son las revisiones de WordPress | Propuesta | 2027-01-01 |
| [ADR-0056](ADR-0056-las-personas-de-la-lista-rellenan-el-plan-con-su-cuenta.md) | Las personas de la lista con un papel marcado rellenan el plan de trabajo con su cuenta | Propuesta | 2027-01-02 |
