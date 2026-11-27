ngrok http --host-header=api.dental-system.test 80



# 🚀 Secuencia de Prompts para Codificación

**Instrucciones de uso:**

1. Abre este archivo y el `MASTER_CONTEXT.md` en tu IDE

2. Copia el prompt del paso actual y pégalo en la IA

3. La IA debe leer `MASTER_CONTEXT.md` ANTES de responder

4. Cuando termine un paso, **revisa el código, pruébalo, y solo entonces pasa al siguiente**

5. Si algo falla, NO avances — corrige primero

6. **TODOS los comandos los corre el USUARIO** (composer, npm, php artisan, curl/Postman, navegador, etc.). La IA NUNCA corre comandos ni hace pruebas propias — solo escribe código y entrega los comandos exactos de instalación/migración/build/verificación. La IA espera el resultado que el usuario le reporte antes de continuar (regla 13 de MASTER_CONTEXT.md)

---

## 📋 PASO 0 — Inicialización del contexto

> **Copia y pega este prompt al iniciar cada sesión de codificación:**

```

Vas a ayudarme a construir un SaaS multitenant para clínicas dentales en México.

ANTES DE CUALQUIER COSA:

1. Lee completamente el archivo MASTER_CONTEXT.md que está en la raíz del proyecto

2. Confirma que entendiste: stack, arquitectura multitenant, módulos, convenciones

3. NO escribas código todavía — solo hazme un resumen de 5 líneas de lo que entendiste

4. Pregúntame si hay algo que no te haya quedado claro

5. Actualizar archivo para ver pasos terminados y pendientes

//vamos paso 1 // actualizar
Cuando yo te diga "empezamos", iniciaremos analizando PROMPTS.md. con nuevas ideas el odontograma ya esta

```

---

## 🔧 PASO 1 — Setup del monorepo y estructura base

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 1: Crear la estructura base del monorepo y preparar el proyecto Laravel con stancl/tenancy.

4. Configuración de stancl/tenancy en config/tenancy.php:

   - Modo multi-database (una DB por tenant)

   - Resolución por subdominio

   - Bootstrappers: Database, Cache, Queue, Filesystem

   - DB Central: `dental_central` · DBs tenant: `tenant_{id}`

   - Storage con prefijo /{tenant_id}/

5. Modelo app/Models/Tenant.php con:

   - Campos: id (UUID), name, rfc, plan, status, settings (JSON), data, created_at

   - Relaciones: domains, subscription

   - Traits de stancl/tenancy (HasDomains, HasDataColumn, etc.)

6. Migraciones CENTRALES (database/migrations/central/):

   - create_tenants_table (plantilla stancl + campos custom)

   - create_domains_table (dominio ↔ tenant)

   - create_plans_table

   - create_subscriptions_table

   - (super_admins se hará en PASO 2)

7. Migraciones TENANT (database/migrations/tenant/):

   - create_users_table (con role, branch_id)

   - create_branches_table

   - create_patients_table (con curp, deduplicación por tenant)

   - create_appointments_table

   - create_waiting_list_entries_table

   - create_odontograms_table (data JSON)

   - create_clinical_notes_table

   - create_treatments_table

   - create_treatment_plans_table

   - create_invoices_table (SOLO informativo, sin campos SAT)

   - create_payments_table

   - create_notifications_table

   - create_notification_logs_table

   - create_inventory_items_table

   - create_documents_table

   - create_audit_logs_table

   - create_schedule_table y create_schedule_blocks_table (agenda, adelanto PASO 4)

8. Seeder central: DatabaseSeeder que cree:

   - 3 planes (starter, pro, enterprise) con sus límites

   - 1 super admin de prueba (en tabla super_admins del PASO 2)

   - 1 tenant demo con su dominio y seeder tenant

9. Seeder tenant: TenantDatabaseSeeder que cree:

   - 1 sucursal por defecto

   - 1 usuario admin por defecto

   - 5 pacientes de ejemplo

   - Catálogo inicial de procedimientos dentales

REGLAS:

- Los tenants NO llevan tenant_id en columnas: el aislamiento es por BD separada

- Usa UUIDs como PK en todas las tablas

- Incluye created_at, updated_at, deleted_at (soft deletes) en todas

- Agrega índices en campos de búsqueda frecuente

- Agrega constraints UNIQUE donde aplique (ej: patients.curp por tenant)

- Los campos JSON deben tener estructura documentada en comentarios

NO AVANCES AL PASO 2 HASTA QUE YO CONFIRME QUE ESTO FUNCIONA.

Al final, dame los comandos para:

- Crear la DB

- Correr migraciones centrales

- Correr seeders

- Verificar que todo funciona

```

## 🔐 PASO 2 — Autenticación (Super Admin + API tenant)

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 2: Implementar autenticación para las dos superficies del sistema: sesión de Super Admin (Laravel + Inertia) y API de autenticación para usuarios tenant (Sanctum). NO se construye ningún panel todavía (eso es el PASO 3) — solo login, logout y recuperación de contraseña.

### 2.1 — Middleware de autenticación

- app/Http/Middleware/InitializeTenancyByDomain.php (de stancl, configurado)
- app/Http/Middleware/EnsureSuperAdmin.php (verifica rol super_admin)
- app/Http/Middleware/EnsureTenantUser.php (verifica usuario pertenece al tenant)

### 2.2 — Modelo app/Models/User.php

- Campos: id, tenant_id (nullable para super admins), name, email, password, role, branch_id, avatar, last_login_at
- Roles: super_admin, clinic_admin, dentist, receptionist, assistant, accountant, patient
- Uses: HasRoles (spatie), Notifiable, HasFactory
- Relación: tenant, branch
- Método isSuperAdmin(), isTenantUser()

### 2.3 — Setup de Inertia + React + Tailwind en apps/api (solo infraestructura, sin páginas de negocio todavía)

- Instalar inertiajs/inertia-laravel, @inertiajs/react, Vite, Tailwind (paquetes confirmados del stack)
- Middleware HandleInertiaRequests
- resources/js/app.jsx como entrypoint, resources/views/app.blade.php como raíz
- Layout base resources/js/Layouts/AuthenticatedLayout.jsx (sidebar vacío por ahora, header con usuario/logout)
- Página resources/js/Pages/Auth/Login.jsx → login del Super Admin, sesión clásica de Laravel (auth estándar, NO Sanctum)
- Ruta /login en dominio central → Inertia::render('Auth/Login')

### 2.4 — API de autenticación tenant (Sanctum bearer token)

**Dominio tenant — SOLO API, sin vistas Laravel:**

- POST /api/auth/login → recibe email/password, valida contra la DB del tenant resuelto por subdominio, devuelve un Sanctum personal access token (bearer)
- POST /api/auth/logout → revoca el token actual
- GET /api/auth/me → devuelve el usuario autenticado y su rol
- POST /api/auth/forgot-password → envía email de recuperación
- POST /api/auth/reset-password → resetea con el token del email
- Configurar Sanctum en modo token (NO SPA/cookie compartida): el token se devuelve en el body de la respuesta; Next.js lo guarda en una cookie httpOnly propia (vía Route Handler / Server Action) y lo reenvía como `Authorization: Bearer` en cada request a la API — nunca se comparte cookie de sesión entre subdominios
- Todas las rutas /api/patients, /api/appointments, etc. protegidas con `auth:sanctum`

Next.js construye TODA la UI de login/logout/recuperación de contraseña para roles tenant (PASO 11-13) — Laravel solo expone estos endpoints.

Después del login, redirigir según rol:
  - super_admin → central.tudominio.mx/dashboard (Inertia, maneja su propia sesión)
  - clinic_admin/dentist/receptionist → {tenant}.tudominio.mx/dashboard (Next.js, PASO 12)
  - patient → {tenant}.tudominio.mx/portal (Next.js, PASO 13)
  - Ningún rol tenant ve una vista de Laravel — solo consumen la API vía bearer token

### 2.5 — Recuperación de contraseña

- Super Admin: flujo estándar de Laravel (notificación de reset, página Inertia resources/js/Pages/Auth/ForgotPassword.jsx y ResetPassword.jsx)
- Tenant: los endpoints de 2.4 (/api/auth/forgot-password, /api/auth/reset-password), probados por curl/Postman — sin UI Laravel del lado tenant

REGLAS:

- Usa spatie/laravel-permission para roles y permisos
- Nada de Filament, en ningún dominio
- No mezcles lógica central con lógica tenant
- Todos los textos de UI en español México

NO AVANCES AL PASO 3 HASTA QUE YO CONFIRME.

Dame los comandos para verificar manualmente:

- Crear super admin via artisan
- Login como super admin (navegador, Inertia)
- Login como usuario de tenant (curl/Postman contra /api/auth/login — aún no hay UI, eso es Next.js en PASO 11-13)

```

