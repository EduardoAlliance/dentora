# 🦷 Sistema de Gestión Dental (SGD) — Contexto Maestro

**Proyecto:** SaaS multitenant para clínicas dentales en México

**Fecha inicio:** 19 de agosto de 2026

**Estado:** Fase de desarrollo inicial

---

## 🎯 Visión del Producto

Plataforma SaaS para clínicas dentales en México que centraliza pacientes, agenda, historia clínica, odontograma, cola de espera, facturación informativa (PDF, SIN timbrado SAT por ahora) y notificaciones.

**Dirección v2 (2026-08-21):** evolucionar de expediente digital a "Revenue Engine" — presupuesto→ejecución→cobro→WhatsApp automatizado→CRM/recall— SIEMPRE informativo (sin CFDI/SAT/pagos online), sin rehacer lo existente. Roadmap completo en `PROMPTS-V2.md`.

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

> **LECTURA CONFIRMADA (2026-08-28):** IA leyó MASTER_CONTEXT.md completo y confirmó stack, arquitectura multitenant (3 superficies), módulos API (PASO 4–10) y Next.js (PASO 11–13). Avance V2: Bloques A–G completados en código (PASO 15 Catálogo, 16 Periodontograma, 17 Presupuestos, 18 Recetas, 19 Caja, 20 Capa mensajería, 21–23 Recordatorios/Bot/Inbox, 24 CRM/Recall, 27 Permisos, 28 Auditoría) — TODO código listo, falta validación manual navegador del usuario en varios pasos. **PASO 29 (Multi-sede mejorada) PAUSADO (2026-08-28)** por decidir alcance. PASO 25/26/29 PAUSADOS por decisión del usuario.
>
> **Decisiones de arranque (2026-08-28, turno de confirmación):** al decir "empezamos" → **ir directo a PASO 29** (sin re-analizar prompts-v2.md buscando gaps). **PASO 19 (Caja) VALIDADO** por el usuario → desbloquea PASO 20 (ya con código listo). `PROMPTS.md` (original) y `PROMPTS-V2.md` son AMBOS vigentes/canónicos (no ignorar ninguno como copia); el usuario aclaró que no hay copias que descartar entre esos dos.

---

### 🟢 Resumen rápido: terminado vs. pendiente (al 2026-08-28)

**CÓDIGO LISTO (falta validación manual navegador/terminal del usuario):**
- Backend API tenant: PASO 4–10 (Pacientes, Agenda, Cola, Odontograma, Historia Clínica, Facturación PDF, Notificaciones).
  - Backend + UI V2: PASO 15 (Catálogo), 16 (Periodontograma), 17 (Presupuestos), 18 (Recetas), 19 (Caja), 20 (Mensajería/drivers), 21–23 (Recordatorios/Bot/Inbox), 24 (CRM/Recall), 27 (Permisos), 28 (Auditoría), 28.1–28.2 (Campana + disparadores in-app), 30 (Inventario 30a/30b — falta validación navegador).
- Super Admin + Auth: PASO 1–3 (VALIDADOS), PASO 11–13 estructura Next (build OK).
- **PASO 19 (Caja):** **VALIDADO (2026-08-28)** — usuario corrió migraciones, cerró caja y descargó estado de cuenta PDF. Desbloqueado: PASO 20 ya con código listo y habilitado.

**PAUSADOS (esperan dominio público / decisión del usuario):**
- PASO 25 (Fotos/R2), PASO 26 (Consentimientos), PASO 28.3 (Google Calendar saliente), PASO 28.4 (Google Calendar entrante).
- [ ] PASO 29 — Multi-sede mejorada (selector sede activa + consolidado dueño) — **PAUSADO (2026-08-28)** por decisión del usuario: requiere CRUD de sucursales + `BranchSwitcher` global + endpoint consolidado dueño; impacto grande sobre `BranchController`/rutas/UI ya existentes y solapa con infra de sucursales presente. Reanudar cuando se acuerde alcance mínimo.

**SIN INICIAR (siguientes):**
- PASO 31 — **SaaS Billing System** (MercadoPago: trial 15d, paquetes clínica/usuarios, facturación mensual, checkout+webhooks, UI SuperAdmin+Tenant).
- PASO 14 — Integración final y Deploy.

**EN CURSO (falta validación navegador del usuario):**
- PASO 30 — Inventario básico (30a y 30b CÓDIGO LISTO; **30c CÓDIGO LISTO (2026-09-11)**). Ver Bloque G.

**NOTA:** PASO 22 (WhatsApp Embedded Signup por tenant) y 28.3/28.4 dependen de dominio público real (Google/Meta rechazan `.test`); el código está avanzado pero sin validar.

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

- [x] PASO 5 — Módulo Agenda y Citas (API) CÓDIGO LISTO, validación pendiente UI Next.js
  - [x] `AppointmentController` + `AppointmentService` (`app/Services/Clinic/`): agenda por rango (from/to, status, patient/dentist/branch), CRUD, cambios de estado con máquina de transiciones (`scheduled→confirmed→in_progress→completed`, `cancelled`/`no_show`), anti-doble-book (paciente y doctor ocupados → 422), `availability` (slots libres = schedules − schedule_blocks − citas activas)
  - [x] `ScheduleController`/`ScheduleBlockController` + services: horarios por día de la semana y bloques (vacaciones/capacitación/mantenimiento/personal) con validación de solapamiento
  - [x] `AppointmentResource` (patient/dentist/branch anidados), `ScheduleResource` (día legible), `ScheduleBlockResource`
  - [x] `Appointment` model: constantes de estado, mapas `TRANSITIONS`/`ACTIVE_STATUSES`, scopes, casts de timestamps; `Schedule`/`ScheduleBlock` nuevos
  - [x] Request validation: `after:start_at`, `date_format:H:i`, transición permitida en `ChangeStatusRequest`
  - [x] Migración tenant `2026_08_19_000026_make_schedule_day_unique_soft_delete_safe`
  - [x] Rutas `/api/appointments|/schedules|/schedule-blocks|/availability` (tenancy + sanctum); lint 23/23 OK
  - [ ] Validación manual → se hará con UI Next.js (PASO 12)

