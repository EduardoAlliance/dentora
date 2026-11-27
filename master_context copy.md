# 🦷 Sistema de Gestión Dental (SGD) — Contexto Maestro

**Proyecto:** SaaS multitenant para clínicas dentales en México

**Fecha inicio:** 19 de agosto de 2026

**Estado:** Fase de desarrollo inicial

---

## 🎯 Visión del Producto

Plataforma SaaS para clínicas dentales en México que centraliza pacientes, agenda, historia clínica, odontograma, cola de espera, facturación informativa (PDF, SIN timbrado SAT por ahora) y notificaciones.

---

## 🏗️ Stack Técnico Confirmado

| Capa | Tecnología | Versión |
|---|---|---|
| **Backend / API** | Laravel | 12.x |
| **Multitenant** | stancl/tenancy | 3.10+ |
| **Super Admin (dentro de apps/api)** | Inertia.js + React + Tailwind | Inertia 2.x |
| **Frontend tenant** | Next.js | 16.x (App Router) |
| **UI tenant** | shadcn/ui + Tailwind | latest (Tailwind 4) |
| **Base de datos** | MySQL (dev local) · PostgreSQL 16 (prod) | — |
| **Cache/Colas** | Redis | 7 |
| **Colas Laravel** | Horizon | 5.x |
| **Storage** | S3-compatible (Wasabi/B2) | — |
| **Deploy** | Dokploy sobre VPS | — |
| **PDF** | spatie/laravel-pdf | o barryvdh/laravel-dompdf (instalado ^3.1) |
| **Notificaciones** | Email (SMTP), SMS (Twilio), WhatsApp (Meta Cloud API) | — |
| **Real-time** | Laravel Reverb | — |

**Nota:** Filament fue retirado por completo del proyecto (ni central ni tenant). El panel de Super Admin se construye con Inertia + React + Tailwind, corriendo dentro de `apps/api` (Laravel sirve las páginas React vía Inertia, con sesión clásica de Laravel — no es un frontend separado ni consume la API por token).

---

## 🏢 Estrategia Multitenant

- **Modo:** Multi-database (una DB por tenant)
- **Paquete:** `stancl/tenancy` v3.10 (instalado, YA FUNCIONANDO)
- **Resolución:** Por subdominio (`{tenant}.tudominio.mx`)
- **Aislamiento:** Por base de datos separada (no por tenant_id)
- **DB Central:** `dental_central` (tenants, planes, super admins)
- **DBs Tenant:** `tenant_{id}` (una por clínica, autogestionadas por stancl)
- **Dominio central:** `central.tudominio.mx` (Super Admin SaaS, Inertia)
- **Dominios tenant:** `{cliente}.tudominio.mx`

### Tablas CENTRALES (en `dental_central`):
- `tenants` (id UUID, name, rfc, plan, status, settings, data)
- `domains` (dominio ↔ tenant)
- `plans` (id, name, price_mxn, limits JSON)
- `subscriptions` (tenant, plan, status, trial_ends_at)
- `super_admins`

### Tablas POR TENANT (en `tenant_{id}`, sin tenant_id en columnas):
- `users`, `branches`, `patients`, `appointments`, `odontograms`
- `clinical_notes`, `treatments`, `treatment_plans`
- `invoices` (informativas, PDF, SIN CFDI), `payments`
- `notifications`, `notification_logs`
- `waiting_list`, `documents`, `inventory_items`

---

## 🖥️ Límite de superficies (Super Admin vs API tenant vs Next.js)

**Decisión de arquitectura (2026-08-19, actualizada):** el proyecto tiene tres superficies claramente separadas, sin mezclar:

1. **Super Admin — Inertia + React + Tailwind, dentro de `apps/api` (`central.tudominio.mx`):**
   - Sesión clásica de Laravel (no token, no Sanctum)
   - Páginas: Tenants (CRUD + wizard), Plans (CRUD), Subscriptions (lectura), Dashboard con métricas del SaaS (tenants activos, MRR, tenants por plan, tenants últimos 30 días)
   - Es la ÚNICA UI que vive dentro de Laravel. No hay Filament, no hay Blade a mano — todo vía componentes Inertia/React.

2. **API tenant — Laravel puro, sin UI (`{tenant}.tudominio.mx/api/*`):**
   - Todos los módulos de negocio (Pacientes, Agenda, Cola, Odontograma, Historia Clínica, Tratamientos, Facturación, Inventario, Notificaciones) se construyen como API REST/JSON pura — Controllers, Services, Requests, Resources — sin ninguna vista.
   - Auth vía Sanctum en modo token (bearer), NO cookie compartida entre subdominios.
   - Consumida exclusivamente por Next.js.

3. **Next.js (`apps/web`, `{tenant}.tudominio.mx`) — todo lo que usan las clínicas y pacientes:**
   - Dashboard de clínica: pacientes, agenda, cola de espera, odontograma, historia clínica, facturación, reportes, usuarios del staff, sucursales
   - Portal del paciente
   - Login/logout/recuperación de contraseña para roles tenant (consumiendo la API del punto 2)
   - **Auth = store (Zustand) + cookie httpOnly** (grado empresarial): el token Sanctum vive SOLO en cookie httpOnly (`sgd_token`, `__Host-sgd_token` en prod) que lee el servidor; el estado de sesión del usuario vive en Zustand (`src/stores/auth-store.ts`). El cliente nunca toca Laravel directo — usa el proxy `/api/backend/*` que reenvía la cookie como `Authorization: Bearer`. Detalle completo en el PASO 11.

**Regla dura:** ningún rol tenant (clinic_admin, dentist, receptionist, patient) ve jamás una vista renderizada por Laravel. Laravel solo les da JSON. Toda su UI es Next.js.