---

## 🖥️ PASO 3 — Super Admin: Inertia + React + Tailwind

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 3: Construir el panel completo de Super Admin sobre Inertia + React + Tailwind, dentro de apps/api (dominio central). Reemplaza lo que en versiones anteriores de este plan iba en Filament.

ENTREGABLES:

1. Layout (resources/js/Layouts/AuthenticatedLayout.jsx, completar el del PASO 2):

   - Sidebar con menú: Dashboard, Tenants, Planes, Suscripciones

   - Header con: usuario, logout

2. Página de Tenants (resources/js/Pages/Tenants/):

   - Index.jsx → listar todos los tenants con status, plan, usuarios, pacientes; filtros por plan, status, fecha de creación

   - Create.jsx → wizard de creación (datos → plan → admin inicial); al enviar, crea la DB del tenant vía el pipeline de stancl y el admin inicial dentro de esa DB

   - Edit.jsx → editar tenant (cambiar plan, status, settings)

   - Acciones desde Index: suspender, reactivar, eliminar (soft delete)

3. Página de Planes (resources/js/Pages/Plans/):

   - Index.jsx, Create.jsx, Edit.jsx → CRUD completo de planes

4. Página de Suscripciones (resources/js/Pages/Subscriptions/):

   - Index.jsx → ver suscripciones activas (solo lectura por ahora)

5. Dashboard (resources/js/Pages/Dashboard.jsx):

   - Total tenants activos

   - MRR (Monthly Recurring Revenue)

   - Tenants por plan

   - Tenants creados últimos 30 días

6. Controllers en app/SuperAdmin/Http/Controllers/:

   - TenantController, PlanController, SubscriptionController, DashboardController

   - Todos devuelven Inertia::render('Pagina/Nombre', [...]), validan con Form Requests dedicados en app/SuperAdmin/Http/Requests/

   - La lógica de creación de tenant (wizard) vive en un Service, no en el Controller

7. Rutas (routes/central.php):

   - Todas protegidas por `auth` + `EnsureSuperAdmin`

REGLAS:

- Todo el código de negocio (creación de tenant, wizard, cálculo de MRR) en Services, no en Controllers
- Form Requests para validación, nunca $request->validate() inline
- Tailwind para estilos, sin librería de componentes adicional salvo que se pida explícitamente
- Todos los textos en español México
- Nada de Filament

NO AVANCES AL PASO 4 HASTA QUE YO CONFIRME.

Dame los comandos para verificar manualmente:

- Crear tenant de prueba desde el wizard (navegador)
- Editar el plan de un tenant
- Ver el dashboard con métricas

```

---

## 👥 PASO 4 — Módulo Pacientes

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 4: Implementar el módulo completo de Pacientes.

ENTREGABLES:

1. Modelo app/Modules/Patients/Models/Patient.php con:

   - Campos: id, tenant_id, branch_id, first_name, last_name, email, phone, curp (unique per tenant), rfc, birth_date, gender, address, city, state, postal_code, occupation, emergency_contact_name, emergency_contact_phone, medical_conditions (JSON), allergies (JSON), medications (JSON), notes, photo_path, tags (JSON), status (active/inactive), created_at, updated_at, deleted_at

   - Relaciones: appointments, clinical_notes, odontograms, treatments, invoices, documents

   - Scopes: active(), search($term), byTag($tag)

   - Accessors: full_name, age

   - Validación CURP con regex oficial mexicano

2. Services:

   - app/Modules/Patients/Services/PatientService.php:

     - create(array $data): Patient

     - update(Patient $patient, array $data): Patient

     - delete(Patient $patient): void (soft delete)

     - findByCurp(string $curp): ?Patient

     - search(string $term, array $filters): LengthAwarePaginator

     - merge(Patient $keep, Patient $discard): Patient (fusión de duplicados)

3. Controllers API:

   - app/Modules/Patients/Http/Controllers/PatientController.php:

     - index() → lista paginada con filtros

     - store(StorePatientRequest) → crea paciente

     - show(Patient) → detalle con relaciones

     - update(UpdatePatientRequest, Patient) → actualiza

     - destroy(Patient) → soft delete

     - search() → búsqueda avanzada

     - merge(MergePatientsRequest) → fusión

4. Form Requests:

   - StorePatientRequest: validación completa (CURP regex, email, teléfono México)

   - UpdatePatientRequest

   - MergePatientsRequest

5. API Resources:

   - PatientResource: transforma paciente para API

   - PatientCollection: lista paginada

6. Rutas (routes/api.php):

   - GET /patients

   - POST /patients

   - GET /patients/{patient}

   - PUT /patients/{patient}

   - DELETE /patients/{patient}

   - POST /patients/search

   - POST /patients/merge

   Todas protegidas con middleware tenant + auth

7. Events y Listeners:

   - PatientCreated → enviar email de bienvenida

   - PatientUpdated → log en audit_logs

9. Seeder específico:

   - PatientSeeder: 20 pacientes de ejemplo con datos realistas mexicanos

REGLAS:

- CURP único POR TENANT (no global)

- Validación de CURP con algoritmo oficial mexicano (18 caracteres, regex + dígito verificador)

- Campos JSON (medical_conditions, allergies, medications, tags) con estructura documentada

- Soft deletes en todas las operaciones

- Auditoría de cambios en patient (qué cambió, quién, cuándo)

NO AVANCES AL PASO 5 HASTA QUE YO CONFIRME.

Dame ejemplos de requests/responses JSON para que pueda probar con Postman.

```