- [x] PASO 6 — Módulo Cola de Sala de Espera (API) CÓDIGO LISTO, validación pendiente UI Next.js
  - [x] `WaitingListController` + `WaitingListService`: check-in (posición auto = max+1), duplicados rechazados, transiciones con prioridad (waiting→in_chair/in_xray/in_checkout→completed/no_show), `called_at`/`started_at`/`finished_at`, resecuenciación de posiciones al salir, reorder manual
  - [x] Vínculo con citas: check-in fija `appointments.checked_in_at`; `in_chair`→cita `in_progress`; `completed`→cita `completed`
  - [x] Cola ordenada por estado → prioridad (urgent>pregnant>disability>normal) → posición; `wait_minutes` calculado
  - [x] `WaitingListEntry` model: constantes STATUS/PRIORITY_RANK/TRANSITIONS + accessor wait_minutes; `WaitingListEntryResource`, requests Store/ChangeStatus/Reorder
  - [x] Rutas `/api/waiting-list` (tenancy + sanctum); lint 8/8 OK
  - [ ] Validación manual → se hará con UI Next.js (PASO 12)

- [x] PASO 7 — Módulo Odontograma (API) CÓDIGO LISTO, validación pendiente UI Next.js
  - [x] `OdontogramController` + `OdontogramService`: versiones inmutables snapshot (bump `version` por paciente), CRUD + `GET /latest`, data JSON validado a nivel bajo (teeth/periodontal/annotations/metadata)
  - [x] `OdontogramResource`: data/version/creado_por, creador autoloaded
  - [x] `Odontogram` model (sin soft delete — tabla original), requests Index/Store
  - [x] Rutas `/api/odontograms` (tenancy + sanctum); lint 7/7 OK
  - [ ] Validación manual → se hará con UI Next.js (PASO 12)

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
- [x] PASO 13 — Next.js: Portal del Paciente (CÓDIGO LISTO, validación pendiente)
  - [x] Backend API `/api/patient/*` (tenant, auth:sanctum, aislado al paciente vinculado): profile (GET/PUT), dashboard, appointments (index/book/show/cancel), appointments/availability, clinical-notes (solo firmadas), invoices (index/show/pdf)
  - [x] Migración `add_patient_id_to_users_table` (FK users→patients, nullable) + `User::patient()` + `isPatient()` + `patient_id` en `UserResource`
  - [x] `PatientPortalController` + Requests `UpdatePatientProfileRequest`/`BookAppointmentRequest`/`CancelAppointmentRequest`
  - [x] Frontend: `PortalShell` (nav móvil, rol `patient` en layout `(site)`), `lib/portal.ts` (hooks TanStack), páginas `/portal/{dashboard,appointments,appointments/new,medical-history,invoices,invoices/[id],profile}`
  - [ ] Validación manual → usuario (login paciente, ver citas/historial/facturas/perfil, reservar y cancelar)
  - [x] Al crear cita (`AppointmentService::store`): envía correo de confirmación al paciente (vía `NotificationService::send` → `TransactionalMail`) y correo + notificación in-app al personal: dentista asignado, recepcionistas y asistentes de la misma sucursal, y admins (`clinic_admin`). Listo para el panel admin (V2). Todo en `try/catch` para no fallar el agendamiento. (No hay vínculo dentista→asistente en el modelo, se notifica a los asistentes de la sucursal.)
    - `TenantDatabaseSeeder` ya crea usuario portal: `paciente@clinic.test` / `password`, rol `patient` enlazado a la paciente María García. Solo requiere correr `tenants:seed` tras migrar la columna `patient_id`.
  - [ ] **Diferidos a V2:** pestaña Consentimientos (PASO 26) y Recetas (PASO 18) — no implementadas hoy por dependencia de backends V2
- [ ] PASO 14 — Integración Final y Deploy (idem, prompt original de PROMPTS.md) (al final)

---

## 🚀 Roadmap V2 (PROMPTS-V2.md, acordado 2026-08-21)

> Solo funcionalidades NUEVAS o mejoras puntuales; lo existente NO se re-promptea.
> **Fuera de alcance v2:** rehacer odontograma · CFDI/SAT/timbrado · pagos online (Stripe) · app móvil/PWA · dictado IA · telemedicina. Todo monetario queda informativo en PDF.
> WhatsApp en modo **stub/simulado** hasta tener acceso a Meta Cloud API (capa abstracta con drivers).

### Bloque A — Expediente clínico completo
- [x] PASO 15 — Catálogo de procedimientos (UI) + mapeo `tooth_status_result` editable
  - [x] Backend ya completo en PASO 9 (`ProcedureController`/`ProcedureService`/`ProcedureResource` + `StoreProcedureRequest` valida `Odontogram::RESULT_STATUSES`; `Procedure` model ya usa `SoftDeletes` → `destroy` = soft delete, `index` excluye trashed automáticamente). Sin migración nueva.
  - [x] Frontend: `lib/procedures.ts` nuevo con `useProcedures`/`useCreateProcedure`/`useUpdateProcedure`/`useDeleteProcedure`/`useProceduresCatalog` (filtros search/categoría/estado); re-exportados desde `lib/clinical-notes.ts` para no romper import-sites. Página `/catalogo` (solo `clinic_admin`): tabla shadcn + búsqueda/categoría/estado + dialog crear/editar (nombre, código, categoría editable con datalist, precio MXN, `is_active`, select "Resultado en odontograma" Ninguno + `RESULT_STATUSES`). Link `/catalogo` en `tenant-nav.tsx` solo para `clinic_admin`. Badge `tooth_status_result` en el selector de procedimientos de `tooth-history-sheet.tsx` (usa `TOOTH_STATUS_COLORS`/`TOOTH_STATUS_LABELS`).
  - [x] `lib/odontograms.ts`: agregados `RESULT_STATUSES` + `RESULT_STATUS_LABELS` (filling/crown/implant/absent/root_fragment).
  - [x] `TenantDatabaseSeeder::seedProcedures()` ampliado a ~40 procedimientos MX con `tooth_status_result` mapeado.
  - [x] Validación manual pendiente (ver "Progreso Actual").