**Nota histórica:** se evaluó Filament para Super Admin y para un panel de clínica; ambos se descartaron. El panel de clínica en Filament (`ClinicPanelProvider`, `UserResource`, `BranchResource`) que se llegó a construir debe borrarse — esa funcionalidad se reconstruye en Next.js.

---

## 📁 Estructura del Monorepo

```
dental-system/
├── apps/
│   ├── web/                    # Next.js 16 (App Router) — SOLO tenant
│   │   ├── src/
│   │   │   ├── app/
│   │   │   │   ├── (site)/     # Páginas: home (marketing/dashboard), login, portal, pacientes, agenda, cola, facturación, config
│   │   │   │   ├── api/
│   │   │   │   │   ├── auth/login|logout/  # Route Handlers: fijan/limpian cookie httpOnly del token
│   │   │   │   │   └── backend/[...path]/  # Proxy autenticado: cookie httpOnly → Bearer hacia Laravel
│   │   │   │   └── ✖ [tenant]  # NO existe: el tenant se resuelve por subdominio en proxy.ts
│   │   │   ├── components/     # tenant-nav, logout-button, module-placeholder, providers/auth-provider, layout/authenticated-shell
│   │   │   ├── stores/         # auth-store.ts (Zustand: estado de sesión del usuario)
│   │   │   ├── hooks/          # use-auth.ts (lectura reactiva del store de auth)
│   │   │   ├── lib/            # env.ts, tenant.ts, api.ts, client-api.ts, auth.ts, auth-utils.ts, auth-types.ts
│   │   │   └── proxy.ts        # ex-middleware Next 16: subdominio → headers x-tenant-slug/x-tenant-host
│   │   └── components/
│   │
│   └── api/                    # Laravel 12 (PHP 8.4) — API tenant + Inertia Super Admin
│       ├── app/
│       │   ├── Modules/        # Módulos de dominio (API pura, tenant)
│       │   │   ├── Patients/
│       │   │   ├── Appointments/
│       │   │   ├── WaitingList/
│       │   │   ├── ClinicalRecord/
│       │   │   ├── Odontogram/
│       │   │   ├── Treatments/
│       │   │   ├── Billing/    # Solo PDF informativo
│       │   │   ├── Inventory/
│       │   │   └── Notifications/
│       │   ├── SuperAdmin/     # Controllers Inertia del panel central
│       │   │   ├── Http/Controllers/
│       │   │   └── Http/Requests/
│       │   └── Tenancy/        # Bootstrappers y middleware
│       ├── resources/
│       │   └── js/
│       │       ├── Pages/      # Páginas Inertia (Tenants, Plans, Subscriptions, Dashboard)
│       │       ├── Components/
│       │       └── Layouts/
│       ├── database/
│       │   ├── migrations/central/
│       │   └── migrations/tenant/
│       └── routes/
│           ├── api.php         # tenant-aware, JSON puro
│           └── central.php     # Super Admin, Inertia::render()
│
├── infrastructure/
│   └── docker/
│       └── docker-compose.yml
│
├── MASTER_CONTEXT.md           # ← ESTE ARCHIVO
└── PROMPTS.md
```

---

## 🇲🇽 Consideraciones México

- **Zona horaria:** `America/Mexico_City` en UI, UTC en DB
- **Moneda:** MXN
- **Idioma:** Español (México) por defecto, i18n preparado
- **CURP/RFC:** validaciones oficiales mexicanas
- **NOM-004-SSA3-2012:** conservación de historial clínico 5 años mínimo
- **Facturación:** SOLO informativa en PDF (sin timbrado SAT en esta fase)
- **Datos de salud:** cifrado en reposo, auditoría de accesos obligatoria

---

## 🔐 Seguridad (no negociable)

- TLS 1.3 en tránsito
- Cifrado AES-256 en reposo (DB + S3)
- 2FA obligatorio para admin y odontólogos
- Auditoría de accesos a historial clínico (log inmutable)
- Sesiones con expiración (30 min inactividad) — aplica a la sesión de Super Admin (Inertia) y al bearer token tenant
- Rate limiting por IP y usuario
- Contraseñas con bcrypt/argon2
- Sanitización de inputs (Laravel nativo)
- CSP headers estrictos en Next.js y en las páginas Inertia

---

## 📊 Módulos del Sistema (prioridad)

### Fase 1 (MVP — semanas 1-6):
1. **Auth + Multitenant** (Super Admin Inertia + API auth tenant + onboarding de clínicas)
2. **Pacientes** (CRUD, deduplicación por CURP, antecedentes médicos)
3. **Agenda y Citas** (calendario, recordatorios email)
4. **Cola de sala de espera** (tiempo real con Reverb)

### Fase 2 (semanas 7-10):
5. **Odontograma** (interactivo, FDI, JSONB)
6. **Historia Clínica** (notas SOAP firmadas)
7. **Tratamientos y presupuestos**

### Fase 3 (semanas 11-14):
8. **Facturación informativa PDF** (sin SAT)
9. **Notificaciones** (email + SMS + WhatsApp)
10. **Portal del paciente**

### Fase 4 (semanas 15+):
11. **Inventario**
12. **Reportes y BI**
13. **CFDI 4.0 real** (futuro)

---

## 🎨 Convenciones de Código