---

## 📅 PASO 5 — Módulo Agenda y Citas

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 5: Implementar el módulo completo de Agenda y Citas.

ENTREGABLES:

1. Modelo app/Modules/Appointments/Models/Appointment.php con:

   - Campos: id, tenant_id, branch_id, patient_id, dentist_id, appointment_type_id, start_at (datetime), end_at (datetime), status (scheduled/confirmed/in_progress/completed/cancelled/no_show), notes, cancellation_reason, reminder_sent_at, confirmed_at, checked_in_at

   - Relaciones: patient, dentist, branch, appointmentType, clinicalNote, treatment

   - Scopes: today(), upcoming(), byDentist($id), byStatus($status), inRange($from, $to)

2. Modelo AppointmentType:

   - Campos: id, tenant_id, name, duration_minutes, color, is_active, description

   - Tipos por defecto: Primera vez (60min), Control (30min), Urgencia (45min), Limpieza (45min), Cirugía (90min), Ortodoncia (30min)

3. Modelo Schedule (horarios de trabajo del dentista):

   - Campos: id, tenant_id, user_id, day_of_week (0-6), start_time, end_time, break_start, break_end, is_working_day

   - Scopes: forDay($day), active()

4. Modelo ScheduleBlock (bloqueos: vacaciones, capacitación, etc.):

   - Campos: id, tenant_id, user_id, start_at, end_at, reason, type (vacation/training/maintenance/personal)

5. Services:

   - AppointmentService:

     - create(array $data): Appointment (valida solapamientos, horarios, etc.)

     - update(Appointment, array $data): Appointment

     - cancel(Appointment, string $reason): void

     - confirm(Appointment): void

     - checkIn(Appointment): void

     - complete(Appointment): void

     - markNoShow(Appointment): void

     - getAvailability(int $dentistId, Carbon $date, int $typeId): array (slots disponibles)

     - checkConflicts(Carbon $start, Carbon $end, int $dentistId, ?int $excludeId): bool

     - sendReminders(): void (job para recordatorios)

6. Controllers API:

   - AppointmentController:

     - index() → lista con filtros (fecha, dentista, status)

     - store(StoreAppointmentRequest)

     - show(Appointment)

     - update(UpdateAppointmentRequest, Appointment)

     - cancel(CancelAppointmentRequest, Appointment)

     - confirm(Appointment)

     - checkIn(Appointment)

     - complete(Appointment)

     - availability(AvailabilityRequest) → slots disponibles

     - calendar(CalendarRequest) → vista calendario (por dentista, sucursal, rango)

7. Form Requests con validaciones:

   - StoreAppointmentRequest: valida que no haya solapamiento, que el dentista trabaje ese día, que no esté bloqueado, que el paciente no tenga otra cita a la misma hora

   - UpdateAppointmentRequest

   - CancelAppointmentRequest: motivo obligatorio si es < 24h antes

   - AvailabilityRequest: dentist_id, date, appointment_type_id

8. Jobs:

   - SendAppointmentReminderJob: envía email/SMS 24h y 2h antes

   - SendAppointmentConfirmationJob: envía link de confirmación

   - MarkMissedAppointmentsJob: corre cada hora, marca como no_show las citas pasadas sin check-in

9. Commands:

   - php artisan appointments:send-reminders (cada hora)

   - php artisan appointments:mark-no-shows (cada hora)

10. Rutas API:

    - GET /appointments

    - POST /appointments

    - GET /appointments/{appointment}

    - PUT /appointments/{appointment}

    - POST /appointments/{appointment}/cancel

    - POST /appointments/{appointment}/confirm

    - POST /appointments/{appointment}/check-in

    - POST /appointments/{appointment}/complete

    - GET /appointments/availability

    - GET /appointments/calendar

12. Seeder:

    - AppointmentTypeSeeder: tipos por defecto

    - ScheduleSeeder: horarios de ejemplo para 3 dentistas

    - AppointmentSeeder: 50 citas de ejemplo (pasadas, presentes, futuras)

REGLAS:

- Zona horaria: America/Mexico_City en UI, UTC en DB

- Validación de solapamientos OBLIGATORIA

- Los recordatorios deben ser jobs en cola (no síncronos)

- Estados de cita deben seguir flujo: scheduled → confirmed → in_progress → completed (o cancelled/no_show)

NO AVANCES AL PASO 6 HASTA QUE YO CONFIRME.

Dame ejemplos de requests/responses y el payload del job de recordatorio.

```

---

## 🪑 PASO 6 — Módulo Cola de Sala de Espera

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 6: Implementar la cola de sala de espera en tiempo real.

ENTREGABLES:

1. Modelo app/Modules/WaitingList/Models/WaitingListEntry.php:

   - Campos: id, tenant_id, branch_id, patient_id, appointment_id (nullable), dentist_id, status (waiting/in_chair/in_xray/in_checkout/completed/no_show), priority (normal/urgent/pregnant/disability), position, estimated_wait_minutes, checked_in_at, called_at, started_at, finished_at, notes

   - Relaciones: patient, appointment, dentist, branch

   - Scopes: active(), byBranch($id), byStatus($status)

2. Services:

   - WaitingListService:

     - checkIn(int $patientId, ?int $appointmentId, int $priority): WaitingListEntry

     - call(WaitingListEntry $entry): void (marca como llamado)

     - startChair(WaitingListEntry $entry): void (in_chair)

     - complete(WaitingListEntry $entry): void

     - markNoShow(WaitingListEntry $entry): void

     - reorder(array $entryIds): void (reordenar manualmente)

     - getQueue(int $branchId): Collection (lista ordenada por posición)

     - calculateEstimatedWait(int $branchId): int (minutos)

     - broadcastQueueUpdate(int $branchId): void (evento real-time)

3. Controllers API:

   - WaitingListController:

     - index() → cola actual de la sucursal

     - checkIn(CheckInRequest) → agregar a cola

     - call(WaitingListEntry) → llamar paciente

     - startChair(WaitingListEntry)

     - complete(WaitingListEntry)

     - markNoShow(WaitingListEntry)

     - reorder(ReorderRequest)

     - tv() → vista para TV de sala de espera (pública, solo lectura)

4. Events (broadcasting con Reverb):

   - WaitingListUpdated: se emite cuando cambia la cola (broadcast al canal tenant_{id}_waiting_list)

   - PatientCalled: se emite cuando llaman a un paciente (broadcast + notificación al paciente)

5. Channels (routes/channels.php):

   - tenant.{tenant}.waiting_list → solo usuarios del tenant

   - tenant.{tenant}.patient.{patientId} → solo el paciente específico

6. Vista TV (ruta pública):

   - GET /waiting-list/tv → página que muestra:

     - Pacientes en espera (nombre + posición)

     - Paciente siendo atendido

     - Tiempo estimado de espera

     - Se actualiza en tiempo real con Laravel Reverb

   - Diseño grande, legible desde lejos, con animaciones suaves

REGLAS:

- Tiempo real con Laravel Reverb (no polling)

- La vista TV debe ser accesible sin login (pero con token de sucursal)

- Prioridades: urgent > pregnancy > disability > normal

- Posición se recalcula automáticamente al agregar/quitar

NO AVANCES AL PASO 7 HASTA QUE YO CONFIRME.

```