- [x] PASO 16 — Periodontograma visual (captura sondaje/sangrado/movilidad sobre `data.periodontal`)
  - [x] Backend: `OdontogramService::updatePeriodontal` (fusiona `pocket_depths`/`bleeding`/`mobility` por diente, slice a 6 sitios, nuevo snapshot inmutable), `UpdatePeriodontalRequest` (valida `teeth.*.{pocket_depths 0-12, bleeding bool, mobility 0-3}`), `OdontogramController::periodontal`, ruta `POST /odontograms/periodontal`.
  - [x] Frontend: `lib/odontograms.ts` → `toChartData` ahora conserva `periodontal`; `PERIODONTAL_SITES` (MB/B/DB/ML/L/DL), `useUpdatePeriodontal`. `components/odontogram/periodontal-chart.tsx` nuevo: tabla editable 32 dientes (arcada superior/inferior), 6 inputs de bolsa (mm) con color por profundidad, 6 toggles de sangrado, select de movilidad 0-3, "copiar a todos" rápido, resumen (bolsas ≥4mm / sitios sangrado / dientes con movilidad). `odontogram-tab.tsx` envuelve en `Tabs` Odontograma/Periodontograma.
  - [x] Bug crítico corregido: `tsc` fallaba (errores de tipos en `lib/procedures.ts` (ProcedurePayload no exportado), casts `ToothStatus`, `buildInitial` null, `onValueChange` del booking, `Invoice.tax_amount`) → el build roto hacía desaparecer el sidebar en todas las rutas autenticadas. Ahora `npx tsc --noEmit` limpio.

### Bloque B — Dinero informativo
- [x] PASO 17 — Presupuestos end-to-end (plan→proponer→aceptar→auto-match ejecución→saldo + PDF presupuesto)
  - [x] Backend: migración tenant `treatment_plans` (accepted_at, accepted_by FK users, rejected_reason, valid_until). `TreatmentPlanService`: `propose`/`accept` (set accepted_at+accepted_by)/`reject` (motivo obligatorio, `RejectTreatmentPlanRequest`), `accountSummary(patientId)` (budgeted_pending = planned de planes ACCEPTED; invoiced_total/paid_total por invoices issued/partial/paid; balance), `pdfHtml` (dompdf). `TreatmentService::store` auto-match silencioso a item `planned` de plan `ACCEPTED` por (patient_id+tooth_number+procedure_id) → marca planned como `completed`, vincula tratamiento real al plan, expone `matched_plan_id` (toast en frontend). `TreatmentPlanResource` ahora incluye accepted_at/accepted_by/rejected_reason/valid_until; `index` carga `treatments`. `TreatmentResource` incluye `matched_plan_id`. Rutas: `/treatment-plans/{plan}/{propose,accept,reject,pdf}` + `/patients/{patient}/account-summary`. Blade `resources/views/treatment-plans/pdf.blade.php` (estilo "PRESUPUESTO", no CFDI).
  - [x] Frontend: `lib/treatment-plans.ts` (tipos + hooks: index por patient, create, update, propose, accept, reject, account-summary, downloadTreatmentPlanPdf). `components/patients/treatment-plan-form.tsx` reutilizable (items, catálogo, FDI, superficie, precio, totales en vivo). `components/patients/treatment-plan-tab.tsx` (tab "Presupuesto": resumen financiero, lista de planes con badges/acciones Proponer/Aceptar/Rechazar(motivo)/PDF/Editar, Sheet crear/editar). `PatientDetailTabs` gana tab "Presupuesto". `OdontogramTab` muestra anillo punteado (emerald) en dientes con plan ACCEPTED pendiente + botón "Nuevo presupuesto" (Sheet prefijado con diente seleccionado). `tooth-history-sheet` y `treatments.ts` invalidan `treatment-plans` y muestran toast de vinculación. `OdontogramViewer` acepta `highlightedTeeth`. `npx tsc --noEmit` limpio.
  - [x] Bugfix post-PASO 17: `TreatmentService::store` promueve el item planeado (planned) de plan ACCEPTED a `completed` en lugar de duplicar fila (evitaba que el anillo se limpiara y hacía que procedimientos ya facturados reaparecieran en "nueva factura" por la fila huérfana sin `invoice_id`). `TreatmentController::store` propaga `matched_plan_id` al modelo para que el toast "vinculado al presupuesto" funcione.
  - [x] Bugfix cierre de lazo presupuesto↔factura (CAUSA RAÍZ: item planeado sin `procedure_id`). Al crear el presupuesto escribiendo el nombre a mano (sin elegir del catálogo), el `TreatmentPlanForm` enviaba `procedure_id: null`. El auto-match (registro e `InvoiceService::store`) comparaba por `procedure_id`, por lo que nunca coincidía con el tratamiento ejecutado (que sí trae `procedure_id` real) → el item planeado quedaba `planned` y el anillo "presupuesto aceptado pendiente" persistía. Fix: `findAcceptedPlanMatch` (`TreatmentService`) y `fulfillPlanItem` (`InvoiceService`) ahora coinciden por `procedure_id` O, si falta, por `name`+`tooth_number`. Además `treatment-plan-form.tsx` autorelle `procedure_id` y precio al escribir un nombre que coincide con el catálogo. `useCreateInvoice`/`useCancelInvoice` invalidan `treatment-plans`. Requiere reiniciar `php artisan serve` (opcache) para recargar backend.
  - [ ] Validación manual pendiente (Laravel `php artisan` + navegador Next.js).
