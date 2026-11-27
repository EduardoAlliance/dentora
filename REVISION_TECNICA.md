# Revisión técnica del SaaS dental

26 de noviembre de 2026 · Backlog de implementación para Codex

## Alcance y prioridades

La central de Laravel/Inertia administra clínicas, dominios, planes y cobros con el guard `super_admin`. La API de Laravel selecciona una base por clínica con Stancl y autentica con Sanctum. Next.js atiende al personal y a los pacientes y convierte la cookie de sesión `HttpOnly` en un token bearer al llamar a Laravel. La separación de bases limita el alcance de una consulta, mientras que los permisos dentro de cada clínica dependen de Laravel.

Revisión estática de rutas, middleware, servicios, modelos, migraciones, puntos de entrada de Next.js y cobertura existente. `php -l` pasó en 12 archivos de la API. Queda pendiente validar el comportamiento con dos clínicas, el proxy de producción y los entornos de prueba de los proveedores. Se excluyeron dependencias instaladas, archivos generados y secretos del entorno.

| Prioridad | Orden de ejecución |
| --- | --- |
| P0 · Bloquea la puesta en producción | 00 → 01 → 02 → 03. En paralelo, 04 y 05 si están habilitados WhatsApp, Google Calendar o Mercado Pago. |
| P1 · Antes de incorporar clínicas | 06 → 07 y 08 → 09. Ejecutar 10 antes de exponer públicamente la central. |
| P2 · Operación y rendimiento | 11 tras estabilizar sesiones, accesos y cobros. |

Trabajar una ficha por cambio. Usar datos ficticios. Cada ficha termina con sus pruebas de aceptación y el comando que las ejecutó. Mantener la central en Laravel y las pantallas de clínica y paciente en Next.js, de acuerdo con [master_context.md](master_context.md).

## 00 · P0 · Entorno de regresión con dos clínicas

**Hallazgo.** `apps/api/tests/Feature/ExampleTest.php:13` solo comprueba la respuesta de la raíz. `tests/Concerns/RefreshCentralDatabase.php:22` migra la central. Queda por comprobar si sigue vigente el problema de aprovisionamiento descrito en ese archivo. `phpunit.xml:26` configura SQLite en memoria y `config/database.php:68` declara una conexión central MySQL independiente.

1. Preparar una central y dos bases tenant desechables en MySQL o MariaDB, según el motor de despliegue. Fijar explícitamente conexiones y credenciales de pruebas. Hacer que la suite aborte si apunta fuera del entorno desechable antes de migrar.
2. Crear por fixture un superadmin y dos clínicas con dominios, personal, pacientes, permisos y tokens independientes. Ejecutar por las rutas HTTP reales con los middleware activos. Añadir pruebas por ficha con `php artisan test --filter=<ClaseDePrueba>` desde `apps/api`.
3. **Aceptación.** Las pruebas verifican central → A → B → central en el mismo proceso, dominio desconocido y rechazo de un token de A en B. Los fixtures se pueden crear y limpiar varias veces.

## 01 · P0 · Autorizar expediente, recetas y administración en Laravel

**Hallazgo.** `apps/api/routes/api.php:148` abre un grupo con Sanctum que incluye notas clínicas, odontogramas, recetas, horarios y pagos con cobertura desigual de permisos. Por ejemplo, las notas se pueden consultar, editar, eliminar y firmar sin permiso adicional en `routes/api.php:217–223` y `app/Http/Controllers/Api/ClinicalNote/ClinicalNoteController.php:24–70`. El middleware en `app/Http/Middleware/CheckTenantPermission.php:22–38` autoriza cuando la tabla de permisos está vacía. La separación por rol en `apps/web/src/lib/auth-utils.ts:76` solo protege la navegación web.

1. Inventariar rutas por rol y acción desde el listado efectivo de Laravel. Separar portal y personal. Aplicar permisos Spatie para cada acción sensible y políticas para autoría, expediente propio y alcance por sucursal donde lo defina el negocio. Revisar también pagos SaaS, notificaciones, recetas y PDFs.
2. Sembrar los permisos faltantes en clínicas existentes con un proceso idempotente que preserve personalizaciones. Eliminar el acceso por tabla vacía. Denegar si el permiso requerido no está configurado y emitir una señal operativa. Revisar que la administración de roles preserve al menos un administrador habilitado.
3. **Aceptación.** Un paciente puede ver su propio expediente permitido en el portal. Las rutas de personal, los expedientes de otros pacientes y la firma por un rol sin permiso quedan bloqueados. Los permisos incompletos nunca amplían acceso. El personal autorizado conserva sus flujos.