---

## 🦷 PASO 7 — Módulo Odontograma

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 7: Implementar el odontograma interactivo.

ENTREGABLES:

1. Modelo app/Modules/Odontogram/Models/Odontogram.php:

   - Campos: id, tenant_id, patient_id, version, data (JSONB), notes, created_by, created_at

   - Relaciones: patient, createdBy (User)

   - El JSONB tiene esta estructura:

     {

       "teeth": {

         "11": {

           "surfaces": {

             "mesial": {"status": "healthy", "treatment": null},

             "distal": {"status": "filling", "treatment": "resin", "date": "2026-08-15"},

             "buccal": {"status": "caries", "treatment": null},

             "lingual": {"status": "healthy", "treatment": null},

             "occlusal": {"status": "crown", "treatment": "porcelain", "date": "2025-03-10"}

           },

           "global_status": "partially_treated",

           "notes": "Paciente reporta sensibilidad"

         },

         // ... 32 dientes (adulto) o 20 (infantil)

       },

       "periodontal": {

         "pocket_depths": {

           "11": [3, 2, 3, 2, 3, 2],  // 6 puntos de sondaje

           // ...

         },

         "bleeding": {"11": [false, true, false, false, true, false]},

         "mobility": {"11": 0}  // grado 0-3

       },

       "annotations": [

         {"x": 100, "y": 200, "text": "Lesión observada", "date": "2026-08-19"}

       ],

       "metadata": {

         "notation": "FDI",  // FDI, Universal, Palmer

         "dentition": "permanent",  // permanent, deciduous

         "last_updated": "2026-08-19T10:30:00Z"

       }

     }

2. Services:

   - OdontogramService:

     - getCurrent(int $patientId): Odontogram (última versión)

     - createVersion(int $patientId, array $data): Odontogram (nueva versión)

     - updateTooth(int $patientId, int $toothNumber, string $surface, array $data): Odontogram

     - updatePeriodontal(int $patientId, array $data): Odontogram

     - addAnnotation(int $patientId, array $annotation): Odontogram

     - getHistory(int $patientId): Collection (todas las versiones)

     - compareVersions(int $version1, int $version2): array (diff)

3. Controllers API:

   - OdontogramController:

     - show(int $patientId) → odontograma actual

     - update(UpdateOdontogramRequest, int $patientId) → nueva versión

     - updateTooth(UpdateToothRequest, int $patientId)

     - history(int $patientId) → historial de versiones

     - compare(CompareRequest, int $patientId) → diff entre versiones

4. Validaciones:

   - Número de diente: 11-48 (adulto), 51-85 (infantil) según FDI

   - Superficies válidas: mesial, distal, buccal, lingual, occlusal, incisal

   - Estados válidos: healthy, caries, filling, crown, implant, absent, fracture, root_fragment, etc.

NO AVANCES AL PASO 8 HASTA QUE YO CONFIRME.

Nota: el componente visual del odontograma (React) se hará en Next.js en un paso posterior.

```

---

## 📝 PASO 8 — Módulo Historia Clínica

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 8: Implementar notas clínicas SOAP.

ENTREGABLES:

1. Modelo app/Modules/ClinicalRecord/Models/ClinicalNote.php:

   - Campos: id, tenant_id, patient_id, appointment_id, dentist_id, template_id (nullable), subject (texto), objective (texto), assessment (texto), plan (texto), diagnosis (JSON), procedures_done (JSON), prescriptions (JSON), attachments (JSON), signed_at, signed_by, is_locked, notes

   - Relaciones: patient, appointment, dentist, template

   - Una vez firmada (signed_at no null), NO se puede editar (is_locked = true)

2. Modelo ClinicalNoteTemplate:

   - Campos: id, tenant_id, name, specialty, content (JSON con placeholders), is_default

   - Plantillas por defecto: Endodoncia, Ortodoncia, Cirugía, Limpieza, Examen general

3. Services:

   - ClinicalNoteService:

     - create(array $data): ClinicalNote

     - update(ClinicalNote, array $data): ClinicalNote (solo si no está firmada)

     - sign(ClinicalNote, User $dentist): ClinicalNote (bloquea edición)

     - lock(ClinicalNote): void

     - addAttachment(ClinicalNote, UploadedFile $file): ClinicalNote

     - getPatientHistory(int $patientId): Collection

     - exportToPdf(ClinicalNote): string (ruta del PDF)

4. Controllers API:

   - ClinicalNoteController:

     - index(int $patientId) → historial del paciente

     - store(StoreClinicalNoteRequest)

     - show(ClinicalNote)

     - update(UpdateClinicalNoteRequest, ClinicalNote)

     - sign(ClinicalNote) → firma y bloquea

     - exportPdf(ClinicalNote) → descarga PDF

     - templates() → lista de plantillas

5. Events:

   - ClinicalNoteSigned → log de auditoría (quién firmó, cuándo, qué nota)

   - ClinicalNoteCreated → notificación al paciente (si tiene portal)

REGLAS:

- NOM-004-SSA3-2012: notas firmadas son inmutables

- Auditoría obligatoria de quién firma y cuándo

- PDF exportable con todos los datos

NO AVANCES AL PASO 9 HASTA QUE YO CONFIRME.

```

---

## 💰 PASO 9 — Módulo Facturación Informativa (PDF, sin SAT)

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 9: Implementar facturación INFORMATIVA en PDF (SIN timbrado SAT).

ENTREGABLES:

1. Modelo app/Modules/Billing/Models/Invoice.php:

   - Campos: id, tenant_id, patient_id, branch_id, invoice_number (auto por tenant), serie (A, B, etc.), issued_at, due_at, subtotal, tax_rate, tax_amount, total, discount, status (draft/issued/paid/partial/cancelled), notes, pdf_path, items (JSON)

   - items JSON estructura:

     [

       {"description": "Limpieza dental", "quantity": 1, "unit_price": 800, "total": 800},

       {"description": "Resina diente 11", "quantity": 1, "unit_price": 1200, "total": 1200}

     ]

   - Relaciones: patient, payments

2. Modelo Payment:

   - Campos: id, tenant_id, invoice_id, amount, payment_method (cash/card/transfer), reference, paid_at, received_by

   - Relaciones: invoice

3. Services:

   - InvoiceService:

     - createFromTreatment(Treatment $treatment): Invoice

     - createFromItems(array $items, int $patientId): Invoice

     - issue(Invoice): Invoice (cambia status a issued, genera PDF)

     - addPayment(Invoice, array $data): Payment

     - cancel(Invoice, string $reason): Invoice

     - generatePdf(Invoice): string (ruta en S3)

     - getNextInvoiceNumber(int $tenantId, string $serie): string

   - InvoiceNumberGenerator:

     - generate(int $tenantId, string $serie): string (formato: A-0001, A-0002, ...)