- [x] PASO 18 — Recetas electrónicas (folio RX, PDF, email) CÓDIGO LISTO, validación pendiente
  - [x] Backend: migración tenant `prescriptions` (uuid, patient/dentist/appointment/clinical_note FK, folio `RX-0001` secuencial por tenant, items JSON, notes, issued_at, pdf_path, soft deletes). `Prescription` model + `PrescriptionResource`. `StorePrescriptionRequest`/`UpdatePrescriptionRequest` (items ≥1 con drug/dose/frequency/duration obligatorios). `PrescriptionController` (`index?patient_id=`, store, show, update, destroy soft, `downloadPdf`) y `PrescriptionService` (folio `nextFolio` tipo InvoiceNumberGenerator, `pdfHtml` con blade `prescriptions/pdf.blade.php` = header consultorio+logo base64 R2, tabla fármaco/dosis/frecuencia/duración/indicaciones, firma dentista, folio/fecha, footer "informativo sin SAT"). Rutas `/prescriptions` (dentro del grupo tenancy+auth:sanctum). `TenantDatabaseSeeder` siembra template `prescription_ready` (email); `PrescriptionService::store` dispara `NotificationService::send` al paciente si tiene email (falla silencioso).
  - [x] Frontend: `lib/prescriptions.ts` (`usePatientPrescriptions`, `useCreatePrescription`, `useDeletePrescription`, `useDownloadPrescriptionPdf` vía `/api/backend/prescriptions/{id}/pdf`). Tab "Recetas" en `patient-detail-tabs.tsx` (`PrescriptionTab`: lista folio/fecha/dentista/#medicamentos + PDF/eliminar; botón "Nueva receta" solo para `dentist`/`clinic_admin`). `prescription-form.tsx` (select dentista obligatorio, items fármaco/dosis/frecuencia/duración/indicaciones, notas, "Guardar e Imprimir PDF"). En `clinical-note-detail.tsx`: botón "Convertir a receta formal" que prellena el Sheet desde `note.prescriptions` JSON (mapea medication→drug, dose, frequency, days→duration). `tsc --noEmit` limpio.
  - [ ] Validación manual pendiente (migrar tenant, crear receta, PDF descargable, convertir JSON antiguo, correo).
- [x] PASO 19 — Caja: estado de cuenta por paciente (PDF) + corte de caja diario — CÓDIGO LISTO, validación pendiente
  - [x] Backend: migración `cash_closings` (uuid, branch_id nullable FK, closing_date date, totals JSON {cash,card,transfer}, payment_count int, payments_detail JSON, notes, closed_by FK users, softDeletes, UNIQUE(branch_id, closing_date)). Modelo `CashClosing` + `CashClosingResource`. `StoreCashClosingRequest` (closing_date date Y-m-d, branch_id nullable exists, notes). `CashClosingService` (preview(date,?branch) totales desde payments reales por método; close() crea snapshot y lanza 422 si ya existe; history(from,to,branch)). `CashClosingController` (today-preview, index historial, store). Rutas `/cash-closings` dentro del grupo tenancy+auth:sanctum.
  - [x] Backend estado de cuenta: `PatientAccountController` (`/patients/{patient}/account` y `/account/pdf`); `PatientAccountService` (summary + invoices + payments timeline). Blade `patients/account-statement.blade.php` (header consultorio+logo, paciente, resumen presupuestado/facturado/pagado/saldo, tabla facturas, tabla pagos, leyenda "NO es CFDI"). **Bugfix latente**: `TreatmentPlanService::accountSummary` sumaba `total_paid` (columna inexistente) → corregido a suma real de `payments.amount` filtrada por invoices del paciente.
  - [x] Frontend: `lib/cash-closings.ts` (useTodayCashPreview, useCashClosings, useCreateCashClosing, paymentMethodLabel, formatCurrency). `lib/account.ts` (usePatientAccount, downloadAccountStatementPdf vía blob). Página `/caja` (`components/cashier/cashier-page.tsx`): cards Efectivo/Tarjeta/Transferencia/Total del día, tabla pagos del día, botón "Cerrar caja" → Dialog con preview + notas → crea; si ya hay cierre hoy muestra badge "Caja cerrada" + resumen; historial de cortes. Sidebar `tenant-nav.tsx` añade "Caja" con roles clinic_admin/accountant/receptionist. En tab Facturas (`patient-invoices-tab.tsx`): línea superior con saldo total del paciente + botón "Estado de cuenta (PDF)". `tsc --noEmit` limpio.
  - [x] **VALIDADO (2026-08-28):** migración tenant + preview → cerrar caja → doble cierre (422) + estado de cuenta PDF. Desbloquea PASO 20 (ya con código listo).

### Bloque C — WhatsApp + automatización (abstracto)
- [x] PASO 20 — Capa mensajería con drivers (email real; SMS/WA stub) + webhook entrante preparado para Meta — CÓDIGO LISTO, validación pendiente
  - [x] Backend: Contratos `app/Contracts/Messaging/{ChannelDriver, MessagingMessage, DriverResult}`. Drivers `app/Services/Messaging/{EmailDriver (envuelve TransactionalMail real), SmsDriver, WhatsAppDriver}` (stubs: no llaman externo, devuelven DriverResult ok con payload simulado). `MessagingManager` resuelve driver por `config('services.messaging.drivers.{channel}')` (hoy solo stubs; futuro twilio/meta_cloud). Bind singleton en `AppServiceProvider`.
  - [x] `NotificationService::send` refactor MÍNIMO: construye `MessagingMessage` y despacha vía `MessagingManager->driver(channel)->send()`; crea UN `notification_log` con `status` = sent (email) / simulated (sms/wa) y `provider` = email / stub según `DriverResult`. No rompe llamadas ni UI in-app. (Los stubs NO escriben DB; el service centraliza el audit log a propósito — así hay un solo registro fiel.)
  - [x] Migración `add_provider_to_notification_logs` (columna `provider` nullable) + migración `create_incoming_messages_table` (uuid, channel, external_message_id unique, from_phone, profile_name, body, payload JSON, received_at, processed_at, status, error_message). Modelo `IncomingMessage` + `ProcessIncomingMessageJob` (marca processed). `WebhookController` en `POST /webhooks/{channel}` (FUERA de sanctum, con tenancy global por subdominio): valida `X-Messaging-Secret` vs `MESSAGING_WEBHOOK_SECRET`, guarda crudo idempotente, despacha job, siempre 200. `config/services.php` añade `messaging.webhook_secret` y `drivers.{email,sms,whatsapp}`.
  - [x] Frontend: en `/settings` sección "Mensajería" (solo clinic_admin) muestra Email=Activo, SMS/WhatsApp=Simulado con nota "La integración real se activará al configurar el proveedor"; sin campos de credenciales. `tsc --noEmit` limpio.
  - [ ] Validación manual pendiente: `php artisan tenants:migrate`; POST `/api/notifications/send` con `channel=whatsapp` → ver `notification_logs` con status=simulated, provider=stub; curl a `/api/webhooks/whatsapp` con header secreto → ver `incoming_messages` creado y procesado. (El plan de PASO 21-23 fue aprobado por el usuario con "ok empieza"; implementado en Fases 0-6.)
- [x] PASO 21 — Recordatorios 24h/2h (`appointments:send-reminders`), confirmación por link (token en cita + endpoint público `/api/appointments/confirm/{token}` que devuelve página HTML autocontenida para el paciente o JSON para API), follow-ups (`appointments:send-followups`) y recall (`patients:recall`) - CÓDIGO LISTO. Los recordatorios incluyen el link de confirmación.
- [x] PASO 22 — Bot conversacional de citas: `ConversationEngine` (keywords + máquina de estados con `AppointmentService::availability/store`), `Conversation`/`ConversationMessage`, `ProcessIncomingMessageJob`, `MetaCloudWhatsAppDriver` real - CÓDIGO LISTO. **Arquitectura: UNA sola cuenta Meta Cloud compartida** (token en `config/services.php meta.*` / `.env` `META_CLOUD_*`). `whatsapp_accounts` es tabla CENTRAL (tenant_id + phone_number + phone_number_id); cada tenant solo registra su número (E.164) y el backend resuelve `phone_number_id` vía WABA. Webhook único central (`/api/webhooks/whatsapp`) enruta por `phone_number_id` → tenant.
- [x] PASO 23 — Inbox en Next.js (`/inbox`, `ConversationController`, responder manual + estado bot/humano/archivado) + sección WhatsApp en `/settings` - CÓDIGO LISTO, pendiente validación

### Bloque D — CRM/Recall
- [x] PASO 24 — Segmentos automáticos (no regresan, pendientes, cumpleaños, limpieza vencida) + campañas - CÓDIGO LISTO. `PatientSegmentService` (4 segmentos por tenant), `PatientSegmentController` (`GET /patients/segments` + `POST /patients/segments/{segment}/campaign` que envía vía capa de mensajería), página `/recall` en Next con tarjetas y envío de campaña (WhatsApp/email).

### Bloque E — Expediente: archivos y consentimientos
- [ ] PASO 25 — Fotos/documentos en R2 (categorías, antes/después con slider) — **PAUSADO** por decisión del usuario (no avanzar hasta confirmación).
- [ ] PASO 26 — Consentimientos informados digitales (plantillas, firma canvas, PDF con evidencia) — **PAUSADO** por decisión del usuario (no avanzar hasta confirmación).

### Bloque F — Gobierno y seguridad
- [x] PASO 27 — Permisos granulares spatie (matriz roles×permisos, rutas protegidas) - CÓDIGO LISTO. Catálogo en `config/permissions.php` (grupos + `role_defaults`). `RolePermissionSeeder` idempotente crea permisos y asigna por rol, y sincroniza rol spatie de cada usuario desde columna `role` (también en `User::booted()` para usuarios de runtime). Middleware `CheckTenantPermission` (alias `tenant_permission`) protege rutas: `patients` (view/create/edit/delete), `appointments` (view/create/edit/cancel), `invoices` (view/create/pay), `cash-closings` (view= cash.view, cerrar= cash.close), `procedures` escritura (catalog.manage), `whatsapp-accounts` (whatsapp.manage), `conversations` (conversations.reply), `settings` (settings.manage), `patients/segments/{segment}/campaign` (recall.send), `users` (roles.manage), `roles` (roles.manage). `RolePermissionController` (`GET /roles`, `POST /roles/{role}/permissions`) expone y edita la matriz. `UserResource` incluye `permissions` (null si aún no se siembra). Frontend: `lib/roles.ts` + `components/settings/permissions-section.tsx` (matriz editable en `/settings`, solo clinic_admin); helper `hasPermission(user, perm)` en `lib/auth-utils.ts`. **Botones UI gobernados por permisos** (no solo rol): pacientes (crear/editar/eliminar en index, tabla, form), citas (nueva cita, calendario +, cambiar estado), facturas (nueva/pago/cancelar en `patient-invoices-tab`), caja (ver/cerrar en `cashier-page`), catálogo (crear/editar/eliminar en `catalogo/page.tsx`). **Seguridad**: `UserController` ignora el campo `role` salvo que el actor tenga `roles.manage`, y la ruta `users` exige `roles.manage`, evitando escalación de rol vía POST. Si no hay permisos sembrados el middleware deja pasar.
- [x] PASO 28 — Auditoría y trazabilidad (owen-it/laravel-auditing) - CÓDIGO LISTO. Librería `owen-it/laravel-auditing` (v13) instalada. Los 11 modelos core implementan `Auditable` (`Patient`, `Appointment`, `Invoice`, `Payment`, `TreatmentPlan`, `Treatment`, `Prescription`, `ClinicalNote`, `Odontogram`, `CashClosing`, `User`). Migración `audits` reescrita a UUID (compatible con PK uuid de los modelos). **Acceso a expediente** registrado aparte en `record_access_logs` vía evento `PatientRecordAccessed` + listener `WriteRecordAccessLog` (registrado en `AppServiceProvider`), despachado en `PatientController::show` (via `staff`) y `PatientPortalController::profile`/`dashboard` (via `portal`). `AuditController` expone `GET /audit-log` (cambios, filtros por modelo/evento/usuario/fechas) y `GET /audit-log/access` (accesos), ambos bajo middleware `roles.manage`. Frontend: `lib/audit.ts` (`useAuditLog`, `useAccessLog`, etiquetas de modelos/eventos), `components/settings/audit-section.tsx` (Bitácora global en `/settings`, solo clinic_admin) y `components/patients/patient-audit-tab.tsx` (pestaña Auditoría por paciente: Cambios + Accesos, gated clinic_admin en `patient-detail-tabs.tsx`). **Nota:** el usuario debe correr las migraciones de `audits` y `record_access_logs` en su entorno (la migración `audits` previa tenía columnas integer y fue reemplazada por UUID).

### Bloque — Notificaciones en tiempo real + Google Calendar (2026-08-28)
- [x] PASO 28.1 — Campana de notificaciones en header (staff), **AHORA EN TIEMPO REAL con Reverb**. Backend: `Events/NotificationCreated` (ahora `ShouldBroadcastNow` + `broadcastAs()` → evento limpio `NotificationCreated`) y `NotificationService::push` despacha `broadcast()` blindado con try/catch (no rompe la operación si Reverb cae). Canal privado `App.Models.User.{id}` autorizado en `routes/api.php` (`Broadcast::routes(['auth:sanctum'])` + `Broadcast::channel`), protegido por el middleware global de tenancy vía header `X-Tenant`. Frontend: `lib/reverb.ts` (singleton Echo → Reverb, `authEndpoint: /api/backend/broadcasting/auth` que reenvía la cookie httpOnly como Bearer), `hooks/use-notification-realtime.ts` (suscribe al canal privado y hace `invalidateQueries(['notifications'])` al recibir el evento), `notification-bell.tsx` monta el hook y se eliminó el polling de 30s de `useUnreadNotificationCount`. Falta: `npm install` de `laravel-echo`+`pusher-js`, vars `NEXT_PUBLIC_REVERB_*` en `.env.local`, y validación navegador (Reverb + queue worker corriendo).
- [x] PASO 28.2 — Disparadores de citas in-app (nueva/cancelada/reagendada). `AppointmentService` empuja in-app al personal y al paciente (portal) en creación, cancelación/no-show y reagendado (nuevos `notifyAppointmentCancelled` / `notifyAppointmentRescheduled`). El push al personal (recipient_type=user) ahora también se transmite en vivo vía `NotificationCreated` a su canal privado Reverb.
- [ ] PASO 28.3 — Google Calendar: sincronización SALIENTE (crear/modificar/borrar eventos) — **PAUSADO**. Avance de código COMPLETO: migraciones tenant `google_calendar_tokens` + `appointments.google_event_id`; `GoogleCalendarService` (usa `google/apiclient`); `GoogleCalendarController` + rutas `google-calendar/{status,auth,disconnect}` y callback `google/calendar/callback` (resuelve tenant desde `state` para funcionar en `localhost`); cableado en `store`/`update`/`changeStatus`/`destroy` de `AppointmentService`; sección `google-calendar-section.tsx` en `/settings`. **PENDIENTE:** (a) `composer require google/apiclient` falló en local por bloqueo de antivirus/Search Indexer de Windows sobre `vendor/` — reintentar en entorno limpio; (b) requiere dominio público para la URI de redirección de Google (Google no acepta `.test`; el callback ya soporta `localhost`, pero falta dominio para producción); (c) correr migraciones tenant; (d) credenciales `GOOGLE_CLIENT_ID/SECRET/REDIRECT_URI/FRONTEND_URL` en `.env`. La sección de UI está OCULTA por ahora para no exponer el botón sin la librería instalada.
- [ ] PASO 28.4 — Google Calendar: sincronización ENTRANTE (watch webhook `POST /api/webhooks/google`) — **PAUSADO / NO INICIADO**. Stub `handleInboundChange()` documentado en `GoogleCalendarService` como siguiente paso tras 28.3.

> **PAUSA (2026-08-28):** Google Calendar (28.3/28.4) y la validación final de WhatsApp Embedded Signup (PASO 22, WABA por tenant) quedan en espera hasta tener un **dominio público funcionando** (Google y Meta exigen dominios reales para OAuth redirect URIs y Allowed Domains). El código ya está avanzado; solo falta instalar `google/apiclient` + configurar el dominio. Mientras tanto la sección de Google Calendar está oculta en `/settings` y WhatsApp queda con su botón Embedded Signup presente, pendiente de dominio para validar.
>
> **PAUSA (2026-08-28):** PASO 29 (Multi-sede mejorada) pausado por decisión del usuario. El modelo `Branch` y la columna `branch_id` ya existen en `User`/`Patient`/`Appointment`/`WaitingListEntry`/`Invoice`/`CashClosing`, y varios services (`PatientService`, `AppointmentService`, `CashClosingService`, `WaitingListService`) ya filtran por `branch_id`. El PASO 29 implicaría CRUD de sucursales + `BranchSwitcher` global + endpoint consolidado dueño, con impacto grande sobre el `BranchController`/rutas/UI existentes. Se pospone hasta acordar un alcance acotado (p. ej. solo selector sin CRUD, o solo consolidado).

### Bloque G — Administración
- [ ] PASO 29 — Multi-sede mejorada (selector sede activa + consolidado dueño) — **PAUSADO (2026-08-28)**, ver nota arriba.
- [x] PASO 30 — Inventario básico (items, movimientos, alertas stock bajo) — **CÓDIGO LISTO (2026-08-28), falta validación navegador**. Dividido en fases:
  - [x] **30a — Módulo Inventario (CRUD + movimientos + alertas):** migración `add_consumable_to_inventory_items_table` + `create_inventory_movements_table` (tenant); modelos `InventoryItem`/`InventoryMovement`; `InventoryItemResource`/`InventoryMovementResource`; `InventoryItemService` (index/store/update/destroy/adjust/lowStock + `recordMovement` + `alertIfLow` vía `NotificationService::push` a clinic_admins); `InventoryItemController`; Form Requests `Index/Store/Update/Adjust`; rutas `inventory-items` (CRUD + `adjust` + `low-stock`) con `tenant_permission:inventory.view|inventory.manage`; permisos `inventory.view`/`inventory.manage` en `config/permissions.php` (role_defaults: clinic_admin `*`, accountant ambos, dentist `inventory.view`). Frontend: `lib/inventory.ts`, `components/inventory/{inventory-page,inventory-item-form,adjust-stock-dialog,movement-history}.tsx`, página `/inventario` (sidebar clinic_admin/accountant, shadcn/ui). **Validación pendiente:** migrar tenant, sembrar permisos (`php artisan tenants:seed`), crear/ajustar artículo, ver movimientos y alerta de stock bajo.
  - [x] **30b — Consumo en tratamiento (CÓDIGO LISTO, falta validación navegador):** migración `create_treatment_consumptions_table` (tenant); modelo `TreatmentConsumption` + relación `Treatment::consumptions()`; `InventoryItemService::consumeForTreatment` (resta stock de **cualquier** artículo seleccionado, permite negativo + `alertIfLow` vía `NotificationService::push` a clinic_admins) y `reverseForTreatment` (revierte stock al borrar/cancelar, sin guarda consumable — coherente con consume); `StoreTreatmentRequest` valida `consumptions[].{inventory_item_id,quantity}`; `TreatmentService::store` consume (también en auto-match) + `::destroy` revierte; `TreatmentController::destroy` (ruta `DELETE /treatments/{treatment}`) + `TreatmentResource` expone `consumptions`; `ClinicalNoteController` eager-loads `treatments.consumptions.item` (index/show/update/sign). Frontend: `lib/treatments.ts` (`CreateTreatmentPayload.consumptions`, `useDeleteTreatment`), `tooth-history-sheet.tsx` bloque "Materiales usados" (select auto-agrega fila con stepper −/+/Quitar, sin input duplicado), badges de procedimiento agrandados, botón eliminar tratamiento oculto si la nota está firmada (`note.is_locked`); `clinical-note-detail.tsx` muestra `consumptions` por procedimiento; `clinical-note-form.tsx` sección "Materiales usados" reactiva al estado del formulario. **Pendiente validación:** migrar tenant, crear tratamiento con materiales → ver stock restado + movimiento + alerta; eliminar tratamiento (odontograma) y eliminar procedimiento en borrador de nota → reversión de stock.
    - **Fixes aplicados en 30b:** (1) `InventoryItemController` usaba `InventoryItem $item` pero la ruta define `{inventory_item}` → route model binding inyectaba modelo vacío y `save()` hacía INSERT; renombrado a `$inventory_item` en `show/update/destroy/adjust`. (2) `ClinicalNoteService::update` saltaba `syncTreatments` cuando el payload venía con `treatments: null` (al quitar TODOS los procedimientos) → ahora siempre sincroniza (`$treatments ?? []`), revirtiendo y borrando los tratamientos eliminados. (3) `StoreClinicalNoteRequest`: `treatments.*.id` relajado de `exists:treatments,id` a `uuid` para no bloquear el guardado con 422. (4) `consumeForTreatment`/`reverseForTreatment` sin guarda `consumable` (cualquier material seleccionado descuenta/restaura).
  - [x] **30c — Muestra en factura:** `InvoiceService::pdfHtml` + blade `informative.blade.php` bloque "Materiales utilizados"; `PatientInvoicesTab`/detalle lista materiales. **CÓDIGO LISTO (2026-09-11), validación pendiente.**
- [ ] PASO 31 — **SaaS Billing System** (MercadoPago): trial 15d, paquetes por clínica/usuarios, facturación mensual automatizada, checkout + webhooks, UI SuperAdmin (Inertia) + Tenant (Next.js /billing). Ver PROMPTS-V2.md PASO 31.

---

### Bloque H — SaaS Billing System (NUEVO 2026-09-11)

- [ ] PASO 31 — SaaS Billing System (MercadoPago):
  - **Fase 1 — Base de Datos Central:** `packages` table, `tenants` billing columns, `saas_payments` table, seeders
  - **Fase 2 — Modelos:** Package, SaasPayment, Tenant (billing accessors)
  - **Fase 3 — Config:** config/packages.php, config/saas_billing.php, config/services.php (mercadopago)
  - **Fase 4 — Servicios:** BillingService, MercadoPagoService, email notifications
  - **Fase 5 — Comandos + Scheduler:** saas:generate-monthly-payments (09:00), saas:deactivate-overdue (10:00)
  - **Fase 6 — API Tenant:** GET /saas-billing (para Next.js)
  - **Fase 7 — API Central (SuperAdmin):** TenantBillingController, PackageController CRUD, SaasPaymentController
  - **Fase 8 — Frontend SuperAdmin (Inertia):** Tenants/Show (billing detail), Packages/Index (CRUD), SaasPayments/Index (global)
  - **Fase 9 — Frontend Tenant (Next.js):** /billing page (plan, uso, pagos pendientes + MercadoPago checkout, historial)
  - **Fase 10 — Webhook MercadoPago:** POST /webhook/mercadopago (central, sin tenancy)

### Bloque I — Flujo Clínico Unificado "Consulta Única" (NUEVO 2026-10-15)

> Unifica Odontograma + Tratamientos + Nota SOAP en una sola pantalla profesional estilo DenPro/Dentrix.
> Elimina confusión de flujos paralelos: una sola entrada "Atender Consulta" desde Agenda/Cola.

- [x] **PASO 32 — Backend: ConsultationController + API Unificada** — **REVERTIDO (2026-10-15):** El flujo de consulta unificada duplicaba el flujo existente (odontograma + treatments + notas SOAP ya funcionan como el proceso clínico). Se eliminaron por completo: `ConsultationController`, `ConsultationService`, `ConsultationResource`, 4 Form Requests de consulta, rutas `/consultations/*` en api.php, `lib/consultation.ts`, `consultation-page.tsx`, `procedure-select.tsx`, ruta `/patients/[id]/consultation`, botón "Atender Consulta" del toolbar del odontograma y de la lista de citas. El flujo clínico oficial queda: odontograma (click diente → panel) + tab Historial + tab Presupuesto, con `TreatmentService::store` como única vía de ejecución (auto-match incluido).

- [x] **PASO 33 — Frontend: Pantalla Unificada `/patients/[id]/consultation`** — **REVERTIDO (2026-10-15)** junto con PASO 32. Ver arriba.

- [ ] **PASO 34 — Limpieza y Migración de Datos Legacy**
  - [ ] Comando `php artisan clinical-notes:backfill-treatments` (idempotente, por tenant)
  - [ ] Actualiza `ClinicalNoteResource`: `procedures_done` solo si nota firmada (legacy), `treatments` siempre
  - [ ] Elimina `procedures_done` de `StoreClinicalNoteRequest` / `UpdateClinicalNoteRequest`
  - [ ] Actualiza `ToothHistorySheet`: usa `treatments` como fuente única, fallback `procedures_done`
  - [ ] Actualiza `OdontogramTab`: quita "Nueva nota" separada, usa botón "Atender Consulta"

- [x] **PASO 35 — Fix Flujo Presupuesto→Ejecución (QA Review 2026-10-15)** — CÓDIGO LISTO, validación pendiente:
  - [x] **B1:** `StoreTreatmentPlanRequest` agrega `treatments.*.procedure_id` (nullable|uuid|exists) + `valid_until` → plan items ahora guardan procedure_id del catálogo.
  - [x] **B2/B3:** `InvoiceService::fulfillPlanItem()` ahora PROMUEVE en lugar de duplicar: elimina la fila planeada y vincula la ejecutada al plan (guarda si ya está vinculada). Cero filas fantasma, cero riesgo doble facturación.
  - [x] **B4:** `TreatmentResource` expone `procedure_id` escalar → frontend puede enviar procedure_id real al ejecutar.
  - [x] **B5:** `TreatmentService::store()` al promocionar item de plan preserva `procedure_id` (fallback al del match), `description` y `surface` (no los sobrescribe a null).
  - [x] **B6:** `ConsultationService::addProcedure()` mismo fix que B5.
  - [x] **Auto-complete plan:** nuevo `TreatmentPlanService::completeIfFullyExecuted(planId)` — transición accepted→completed cuando todos los items están ejecutados; llamado desde TreatmentService::store e InvoiceService::fulfillPlanItem.
  - [x] **Frontend — consumptions POR procedimiento (rediseño 2026-10-15):** `handleAddToPending` reemplazado por flujo `configuring`: click en procedimiento → panel de configuración con superficie + selector de materiales de ESE procedimiento (steppers ±/Quitar) → "Agregar a la lista" → pendiente lleva SUS materiales (badges "Material ×N" visibles en lista). Repetir por cada procedimiento (una resina con gutapercha, una corona con otro material). "Registrar todo" al final envía cada pendiente con sus `consumptions` → backend `consumeForTreatment` descuenta inventario por tratamiento. Eliminada la sección global de materiales (era confusa: materiales flotaban sin vincular a procedimiento).
  - [x] **Backend — items de plan SIN diente hacen auto-match:** `planItemMatchQuery` ahora cuando el tratamiento ejecutado no tiene diente, busca items planeados con `tooth_number NULL` y matchea por nombre (anestesia, profilaxis general, blanqueamiento ya se vinculan a su presupuesto).
  - [x] **Frontend — toasts:** `handleRegisterProcedure` y `handleExecutePlanItem` consumen `matched_plan_id` del response → toast "N vinculado(s) al presupuesto" solo cuando aplica (antes unconditional).
  - [x] **Limpieza:** eliminados `handleAddProcedure` (odontogram-tab, muerto), prop `onAddProcedure` (ToothHistorySheet), imports no usados (`useCreateTreatment`/`ProcedureSelect` en odontogram-tab), `handleProcedureSelect` (no-op), `selectedProcId` (unused).
  - [x] **Frontend — tab Facturas rediseñada (2026-10-15):** Card de factura con padding `p-5`; **procedimientos como filas** con badge de diente (D16), nombre, precio y **materiales inline por procedimiento** (chips "Material ×N" bajo cada fila — antes badges sueltos + sección separada); **pagos visibles por factura**: sección verde con barra de progreso (Pagado X de Y / Resta Z), lista de pagos individuales con badge de método (Efectivo/Tarjeta/Transferencia), fecha y monto. **Fix fecha "Emitida el —":** backend `InvoiceService::store` ahora fija `issued_at = now()` cuando la factura se crea directamente como `issued` (el frontend emite directo y nunca pasaba por `changeStatus`); frontend muestra `issued_at ?? created_at` como fallback; `created_at` agregado al tipo `Invoice`. Backend `index` carga `treatments` con `consumptions.item` + `payments` con `payment_method,reference,paid_at`.
  - [x] **Frontend — padding consistente en cards del expediente:** `patient-detail-tabs` wrappers `p-0`→`p-4`; `patient-appointments-tab` y `patient-history-tab` `p-4`→`p-5`; `prescription-tab` y `treatment-plan-tab` ya en `p-5`.
  - [x] **Frontend — Historial clínico rediseñado en form de paciente (2026-10-15):** Sección "Historial clínico" del `PatientForm` ahora usa **Tabs (Padecimientos / Alergias / Medicamentos)** con badge de conteo. Nuevo componente `medical-items-selector.tsx`: catálogos predefinidos de uso común en historia clínica dental MX (18 padecimientos: diabetes, hipertensión, embarazo, VIH…; 12 alergias: penicilina, látex, anestésicos…; 14 medicamentos: anticoagulantes, bisfosfonatos, insulina…) como checkboxes + input para elementos personalizados (Enter agrega) + items seleccionados como chips removibles (✕). Schema del form cambia a `z.array(z.string())`; submit mapea a `[{name}]` (formato payload). **Fix "[object Object]":** `payloadToList` ahora ignora objetos legacy `{conditions: []}` del seeder (antes hacía `String(obj)`); `TenantDatabaseSeeder` corregido para guardar arrays vacíos en vez de `{conditions: []}`. Para datos existentes con forma legacy, el form los muestra vacíos (no rompe).
  - [x] **Emails unificados con template HTML profesional (2026-10-15):** `TransactionalMail` reescrito como Mailable HTML+texto: carga branding del consultorio (`ClinicSetting::current()`: nombre, logo inline base64 desde R2, dirección, teléfono, footer_note) y renderiza `emails/transactional.blade.php` (tabla email-safe con inline CSS, header teal con logo/nombre, saludo "Hola {name}", cuerpo, botón CTA teal "Confirmar cita" cuando hay action, footer con datos del consultorio) + fallback texto plano `emails.transactional-plain`. `MessagingMessage` extendido con `recipientName`, `actionLabel`, `actionUrl` (backwards compatible). `EmailDriver` pasa los nuevos campos. `NotificationService::send` pasa `recipientName` desde el destinatario (patient first_name o user name) → TODOS los emails del sistema (recordatorios, confirmaciones de cita, seguimiento, recall, recetas, notificaciones al personal) reciben el template con saludo personalizado automáticamente. Comandos actualizados: `SendAppointmentReminders` (actionUrl=link confirmación + botón), `SendAppointmentFollowups` (recipientName + texto mejorado), `RecallPatients` (recipientName + texto mejorado). Sin DB nueva ni comandos — reinar `php artisan serve` para opcache.
  - [ ] **Validación:** crear presupuesto con procedure_id del catálogo → aceptar → ejecutar desde odontograma (card verde "Ejecutar") y desde tab presupuesto (botón "Ejecutar") → verificar: item promovido sin duplicados, diente actualizado en odontograma (tooth_status_result), materiales descontados del inventario, toast correcto, plan pasa a completed al terminar items. Tab Facturas: verificar barra de progreso de pagos + lista de pagos individuales + materiales por tratamiento. Form paciente: verificar tabs de historial clínico con checkboxes, agregar personalizado, guardar y recargar. Emails: agendar cita próxima (Mailpit) → verificar HTML con branding del consultorio + botón "Confirmar cita" + saludo con nombre.
