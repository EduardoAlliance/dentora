# Backlog técnico de implementación para Codex

26 de noviembre de 2026

Este documento reúne la [revisión técnica](REVISION_TECNICA.md) y la [revisión del odontograma y producto](REVISION_ODONTOGRAMA_Y_PRODUCTO.md). Implementar una tarea por cambio verificable. Leer primero [instrucciones.md](instrucciones.md) y las decisiones relevantes de [master_context.md](master_context.md).

## Orden de trabajo

| Etapa | Tareas y objetivo |
| --- | --- |
| Base P0 | T00 → T01 → T02 → T03. Pruebas con dos clínicas, resolución tenant, autorización y acceso. |
| Flujo clínico en cambios pequeños | T04.1 → T04.2 → T04.3 → T04.4 → T04.5a → T04.5 → T04.6. Confirmar cada tarea por separado. T05–T07 quedan como entregas independientes. |
| Integraciones P0 si se habilitan | T08 y T09. Autenticar eventos y conciliar pagos antes de recibir tráfico real. |
| P1 antes del piloto | T10–T16. Historial, interfaz, agenda, alta, cobros operativos, recuperación y seguridad central. |
| P2 después del piloto | T17–T20. Operación, expansión de producto y módulos sujetos a confirmación. |

### Reglas de implementación y entrega

- Conservar central Laravel/Inertia, API tenant Laravel y frontend de clínica y paciente Next.js. En clínica, reusar `ClinicalNote`, `Appointment`, `Treatment` y `TreatmentPlan`. La acción **Atender cita** abre el expediente existente.
- Los nombres de rutas y campos nuevos son contratos propuestos. Revisar los consumidores antes de fijarlos. Conservar los formatos vigentes durante el despliegue escalonado y validar la compatibilidad con datos anteriores.
- Separar migraciones centrales y tenant. Antes de índices únicos, reportar duplicados o nulos relevantes y definir conciliación. En cambios de esquema, desplegar primero las adiciones compatibles, validar el backfill por clínica y retirar rutas o campos antiguos cuando sus consumidores hayan migrado. Ejecutar migraciones y pruebas con datos ficticios en bases desechables.
- Cada tarea debe cerrar con diff acotado, migraciones si aplican, pruebas dirigidas, comandos y resultados. Para Laravel, `php artisan test --filter=<Clase>` desde `apps/api`. Para Next.js, ejecutar lint de los archivos tocados y el chequeo de tipos disponible desde `apps/web`, más las verificaciones de interfaz de la tarea.
- Trabajar una tarea por vez en la rama de trabajo. Presentar el resultado y una prueba breve para que el usuario lo confirme antes de iniciar la siguiente. Actualizar el estado de la tarea al completar su verificación y registrar por separado la confirmación del usuario.
- Fuera del alcance de esta entrega: quirófano, hospitalización y telemedicina. Fotos, radiografías, consentimientos y cambios amplios de multisede conservan su pausa hasta que se autorice reanudarlos.

## Base de seguridad multitenant

### T00 · P0 · Montar pruebas HTTP con dos clínicas

**Estado.** Hecho el 26 de noviembre de 2026. Dos ejecuciones en MySQL 8.4.3 con 22 aserciones aprobadas en cada una. Se verificó la limpieza de los tres esquemas desechables.

**Punto de partida.** `apps/api/phpunit.xml`, `config/database.php`, `tests/Concerns/RefreshCentralDatabase.php`.

- Crear una base central y dos bases tenant desechables con el motor previsto para despliegue. Identificar inequívocamente el entorno de prueba y abortar antes de cualquier migración destructiva si una conexión apunta fuera de él. Probar por rutas y middleware reales.
- Preparar fixtures reutilizables con central, dominios, dos roles clínicos, paciente, profesional, cita, procedimiento, stock, plan y token por clínica. Incluir una ejecución central → clínica A → clínica B → central en el mismo proceso y un caso de fallo tras inicialización.
- **Aceptación.** La suite se ejecuta dos veces con los mismos resultados. Un token de A se rechaza en B y una consulta central posterior conserva su conexión.

**Verificación.** En [TenantIsolationTest](apps/api/tests/Feature/TenantIsolationTest.php), usar una instancia MySQL local aislada en un puerto distinto de 3306. Establecer `DENTAL_TEST_MYSQL_PORT` y, si aplica, `DENTAL_TEST_MYSQL_USER` y `DENTAL_TEST_MYSQL_PASSWORD`. La cuenta necesita crear, migrar y eliminar los esquemas desechables de la prueba. Desde `apps/api`, ejecutar `php artisan test --filter=TenantIsolationTest`. La creación de fixtures se hace en el entorno de pruebas y el aprovisionamiento de producción se cubre en T13.