## 02 · P0 · Resolver el tenant desde un origen confiable

**Hallazgo.** `apps/api/app/Http/Middleware/InitializeTenancy.php:58–107` prioriza `X-Tenant` y luego `tenant` de la URL sobre el host. También reconfigura la conexión tras inicializar Stancl y carece de un cierre explícito en ese middleware. El riesgo de arrastre depende del ciclo de vida del proceso. `apps/web/src/proxy.ts:13–17` y `src/lib/env.ts:1–6` aplican un fallback de desarrollo también en producción. La central valida el host en `apps/api/app/Http/Middleware/EnsureCentralDomain.php:16–22`.

1. Documentar los hosts reales de central, API y clínicas. Para API interna, autenticar al servicio que envía `X-Tenant`, restringir ingreso y limpiar encabezados en el proxy de entrada. Para rutas públicas por dominio, resolver por un dominio registrado. Reservar el selector por URL y los fallbacks para desarrollo explícito. Alinear los dominios que permite crear el superadmin con los que Next.js puede servir.
2. Usar un ciclo explícito de inicialización y liberación del contexto compatible con Stancl. Revisar conexión de modelos centrales, caché de Spatie y colas. En `app/Jobs/ProcessIncomingMessageJob.php:33`, detener el procesamiento si falta el tenant esperado y revisar el contexto del worker tras errores.
3. **Aceptación.** Host inválido o reservado no cae en una clínica por defecto. Solo el servicio autorizado puede seleccionar una clínica en el ingreso interno. La central y las clínicas conservan el aislamiento de base, bindings, caché de permisos y trabajos consecutivos, incluso tras un error.

## 03 · P0 · Hacer efectivas suspensión, desactivación y revocación

**Hallazgo.** `apps/api/app/SuperAdmin/Http/Controllers/TenantController.php:75–84` guarda `suspended` y `app/Services/Saas/BillingService.php:163` guarda `inactive`. La API clínica se autentica con Sanctum sin comprobar esos estados en cada solicitud. `app/Services/Auth/TenantAuthService.php:30–39` comprueba `is_active` al iniciar sesión y emite un token sin vencimiento explícito. `config/sanctum.php:49` deja la expiración global en `null` y el reset no revoca tokens. Next expira su cookie tras ocho horas en `apps/web/src/app/api/auth/login/route.ts:79–84`.

1. Definir qué pueden hacer una clínica activa, una suspendida por la central y una inactiva por adeudo. Aplicar la regla en Laravel a las rutas clínicas y a los procesos en segundo plano que correspondan. Dar acceso de regularización al perfil autorizado cuando proceda y mantener la suspensión manual bajo control de la central.
2. Comprobar el estado del usuario en las peticiones autenticadas. Expirar los tokens en el servidor, alinear su vigencia con la cookie y revocarlos al desactivar el usuario o restablecer la contraseña. Planificar la transición de tokens emitidos y conservar el cierre de sesión.
3. **Aceptación.** Un token emitido antes de una suspensión, desactivación o reset deja de autorizar las operaciones correspondientes. El administrador de una clínica con adeudo puede regularizarla según la política. Un pago respeta una suspensión manual.

## 04 · P0 · Verificar mensajes entrantes y vinculación de Google Calendar

**Hallazgo.** `apps/api/app/Http/Controllers/Api/Webhook/WebhookController.php:54–69` procesa los eventos de Meta antes de verificar el secreto del flujo genérico, sin validación de firma en la rama Meta. El flujo genérico acepta eventos sin secreto configurado. En Google, `app/Services/Calendar/GoogleCalendarService.php:30` usa el ID del tenant como `state`. `app/Http/Middleware/InitializeTenancy.php:43–54` selecciona el tenant desde ese valor y el callback comprueba ese mismo ID en `app/Http/Controllers/Api/GoogleCalendar/GoogleCalendarController.php:41–58`. El callback declara `JsonResponse` y devuelve una redirección tras guardar la conexión, lo que puede hacer fallar la respuesta después de persistirla.