### Laravel (API tenant):
- **Módulos:** estructura tipo "module-as-folder" (Controllers, Models, Services, Requests dentro de cada módulo)
- **Services:** lógica de negocio SIEMPRE en Services, nunca en Controllers
- **Requests:** validación con Form Requests dedicados
- **Resources:** API Resources para transformar respuestas
- **Events/Listeners:** para acciones cross-modulo
- **Jobs:** todo lo asíncrono va a colas (Horizon)
- **Tests:** Pest PHP, cobertura ≥80% en lógica crítica (fase posterior de QA)
- **Nombres:** snake_case DB, camelCase PHP, kebab-case rutas

### Laravel + Inertia (Super Admin):
- Controllers en `app/SuperAdmin/Http/Controllers/`, devuelven `Inertia::render('Nombre/Pagina', [...])`
- Form Requests dedicados para validación (igual que en la API)
- Páginas React en `resources/js/Pages/`, componentes reutilizables en `resources/js/Components/`
- Un solo `Layout` con sidebar/header para todas las páginas del Super Admin
- Tailwind para estilos, sin librería de componentes adicional salvo que se pida
- Rutas en `routes/central.php`, protegidas por `EnsureSuperAdmin` + `auth` (sesión Laravel, no Sanctum)

### Next.js (tenant):
- **App Router** obligatorio (no pages/)
- **Server Components** por defecto, Client Components solo cuando sea necesario (`"use client"`)
- **Server Actions** para mutaciones
- **shadcn/ui SIEMPRE para toda la UI** (registro base-luma, `@base-ui/react`): nada de clases hand-rolled para botones/inputs/cards/etc. El brand color se define vía tokens CSS en `globals.css` (`--primary` teal), nunca con clases de color hardcodeadas. Para composición de componentes base-ui se usa el prop `render` (no `asChild` de radix)
- **Tailwind** para estilos
- **Zustand** para estado cliente (mínimo) — incluye el **auth store** (`src/stores/auth-store.ts`): guarda el usuario/sesión, NUNCA el token (ese vive en cookie httpOnly)
- **TanStack Query** para data fetching (vía `clientApiFetch` → `/api/backend/*`, nunca contra Laravel directo desde el cliente)
- **Nombres:** PascalCase componentes, camelCase funciones, kebab-case archivos

### General:
- Commits: Conventional Commits (`feat:`, `fix:`, `docs:`, etc.)
- Idioma del código: **inglés** (variables, funciones, comentarios)
- Idioma de la UI: **español México**
- No hardcoded strings en UI → siempre i18n-ready

---

## ⚠️ Reglas para la IA que codifica

1. **NO avances al siguiente paso sin que yo valide el actual**
2. **NO inventes dependencias** — usa solo las del stack confirmado
3. **NO mezcles lógica de tenant con lógica central** — respeta el scope
3.1. **Nada de Filament, en ningún dominio.** Super Admin = Inertia + React + Tailwind dentro de `apps/api`. Ningún rol tenant ve una vista de Laravel — solo consumen JSON vía API, la UI la construye Next.js.
4. **NO generes tests en esta fase** — se agregarán en una fase posterior de QA
5. **SIEMPRE usa Form Requests** para validación (no `$request->validate()` inline), tanto en la API tenant como en los controllers Inertia del Super Admin
6. **SIEMPRE usa API Resources** para respuestas de la API tenant (no arrays planos)
7. **SIEMPRE usa Services** para lógica de negocio (no en Controllers)
8. **Cada archivo debe ser completo y funcional** — no uses `// TODO` sin justificación
9. **Incluye comentarios solo donde aporten valor** (no en código obvio)
10. **Si algo no está claro, pregunta antes de asumir**
11. **NO incluyas archivos de test** (Pest, PHPUnit, Jest, etc.) hasta que yo lo indique explícitamente
12. **NO generes comandos de prueba** (php artisan test, npm test, etc.)
13. **NO revises NI corras NINGÚN comando** (composer, npm, php artisan, curl/Postman, tinker, lint, tests, etc.) — ni en Windows ni en ningún lado. Toda la verificación la hace el USUARIO. La IA únicamente escribe el código y entrega los comandos exactos (instalación, migración, assets, y pruebas manuales vía curl/Postman/navegador). La IA NUNCA hace pruebas propias por terminal y espera el resultado reportado por el usuario antes de avanzar.
14. **Construye la API tenant completa (PASOS 4-10) antes de tocar Next.js (PASOS 11-13)** — el orden del PROMPTS.md es obligatorio, no lo reordenes por iniciativa propia
15. **En Next.js, TODA la UI usa shadcn/ui** (registro base-luma, `@base-ui/react`): botones, inputs, cards, dialogs, tablas, etc. No se escriben clases de Tailwind a mano para componentes de UI reutilizables. El color de marca se maneja con tokens CSS (`--primary` teal en `globals.css`), no con clases de color hardcodeadas. Si falta un componente shadcn, pedir al usuario `npx shadcn@latest add <nombre>` antes de construirlo a mano.
16. **NO pienses de más ni te desvíes de la tarea.** Analiza únicamente el código y archivos del proyecto necesarios para el punto del PASO en curso. No explores carpetas del sistema (Windows, `/etc`, hosts, etc.) ni archivos ajenos (vendor/, node_modules/, .git/, carpetas duplicadas) salvo que el punto lo exija explícitamente. Tareas sencillas = soluciones sencillas.

---

## 📌 Progreso Actual

- [x] Definición de requerimientos
- [x] Definición de arquitectura
- [x] Stack técnico confirmado (actualizado: Filament fuera, Inertia+React+Tailwind para Super Admin)
- [x] PASO 0 — Inicialización de contexto (lectura y confirmación)
- [x] PASO 1 — Setup del monorepo y estructura base (VALIDADO; bug pipeline stancl RESUELTO)