### T01 · P0 · Asegurar resolución y limpieza de tenancy · T00

**Estado.** Hecho el 26 de noviembre de 2026. La regresión HTTP en MySQL aprobó 41 aserciones, incluidos el origen del selector, permisos distintos por clínica, restauración central y trabajos posteriores a una excepción.

**Configuración de despliegue.** Configurar `TENANT_INTERNAL_API_HOST` en Laravel con el hostname de la URL de API que usa Next.js. Compartir un valor aleatorio de `TENANT_INTERNAL_API_SECRET` entre Laravel y el entorno de servidor de Next.js. Mantener el secreto fuera de `NEXT_PUBLIC_*`. Alinear `TENANT_DOMAIN_SUFFIX` y `NEXT_PUBLIC_TENANT_DOMAIN_SUFFIX`. En el ingreso, conservar el host original para rutas tenant públicas, eliminar encabezados de selección recibidos del público y limitar la entrada al host interno al servicio Next.js. Enviar `/api/appointments/confirm/*` del dominio de clínica a Laravel conservando ese host. Mantener callbacks y webhooks dejados a cargo de cada proveedor. El fallback por query de Laravel es local y el de Next.js solo aplica en desarrollo sobre loopback. Revisar dominios existentes antes de desplegar el nuevo validador de altas.

**Punto de partida.** `InitializeTenancy.php`, `EnsureCentralDomain.php`, `bootstrap/app.php`, `TenancyServiceProvider.php`, `ProcessIncomingMessageJob.php`, `apps/web/src/proxy.ts`, `src/lib/env.ts`.

- Definir hosts centrales, API interna, dominios tenant y encabezados que limpia el ingreso. Exigir autenticación del servicio si la API admite selección por `X-Tenant`. Resolver las rutas públicas por dominio registrado. Acotar selector de query y fallback a desarrollo explícito. Mantener contratos propios para callbacks y webhooks.
- Alinear inicialización de Stancl con orden de bindings, Sanctum, conexión de modelos centrales y caché de Spatie. Confirmar quién libera el contexto en HTTP y workers y reforzar el cierre ante excepciones. Si un job requiere un tenant que ya no existe, terminar sin consultar otra base.
- **Aceptación.** Rechazar hosts desconocidos o reservados y encabezados de selección desde un origen sin confianza. Pasar pruebas A/B para conexión, bindings, permisos y dos trabajos consecutivos tras error.

### T02 · P0 · Autorizar recursos clínicos y de administración · T01

**Estado.** Hecho el 26 de noviembre de 2026. La prueba con dos clínicas pasó 50 aserciones y el listado efectivo confirmó que las 12 rutas del portal requieren un paciente vinculado. Se corrigió también el registro del controlador de auditoría.

**Despliegue.** Ejecutar la migración tenant `2026_11_26_000001_add_clinical_access_permissions.php` antes de habilitar las rutas protegidas en producción. La migración agrega permisos y asignaciones nuevas sin reemplazar la matriz existente. Los permisos por defecto dan acceso clínico a administración y odontología, consulta de planes a recepción y contabilidad, y gestión de cobro SaaS a administración. La firma exige ser autor incluso para un administrador. La restricción de pacientes opera sobre su propio expediente. El alcance de personal y la configuración de sedes conservan la política vigente de cada módulo.

**Punto de partida.** `apps/api/routes/api.php`, `CheckTenantPermission.php`, `config/permissions.php`, `RolePermissionSeeder.php`, controladores de portal, clínica y roles.

- Construir la matriz de rutas efectivas × roles × operación. Aplicar middleware y políticas para notas, odontogramas, recetas, tratamientos, planes, pagos, notificaciones y PDFs. Aplicar alcance de recurso cuando corresponda, incluidos expediente propio del paciente, autoría, sucursal y administración de roles.
- Añadir permisos con actualización idempotente que preserve asignaciones de clínicas existentes. Eliminar el acceso automático por tabla vacía y denegar con respuesta controlada cuando falte un permiso. Proteger el último administrador autorizado. La UI debe reflejar la misma matriz.
- **Aceptación.** Probar acceso permitido y denegado por rol, propietario, tenant y permiso ausente. Un paciente usa su portal y queda fuera de acciones de personal y expedientes ajenos.