1. Validar la firma de Meta sobre el cuerpo original antes de almacenar o despachar. Restringir el flujo genérico a proveedores y entornos explícitos con autenticación obligatoria. Resolver la cuenta receptora en central, exigir una asociación válida y deduplicar eventos persistidos.
2. Emitir un estado OAuth aleatorio, de vida corta y de un solo uso. Vincularlo al tenant, usuario e inicio de sesión que abrió el flujo. Validarlo y consumirlo de forma atómica antes de conectar la cuenta. Corregir el tipo de retorno y dirigir la redirección al dominio registrado.
3. **Aceptación.** Una firma ausente o inválida produce cero escrituras y trabajos. Entregas repetidas generan un solo procesamiento. Los callbacks vencidos, repetidos o sin inicio autorizado dejan intacta la integración. Una conexión válida vuelve a la clínica correcta. [Google OAuth 2.0 para aplicaciones web](https://developers.google.com/identity/protocols/oauth2/web-server)

## 05 · P0 · Conciliar Mercado Pago y respetar estados de acceso

**Hallazgo.** `apps/api/app/Services/Saas/MercadoPagoService.php:280–318` arma la firma usando IDs del cuerpo. Mercado Pago documenta el identificador de la petición en el encabezado y el del recurso en la URL. En `MercadoPagoService.php:122–223`, se consulta al proveedor pero se aplica el resultado sin comparar importe y moneda con el cobro local. Los estados se sobrescriben y el pago puede reactivar una clínica suspendida. `app/Http/Controllers/Api/Webhook/MercadoPagoWebhookController.php:45–52` devuelve 200 aunque falle el procesamiento. [Notificaciones de Checkout Pro](https://www.mercadopago.com.mx/developers/es/docs/checkout-pro-preferences/additional-notifications)

1. Usar el contrato de firma del checkout configurado y probarlo con notificaciones de prueba del proveedor. Validar los campos antes de procesar y consultar solo el recurso verificado.
2. Conciliar referencia, importe, moneda y cuenta receptora con el cobro esperado. Aplicar transiciones idempotentes por pago e intento, con persistencia transaccional y protección frente a eventos atrasados. Reutilizar la política de acceso de la ficha 03.
3. Confirmar la recepción tras persistir el evento o finalizar su procesamiento. Asegurar reintentos para fallos transitorios y una vía de conciliación de eventos pendientes.
4. **Aceptación.** Una notificación válida liquida exactamente el cobro esperado. Una firma inválida o un importe distinto deja intactos el cobro y la clínica. Repeticiones y eventos fuera de orden conservan un pago ya aprobado. Una indisponibilidad temporal del proveedor se puede recuperar.

## 06 · P1 · Aprovisionamiento recuperable desde la central

**Hallazgo.** `apps/api/app/Services/SuperAdmin/TenantService.php:73–101` crea un tenant activo antes de completar dominio, suscripción y primer administrador. `app/Providers/TenancyServiceProvider.php:26–49` ejecuta creación de base, migraciones y seeders en línea, y registra el borrado de base en `TenantDeleted`. La central presenta la eliminación como lógica en `app/SuperAdmin/Http/Controllers/TenantController.php:89–93`. Verificar en entorno aislado qué eventos dispara la versión instalada antes de cambiar este flujo.

1. Registrar el alta como pendiente y publicar la clínica cuando base, migraciones, roles, dominio, suscripción y administrador estén listos. Permitir reanudar pasos de forma idempotente tras un fallo. Alinear la prueba configurada con `trial_ends_at`, hoy fijo en 14 días frente al valor de cobro configurable.
2. Verificar que el borrado desde central cumpla la retención esperada. Implementar recuperación verificable. Si se requiere purga definitiva, definirla como operación explícita con registro, política de retención y respaldo comprobado.
3. **Aceptación.** Un fallo intermedio deja un estado visible y recuperable. Reintentar no crea otro dominio, suscripción ni administrador. La eliminación lógica conserva la base y permite recuperar la clínica según la política.

## 07 · P1 · Cobro mensual consistente y concurrente

**Hallazgo.** `apps/api/app/Services/Saas/BillingService.php:23–129` selecciona por día del mes, comprueba existencia antes de insertar y calcula periodos de 30 días. La migración `apps/api/database/migrations/central/2026_09_11_000003_create_saas_payments_table.php` no impone unicidad por clínica y periodo. El día 29, 30 o 31 puede no existir y una caída del programador puede dejar cobros omitidos.

1. Definir calendario, zona horaria, regla de mes corto y significado del cobro manual. Reutilizar el mismo cálculo en el próximo cobro visible y en el programador.
2. Conciliar duplicados históricos antes de agregar una restricción por clínica y periodo normalizado. Hacer atómica la generación y permitir recuperar periodos pendientes.
3. **Aceptación.** Febrero, año bisiesto, cierre de mes, reintentos y ejecución simultánea con el alta manual producen un cargo por periodo previsto, sin huecos.

## 08 · P1 · Completar recuperación de contraseña y endurecer Next.js

**Hallazgo.** `apps/api/app/Notifications/TenantPasswordResetNotification.php:28–38` construye la URL a partir del host de la petición. En `apps/web/src/app` faltan las pantallas tenant de solicitud y reset. `apps/web/src/proxy.ts:24–56,90–104` borra la cookie ante cualquier fallo de `/auth/me`. Los handlers de login y del proxy backend incluyen detalles del upstream en respuestas 502.

1. Agregar recuperación pública en Next.js con rutas específicas hacia Laravel y respuestas uniformes para solicitar el enlace. Generar el enlace con el dominio verificado de la clínica y aplicar expiración y revocación según la ficha 03.
2. Distinguir sesión inválida, acceso denegado e indisponibilidad. Borrar la cookie ante credenciales inválidas y conservarla ante fallos transitorios. Acotar tiempos de espera, retirar detalles internos y aplicar validación de origen en las mutaciones autenticadas por cookie.
3. **Aceptación.** Un correo de prueba lleva al dominio tenant correcto y permite recuperar acceso. Una caída temporal de Laravel muestra error recuperable. Login, logout, descargas PDF y carga multipart conservan su contrato.

## 09 · P1 · Consistencia de agenda

**Hallazgo.** `apps/api/app/Services/Clinic/AppointmentService.php:45–69,206–238,548–587` comprueba disponibilidad antes de escribir sin serializar ambas operaciones. `app/Http/Controllers/Api/AppointmentConfirmationController.php:13–52` modifica estado en un GET, devuelve éxito para estados que no confirma y declara `JsonResponse` en una rama que devuelve una vista HTML.

1. Serializar cambios sobre la agenda del profesional dentro de una transacción de la base tenant y repetir la validación bajo el bloqueo. Unificar portal y personal y emitir efectos externos tras confirmar la escritura.
2. Servir una pantalla de confirmación por GET y aplicar el cambio por POST. Definir vigencia, uso por clínica y respuesta idempotente del enlace. Corregir los tipos de respuesta y los mensajes por estado.
3. **Aceptación.** Dos reservas simultáneas incompatibles dejan una cita y un conflicto controlado. Abrir el enlace no cambia datos. Confirmaciones válidas funcionan en HTML y JSON, las vencidas o canceladas muestran su estado real.

## 10 · P1 · Proteger la central y revisar canales de notificación

**Hallazgo.** `apps/api/routes/central.php:29–43` protege el panel por dominio y sesión, sin throttling explícito en las rutas de login y recuperación. `routes/api.php:65–72` devuelve al cliente el mensaje de error de la conexión central. `routes/channels.php:5–6` compara IDs de usuario como enteros aunque `User` usa UUID. `routes/api.php:402–408` registra el mismo patrón de canal con comparación de cadenas. El efecto de ese registro duplicado requiere confirmar el orden efectivo.

1. Añadir límites al login y a la recuperación central. Incorporar segundo factor para superadmins y auditoría de altas, suspensiones y pagos manuales. Restringir diagnósticos de infraestructura y responder con un estado genérico.
2. Unificar el registro de canales privados. Validar usuario y tenant en la autorización y revisar el namespace del canal publicado por `app/Events/NotificationCreated.php`.
3. **Aceptación.** Peticiones repetidas a la central reciben un límite controlado, y el health check público omite detalles de conexión. Cada usuario solo se suscribe a su canal en su clínica, con UUID completos.

## 11 · P2 · Reducir latencia y preparar operación

**Hallazgo.** `apps/web/src/proxy.ts:90–91` consulta `/auth/me`. El layout en `apps/web/src/app/(site)/layout.tsx:30–39` pide datos del tenant y vuelve a consultar el usuario de forma secuencial. `apps/api/app/Services/SuperAdmin/TenantService.php:177–182` consulta métricas al serializar cada clínica.

1. Medir llamadas y latencia por navegación. Consolidar la validación duplicada donde el flujo lo permita y paralelizar lecturas independientes. Evitar cachés compartidas de sesión o datos clínicos.
2. Medir el listado central con varias clínicas y mover conteos costosos a agregados si el tiempo crece por clínica. Añadir seguimiento de migraciones, alertas de colas y scheduler, y un ensayo de restauración por clínica con datos ficticios.
3. **Aceptación.** La navegación reduce llamadas redundantes a Laravel y mantiene validación de acceso. El listado central y la recuperación de una base se comprueban con más de una clínica.