> **BUG RESUELTO:** la creación automática de tenant vía el pipeline de stancl fallaba con `DatabaseManagerNotRegisteredException`. Causa: la conexión *template tenant* estaba nombrada `tenant` — nombre reservado por el paquete para la conexión dinámica en runtime. Fix: `template_tenant_connection => env('TENANT_DB_CONNECTION', 'mysql')`. Con eso `Tenant::save()` (CreateDatabase → MigrateDatabase → SeedDatabase) funciona, y `php artisan tenants:migrate --tenants=X` + `tenants:seed` corren sin error. PASO 1 incluyó: config tenancy multi-dB, modelo Tenant con columnas custom, 5 migraciones centrales, 21 tenant migrations, seeders (3 planes, super admin, tenants sonrisa+dentalplus), rutas `api/health`, infraestructura de rutas tenant.

- [x] PASO 2 — Autenticación (Super Admin sesión Inertia + API auth tenant Sanctum) **VALIDADO (2026-08-19)**
  - [x] 2.1 — Middlewares de autenticación (EnsureCentralDomain, EnsureSuperAdmin, EnsureTenantUser, HandleInertiaRequests + aliases `central_domain`/`super_admin`/`tenant_user` en bootstrap/app.php)
  - [x] 2.2 — Modelo User (HasApiTokens Sanctum) + spatie/laravel-permission (config con model_uuid, tablas permisos en tenant, seed de 6 roles + assignRole). Se eliminó la relación `tenant()` del User (los usuarios tenant no tienen tenant_id: el aislamiento es por DB)
  - [x] 2.3 — Setup Inertia + React + Tailwind en apps/api (infraestructura Super Admin): app.blade.php, resources/js/app.jsx (createInertiaApp), vite.config con plugin-react, Tailwind v4, AuthenticatedLayout (sidebar placeholder), páginas Auth (Login/ForgotPassword/ResetPassword) + Dashboard placeholder
  - [x] 2.4 — API de autenticación tenant (Sanctum bearer, modo SOLO TOKEN): POST /api/auth/login · /logout · GET /api/auth/me · POST /forgot-password · /reset-password. Todo en app/Http/Controllers/Api/Auth + app/Services/Auth/TenantAuthService + Form Requests + Resources. Rutas bajo tenancy por subdominio (`InitializeTenancyByDomain` + `PreventAccessFromCentralDomains`). Nuevas tablas tenant: `password_reset_tokens`, `personal_access_tokens` (tokenable con UUID)
  - [x] 2.5 — Recuperación de contraseña: Super Admin vía Inertia (routes/central.php: /forgot-password, /reset-password/{token}, broker `super_admins` en config/auth.php, notificación custom que apunta al dominio central). Tenant vía API (broker `users` en la DB del tenant, notificación custom que apunta al subdominio del tenant para que la sirva Next.js en PASO 12/13)
  - [x] Validación final del PASO 2 (usuario validó en navegador + endpoints; fix `remember` en credenciales de login `SessionController`, mail vía Mailpit `MAIL_MAILER=smtp:1025`, `@vitejs/plugin-react@^5` por compatibilidad con vite 7)

> **Histórico (versiones previas del plan PASO 2):** 2.3 (Panel Super Admin en Filament) fue REVERTIDO → se reconstruye con Inertia+React+Tailwind en el PASO 3. 2.4 (Panel clínica tenant en Filament) fue ELIMINADO → se reconstruye en Next.js (PASO 12). Nada de Filament en ningún dominio.

- [x] PASO 3 — Super Admin: Inertia + React + Tailwind (Tenants, Plans, Subscriptions, Dashboard) VALIDADO ✅
  - [x] Layout completo (`resources/js/Layouts/AuthenticatedLayout.jsx`): sidebar Dashboard/Tenants/Planes/Suscripciones + sección activa, header con usuario + logout, banners `flash.status` y `flash.error`
  - [x] Dashboard (`Pages/Dashboard.jsx` + `DashboardService`): tenants totales/activos, MRR (suma de planes en suscripciones `active`), en prueba, creados últimos 30 días, barras de tenants por plan
  - [x] Tenants (`Pages/Tenants/` + `TenantController` + `TenantService`): Index (filtros search/status/plan + conteos de usuarios/pacientes por tenant vía `TenantStats`), Create (wizard datos→plan→admin inicial, corre pipeline stancl y crea el admin dentro de la DB tenant), Edit (plan/status/settings), acciones suspender/reactivar/eliminar. `tenants` ahora con `deleted_at` (soft delete, migración central `2026_08_19_000005_add_deleted_at_to_tenants_table`)
  - [x] Planes (`Pages/Plans/` + `PlanController` + `PlanService`): Index (suscripciones, features, estado), Create/Edit vía `PlanForm` compartido (precio MXN, límites null=ilimitados, catálogo `FEATURES`), eliminación bloqueada si tiene suscripciones
  - [x] Suscripciones (`Pages/Subscriptions/Index.jsx` + `SubscriptionController`): solo lectura, filtros por estado y plan
  - [x] Controllers en `app/SuperAdmin/Http/Controllers/` + Form Requests en `app/SuperAdmin/Http/Requests/` + Services en `app/Services/SuperAdmin/` + rutas en `routes/central.php` protegidas por `auth:super_admin` + `super_admin`
  - [x] Validación final hecha en navegador (crear tenant → login admin tenant → panel Super Admin operativo) ✅
  - [x] Fix: `AuthenticatedLayout.jsx` — `url` destructure de `usePage().url` (no `.props.url`)