### T03 · P0 · Aplicar estados de acceso y revocación · T01, T02

**Estado.** Hecho el 26 de noviembre de 2026. La prueba en MySQL pasó 69 aserciones. Cubre suspensión manual, acceso de cobro por adeudo, revocación al restablecer la contraseña o desactivar la cuenta, y expiración de tokens anteriores sin fecha de caducidad.

**Despliegue.** Esta tarea no requiere migración. Laravel aplica ocho horas de vigencia también a tokens emitidos antes del cambio. Mantener el scheduler activo para depurar tokens expirados por clínica. La corrección aplica los grupos de permisos antes de registrar sus rutas. El selector de dentistas tiene un listado limitado para personal y otro para portal. Desplegar API y frontend en conjunto para que ambos utilicen esas rutas.

**Punto de partida.** `TenantAuthService.php`, `config/sanctum.php`, `TenantService.php`, `BillingService.php`, `SaasBillingController.php`, handlers de auth de Next.js.

- Aplicar en Laravel una política común para clínica activa, suspendida por la central e inactiva por adeudo. Definir rutas de regularización permitidas y su rol. Reutilizar la política en cobros y automatizaciones afectadas.
- Validar el estado de la cuenta en cada petición autenticada, expirar tokens en servidor con una vigencia coherente con la cookie y revocar tras desactivación o restablecimiento. Contemplar transición y limpieza de tokens existentes.
- **Aceptación.** Una sesión previa pierde acceso cuando corresponde. Solo el perfil permitido regulariza un adeudo. Los pagos preservan la suspensión manual.

## Ejecución clínica y expediente

### T04 · P0 · Hacer explícitas la cita y la nota destino · T02

**Estado.** Hecho el 26 de noviembre de 2026. La regresión en MySQL pasó 91 aserciones. Cubrió dos citas de un paciente, reapertura del mismo borrador, consulta sin cita, elección entre varios borradores y rechazo de nota firmada, ajena o incompatible. La apertura de una cita se serializa con bloqueo sobre su fila.

**Decisión posterior.** Conservar la validación de visita, paciente, profesional y autoría en Laravel. Retirar «Nota destino» como paso obligatorio del odontograma y presupuesto. La selección manual queda reservada para un conflicto real entre borradores de la misma visita.

**Despliegue.** Publicar Laravel y Next.js juntos. El registro de tratamientos requiere `clinical_note_id`. Se agregaron `GET /api/treatments/drafts` y `POST /api/treatments/drafts` para consultar y abrir el destino. Desde Agenda o Citas, **Atender cita** abre el odontograma con el contexto de atención. No requiere migración ni reasignación de notas anteriores.

**Punto de partida.** `TreatmentService::resolveDraftNote`, `StoreTreatmentRequest`, `ClinicalNoteService`, `apps/web/src/components/odontogram/tooth-history-sheet.tsx`, `patient-detail-tabs.tsx`.

- Aceptar `clinical_note_id` explícito o una operación explícita para abrir una nota nueva con `appointment_id` opcional. Para reapertura desde una cita, buscar solo el borrador correspondiente al paciente, profesional y cita. Si existen varios válidos, devolver opciones para selección. En consulta sin cita, elegir un borrador concreto o crear uno nuevo.
- Validar en la conexión tenant la concordancia entre nota, paciente, cita y profesional, autorización del actor y estado editable. Definir cómo deduplicar la apertura simultánea del borrador de una misma cita, sin reasignar notas antiguas.
- Devolver el ID de nota utilizado para abrir la evolución correspondiente. El selector previo se sustituye mediante T04.4 y T04.5.
- **Aceptación.** El borrador de ayer no recibe el tratamiento de hoy. Dos peticiones de apertura de la misma cita no crean borradores duplicados. Una nota ajena, firmada o incompatible se rechaza.

### T04.1 · P0 · Guardar texto clínico sin modificar procedimientos

**Estado.** Implementada y verificada el 26 de noviembre de 2026. La regresión en MySQL pasó 110 aserciones. El usuario confirmó avanzar a T04.2.

- Cambiar solo la actualización de notas en Laravel. Omitir `treatments` debe conservar tratamientos vinculados e insumos. Mantener las validaciones de permisos, autoría y bloqueo de notas firmadas. Cubrirlo con una prueba dirigida.
- **Aceptación.** Editar el texto de un borrador conserva los mismos IDs de tratamiento y movimientos de inventario. La nota firmada sigue bloqueada.

