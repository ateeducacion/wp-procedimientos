# Anatomía de `src/Prc/`

Qué hace cada fichero del aplicativo. Las reglas para tocarlo están en [AGENTS.md](../AGENTS.md).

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
├── Centre/CentreCatalogue.php              La copia local del catálogo de centros, en una opción: así no se pide fuera al pintar ni al validar
├── Centre/CentreCatalogueSync.php          Trae el catálogo de la fuente externa: comprueba versión y SHA-256, y solo lo cambia si es válido entero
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
├── PublicFront/View/FieldErrorView.php     Marca cada campo que falla en su sitio y lo enlaza desde el aviso de arriba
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
├── PublicFront/View/ApplicationProgressView.php Pinta los pasos de la solicitud y su justificante
├── PublicFront/PrivacyNotice.php           El aviso de protección de datos: ajuste o filtro, y su saneado
├── PublicFront/View/ApplyFormView.php      Pinta la solicitud
├── PublicFront/ApplyForm.php               [prc_apply]
├── PublicFront/WithdrawForm.php            Retirar la propia solicitud desde su pantalla (ADR-0044)
├── PublicFront/ReceiptSignature.php       Firma del justificante: la subida o lo de AutoFirma, el almacén y la descarga; quién, en ProcedureAccess (ADR-0049)
├── PublicFront/View/ReceiptSignatureView.php Pinta la sección de la firma en la solicitud
├── PublicFront/PeopleForm.php              La sección «Participantes» de la solicitud y su POST
├── PublicFront/PlanForm.php                [prc_plan]: la pantalla del plan de trabajo de una solicitud y su POST; sin solicitud, los planes que la cuenta rellena por la lista
├── PublicFront/ApplicationProgress.php     Cuánto lleva hecho una solicitud: pasos, lo que falta y el justificante para imprimir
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