- [x] PASO 4 — Módulo Pacientes (API) CÓDIGO LISTO, validación pendiente UI Next.js
  - [x] `PatientController` (`app/Http/Controllers/Api/Patient/`) + `PatientService` (`app/Services/Clinic/`): index (filtros search/status/gender/branch + sort whitelist + paginación), store, show, update, destroy (soft), restore, forceDestroy
  - [x] `PatientResource`: name/age computados, branch anidado, casts JSON
  - [x] `StorePatientRequest`/`UpdatePatientRequest`/`IndexPatientRequest`: unique curp/email ignorando soft-deleted (`whereNull('deleted_at')`), regex CURP/RFC, validaciones mexicanas
  - [x] Rutas `/api/patients` en `routes/api.php` (tenancy por subdominio + `auth:sanctum`)
  - [x] Migración tenant `2026_08_19_000025_make_curp_non_unique_for_soft_delete` (curp deja UNIQUE; integridad vía app)
  - [x] `Patient` model: accessor `age`, scope inactive; lint 9/9 OK
  - [ ] Validación manual → se hará con UI Next.js (PASO 12)

- [ ] PASO 5 — Módulo Agenda y Citas (API) ← **ESTAMOS AQUÍ**
- [x] PASO 5 — Módulo Agenda y Citas (API) CÓDIGO LISTO, validación pendiente UI Next.js
  - [x] `AppointmentController` + `AppointmentService` (`app/Services/Clinic/`): agenda por rango (from/to, status, patient/dentist/branch), CRUD, cambios de estado con máquina de transiciones (`scheduled→confirmed→in_progress→completed`, `cancelled`/`no_show`), anti-doble-book (paciente y doctor ocupados → 422), `availability` (slots libres = schedules − schedule_blocks − citas activas)
  - [x] `ScheduleController`/`ScheduleBlockController` + services: horarios por día de la semana y bloques (vacaciones/capacitación/mantenimiento/personal) con validación de solapamiento
  - [x] `AppointmentResource` (patient/dentist/branch anidados), `ScheduleResource` (día legible), `ScheduleBlockResource`
  - [x] `Appointment` model: constantes de estado, mapas `TRANSITIONS`/`ACTIVE_STATUSES`, scopes, casts de timestamps; `Schedule`/`ScheduleBlock` nuevos
  - [x] Request validation: `after:start_at`, `date_format:H:i`, transición permitida en `ChangeStatusRequest`
  - [x] Migración tenant `2026_08_19_000026_make_schedule_day_unique_soft_delete_safe`
  - [x] Rutas `/api/appointments|/schedules|/schedule-blocks|/availability` (tenancy + sanctum); lint 23/23 OK
  - [ ] Validación manual → se hará con UI Next.js (PASO 12)

- [ ] PASO 6 — Módulo Cola de Sala de Espera (API)
- [x] PASO 6 — Módulo Cola de Sala de Espera (API) CÓDIGO LISTO, validación pendiente UI Next.js
  - [x] `WaitingListController` + `WaitingListService`: check-in (posición auto = max+1), duplicados rechazados, transiciones con prioridad (waiting→in_chair/in_xray/in_checkout→completed/no_show), `called_at`/`started_at`/`finished_at`, resecuenciación de posiciones al salir, reorder manual
  - [x] Vínculo con citas: check-in fija `appointments.checked_in_at`; `in_chair`→cita `in_progress`; `completed`→cita `completed`
  - [x] Cola ordenada por estado → prioridad (urgent>pregnant>disability>normal) → posición; `wait_minutes` calculado
  - [x] `WaitingListEntry` model: constantes STATUS/PRIORITY_RANK/TRANSITIONS + accessor wait_minutes; `WaitingListEntryResource`, requests Store/ChangeStatus/Reorder
  - [x] Rutas `/api/waiting-list` (tenancy + sanctum); lint 8/8 OK
  - [ ] Validación manual → se hará con UI Next.js (PASO 12)

- [ ] PASO 7 — Módulo Odontograma (API)
- [x] PASO 7 — Módulo Odontograma (API) CÓDIGO LISTO, validación pendiente UI Next.js
  - [x] `OdontogramController` + `OdontogramService`: versiones inmutables snapshot (bump `version` por paciente), CRUD + `GET /latest`, data JSON validado a nivel bajo (teeth/periodontal/annotations/metadata)
  - [x] `OdontogramResource`: data/version/creado_por, creador autoloaded
  - [x] `Odontogram` model (sin soft delete — tabla original), requests Index/Store
  - [x] Rutas `/api/odontograms` (tenancy + sanctum); lint 7/7 OK
  - [ ] Validación manual → se hará con UI Next.js (PASO 12)

- [ ] PASO 8 — Módulo Historia Clínica (API)
- [x] PASO 8 — Módulo Historia Clínica (API) CÓDIGO LISTO, validación pendiente UI Next.js
  - [x] `ClinicalNoteController` + `ClinicalNoteService`: notas SOAP (subject/objective/assessment/plan + diagnosis CIE, procedures_done, prescriptions, attachments), filtros patient/dentist/appointment/is_locked, paginación
  - [x] Firma digital: `POST /notes/{id}/sign` → `signed_at`+`signed_by`+`is_locked`; inmutabilidad NOM-004 (update/delete → 422 si firmada)
  - [x] `ClinicalNoteTemplateController` + service: plantillas SOAP con `{{placeholders}}`, `is_default` auto-exclusivo, specialty
  - [x] Models `ClinicalNote` (relations patient/appointment/dentist/template/signer), resources, requests con validación diagnóstica/recetas
  - [x] Rutas `/api/clinical-notes` + `/api/clinical-note-templates` (tenancy + sanctum); lint 13/13 OK
  - [ ] Validación manual → se hará con UI Next.js (PASO 12)