**Verificación.** La prueba reprodujo la pérdida del procedimiento y confirmó la corrección. El PATCH que omite `treatments` conserva el tratamiento, el consumo, el saldo y el ID del movimiento de inventario. La API rechaza un cambio posterior a la firma. Una lista enviada explícitamente conserva el comportamiento previo.

### T04.2 · P0 · Conectar «Editar borrador» en Historial · T04.1

**Estado.** Implementada y verificada el 26 de noviembre de 2026. El usuario confirmó avanzar a T04.3.

- Conectar el botón existente a la edición de la nota seleccionada. Enviar únicamente los campos clínicos editables para que guardar el texto conserve los procedimientos. Mantener **Firmar nota** como acción explícita y conservar el diseño del expediente.
- **Aceptación.** Abrir una nota de Historial, editarla, guardarla y volver a verla con los mismos procedimientos. Una nota firmada se abre para lectura.

**Verificación.** En Chromium con datos ficticios y una API simulada, se editó un borrador desde Historial. El PATCH incluyó únicamente los campos de texto clínico. El detalle se abrió con el texto actualizado y el mismo procedimiento. La nota firmada se abrió en lectura.

### T04.3 · P0 · Completar una valoración sin procedimientos · T04.2

**Estado.** Implementada y verificada. El usuario confirmó el recorrido y pidió simplificar la entrada desde Agenda y continuar con T04.4.

- Cerrar el recorrido clínico más sencillo. Desde **Atender cita**, abrir o completar la nota de esa visita sin seleccionar pieza ni incluir tratamientos. Desde el expediente, permitir iniciar una atención sin cita explícita, con información clínica guardada al confirmar.
- **Aceptación.** Registrar una valoración, guardar el borrador y usar el flujo de firma existente sin pasar por odontograma ni presupuesto. El registro se identifica en Historial.

**Verificación.** La regresión de Laravel en MySQL pasó 130 aserciones. Cubrió guardar y firmar valoraciones con y sin cita, consultar la nota por cita, rechazar un profesional ajeno a la cita y prevenir un segundo borrador abierto para la misma cita. En Chromium con datos ficticios se siguió «Atender cita», se abrió un borrador existente y se guardaron y firmaron valoraciones con y sin cita. El chequeo global de TypeScript reportó los errores previos de Reverb y notificaciones.

**Ajuste de Agenda.** La cita abre el formulario o borrador dentro del Historial general. Agenda y Citas muestran «Atender cita», «Continuar atención», «Finalizar atención» o «Ver nota» según el estado. Finalizar es una acción explícita después de la firma. La prueba HTTP verificó permisos y el paso de la cita a completada.

### T04.4 · P0 · Resolver la evolución al registrar desde el odontograma · T04.2, T04.3

**Estado.** Implementada y verificada. El usuario pidió avanzar a T04.5a.

- Mantener el panel actual del diente. Retirar el selector previo y resolver el borrador editable de la atención al guardar. Si todavía no existe, crearlo junto con el primer registro. Si hay varios de esa misma visita, pedir selección en ese momento. Usar el ID devuelto para **Continuar nota clínica**.
- **Aceptación.** Elegir una pieza y registrar un procedimiento sin abrir un borrador vacío. Dos registros de una misma atención aparecen en la misma nota y el borrador de otra cita queda intacto.

**Verificación.** La prueba HTTP de aislamiento en MySQL pasó 151 aserciones. Cubrió crear el borrador con el primer procedimiento, reutilizarlo, elegir ante varios borradores, conservar el borrador de otra visita, reutilizar la nota del día en una atención sin cita y revertir la creación cuando falla un consumo. El componente de acciones de Agenda pasó nueve aserciones de estados y permisos.

### T04.5a · P1 · Validar la partida exacta al registrar un tratamiento · T04.4

**Estado.** Implementada y verificada. El usuario pidió avanzar a T04.5.

- Ajustar solo Laravel. Cuando se envíe una partida explícita, validar que pertenece a un presupuesto aceptado del paciente, sigue pendiente y conserva su superficie y precio.
- **Aceptación.** Dos partidas con el mismo procedimiento y distinta superficie se distinguen por ID. Una partida ajena o ya realizada se rechaza.

**Contrato.** `POST /api/treatments` acepta `plan_item_id` y usa los datos de la partida guardada, incluida la pieza, superficie y precio. Devuelve 422 para una partida ajena, ejecutada o de un presupuesto aún sin aceptar. La interfaz enviará el ID en T04.5.