4. Controllers API:

   - InvoiceController:

     - index() → lista con filtros

     - store(StoreInvoiceRequest)

     - show(Invoice)

     - issue(Invoice) → emite y genera PDF

     - addPayment(AddPaymentRequest, Invoice)

     - cancel(CancelInvoiceRequest, Invoice)

     - downloadPdf(Invoice) → descarga PDF

     - sendByEmail(Invoice) → envía PDF al paciente

5. Vista PDF (resources/views/invoices/pdf.blade.php):

   - Logo de la clínica (del tenant)

   - Datos fiscales del tenant (RFC, razón social, dirección)

   - Datos del paciente

   - Número de factura, serie, fecha

   - Tabla de conceptos (descripción, cantidad, precio, total)

   - Subtotal, impuestos, total

   - Leyenda: "Este documento NO es un CFDI timbrado ante el SAT. Es un comprobante informativo interno."

   - Diseño limpio y profesional

REGLAS:

- Numeración independiente POR TENANT y POR SERIE

- PDF debe incluir leyenda clara de que NO es CFDI

- Guardar PDF en S3 con prefijo /{tenant_id}/invoices/

- No permitir editar una factura emitida (solo cancelar)

NO AVANCES AL PASO 10 HASTA QUE YO CONFIRME.

```

---

## 📧 PASO 10 — Módulo Notificaciones Omnicanal

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 10: Implementar motor de notificaciones (email, SMS, WhatsApp).

ENTREGABLES:

1. Modelos:

   - NotificationTemplate: id, tenant_id, name, channel (email/sms/whatsapp), subject, body (con placeholders {{variable}}), is_active

   - NotificationLog: id, tenant_id, recipient_type, recipient_id, channel, template_id, status (pending/sent/delivered/failed), sent_at, delivered_at, failed_at, error_message, provider_message_id, payload (JSON)

2. Services:

   - NotificationService:

     - send(string $channel, string $recipient, string $templateName, array $variables, ?int $tenantId): NotificationLog

     - sendEmail(string $to, string $templateName, array $variables): NotificationLog

     - sendSms(string $phone, string $templateName, array $variables): NotificationLog

     - sendWhatsApp(string $phone, string $templateName, array $variables): NotificationLog

     - schedule(string $channel, string $recipient, string $templateName, array $variables, Carbon $sendAt): NotificationLog

     - retry(NotificationLog $log): void

   - TemplateRenderer:

     - render(NotificationTemplate $template, array $variables): string

3. Jobs (todos en cola Horizon):

   - SendEmailJob

   - SendSmsJob

   - SendWhatsAppJob

   - ProcessScheduledNotificationsJob (corre cada minuto)

4. Providers integrados (configurables por tenant):

   - Email: SMTP (config del tenant o global)

   - SMS: Twilio (API key en .env global o por tenant)

   - WhatsApp: Meta Cloud API (token en .env global o por tenant)

5. Templates por defecto (seeder):

   - appointment_confirmation (email + sms + whatsapp)

   - appointment_reminder_24h

   - appointment_reminder_2h

   - appointment_cancellation

   - welcome_patient

   - invoice_issued

   - prescription_ready

6. Controllers API:

   - NotificationController:

     - logs() → historial de notificaciones enviadas

     - templates() → lista de plantillas

     - updateTemplate(UpdateTemplateRequest, NotificationTemplate)

     - testSend(TestSendRequest) → envío de prueba

     - stats() → métricas (enviadas, entregadas, fallidas)

REGLAS:

- TODO asíncrono (jobs en cola)

- Reintentos exponenciales (3 intentos: 1min, 5min, 15min)

- Log de TODO (éxitos y fallos)

- Templates editables por tenant

- Respetar opt-out del paciente

NO AVANCES AL PASO 11 HASTA QUE YO CONFIRME.

```

---

## 🎨 PASO 11 — Next.js: Setup y Layout Tenant-Aware

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 11: Configurar Next.js con layout tenant-aware.

NOTA DE ESTADO: este paso ya está codificado (ver MASTER_CONTEXT.md). Lo que queda de este paso es VALIDAR punto por punto. El auth en `apps/web` usa **Zustand store (estado de sesión) + cookie httpOnly (transporte del token)** — NO token en localStorage/store, y el cliente NUNCA llama a Laravel directo (va por el proxy `/api/backend/*`).

ENTREGABLES (estado actual):

1. Setup inicial apps/web/:

   - Next.js 16 con App Router (no 14)

   - TypeScript estricto

   - Tailwind CSS v4

   - shadcn/ui: `npx shadcn@latest init` + `npx shadcn@latest add button` → crea `components.json` + `src/components/ui/*`

   - Zustand instalado (^5) para el auth store

   - Estructura de carpetas según MASTER_CONTEXT.md (sin segmento [tenant])

2. Proxy (src/proxy.ts, ex-middleware Next 16):

   - Detecta subdominio (ej: sonrisa.tudominio.mx) vía `tenantSlugFromHost`

   - Si es {tenant}.tudominio.mx → layout tenant (headers x-tenant-slug/x-tenant-host/x-pathname)

   - Si es tudominio.mx (sin subdominio) → marketing

   - central.tudominio.mx NO se sirve desde Next.js — ese dominio va directo a apps/api (Super Admin en Inertia)

   - Protege rutas por rol leyendo la cookie httpOnly server-side y redirige a /login