- [x] PASO 9 — Módulo Facturación Informativa (PDF, sin SAT) CÓDIGO LISTO, validación pendiente UI Next.js
  - [x] `InvoiceController` + `InvoiceService`: numeración secuencial por serie (A-0001…), totals calculados server-side (subtotal/discount/IVA/total), filtros (paciente/status/serie/fechas/búsqueda), edición solo borrador, transiciones draft→issued→…→cancelled (razón obligatoria), pagos anidados que autocalculan partial/paid
  - [x] PDF informativa con dompdf + blade `resources/views/invoices/informative.blade.php` (sin CFDI, leyenda SAT); `GET /invoices/{id}/pdf`
  - [x] `PaymentController` global: reporte de pagos por método/fechas
  - [x] `TreatmentPlanController` + `TreatmentPlanService` (presupuestos): plan con treatments anidados (procedures por diente/superficie), total estimado = Σ precios, estados draft/proposed/accepted/rejected/completed, edición solo borrador
  - [x] `ProcedureController` + service: catálogo de procedimientos (code/category/decimal price/is_active)
  - [x] Models `Invoice`, `Payment`, `TreatmentPlan`, `Treatment` (consts + transiciones + relations) + 5 resources + 11 requests
  - [x] Rutas `/api/invoices|payments|treatment-plans|procedures` (tenancy + sanctum); lint 26/26 OK
  - [ ] Validación manual → se hará con UI Next.js (PASO 12)

- [ ] PASO 10 — Módulo Notificaciones Omnicanal (API)
- [ ] PASO 9 — Módulo Facturación Informativa (API, PDF, sin SAT)
- [x] PASO 10 — Módulo Notificaciones Omnicanal (API) CÓDIGO LISTO, validación pendiente UI Next.js
  - [x] `NotificationTemplateController` + model: plantillas por canal (email/sms/whatsapp) con `{{placeholders}}`, único name+channel validado, migración `000027` (unique soft-delete safe)
  - [x] `NotificationController` + `NotificationService`: in-app (push a user/patient, listado con `filter=unread`, `unread-count`, marcar leída / todas, delete con ownership), envío omnicanal `POST /send` → render de plantillas + log de auditoría (`notification_logs`: status/attempts/payload) + email real vía `TransactionalMail` (Mailable + blade texto)
  - [x] `GET /notifications/logs`: auditoría de envíos con filtros channel/status/destinatario/fechas
  - [x] Models `Notification`, `NotificationLog` (inmutable, sin soft delete), `NotificationTemplate` + 3 resources + 4 requests
  - [x] Rutas `/api/notification-templates|notifications|notifications/logs|send|unread-count|read-all` (tenancy + sanctum); lint 16/16 OK
  - [ ] Validación manual → se hará con UI Next.js (PASO 12)

- [ ] PASO 11 — Next.js: Setup y Layout Tenant-Aware CÓDIGO LISTO, validación pendiente (build OK, falta experiencia navegador)
  - [x] Infraestructura Next 16: `src/proxy.ts` (ex-middleware) resuelve el tenant por subdominio (`{slug}{suffix}`) y propaga `x-tenant-slug`/`x-tenant-host`/`x-pathname` como **request headers** upstream (clave: `NextResponse.next({ request: { headers } })`)
  - [x] API pública `GET /api/tenant/info` en `routes/api.php` (bajo `InitializeTenancy` + `PreventAccessFromCentralDomains`, sin auth) → `{id, name, rfc, status, plan, settings}`
  - [x] **Auth grado empresarial = Zustand store + cookie httpOnly** (dos capas con roles distintos):
    - **Token** (secreto) SOLO en cookie httpOnly (`sgd_token`, `__Host-sgd_token` en prod): inmune a XSS, la lee el servidor (proxy.ts, layouts, Route Handlers); sin dominio → aislamiento por subdominio. Atributos: httpOnly + sameSite=lax + secure (prod) + path=/ + maxAge 8h.
    - **Sesión/estado** en Zustand (`src/stores/auth-store.ts` + `src/hooks/use-auth.ts` + `AuthProvider` que hidrata con el usuario resuelto server-side en el layout): UI reactiva, rutas por rol, sin flash de logout.
    - **Proxy backend** `src/app/api/backend/[...path]/route.ts`: el cliente NUNCA toca Laravel directo ni ve el token — llama a `/api/backend/*`, el handler lee la cookie server-side y reenvía con `Authorization: Bearer` + `X-Tenant`. `src/lib/client-api.ts` (`clientApiFetch`) es el cliente para TanStack Query.
  - [x] Helpers `src/lib/`: `env.ts` (API_URL, suffix, slug desde host), `tenant.ts` (tipos), `api.ts` (`apiFetch` server-side → Laravel + ApiError), `client-api.ts` (cliente vía proxy), `auth.ts` + `auth-utils.ts` (nombre de cookie + guards de rutas/roles), `auth-types.ts`
  - [x] Route Handlers `/api/auth/login` y `/api/auth/logout`: proxyan a Laravel y fijan/limpian la cookie httpOnly (reforzada con `__Host-` en prod)
  - [x] Layout tenant-aware `(site)/layout.tsx`: host con slug → `AuthProvider` + shell (sidebar Dashboard/Pacientes/Agenda/Horarios/Sala de espera/Facturación/Portal/Config + usuario + logout); host sin slug → render simple
  - [x] Página `/` ramificada: con slug → Dashboard de módulos; central/landing → marketing
  - [x] `/login` (form cliente con shadcn: Card + Input + Label + Button teal, lógica intacta), `/portal`, y placeholders `/patients`, `/appointments`, `/waiting-list`, `/billing`, `/settings`
  - [x] Decisión de ruta: NO hay segmento `[tenant]` en la URL — tenant por subdominio en proxy (evita conflicto "parallel pages" `/[(dashboard)|(portal)]`)
  - [ ] Validación manual → usuario: `npm run dev` + `sonrisa.dental-system.test:3000` y `central.dental-system.test:3000`
  - [x] **Punto 1 del PASO 11 (shadcn/ui):** instalado con `npx shadcn@latest init` + `add button input label card` → `components.json` (registro base-luma, `@base-ui/react`, aliases `@/components/ui`), `src/lib/utils.ts` (`cn`), `src/components/ui/{button,input,label,card}.tsx`. Brand teal vía tokens `--primary` en `globals.css` (light+dark). Regla permanente: **TODA la UI Next.js usa shadcn** (ver Convenciones y Reglas 15).