**Verificación.** La prueba HTTP en MySQL pasó 172 aserciones. Incluyó dos partidas del mismo procedimiento en el mismo diente con superficies y precios distintos, el rechazo de un segundo registro y el cierre del presupuesto al realizar la última partida.

### T04.5 · P1 · Retirar «Nota destino» del presupuesto · T04.4, T04.5a

**Estado.** Implementada y verificada. El usuario pidió continuar con T04.6.

- Ajustar la pantalla de presupuesto. Hacer que **Registrar realizado** use el flujo de atención de T04.4 con la partida exacta ya elegida. Mantener **Agregar al presupuesto** desde el diente como mejora separada de navegación.
- **Aceptación.** Al preparar o aceptar un presupuesto no se abre ninguna nota clínica. Registrar una partida aceptada lleva a la evolución de la atención sin volver a buscar el diente.

**Verificación.** La prueba de interacción aprobó 16 aserciones con una API simulada. Cubrió aceptar sin enviar un registro clínico, distinguir partidas por superficie, enviar el ID exacto, abrir la nota devuelta, retomar el guardado si hay varios borradores y actualizar la lista si la partida deja de estar disponible. El acceso desde el diente también envía el ID de la partida aceptada que muestra.

### T04.6 · P1 · Cobrar una consulta desde caja

**Estado.** Implementada y verificada. El usuario confirmó y pidió continuar con T05.

- Añadir un acceso breve para cobrar **Consulta de valoración** con el catálogo y los conceptos independientes que ya admite Laravel. Aplicar permisos de cobro y mostrar a recepción el importe y el estado del pago. Mantener independiente el cierre clínico.
- **Aceptación.** Recepción registra el cobro de una valoración sin crear un tratamiento, seleccionar un diente ni emitir un presupuesto. La nota clínica conserva su propio estado.

**Operación.** En Caja, usar **Cobrar valoración**, elegir un paciente y confirmar el pago. El importe corresponde al precio del concepto activo `CONS`. Se guarda en una sola transacción un comprobante informativo con un concepto independiente y su pago completo. El flujo requiere `cash.view`, `patients.view` e `invoices.pay`. No requiere migración.

**Verificación.** `php artisan test --filter=TenantIsolationTest` pasó 198 aserciones en MySQL 8.4.3. La prueba cubrió el permiso de recepción, el rechazo de acceso del portal y de pacientes de otra clínica, la validación del precio, el pago visible en Caja y un reintento que conservó el mismo pago después de cambiar el precio del catálogo. La cita, la nota, los tratamientos y los presupuestos conservaron su estado.

En Chromium con una API simulada se seleccionó el paciente, se registró el pago con tarjeta y se reanudó el mismo intento tras un fallo de conexión. Se comprobó el estado **Pagado**, el importe, el folio, la actualización del listado y la visibilidad según permisos. ESLint aprobó los archivos modificados. El chequeo global de TypeScript reportó los errores previos de Reverb y notificaciones.

### T05 · P0 · Guardar procedimientos en lote con inventario consistente · T04

**Punto de partida.** `TreatmentController`, `TreatmentService::store`, `InventoryItemService::consumeForTreatment`, `apps/web/src/lib/treatments.ts`, `ToothHistorySheet::handleRegisterProcedure`.

**Hallazgo reproducido.** Si el consumo supera el stock, MySQL rechaza el saldo negativo y la API responde 500. Validar existencias antes de escribir y devolver un error de inventario que la interfaz pueda mostrar.

- Proponer `POST /api/treatments/batch` o extensión compatible del contrato actual. Recibir destino clínico e ítems con identificador de cliente, procedimiento, pieza y superficie opcionales e insumos opcionales. Reusar la operación de dominio del registro unitario. Retornar nota, tratamientos y vínculos de plan aplicados.
- Correr el lote en una transacción tenant. Persistir una clave de idempotencia por actor y operación junto con la huella y resultado. Repetir la misma clave con igual contenido devuelve el resultado original y con contenido diferente devuelve conflicto. Persistir la clave bajo una restricción única para cubrir concurrencia.
- Validar artículos activos, sede, unidad, cantidades y consumo antes de escribir. Bloquear la nota e inventario relevante en orden estable, comprobar existencias y emitir alertas tras commit. Diferenciar artículos consumibles e instrumental según la regla acordada. Si el trabajo ocurrió con stock insuficiente, ofrecer una incidencia explícita con permisos y trazabilidad.
- En Next.js, sustituir el bucle de peticiones. Mantener lista y clave ante fallo recuperable. Invalidar consultas del paciente, odontograma, plan e inventario tras éxito.
- **Aceptación.** El fallo de una fila cancela el lote. Reintentos y peticiones simultáneas producen un solo conjunto de movimientos. La UI conserva el contexto y muestra el error concreto.