3. Auth (Zustand store + cookie httpOnly):

   - Token Sanctum SOLO en cookie httpOnly (`sgd_token`, `__Host-sgd_token` en prod): server-only, inmune a XSS, sin dominio → aislamiento por subdominio

   - Estado de sesión en Zustand (`src/stores/auth-store.ts` + `src/hooks/use-auth.ts` + `AuthProvider`) — NUNCA el token

   - Route Handlers `/api/auth/login|logout` fijan/limpian la cookie

   - Proxy backend `src/app/api/backend/[...path]/route.ts`: cliente → /api/backend/* → Next.js lee cookie → `Authorization: Bearer` + `X-Tenant` hacia Laravel

   - `src/lib/client-api.ts` (`clientApiFetch`) para TanStack Query del cliente

4. Layouts:

   - app/layout.tsx → root layout (providers globales)

   - app/(site)/layout.tsx → layout tenant-aware: lee tenant (GET /api/tenant/info) y usuario (cookie), envuelve en AuthProvider y elige shell autenticado/público

5. Componentes base:

   - SIEMPRE shadcn/ui (registro base-luma, @base-ui/react) para toda la UI — no clases hand-rolled

   - components/layout/authenticated-shell.tsx (sidebar + header + usuario + logout)

   - components/tenant-nav.tsx (menú por rol)

   - components/logout-button.tsx

   - components/providers/auth-provider.tsx

   - components/ui/* (shadcn: Button, Input, Label, Card, etc.)

   - Composición con el prop `render` de base-ui (no asChild de radix)

6. Librerías de API:

   - lib/api.ts → apiFetch server-side (Laravel directo con token explícito)

   - lib/client-api.ts → clientApiFetch (vía proxy /api/backend/*)

   - lib/auth.ts + lib/auth-utils.ts → helpers de cookie, guards de rutas/roles

   - lib/tenant.ts, lib/env.ts, lib/auth-types.ts

7. Páginas iniciales:

   - app/(site)/page.tsx → con slug: dashboard de módulos; sin slug: marketing

   - app/(site)/login/page.tsx + login-form.tsx → login (setAuth en store)

   - app/(site)/portal/ + patients/ + appointments/ + waiting-list/ + billing/ + settings/ → placeholders

8. Variables de entorno (.env.local):

   - NEXT_PUBLIC_API_URL

   - NEXT_PUBLIC_TENANT

   - NEXT_PUBLIC_CENTRAL_DOMAIN

   - NEXT_PUBLIC_TENANT_DOMAIN_SUFFIX

REGLAS:

- Server Components por defecto

- Client Components solo cuando sea necesario

- TypeScript estricto (no any)

- shadcn/ui para todo (no componentes custom sin razón)

- El token NUNCA en Zustand/localStorage — solo cookie httpOnly

- El cliente NUNCA llama a Laravel directo — siempre vía /api/backend/*

- Responsive desde el día 1

NO AVANCES AL PASO 12 HASTA QUE YO CONFIRME.

```

---

## 🖥️ PASO 12 — Next.js: Dashboard de Clínica

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 12: Implementar las páginas principales del dashboard de clínica.

ENTREGABLES:

1. Página de Pacientes (app/[tenant]/(dashboard)/patients/):

   - page.tsx → lista de pacientes (tabla con filtros, búsqueda, paginación)

   - new/page.tsx → formulario crear paciente

   - [id]/page.tsx → detalle del paciente (tabs: datos, citas, historial, odontograma, facturas)

   - [id]/edit/page.tsx → editar paciente

   - Componentes: PatientTable, PatientFilters, PatientForm, PatientDetailTabs

2. Página de Agenda (app/[tenant]/(dashboard)/appointments/):

   - page.tsx → vista calendario (día/semana/mes)

   - new/page.tsx → crear cita

   - [id]/page.tsx → detalle de cita

   - Componentes: Calendar (usar @fullcalendar/react o similar), AppointmentForm, AppointmentDetail

2b. Página de Horarios (app/[tenant]/(dashboard)/horarios/):

   - page.tsx → gestión de horarios de atención por dentista

   - Visible solo para roles clinic_admin y dentist

   - El dentista define sus días laborables (Lun-Dom): toggle activo/descanso, hora de entrada/salida, intervalo de descanso

   - El admin selecciona el dentista (lista de dentistas) y edita su horario

   - Se guarda en lote vía POST /schedules/bulk (reemplaza la semana completa; días no enviados se eliminan)

   - Componentes: SchedulesIndex, ScheduleEditor

3. Página de Cola de Espera (app/[tenant]/(dashboard)/waiting-list/):

   - page.tsx → cola en tiempo real (lista ordenada, botones llamar/atender)

   - tv/page.tsx → vista TV (pantalla completa, tiempo real)

   - Componentes: WaitingListQueue, WaitingListCard, WaitingListTV

4. Página de Odontograma (app/[tenant]/(dashboard)/patients/[id]/odontogram/):

   - page.tsx → odontograma interactivo

   - Componentes: OdontogramViewer, OdontogramTooth, OdontogramSurface, PeriodontalChart

   - El componente visual del odontograma (SVG interactivo) debe:

     - Mostrar 32 dientes (adulto) con 5 superficies cada uno

     - Colorear según estado (sano, caries, empaste, corona, etc.)

     - Permitir click en superficie para cambiar estado

     - Zoom, pan

     - Leyenda de colores

5. Página de Historia Clínica (app/[tenant]/(dashboard)/patients/[id]/clinical-notes/):

   - Se integra como pestaña "Historial" dentro del expediente del paciente (PatientDetailTabs → PatientHistoryTab)

   - Lista de notas con badge Borrador/Firmada; click → ClinicalNoteDetail (Sheet) con edición de borrador y botón "Firmar nota" (bloquea la nota, NOM-004)

   - El tab Historial es SOLO lista: la creación/edición de notas se hace desde el tab Odontograma (el odontograma es el centro de la historia clínica)

   - Componentes: ClinicalNoteList, ClinicalNoteForm, ClinicalNoteDetail

6. Tab Odontograma (expediente del paciente → PatientDetailTabs → OdontogramTab):

   - Odontograma de solo lectura (por ahora) con dientes clickeables coloreados por estado: viewer (OdontogramViewer) + leyenda + filas superior/inferior

   - Click en diente → ToothHistorySheet: estado, superficies, notas del diente y notas SOAP vinculadas (filtradas por procedures_done[].tooth === tooth)

   - Botón "Nueva nota" → Sheet con ClinicalNoteForm, preseleccionando el diente seleccionado (defaultTooth)

   - ClinicalNoteForm incluye "Procedimientos realizados" (useFieldArray): nombre del procedimiento + selector de diente (ADULT_FDI_TEETH) → procedures_done[{name, tooth}]

   - Componentes: OdontogramViewer, ToothHistorySheet, OdontogramTab, ClinicalNoteForm (procedures_done)

> **NOTA DE RESPALDO:** La sección 5 y 6 de arriba describen la idea ORIGINAL
> (nota SOAP manual como centro, procedimientos guardados en el JSON
> `clinical_notes.procedures_done`). Ese diseño quedó como respaldo. El diseño
> FINAL aprobado se describe en la sección "6A" siguiente y reemplaza ese flujo:
> **Treatments como fuente única** + **el tratamiento dispara la nota borrador**.
> Las notas firmadas antiguas con `procedures_done` JSON se siguen leyendo por
> compatibilidad (NOM-004: inmutables).

6A. **Diseño FINAL — Treatments como fuente única (el tratamiento dispara la nota borrador):**

   - Decisión: la duplicación entre `clinical_notes.procedures_done` (JSON) y la tabla
     `treatments` se resuelve usando **`treatments` como fuente única**. El odontograma
     queda de solo lectura (snapshot de `odontograms`); el historial del diente se arma
     con los treatments vinculados.

   - Flujo aprobado (Opción A + agrupación por visita/día): al registrar un procedimiento
     desde el odontograma (click en diente → "Registrar procedimiento", select del
     catálogo `procedures` + superficie opcional + precio autocompletado), el backend:
     1. Busca una nota borrador activa del mismo `patient_id`+`dentist_id` sin firmar
        (la más reciente); si no existe, crea una con subject autollenado
        `"Procedimiento: {name} en diente {tooth}"`.
     2. Crea el `treatment` (status=completed, performed_at=hoy, clinical_note_id,
        dentist_id=auth) vinculado a esa nota.
   - El tab Historial lista las notas (auto-generadas + manuales) con badge
     Borrador/Firmada; el dentista completa el SOAP del borrador y lo firma (NOM-004).

   - Cambios backend (apps/api):
     - Migración `add_clinical_note_id_to_treatments_table`: columna `clinical_note_id`
       (uuid nullable, FK `clinical_notes` onDelete set null, índice).
     - `ClinicalNote::treatments()` hasMany; `Treatment::note()` belongsTo.
     - Nuevo `TreatmentController` + `TreatmentService` (hoy solo existe vía
       treatment-plans): `POST /treatments` valida `patient_id`, `procedure_id`
       (nullable), `name`, `tooth_number`, `surface`, `price_mxn`.
     - `ClinicalNoteService::store/update`: si llega `treatments` en el payload, los
       crea/vincula a la nota (patrón `TreatmentPlanService`); deja de escribir
       `procedures_done` JSON.
     - Reglas `treatments.*` en `Store/UpdateClinicalNoteRequest` + nuevo
       `StoreTreatmentRequest`.
     - `ClinicalNoteResource` agrega `treatments`; `TreatmentResource` agrega `note_id`.

   - Cambios frontend (apps/web):
     - `components/ui/sheet.tsx`: prop `size` (`sm|md|lg|xl|2xl`) que reemplaza el
       `max-w` de la base (arregla el ancho de los sheets de la nota/historial).
     - `ToothHistorySheet` agrega botón "Registrar procedimiento" → `POST /treatments`
       → invalida notas+tratamientos.
     - `lib/clinical-notes.ts`: tipo `NoteTreatment`, payload con `treatments`, hook
       `useProcedures()`; `lib/treatments.ts`: `useCreateTreatment`.
     - `ClinicalNoteForm` mantiene SOAP + procedimientos (treatments) para
       completar/firmar borradores.
     - `ToothHistorySheet`/`ClinicalNoteDetail` renderizan treatments (diente/superficie/
       precio) con fallback a `procedures_done` para notas firmadas antiguas.

6B. **Odontograma vivo (aprobado 2026-08-20) — flujo estilo clínica real:**

   - Modelo mental (DenPro y similares): el dentista ve UNA gráfica siempre actualizada.
     Cada cambio conserva el estado anterior como snapshot interno invisible (las versiones
     del PASO 7 se mantienen; la UI NUNCA muestra números de versión).
   - Flujo completo: diagnóstico (cambiar estado del diente) → ejecución (registrar
     procedimiento → treatment + nota borrador) → auto-sync (el diente cambia de color solo)
     → historial por diente (punto + tooltip con conteo).

   - Cambios backend:
     - Constantes en `App\Models\Odontogram`: `TOOTH_STATUSES` (los 8 estados) y
       `RESULT_STATUSES` (filling/crown/implant/absent/root_fragment — estados resultado;
       caries/fracture son diagnóstico, nunca resultado).
     - Nuevo `UpdateToothStatusRequest` + `OdontogramService::updateTooth()` (carga latest,
       preserva superficies del diente, merge `data.teeth.{tooth}`, guarda snapshot nuevo)
       + `POST /odontograms/tooth-status`.
     - Migración `add_tooth_status_result_to_procedures_table` (`tooth_status_result`
       string nullable); regla en Store/UpdateProcedureRequest + expuesto en
       `ProcedureResource`.
     - `TreatmentService::store`: si el procedimiento tiene `tooth_status_result` y hay
       `tooth_number`, actualiza el diente (snapshot nuevo) dentro de la misma transacción.

   - Cambios frontend:
     - `components/ui/sheet.tsx`: nuevo tamaño `3xl`; aplicado a ToothHistorySheet,
       form de nota (odontogram-tab) y ClinicalNoteDetail.
     - `lib/odontograms.ts`: hook `useUpdateToothStatus()` (invalida `["odontogram", patientId]`).
     - `ToothHistorySheet`: sección "Estado del diente" arriba (select de 8 estados con los
       colores de la leyenda, preseleccionado al estado actual + botón Guardar).
     - `OdontogramViewer`: prop `historyCounts` — punto en dientes con procedimientos +
       tooltip "Diente X — Estado · N procedimientos" (calculado en OdontogramTab desde
       treatments con fallback procedures_done).
     - Texto UI sin "versión N": la gráfica es viva única ("Haz clic en un diente…").
   - Pendiente: asignar `tooth_status_result` vía API/seeder hasta que exista UI de catálogo.


6. Página de Facturación (app/[tenant]/(dashboard)/billing/):

   - page.tsx → lista de facturas

   - new/page.tsx → crear factura

   - [id]/page.tsx → detalle de factura (con preview PDF)

   - Componentes: InvoiceTable, InvoiceForm, InvoiceDetail, InvoicePdfPreview

7. Página de Configuración — Usuarios y Sucursales (app/[tenant]/(dashboard)/settings/):

   - users/page.tsx → lista de usuarios del staff (tabla con rol, sucursal, estado)

   - users/new/page.tsx, users/[id]/edit/page.tsx → crear/editar usuario del staff

   - branches/page.tsx → lista de sucursales

   - branches/new/page.tsx, branches/[id]/edit/page.tsx → crear/editar sucursal

   - Componentes: UserTable, UserForm, BranchTable, BranchForm

   - Nota: esto reemplaza al panel de Filament para clínica que se descartó (ver MASTER_CONTEXT.md) — solo accesible para rol clinic_admin

8. Layout del dashboard:

   - Sidebar con menú: Dashboard, Pacientes, Agenda, Horarios (solo admin/dentista), Cola, Facturación, Reportes, Configuración

   - Header con: nombre clínica, sucursal actual, usuario, notificaciones, logout

   - Breadcrumbs dinámicos

9. Estado y data fetching:

   - TanStack Query para todas las peticiones API

   - Mutaciones con invalidación automática de queries

   - Optimistic updates donde aplique (cola de espera)

   - Real-time con Laravel Reverb (cola de espera)

REGLAS:

- Server Components para páginas

- Client Components para interactividad (formularios, odontograma, cola)

- shadcn/ui para todo

- Loading states con skeletons

- Error states con mensajes claros

- Empty states con CTAs

- Responsive (mobile-first)

- Accesibilidad WCAG 2.1 AA

NO AVANCES AL PASO 13 HASTA QUE YO CONFIRME.

```

---

## 🧩 6B — Acuerdos adicionales al PASO 12 (implementados)

### Facturación ligada al historial clínico (estilo DenPro, aprobado 2026-08-21)

- **Modelo mental:** lo ejecutado (treatments) se convierte en factura y queda ligado al historial. Un treatment con `invoice_id` está cobrado; sin él, está pendiente de facturar.
- **Backend:**
  - Migración `add_invoice_id_to_treatments_table`: `invoice_id` uuid nullable, FK invoices (set null) + índice.
  - `POST /invoices` acepta `treatment_ids[]` (items pasa a `required_without:treatment_ids`): en transacción valida paciente/estado completed/sin factura con `lockForUpdate`, construye items desde los treatments (`"{name} · Diente {tooth}"`, precio snapshot) y los vincula.
  - Cancelar factura (`POST /invoices/{id}/status`) o borrar borrador libera los treatments (`invoice_id=null`) para poder refacturarlos.
  - `GET /treatments?patient_id=X&uninvoiced=1` (nuevo `index` + `IndexTreatmentRequest`).
  - `TreatmentResource` expone `invoice_id`; `InvoiceResource` incluye `treatments`.
- **Frontend:**
  - Tab "Facturas" del expediente = `PatientInvoicesTab`: lista de facturas (número, badge de estado, total, conceptos, motivo de cancelación) + Sheet "Nueva factura" (treatments sin facturar agrupados por fecha con checkboxes, descuento opcional, IVA 16% fijo, totales en vivo → emite `status=issued`) + Dialog de cancelación con motivo obligatorio.
  - Badge "Facturado" por tratamiento en `ClinicalNoteDetail`.
  - Hooks en `lib/invoices.ts`: `usePatientInvoices`, `useUninvoicedTreatments`, `useCreateInvoice`, `useCancelInvoice` (invalidan invoices + uninvoiced-treatments + notas clínicas).
- **Diferido:** pagos desde la UI (backend ya existe), botón PDF, datos fiscales.

### Configuración del sistema + usuarios + PDF con R2 (aprobado 2026-08-21)

- **R2/Cloudflare:** disk `r2` en `filesystems.php` con env `CLOUDFLARE_R2_*` (bucket, endpoint S3-compatible, URL pública r2.dev). El logo del consultorio se sube ahí; en el PDF se incrusta base64 (dompdf sin fetch remoto).
- **Backend:** migraciones `professional_license`+`specialty` en users y tabla singleton `clinic_settings`; `ClinicSetting::current()`; endpoints `GET/PUT /settings`, `POST /settings/logo` (multipart), `DELETE /settings/logo`; `POST /users` y `PUT /users/{user}` (roles clinic_admin|dentist|receptionist|assistant|accountant; password opcional en update).
- **PDF factura:** encabezado con logo + nombre/RFC/dirección/teléfono/email del consultorio, bloque de sucursal, bloque de dentistas con cédula profesional y especialidad (informativo, no SAT), nota al pie configurable.
- **Frontend `/settings`:** form "Datos del consultorio" (con logo) + sección "Usuarios del sistema" (crear/editar con rol; campos cédula/especialidad solo para dentista). Hooks en `lib/settings.ts` y `lib/users.ts`.

---

## 🧑‍⚕️ PASO 13 — Next.js: Portal del Paciente

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 13: Implementar el portal del paciente.

ENTREGABLES:

1. Autenticación del paciente:

   - Login con email + OTP (código por email)

   - Sesión con JWT o cookie segura

   - Middleware que verifica que el usuario sea rol "patient"

2. Páginas del portal (app/[tenant]/(portal)/):

   - page.tsx → dashboard del paciente (próxima cita, saldo pendiente, acciones rápidas)

   - appointments/page.tsx → mis citas (pasadas y futuras)

   - appointments/new/page.tsx → reservar cita (selección de dentista, fecha, hora)

   - medical-history/page.tsx → mi historial (solo notas firmadas, sin detalles sensibles)

   - prescriptions/page.tsx → mis recetas (descarga PDF)

   - invoices/page.tsx → mis facturas (descarga PDF)

   - invoices/[id]/pay/page.tsx → pagar factura (integración futura con pasarela)

   - profile/page.tsx → mis datos (editar)

   - consent/page.tsx → firmar consentimientos informados

3. Componentes específicos:

   - PatientDashboard

   - AppointmentBookingWizard (multi-step: servicio → dentista → fecha → hora → confirmación)

   - MedicalHistoryTimeline

   - PrescriptionCard

   - InvoiceCard

   - ConsentForm (firma digital con canvas)

4. Funcionalidades clave:

   - Ver disponibilidad de citas en tiempo real

   - Reservar cita (se crea con status "scheduled")

   - Cancelar cita (con motivo)

   - Ver historial clínico (solo lo que el dentista permita)

   - Descargar recetas y facturas en PDF

   - Firmar consentimientos informados (canvas de firma)

   - Editar datos personales básicos

5. Notificaciones:

   - Badge en header con notificaciones no leídas

   - Lista de notificaciones (recordatorios, mensajes del dentista, facturas)

REGLAS:

- UX extremadamente simple (pacientes no son técnicos)

- Mobile-first (la mayoría accede desde celular)

- Solo mostrar información que el paciente tiene derecho a ver

- Firma digital con validación (canvas con timestamp)

- PDFs descargables con marca de agua "COPIA PARA EL PACIENTE"

NO AVANCES AL PASO 14 HASTA QUE YO CONFIRME.

```

---

## 🚀 PASO 14 — Integración Final y Deploy

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 14: Preparar todo para deploy en Dokploy.

ENTREGABLES:

1. Dockerfiles:

   - apps/api/Dockerfile (Laravel con FrankenPHP; incluye build de assets Vite/Inertia del Super Admin como parte de la imagen)

   - apps/web/Dockerfile (Next.js standalone)

2. docker-compose.yml completo:

   - nginx (reverse proxy con wildcard SSL)

   - laravel (API)

   - laravel-worker (Horizon)

   - nextjs (frontend)

   - postgres (DB)

   - redis (cache + colas)

   - reverb (WebSockets)

   - Mailpit (dev only, para emails)

3. Configuración Dokploy:

   - dokploy.yml o instrucciones para configurar apps

   - Wildcard SSL con Let's Encrypt

   - Variables de entorno por app

   - Volúmenes para S3 local (MinIO en dev) y S3 real (prod)

4. Scripts de deploy:

   - scripts/deploy.sh (build + push + restart)

   - scripts/backup-db.sh (backup diario a S3)

   - scripts/restore-db.sh (restaurar desde backup)

5. Configuración de producción:

   - APP_ENV=production

   - APP_DEBUG=false

   - CACHE_DRIVER=redis

   - QUEUE_DRIVER=redis

   - SESSION_DRIVER=redis

   - Configurar Horizon para producción (supervisord)

   - Configurar Reverb para producción

6. Documentación:

   - README.md con instrucciones de setup local y producción

   - docs/DEPLOYMENT.md (paso a paso para Dokploy)

   - docs/BACKUP.md (política de backups)

   - docs/MULTITENANT.md (cómo agregar un nuevo tenant)

REGLAS:

- Zero-downtime deployment

- Backups automáticos cada 6 horas

- Monitoreo de errores (Sentry o similar)

- Health checks en todos los servicios

ESTE ES EL ÚLTIMO PASO. Una vez completado, el sistema está en producción.

```

---

## 📌 Notas finales

- Cada prompt está diseñado para ser **autocontenido** pero **referencia MASTER_CONTEXT.md**

- La IA debe leer el contexto maestro ANTES de cada paso

- **NO avances al siguiente paso sin validar el actual**

- Si algo falla, vuelve al paso anterior y corrige

- no corras comandos en terminal lo hago yo por problemas de version

- Los pasos están ordenados por dependencias (no puedes hacer citas sin pacientes, etc.)

- **TODA la UI de Next.js se construye con shadcn/ui** (registro base-luma, @base-ui/react). Si hace falta un componente, pedir al usuario `npx shadcn@latest add <nombre>` — nunca construirlo a mano. El color de marca se define por tokens CSS en globals.css (--primary teal), nunca con clases de color hardcodeadas.

- **No sobre-analices**: analiza solo el código/archivos del proyecto necesarios para el punto actual. No revises carpetas del sistema (Windows, hosts, /etc) ni vendor/node_modules/.git sin que el paso lo pida. Tareas sencillas = soluciones sencillas.