- [ ] PASO 12 — Next.js: Dashboard de Clínica (incluye Usuarios y Sucursales)
  - [x] Punto 1 — Pacientes: index (tabla/filtros/crear/editar) + `PatientForm` con RHF+zod
  - [x] Punto 2 — Agenda: `appointment-calendar` (mes/semana/día con flechas + Hoy + chips), `appointment-form` (RHF+zod, slots de disponibilidad, bloqueo si el dentista no tiene horario), `appointment-detail` (Sheet con cambio de estado), página `/appointments`
  - [x] Sección Horarios (`/horarios`, solo clinic_admin/dentist): `ScheduleEditor` por dentista (7 días, toggle activo/descanso, entrada/salida, descanso inicio/fin) → `POST /schedules/bulk`; `ScheduleService::syncForUser` (reemplaza semana completa); `BulkScheduleRequest`
  - [x] Historia Clínica en expediente del paciente (tab "Historial"): `ClinicalNoteForm` (SOAP + plantillas + procedures_done con selector de diente, RHF+zod), `ClinicalNoteDetail` (Sheet: editar borrador + Firmar → bloquea NOM-004), hooks `useCreate/Update/SignClinicalNote` + `useClinicalNoteTemplates`
  - [x] Odontograma como centro de la historia clínica (tab "Odontograma", solo lectura): `OdontogramViewer` (dientes clickeables + leyenda + FDI 11-48), `ToothHistorySheet` (estado, superficies, notas del diente y notas SOAP filtradas por procedures_done[].tooth), `OdontogramTab` (orquestador + "Nueva nota" con `defaultTooth`); tab "Historial" quedó SOLO lista
  - [x] **Diseño FINAL de datos (aprobado) — Treatments como fuente única + tratamiento dispara nota borrador.** (La idea original con procedures_done JSON queda como respaldo en prompts.md secciones 5/6; las notas firmadas antiguas se siguen leyendo por compatibilidad NOM-004)
    - Migración `add_clinical_note_id_to_treatments_table` (`clinical_note_id` uuid nullable, FK `clinical_notes` set null, índice); `ClinicalNote::treatments()` hasMany + `Treatment::note()` belongsTo
    - Nuevo `TreatmentController`+`TreatmentService`: `POST /treatments` (valida patient_id, procedure_id nullable, name, tooth_number, surface, price_mxn) → en transacción busca/crea nota borrador del patient+dentist sin firmar (subject autollenado `"Procedimiento: {name} en diente {tooth}"`, agrupación por visita/día) y crea el treatment (completed, performed_at=hoy)
    - `ClinicalNoteService::store/update` crea/vincula `treatments` del payload (patrón TreatmentPlanService), deja de escribir procedures_done JSON; reglas `treatments.*` en Store/UpdateClinicalNoteRequest + `StoreTreatmentRequest`
    - `ClinicalNoteResource` agrega `treatments`; `TreatmentResource` agrega `note_id`
    - `components/ui/sheet.tsx`: prop `size` (sm|md|lg|xl|2xl) que reemplaza el max-w de la base (arregla ancho de sheets)
    - Odontograma: `ToothHistorySheet` con botón "Registrar procedimiento" (select catálogo `procedures` + superficie + precio autocompletado) → POST /treatments → invalida notas+tratamientos
    - `lib/clinical-notes.ts`: `NoteTreatment` + payload con `treatments` + `useProcedures()`; `lib/treatments.ts`: `useCreateTreatment`
    - `ClinicalNoteForm` mantiene SOAP + procedimientos (treatments) para completar/firmar borradores; Historial lista notas auto+manuales con badge Borrador/Firmada
  - [x] **Odontograma vivo (flujo estilo clínica real, aprobado 2026-08-20):** el dentista ve UNA gráfica siempre actualizada; cada cambio conserva el estado anterior como snapshot interno invisible (versiones ya existentes del PASO 7, sin números visibles en UI)
    - Sheet más ancho: nuevo tamaño `3xl` en `components/ui/sheet.tsx`, aplicado a ToothHistorySheet / form de nota / ClinicalNoteDetail
    - Cambio manual de estado: `POST /odontograms/tooth-status` (`UpdateToothStatusRequest` + `OdontogramService::updateTooth` preserva superficies y guarda snapshot nuevo) + sección "Estado del diente" en ToothHistorySheet (select de 8 estados con colores)
    - Auto-sync tratamiento→odontograma: migración `tooth_status_result` (nullable) en `procedures` (filling/crown/implant/absent/root_fragment); `TreatmentService::store` actualiza el diente en la misma transacción cuando el procedimiento tiene mapeo y hay tooth_number
    - Indicador de historial: punto en dientes con procedimientos + tooltip "Diente X — Estado · N procedimientos" (calculado desde treatments con fallback procedures_done)
    - Pendiente asignar `tooth_status_result` por API/seeder hasta que exista UI de catálogo de procedimientos
  - [x] **Facturación ligada al historial clínico (estilo DenPro, aprobado 2026-08-21):** los treatments ejecutados son la fuente; una factura los marca como cobrados
    - Migración `add_invoice_id_to_treatments_table` (`invoice_id` uuid nullable FK invoices set null + índice); `Treatment::invoice()` + `Invoice::treatments()`
    - `POST /invoices` acepta `treatment_ids[]` (items opcional): en transacción valida que sean del paciente, completos y sin factura (`lockForUpdate`), construye items desde los treatments (descripción con diente, precio snapshot) y los vincula; cancelar factura o borrar borrador libera los treatments (`invoice_id=null`) para refacturar
    - `GET /treatments?patient_id=X&uninvoiced=1` (nuevo index + `IndexTreatmentRequest`); `TreatmentResource` expone `invoice_id`; `InvoiceResource` incluye `treatments`
    - Tab "Facturas" del expediente: `PatientInvoicesTab` (lista con estado/total/conceptos + badge de estado) + Sheet "Nueva factura" (treatments sin facturar agrupados por fecha, checkboxes, descuento, IVA 16% fijo, totales en vivo → emite status issued) + Dialog de cancelación con motivo obligatorio
    - Badge "Facturado" por tratamiento en `ClinicalNoteDetail`
    - Pagos desde la UI (2026-08-21): `useRegisterPayment` + Dialog en `PatientInvoicesTab` (monto prellenado con el resto, método, referencia); línea "Pagado X de Y · Resta Z" por factura; botón PDF también en facturas pagadas; `InvoiceService::index` carga payments para `total_paid`
    - Descarga PDF (2026-08-21): proxy Next transmite binarios sin corromper (`Content-Type` no-JSON → stream passthrough); `downloadInvoicePdf()` + botón PDF; `InvoiceController::downloadPdf` retorna `\Illuminate\Http\Response`
    - Diferido: datos fiscales / timbrado SAT
  - [x] **Configuración del sistema + usuarios + PDF con R2 (aprobado 2026-08-21):**
    - Disk `r2` en `config/filesystems.php` (Cloudflare R2 vía env `CLOUDFLARE_R2_*`, entrega pública por URL r2.dev)
    - Migraciones: `add_professional_fields_to_users_table` (`professional_license`, `specialty`) y `create_clinic_settings_table` (singleton: clinic_name/rfc/address/city/state/postal_code/phone/email/logo_path/footer_note)
    - `ClinicSetting::current()` (first-or-create); `SettingController`: `GET/PUT /settings` + `POST /settings/logo` (multipart → disk r2, borra el anterior) + `DELETE /settings/logo`; `ClinicSettingResource` expone `logo_url`
    - `UserController` store/update (`StoreUserRequest`/`UpdateUserRequest`: role en clinic_admin|dentist|receptionist|assistant|accountant, password hasheado, opcional en update) + sync rol spatie si existe; `UserResource` expone cédula/especialidad
    - PDF factura informativa: logo inline base64 (sin fetch remoto de dompdf), encabezado con datos del consultorio, bloque sucursal, bloque "Profesionales que atendieron" (nombre · especialidad · Céd. Prof.) y nota al pie configurable
    - Frontend `/settings`: `SettingsView` — form datos del consultorio + upload/preview/borrado de logo + sección Usuarios (lista con badges de rol, Dialog crear/editar; cédula/especialidad visibles solo para dentista)
    - `client-api.ts` soporta FormData (omite Content-Type para que el browser fije el boundary)
  - [x] **Cola de espera UI (2026-08-21):** `/waiting-list` (cola con polling 15s, acciones por estado según `TRANSITIONS`: Llamar a silla/Rayos X/Enviar a caja/Finalizar/No llegó + Retirar; Dialog "Agregar a la cola" con búsqueda de pacientes, prioridad y notas) y `/waiting-list/tv` (pantalla completa para sala: tarjeta grande "En consulta", bloques Rayos X/Caja, lista "Siguientes", polling 10s). `lib/waiting-list.ts` con hooks (`useWaitingList`, `useAddToWaitingList`, `useChangeWaitingStatus`, `useRemoveFromWaitingList`). Real-time Reverb pendiente (hoy polling). NOTA: link oculto del sidebar (decisión 2026-08-21, rutas siguen activas); link global "Facturación" también oculto (la facturación vive en el expediente)
  - [x] **Dentista real en procedimientos/notas (2026-08-21):** antes `dentist_id` caía en `auth()->id()` (quien registra, p.ej. recepción). Ahora: ToothHistorySheet y ClinicalNoteForm tienen select obligatorio "Dentista que atendió" (`useDentists()`; preselecciona al usuario actual SOLO si su rol es dentista); `StoreClinicalNoteRequest` valida `dentist_id`; `ClinicalNoteService::update` guarda la nota ANTES de recrear treatments para que hereden el dentista correcto. El PDF usa los dentists de los treatments vinculados
  - [x] **Dashboard con datos (2026-08-21):** `/` reemplaza las cards de links por `DashboardOverview` (client): 3 stats (citas activas hoy, próximas 7 días vía `useAppointmentsRange`, facturado del mes según facturas recientes), panel "Próximas consultas" (lista ordenada con hora/paciente/dentista/estado) + panel "Facturas recientes" (`useRecentInvoices(5)` nuevo hook, link al expediente) + accesos rápidos compactos
  - [ ] PDF de nota clínica (datos del dentista, logo de sucursal, configuración) → diferido
- [ ] PASO 13 — Next.js: Portal del Paciente
- [ ] PASO 14 — Integración Final y Deploy