### T06 · P0 · Preservar tratamientos y notas firmadas · T05

**Punto de partida.** `ClinicalNoteService::update/sign/destroy/syncTreatments`, `TreatmentService::destroy`, `InventoryItemService::reverseForTreatment`, `ClinicalNoteForm`, `ClinicalNoteDetail`.

- Completar la separación entre edición clínica y operaciones de tratamiento iniciada en T04.1. Llevar nuevas ejecuciones de la nota a la lógica de T05 y retirar la sustitución implícita por lista cuando sus consumidores hayan migrado.
- Validar edición y firma bajo el mismo control de concurrencia. Usar acciones explícitas para corregir o anular, con motivo, actor y fecha. Conservar la nota firmada original con una adenda vinculada. Coordinar reversión de stock, proyección del odontograma y avance de plan en una operación consistente. Derivar el caso cobrado al flujo de ajustes de cobro.
- **Aceptación.** Editar SOAP desde una pestaña desactualizada conserva procedimientos. La API bloquea la edición directa de una nota firmada. Una anulación se registra y devuelve stock una sola vez.

### T07 · P1 · Completar el vínculo entre presupuesto, odontograma y cobro · T04.5a, T05

**Punto de partida.** `TreatmentService::findAcceptedPlanMatch`, `TreatmentPlanService`, `InvoiceService::fulfillPlanItem`, `OdontogramTab`, `ToothHistorySheet`, `TreatmentPlanTab`.

- Mostrar todos los pendientes por pieza y los procedimientos generales. Reutilizar la validación de partida exacta de T04.5a y el registro de insumos de T05.
- Eliminar coincidencias ambiguas en consumidores migrados. La facturación vincula tratamientos ejecutados y elegibles, sin sustituir ítems del plan al emitir. Auditar asociaciones anteriores antes de migrar o conciliar.
- **Aceptación.** Dos procedimientos iguales en superficies distintas se ejecutan por ID, sin sobreescribir el otro. El flujo admite procedimientos generales, y emitir la factura conserva el origen clínico.

### T10 · P1 · Historial paginado y proyección coherente del odontograma · T06

**Punto de partida.** `OdontogramController::latest/current`, `OdontogramService::computeCurrentState`, `TreatmentController`, `apps/web/src/lib/clinical-notes.ts`, `src/lib/odontograms.ts`, `PatientHistoryTab`, `ToothHistorySheet`.

- Agregar consulta paginada por paciente y pieza con fecha clínica, autor, superficie, nota, plan y estado. Hacer visible la paginación de notas. Validar qué registros nacieron de `procedures_done` y deduplicar la lectura durante la transición.
- Acordar reglas por fecha, pieza y superficie para hallazgos, resultados y correcciones. Implementar una proyección actual y una lectura de versiones con autor y origen. Migrar el frontend a la fuente acordada y representar «Sin explorar» por separado.
- **Aceptación.** Se encuentra un evento anterior a las primeras 25 notas. Un hallazgo posterior se muestra con su fecha. Anular un procedimiento corrige la proyección y conserva el historial.

### T11 · P1 · Completar la navegación por visita · T04.3, T04.4, T07, T10

**Punto de partida.** `apps/web/src/app/(site)/patients/[id]/page.tsx`, componentes de citas, `PatientDetailTabs`, `OdontogramTab`, `ToothHistorySheet`.

- Partir de **Atender cita**, ya disponible desde Agenda y Citas. Mostrar en el expediente el contexto de atención y el acceso al historial de la visita.
- Ofrecer **Registrar hallazgo**, **Agregar al plan** y **Registrar realizado**. Permitir tratamientos generales, mostrar caras e insumos opcionales y conservar borrador al cambiar de pieza. En móvil usar un panel que preserve el contexto. Incluir teclado, etiquetas legibles y estados visibles además del color.
- Agrupar historial por visita, con profesional, estado de firma, pieza, procedimientos e insumos. Enlazar plan, saldo y próxima cita según rol.
- **Aceptación.** Probar consulta agendada y espontánea en escritorio y móvil. El usuario encuentra la evolución por pieza y por visita desde el expediente existente.

### T11.1 · Pendiente de definición · Evidencia de firma clínica

- Revisar el mecanismo para conservar la firma del profesional y la del paciente o representante, así como su evidencia y manejo de correcciones. Validar el alcance con la clínica antes de implementar o hacer afirmaciones de cumplimiento normativo.

## Integraciones, agenda y operación del SaaS

### T08 · P0 condicional · Verificar WhatsApp y Google Calendar · T01, T03

**Punto de partida.** `WebhookController.php`, `ProcessIncomingMessageJob.php`, `GoogleCalendarController.php`, `GoogleCalendarService.php`, `InitializeTenancy.php`.

- WhatsApp. Validar la firma sobre el cuerpo original antes de persistir o despachar. Exigir secreto en recepción genérica habilitada. Resolver la cuenta receptora en central, deduplicar eventos con una clave estable y ejecutar el trabajo bajo el tenant asociado.
- Google. Emitir estado aleatorio con caducidad y uso único vinculado a tenant, actor y sesión. Validar y consumirlo antes de conectar. Corregir el tipo de respuesta del callback y dirigir el retorno al dominio registrado. La integración permanece pausada hasta que se retome.
- **Aceptación.** Firma inválida produce cero escrituras, entrega repetida se procesa una vez y callback vencido o repetido conserva la conexión original.

### T09 · P0 condicional · Conciliar Mercado Pago · T03

**Punto de partida.** `MercadoPagoWebhookController.php`, `MercadoPagoService::verifySignature/processWebhook`, `SaasPayment`, `BillingService`.

- Verificar notificaciones según el checkout configurado. Consultar el recurso autenticado y conciliar referencia, monto, moneda, cuenta y entorno. Modelar intentos y transiciones con persistencia idempotente y bloqueo.
- Confirmar recepción tras persistencia duradera o procesamiento final y habilitar reintentos y conciliación para fallas transitorias. Aplicar la política de acceso de T03.
- **Aceptación.** Probar firma válida e inválida, importe distinto, duplicados, orden invertido, caída temporal y clínica suspendida en sandbox del proveedor.

### T12 · P1 · Evitar choques de agenda y corregir confirmación · T01, T02

**Punto de partida.** `AppointmentService::store/update/guardAgainstConflicts`, `AppointmentConfirmationController.php`, `routes/api.php`.

**Corrección previa.** El calendario conserva la fecha de Ciudad de México al abrir «Nueva cita». `TenantAppointmentSeeder` prepara dos citas con un paciente ficticio en un tenant local o de pruebas y evita duplicar citas futuras al ejecutarse de nuevo. Se ejecutó para el dentista indicado en `dentalplus` y se verificaron los horarios libres con Tinker.

- Serializar la validación de disponibilidad con la escritura para el profesional y los recursos que apliquen. Aplicar la misma regla desde portal y personal. Enviar notificaciones y sincronizaciones después del commit.
- Cambiar confirmación a GET de visualización y POST de acción. Validar tenant, estado, vigencia e idempotencia del enlace. Corregir tipo de respuesta HTML/JSON.
- **Aceptación.** Dos reservas simultáneas incompatibles producen un éxito y un conflicto. Abrir el enlace no confirma; repetir una confirmación válida conserva el estado.

### T13 · P1 · Hacer recuperable el alta y baja de clínicas · T00, T01

**Punto de partida.** `TenantService::create/update/delete`, `TenantController` de superadmin, `TenancyServiceProvider.php`, migraciones centrales.

- Dar a la central un estado de aprovisionamiento con pasos reanudables de base, esquema, dominios, roles, suscripción y administrador. Publicar tras completar el alta. Sincronizar duración de prueba y fecha inicial de cobro.
- Comprobar en test qué eventos dispara el borrado lógico. Asegurar conservación y restauración según la política de retención. Tratar purga definitiva como operación distinta con respaldo verificado.
- **Aceptación.** Un error intermedio puede reintentarse sin recursos duplicados. Dar de baja conserva datos y permite restaurar la clínica autorizada.

### T14 · P1 · Cobrar una vez por periodo y recuperar omisiones · T03

**Punto de partida.** `BillingService::generateMonthlyPayments/createPaymentForTenant`, `Tenant::getNextBillingDateAttribute`, `routes/console.php`, migración de `saas_payments`.

- Unificar calendario de cobro y cálculo de próxima fecha. Establecer zona, regla de meses cortos, periodos atrasados y semántica de cobros manuales. Auditar duplicados y fijar clave única por clínica y periodo para cargos recurrentes.
- Hacer atómica la operación común para scheduler y generación manual. Reconciliar periodos omitidos y registrar resultados.
- **Aceptación.** Fin de mes, febrero, año bisiesto, scheduler ausente y ejecución manual simultánea producen un cargo por periodo aplicable.

### T15 · P1 · Completar recuperación y endurecer sesión Next.js · T01, T03

**Punto de partida.** `TenantPasswordResetNotification.php`, rutas de autenticación de Laravel, `apps/web/src/proxy.ts`, `src/app/api/auth/`, `src/app/api/backend/[...path]/route.ts`.

- Agregar pantallas públicas y handlers específicos de recuperación. Construir enlaces sobre un dominio registrado del tenant y dar respuesta uniforme. Aplicar expiración y revocación de T03.
- Distinguir sesión inválida, acceso denegado y upstream indisponible. Mantener cookie en fallas transitorias, acotar tiempo de espera, registrar diagnósticos internos y validar origen para mutaciones autenticadas por cookie.
- **Aceptación.** Reset válido desde dominio de la clínica y con revocación. Verificar login, logout, PDFs, multipart y caída de API sin expulsiones indebidas.

### T16 · P1 · Endurecer superadmin, diagnósticos y Reverb · T01, T02

**Punto de partida.** `routes/central.php`, `SuperAdminAuthService.php`, `routes/api.php`, `routes/channels.php`, `NotificationCreated.php`.

- Limitar login y recuperación central, añadir segundo factor y recuperación administrativa, y auditar altas, suspensiones y pagos manuales. Restringir diagnóstico de base y devolver estado genérico.
- Consolidar autorización de canales bajo el tenant correcto y comparar UUID completos. Comprobar el nombre que publica el evento y el que consume el frontend.
- **Aceptación.** Login limitado, acciones privilegiadas auditadas, health check sin detalles internos y canal privado inaccesible para otro usuario o clínica.

## Piloto y mejoras posteriores

### T17 · P2 · Medir y preparar operación · T11, T13–T16

- Medir llamadas de `src/proxy.ts` y `src/app/(site)/layout.tsx` a `/auth/me`. Deduplicar consultas dentro del contexto correcto y paralelizar lecturas independientes. Medir conteos por clínica en central antes de optimizarlos.
- Registrar estado de migraciones, fallas de colas y scheduler. Ensayar restauración por clínica con datos ficticios. En piloto, medir tiempo hasta guardar, correcciones de destino y tiempo para encontrar una intervención antigua.
- **Aceptación.** Comparar métricas antes y después y documentar restauración comprobada de una clínica sin afectar otra.

### T18 · P2 · Completar seguimiento y gestión diaria · T11, T12

- Mostrar antecedentes relevantes y fecha de revisión, plan aceptado sin cita, presupuestos por responder, próximo control, saldo, abonos y recibo. Reusar agenda, recall, caja y facturas informativas.
- Priorizar reportes por fecha, profesional y sucursal que separen realizado, cobrado y pendiente. Completar entradas, ajustes y alertas de insumos por sucursal. Decidir lotes y caducidad con datos del piloto.
- **Aceptación.** Recepción puede cerrar el seguimiento según permisos y conciliar los montos del reporte con los movimientos de prueba.

### T19 · P2 · Incorporación y capacidades por demanda del piloto

- Si son prioritarios, dividir en cambios independientes la importación CSV con vista previa y duplicados, agenda por sillón con el control concurrente de T12, y odontograma FDI temporal/mixto compatible con el historial adulto.
- **Aceptación.** Cada módulo seleccionado valida sus casos de regresión y se puede desplegar por separado.

### T20 · Pausada · Documentos clínicos y consentimientos

- Al reanudar, implementar primero archivos privados vinculados con paciente, visita o pieza. Aprovechar el esquema existente si encaja, validar tipo y tamaño y registrar acceso y carga. Verificar aislamiento también en descargas.
- En una tarea posterior, versionar plantilla de consentimiento, conservar documento y evidencia de aceptación y mostrar estado en consulta. Admitir el documento firmado en papel como primer paso.
- **Aceptación.** Solo el actor autorizado accede al archivo. Una plantilla editada conserva la versión y evidencia de consentimientos anteriores.
