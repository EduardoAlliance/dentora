# 🚀 PROMPTS V2 — Nuevas funcionalidades del SGD

**Instrucciones de uso:**

1. Abre este archivo y el `MASTER_CONTEXT.md` en tu IDE

2. Copia el prompt del paso actual y pégalo en la IA

3. La IA debe leer `MASTER_CONTEXT.md` ANTES de responder

4. Cuando termine un paso, **revisa el código, pruébalo, y solo entonces pasa al siguiente**

5. Si algo falla, NO avances — corrige primero

6. **TODOS los comandos los corre el USUARIO** (composer, npm, php artisan, curl/Postman, navegador). La IA NUNCA corre comandos ni hace pruebas propias — solo escribe código y entrega los comandos exactos (regla 13 de MASTER_CONTEXT.md)

---

## 📌 Relación con PROMPTS.md

- `PROMPTS.md` queda como **histórico** de los PASOS 0-14 (ya implementados o en curso)

- Este archivo **continúa la numeración desde el PASO 15** y contiene SOLO las funcionalidades nuevas o mejoras acordadas

- Lo que ya existe NO se re-promptea: se respeta tal cual, salvo las mejoras puntuales indicadas aquí

## 🚫 Fuera de alcance del v2 (NO incluir en ningún paso)

- Rehacer el odontograma (ya existe; solo mejoras de flujo donde se indiquen)

- CFDI / SAT / timbrado fiscal — todo lo monetario sigue siendo **informativo en PDF**

- Pagos online (Stripe/pasarelas), app móvil/PWA, dictado con IA, telemedicina

## 🗺️ Mapa de bloques v2

| Bloque | Pasos | Tema |
|---|---|---|
| **A — Expediente clínico completo** | 15-16 | Catálogo procedimientos UI + Periodontograma visual |
| **B — Dinero informativo** | 17-19 | Presupuestos end-to-end · Recetas · Caja/saldos |
| **C — WhatsApp + automatización (abstracto)** | 20-23 | Capa mensajería · Recordatorios · Bot citas · Inbox |
| **D — CRM/Recall** | 24 | Segmentos + campañas |
| **E — Expediente: archivos y consentimientos** | 25-26 | Fotos/documentos · Consentimientos digitales |
| **F — Gobierno y seguridad** | 27-28 | Roles/permisos granulares · Auditoría |
| **G — Administración** | 29-31 | Multi-sede · Inventario · Dashboard dueño |

> Regla transversal de los pasos C/D: aún SIN acceso a Meta Cloud API → WhatsApp queda en modo **stub/simulado** con logs completos; la integración real se conectará después sin cambiar la UI ni los flujos.

---

## 🧰 PASO 15 — Catálogo de procedimientos (UI) + mapeo de resultado en odontograma

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 15: Completar el catálogo de procedimientos con UI completa en Next.js y la asignación de `tooth_status_result`, cerrando la deuda pendiente del "odontograma vivo" (hoy ese campo solo se asigna por API/seeder).

CONTEXTO ACTUAL:

- Backend: `ProcedureController` + service ya existen (catálogo con code/category/price decimal/is_active) y la migración `tooth_status_result` (string nullable) ya está aplicada en `procedures`

- El auto-sync ya funciona: al registrar un tratamiento cuyo procedimiento tiene `tooth_status_result` + diente, el odontograma actualiza el estado del diente (OdontogramService/TreatmentService)

- Falta: UI del catálogo, CRUD visible desde Next.js y que el mapeo sea editable por el usuario

ENTREGABLES:

1. Backend (completar lo que falte, respetando estructura existente):

   - Verifica que el CRUD de procedures esté completo: index (filtros search/category/is_active + paginación), store, update, destroy soft delete

   - Store/UpdateProcedureRequest: validar `tooth_status_result` ∈ filling/crown/implant/absent/root_fragment o null; price decimal ≥ 0; category string; is_active boolean

   - ProcedureResource expone: id, name/code, category, price_mxn, is_active, tooth_status_result

2. Frontend:

   - Nueva página `/catalogo` (link en sidebar sección Configuración, solo clinic_admin): tabla shadcn con búsqueda, filtro por categoría y por estado activo/inactivo

   - Dialog crear/editar procedimiento: nombre, código, categoría (select editable con categorías existentes), precio MXN, checkbox activo, select "Resultado en odontograma" (opción Ninguno + RESULT_STATUSES) con hint: "Al registrar este procedimiento en un diente, el diente pasará a este estado automáticamente"

   - Hooks en lib/procedures.ts: useProcedures, useCreateProcedure, useUpdateProcedure (invalidan ["procedures"])

   - En ToothHistorySheet, al elegir procedimiento, mostrar junto al nombre su resultado mapeado si existe (badge pequeño, ej. "→ corona")

3. Seeder:

   - Actualizar/completar ProcedureSeeder con ~40 procedimientos comunes en México con precios sugeridos y tooth_status_result cuando aplique (resina→filling, corona→crown, implante→implant, extracción→absent, prótesis/remano→root_fragment según corresponda, limpieza/blanqueamiento/ortodoncia→null)

REGLAS:

- Respeta la estructura actual del código (Controllers en app/Http/Controllers/Api/*, Services, Resources, Requests; frontend con hooks TanStack + clientApiFetch + shadcn/ui siempre)

- Nada de Filament; textos de UI en español México

- No toques la lógica de auto-sync existente (ya validada)

NO AVANCES AL PASO 16 HASTA QUE YO CONFIRME.

Dame los comandos exactos para: correr seeders, build/dev, y verificar manualmente (crear/editar procedimiento, ver badge en ToothHistorySheet).

```

---

## 🦷 PASO 16 — Periodontograma visual

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 16: Agregar el periodontograma visual al expediente. La estructura de datos YA existe dentro del JSON del odontograma (data.periodontal: pocket_depths 6 sitios por diente, bleeding por sitio, mobility grado 0-3) — falta la UI de captura y consulta.

CONTEXTO ACTUAL:

- `odontograms` guarda versiones snapshot inmutables (bump de version); data JSON con teeth/periodontal/annotations/metadata

- OdontogramService tiene getCurrent/createVersion; verificar si existe updatePeriodontal — si NO existe, agregarlo

ENTREGABLES:

1. Backend:

   - OdontogramService::updatePeriodontal(int $patientId, array $periodontal): Odontogram → carga latest, reemplaza SOLO data.periodontal, guarda snapshot nueva versión (misma disciplina que updateTooth)

   - POST /odontograms/periodontal + UpdatePeriodontalRequest: validar dientes FDI válidos (11-48), pocket_depths: 6 valores enteros 0-15 mm por diente, bleeding: 6 booleanos por diente, mobility: entero 0-3

2. Frontend:

   - Dentro del tab "Odontograma" del expediente, sub-tabs: "Odontograma | Periodontograma" (shadcn Tabs)

   - Componente PeriodontalChart (client):

     * Vista tabla dental: filas superior/inferior; por diente, 6 celdas de sondaje editables (inputs numéricos pequeños)

     * Colores por profundidad: verde ≤3mm · amarillo 4-5mm · rojo ≥6mm (tokens CSS, sin hardcodear colores fuera de tokens)

     * Fila de sangrado (toggle puntual por sitio) y movilidad (select 0-3 por diente)

     * Modo captura rápida: click en diente → Sheet de captura secuencial de los 6 sitios con botones Anterior/Siguiente (flujo estilo sondaje clínico real)

     * Botón Guardar → POST /odontograms/periodontal → invalida ["odontogram", patientId]

   - Leyenda de colores y resumen simple: % sitios con sangrado, % bolsas ≥4mm, % bolsas ≥6mm, dientes con movilidad ≥1

REGLAS:

- Los datos viven DENTRO de odontograms.data.periodontal — NO crear tablas nuevas

- Cada guardado genera snapshot nuevo (historial preservado, sin UI de versiones)

- Solo lectura para recepcionista/asistente; dentista puede capturar

NO AVANCES AL PASO 17 HASTA QUE YO CONFIRME.

Dame los comandos exactos para: migrar si aplica (no debería), build/dev, y verificar manualmente (capturar sondaje de un paciente, ver colores y resumen).

```

---

## 💰 PASO 17 — Plan de tratamiento → Presupuesto end-to-end

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 17: Construir el flujo completo de presupuestos estilo clínica real: diagnóstico → plan de tratamiento → presupuesto propuesto → aceptación → ejecución por cita → saldo del paciente. El backend de treatment-plans YA existe (estados draft/proposed/accepted/rejected/completed, treatments anidados, total estimado); falta TODO el flujo UI y su conexión con la ejecución.

FLUJO DE NEGOCIO OBJETIVO:

Diagnóstico en odontograma → se agregan procedimientos propuestos al plan → Proponer (presupuesto PDF al paciente) → Aceptar → los items quedan "pendientes de ejecución" → cada procedimiento se ejecuta desde el odontograma (flujo POST /treatments existente) y descuenta del plan → lo facturado/pagado cubre el saldo (todo informativo, SIN SAT).

ENTREGABLES:

1. Backend:

   - Revisar esquema actual de treatment_plans + treatments anidados; completar transiciones: draft→proposed→accepted/rejected; rejected/completed solo desde estados válidos (máquina de transiciones como en appointments)

   - accepted: registrar accepted_at + accepted_by; rejected: motivo obligatorio

   - Auto-match ejecución: en TreatmentService::store (flujo existente del odontograma), si existe un item de un plan ACCEPTED pendiente que coincida por (patient_id + tooth_number + procedure_id), vincular el treatment creado a ese item y marcarlo como ejecutado; si no hay match, comportamiento actual (crear treatment normal). Mantener SIMPLE: auto-match silencioso + toast informativo en UI

   - GET /patients/{patient}/account-summary → { budgeted_pending: total aceptado no ejecutado, invoiced_total, paid_total, balance } (se consumirá en PASO 19)

   - PDF de presupuesto: blade estilo factura informativa "PRESUPUESTO" (logo R2 base64, datos consultorio, paciente, vigencia opcional, items agrupados por diente con precio, total, leyenda "Documento informativo. Los precios pueden variar según el plan de tratamiento." + NO es CFDI)

   - Endpoints: GET /treatment-plans?patient_id= · POST · GET/{id} · PUT (solo draft) · POST /{id}/propose · POST /{id}/accept · POST /{id}/reject (motivo) · POST /{id}/pdf

2. Frontend:

   - Nuevo tab "Presupuesto" en el expediente del paciente (PatientDetailTabs):

     * Lista de planes: badge estado (Borrador/Propuesto/Aceptado/Rechazado/Terminado), total, fecha, acciones según estado

     * Sheet crear/editar plan: agregar items con select del catálogo procedures + diente FDI + superficie opcional + cantidad + precio editable (autocompletado del catálogo); totales vivos; notas y vigencia

     * Acciones: Proponer → dialog confirmación; Aceptar → confirm; Rechazar → motivo obligatorio; Ver PDF (descarga vía proxy binario ya existente)

   - En OdontogramTab: dientes con item aceptado pendiente muestran anillo punteado (distinto del punto de historial) + tooltip "Presupuesto: {procedimiento} · ${precio}"; botón "Nuevo presupuesto" que abre el Sheet prellenado desde el diente seleccionado

   - Toast tras registrar procedimiento: "Se vinculó al presupuesto #{folio}" cuando hubo auto-match

REGLAS:

- Dinero SIEMPRE informativo (PDF), nada de SAT/timbrado

- No romper el flujo existente POST /treatments ni facturas/pagos actuales

- Montos decimales MXN; Services para lógica; Requests/Resources siempre

NO AVANCES AL PASO 18 HASTA QUE YO CONFIRME.

Dame comandos exactos (migraciones si hacen falta, build/dev) y verificación manual completa del flujo: crear plan → proponer → aceptar → ejecutar procedimiento desde odontograma → ver descontado → account-summary.

```

---

## 📜 PASO 18 — Recetas electrónicas

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 18: Crear el módulo de recetas como documento propio imprimible. Hoy las prescripciones viven solo como JSON dentro de clinical_notes; la receta formal necesita folio, PDF y envío por email.

CONTEXTO ACTUAL:

- clinical_notes.prescriptions (JSON) sigue existiendo para notas antiguas — NO se elimina (NOM-004: firmadas inmutables)

- Patrón de PDF ya establecido: dompdf + blade + logo del consultorio en base64 desde R2 (ver facturas)

ENTREGABLES:

1. Backend:

   - Migración create_prescriptions_table: id uuid, patient_id FK, appointment_id nullable FK, clinical_note_id nullable FK, dentist_id FK, folio (secuencia por tenant, formato RX-0001), items JSON [{drug, dose, frequency, duration, instructions}], notes text nullable, issued_at datetime, pdf_path nullable, created_at/updated_at/deleted_at

   - PrescriptionController + PrescriptionService: index?patient_id=, store, show, destroy soft

   - Folio secuencial por tenant con patrón InvoiceNumberGenerator existente

   - generatePdf: blade resources/views/prescriptions/pdf.blade.php (encabezado consultorio + logo base64 R2, datos paciente, dentista con cédula profesional, tabla medicamentos: fármaco/dosis/frecuencia/duración/indicaciones, firma línea dentista, folio y fecha) → GET /prescriptions/{id}/pdf retorna Response binaria (mismo patrón que facturas)

   - Store/UpdatePrescriptionRequest: validar items array ≥1, strings requeridos por item

   - Al crear receta: disparar NotificationService con template prescription_ready ya sembrado (email al paciente si tiene)

2. Frontend:

   - Tab "Recetas" en expediente del paciente: lista (folio, fecha, dentista, #medicamentos, botones PDF/eliminar)

   - Sheet "Nueva receta": select dentista (obligatorio), items con useFieldArray (fármaco, dosis, frecuencia, duración, indicaciones), notas, botón Guardar e Imprimir PDF

   - En ClinicalNoteDetail (notas antiguas con prescriptions JSON): botón "Convertir a receta formal" que prellena el Sheet desde el JSON (crea registro nuevo vinculado a la nota)

   - Hooks lib/prescriptions.ts: usePatientPrescriptions, useCreatePrescription, useDeletePrescription, useDownloadPrescriptionPdf (stream binario vía proxy)

REGLAS:

- Respeta estructura actual (Controller/Service/Requests/Resources en los lugares ya usados por el proyecto)

- PDF informativo; sin timbre ni SAT

- Solo dentistas crean/editan recetas; recepción solo consulta/PDF

NO AVANCES AL PASO 19 HASTA QUE YO CONFIRME.

Dame comandos exactos (migración, build/dev) y verificación manual (crear receta, PDF descargable, convertir JSON antiguo).

```

---

## 🧾 PASO 19 — Caja: saldos por paciente y corte de caja

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 19: Completar la operación financiera interna (todo informativo, sin SAT): estado de cuenta por paciente con PDF, y corte de caja diario por sucursal. Los pagos anidados a facturas YA existen (autocalculan partial/paid); falta la vista consolidada.

CONTEXTO ACTUAL:

- Facturas + pagos funcionan desde el tab "Facturas" del expediente (Dialog de pago, PDF descargable)

- PASO 17 creó GET /patients/{patient}/account-summary (presupuestado/facturado/pagado/saldo)

ENTREGABLES:

1. Backend:

   - Extender account-summary a GET /patients/{patient}/account → además incluye timeline detallado (facturas con estado/total/pagado + pagos individuales ordenados por fecha) para el estado de cuenta

   - GET /patients/{patient}/account/pdf → Estado de cuenta informativo en PDF (blade: consultorio, paciente, movimientos tabla con fechas, totales, saldo final, leyenda "Documento informativo interno, NO es CFDI")

   - Migración create_cash_closings_table: id uuid, branch_id nullable FK, closing_date date, totals JSON {cash, card, transfer}, payment_count int, payments_detail JSON (lista pagos incluidos), notes nullable, closed_by FK users, created_at/updated_at · UNIQUE(branch_id, closing_date)

   - CashClosingService: preview(date, ?branch) → totales computados desde payments del día (por método); close(date, ?branch, notes) → crea registro snapshot; ya cerrado → 422 con el cierre existente

   - Endpoints: GET /cash-closings/today-preview · POST /cash-closings · GET /cash-closings?from=&to=&branch_id= (historial)

2. Frontend:

   - Nueva página /caja (sidebar sección Finanzas; roles clinic_admin/accountant/receptionist):

     * Cards hoy: Efectivo · Tarjeta · Transferencia · Total del día

     * Tabla pagos del día (hora, paciente, factura, método, referencia, monto) con link al expediente

     * Botón "Cerrar caja" → Dialog con preview de totales + notas opcionales → confirmar → toast éxito; si ya hay cierre, muestra badge "Caja cerrada" + resumen

     * Historial de cierres (tabla con fecha, totales por método, quién cerró)

   - En expediente, tab Facturas: línea superior con saldo total del paciente + botón "Estado de cuenta (PDF)"

REGLAS:

- Todo informativo; NO manejar efectivo físico/denominaciones ni arqueo complejo — snapshot simple

- Cálculo SIEMPRE server-side desde payments reales (nunca confiar en montos del cliente)

- Reutiliza patrón PDF binario vía proxy Next existente

NO AVANCES AL PASO 20 HASTA QUE YO CONFIRME.

Dame comandos exactos (migración, build/dev) y verificación manual (pagos del día → preview → cerrar caja → intento doble → estado de cuenta PDF de un paciente con saldo).

```

---

## 📡 PASO 20 — Capa de mensajería abstracta (WhatsApp-ready, modo stub)

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 20: Crear la capa de envío de mensajes con drivers intercambiables (email real ya funciona; SMS/WhatsApp en modo STUB simulado) y el webhook entrante preparado para Meta Cloud API cuando exista acceso. NADA hardcodea Meta — solo contrato HTTP futuro.

CONTEXTO ACTUAL:

- NotificationService ya renderiza plantillas {{placeholders}} + registra notification_logs; email real vía TransactionalMail

- SMS/WhatsApp especificados pero sin proveedor; AÚN NO hay número Meta/WABA aprobado

ENTREGABLES:

1. Backend:

   - Contrato app\Contracts\Messaging\ChannelDriver { send(MessagingMessage $msg): DriverResult } · DTO MessagingMessage (to, templateName?, body?, variables, tenantId, recipientType/Id, meta) · DriverResult (ok, provider_message_id|null, error|null, raw array)

   - Drivers: EmailDriver (envuelve TransactionalMail existente), SmsDriver stub y WhatsAppDriver stub → NO llaman a nada externo: registran notification_log con status=simulated y provider=stub (payload completo del mensaje que SE habría enviado)

   - Config services.messaging.drivers.{email,sms,whatsapp} = 'stub'|'log'|'twilio'|'meta_cloud' (futuro); binding por contenedor

   - Refactor MÍNIMO de NotificationService::send* para usar drivers — sin romper llamadas existentes ni la UI de notificaciones in-app

   - Migración create_incoming_messages_table: id uuid, channel (whatsapp/sms), external_message_id nullable unique, from_phone index, profile_name nullable, body text, payload JSON (crudo proveedor), received_at, processed_at nullable, status (received/processed/error), error_message nullable

   - POST /api/webhooks/{channel} (fuera de sanctum, tenancy por subdominio): valida secret por header (env MESSAGING_WEBHOOK_SECRET), guarda crudo en incoming_messages, despacha ProcessIncomingMessageJob (por ahora solo marca processed) — responde 200 rápido siempre

2. Frontend:

   - En /settings sección "Mensajería" (solo clinic_admin): estado de canales (Email activo · SMS simulado · WhatsApp simulado) con nota explicativa "La integración real se activará al configurar el proveedor"; SIN campos de credenciales todavía (van por .env global)

REGLAS:

- Cero dependencias nuevas de SDKs; los stubs son puros logs/logs DB

- Todo async vía jobs Horizon; reintentos exponenciales ya definidos en PASO 10

- El webhook debe ser idempotente (external_message_id unique)

NO AVANCES AL PASO 21 HASTA QUE YO CONFIRME.

Dame comandos exactos (build/dev) y verificación manual: enviar WhatsApp de prueba vía POST /api/send → ver notification_log simulated; simular webhook inbound con curl → ver incoming_messages.

```

---

## ⏰ PASO 21 — Automatizaciones de citas: recordatorios, confirmación y recall

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 21: Construir las automatizaciones de agenda que quedaron sin construir en el plan original: recordatorios 24h/2h, confirmación con un clic, mensaje post-cita y recall de pacientes inactivos. Todo sale por la capa de mensajería del PASO 20 (email real, SMS/WA simulados).

CONTEXTO ACTUAL:

- appointments tiene reminder_sent_at, confirmed_at (campos ya en el modelo del PASO 5)

- Templates sembradas en PASO 10: appointment_reminder_24h, appointment_reminder_2h, appointment_confirmation, appointment_cancellation

ENTREGABLES:

1. Backend:

   - Command appointments:send-reminders (schedule hourly): citas scheduled/confirmed que inician dentro de cada ventana (24h / 2h) y sin reminder_sent_at para esa ventana; envía por canales habilitados del tenant (según preferencias del paciente); marca reminder_sent_at por ventana

   - Config por tenant: clinic_settings JSON reminder_offsets = [1440, 120] (minutos) editable después

   - Confirmación con un clic: al agendar cita se genera confirmation_token único; template incluye link {tenant}/citas/confirmar/{token} · Endpoint público GET /api/appointments/confirm/{token} (sin sanctum, token firmado/expirable) → marca confirmed + confirmed_at; página Next.js pública /citas/confirmar/[token] con pantalla simple (Confirmada ✓ / enlace inválido)

   - Post-cita: command appointments:send-followups (daily): citas completed del día anterior → "Gracias por su visita..." + invitación a agendar siguiente

   - Recall: command patients:recall (daily): pacientes activos cuya última cita completed > X días (default 180, configurable clinic_settings recall_days) SIN cita futura → segmento interno + envío opcional (se usará desde CRM en PASO 24; aquí solo el comando calcula y deja lista + flag last_recall_sent_at en patients)

   - Preferencias de contacto: migración add_contact_preferences_to_patients_table (JSON {email:true, sms:true, whatsapp:true}) + checkboxes en formulario de paciente

2. Frontend:

   - En /settings sección "Automatizaciones" (clinic_admin): offsets de recordatorio (chips editables), recall_days, toggles por canal global del consultorio

   - En expediente paciente: badges "Recordado 24h/2h", "Confirmada por link"

   - En detalle de cita: historial de notificaciones enviadas de esa cita (consulta notification_logs existente filtrada)

REGLAS:

- TODO async jobs; idempotente (no duplicar recordatorios aunque el command corra 2 veces)

- Respetar SIEMPRE contact_preferences del paciente

- Los commands se agregan a app/Console/Kernel schedule con documentación de cron para producción (Dokploy)

NO AVANCES AL PASO 22 HASTA QUE YO CONFIRME.

Dame comandos exactos (migraciones, build/dev, comandos artisan manuales para probar) y verificación manual: crear cita mañana → correr send-reminders → ver log simulated + badge; abrir link confirmación; correr followups y recall.

```

---

## 🤖 PASO 22 — Bot de citas por WhatsApp (motor conversacional)

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 22: Motor conversacional del bot que responde mensajes entrantes (hoy simulados vía webhook stub) y agenda/cambia/cancela citas usando la disponibilidad REAL de la clínica. WhatsApp → paciente → expediente, sin captura manual de recepción.

CONTEXTO ACTUAL:

- PASO 20 dejó incoming_messages + ProcessIncomingMessageJob marcando processed

- AppointmentService::getAvailability ya calcula slots libres

ENTREGABLES:

1. Backend:

   - Migraciones: create_conversations_table (id uuid, channel default whatsapp, external_contact_id nullable, contact_phone index, patient_id nullable FK, state string [bot/human/archived], context JSON {flow, step, temp_data}, last_message_at, created_at/updated_at) · create_conversation_messages_table (id uuid, conversation_id FK index, direction [inbound/outbound], body text, template_name nullable, status [received/simulated/sent/failed], external_message_id nullable, created_at)

   - ProcessIncomingMessageJob refactor: busca/crea conversación por teléfono → matchea paciente por patients.phone (normalizado a 10 dígitos MX; probar también con lada 52) → si conversación en estado human NO responde bot → invoca ConversationEngine

   - ConversationEngine (Service puro, testeable): máquina de estados simple por intents con keywords en español MX: agendar/cita → flujo reserva · cambiar/reagendar → flujo reagendar · cancelar → flujo cancelación · ubicación → envía dirección del consultorio · horario → horarios · precio(s) → respuesta informativa genérica + opción hablar con recepción · humano/recepción → marca state=human y notifica al staff in-app

   - Flujo reserva (context JSON): pedir nombre si paciente desconocido → mostrar próximas N fechas con disponibilidad → elegir fecha → mostrar slots → elegir slot → elegir dentista (si >1 disponible) → confirmar resumen SÍ/NO → crea appointment status=scheduled + confirmation_token (PASO 21) + mensaje confirmación. Todo validado con checkConflicts existente (si slot se ocupó a mitad del flujo → ofrecer otros)

   - Cancelar: verifica identidad (teléfono matchea), lista citas futuras, cancela con motivo "Cancelado por WhatsApp"

   - Respuestas SIEMPRE salen por el driver del canal (stub hoy) y quedan como conversation_messages outbound

2. Frontend:

   - Ninguno en este paso (el Inbox llega en PASO 23); solo asegurar que las conversaciones queden persistidas y consultables por API: GET /conversations?status=&channel= · GET /conversations/{id}/messages · POST /conversations/{id}/archive

REGLAS:

- Sin IA ni SDK externos: keyword matching simple + máquina de estados (mantener SIMPLE y predecible)

- Timeout de flujo: si pasan >30 min sin respuesta en un paso intermedio → resetear contexto con mensaje amable (job scheduled o lazy-check al recibir)

- Nunca exponer datos clínicos por chat; solo agendar/ubicación/precios generales

- Rate limit por teléfono (ej. máx 20 mensajes/min) para evitar loops

NO AVANCES AL PASO 23 HASTA QUE YO CONFIRME.

Dame comandos exactos (migraciones, build/dev) y verificación manual completa: simular webhook inbound con curl siguiendo TODO el flujo de reserva hasta la cita creada en la agenda; probar cancelación; probar intent no reconocido.

```

---

## 💬 PASO 23 — Inbox de conversaciones (WhatsApp) en Next.js

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 23: Bandeja de entrada de conversaciones dentro del dashboard: ver lo que dice el bot/paciente, responder manualmente, vincular contactos a pacientes y archivar. Es el "WhatsApp como CRM" sin salir del sistema.

CONTEXTO ACTUAL:

- PASO 22 dejó conversations + conversation_messages + endpoints de listado

ENTREGABLES:

1. Backend:

   - GET /conversations?status=bot|human|archived&channel=&search= → paginado con último mensaje, no-leídos, paciente vinculado

   - GET /conversations/{id}/messages → historial completo ordenado

   - POST /conversations/{id}/messages {body} → envío manual por driver del canal (stub hoy), guarda outbound

   - POST /conversations/{id}/link-patient {patient_id} · unlink · POST archive/unarchive · PATCH state bot|human

   - Contador unread por conversación (read_at por usuario o flag simple global) + GET /conversations/unread-count para badge del sidebar

2. Frontend:

   - Nueva página /inbox (sidebar; roles clinic_admin/receptionist/dentista lectura):

     * Layout 2 columnas responsive (lista conversaciones | chat activo); en móvil lista→chat navegable

     * Lista: avatar/inicial, nombre contacto (o teléfono), último mensaje truncado, hora, badge canal, punto no-leídos, filtro por estado

     * Chat activo: burbujas inbound/izquierda outbound/derecha con estados (simulado), datos del paciente vinculado en panel lateral (nombre, saldo pendiente, próxima cita — reusa hooks existentes), acciones: Vincular paciente (búsqueda existente), Cambiar a humano/bot, Archivar

     * Composer: textarea + enviar; si estado=bot, aviso "El bot está respondiendo" y botón tomar control

     * Polling 10s (consistente con cola; Reverb opcional después)

   - Badge de no leídos en link del sidebar (unread-count polling)

REGLAS:

- shadcn/ui SIEMPRE; responsive mobile-first; skeletons loading

- No exponer datos clínicos sensibles en la vista previa del chat (solo nombre/saldo/cita)

NO AVANCES AL PASO 24 HASTA QUE YO CONFIRME.

Dame comandos exactos (build/dev) y verificación manual: simular mensajes entrantes → verlos en inbox → responder manualmente → vincular paciente → archivar.

```

---

## 📈 PASO 24 — CRM: segmentos automáticos y campañas

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 24: CRM dental real: detectar pacientes que no regresan, con tratamientos pendientes de presupuestos aceptados, cumpleaños, limpieza vencida, etc., y permitir campañas de mensaje masivo (por la capa stub del PASO 20) para recuperarlos.

CONTEXTO ACTUAL:

- PASO 17 dejó presupuestos aceptados con items pendientes; PASO 21 dejó el cálculo de recall (patients.last_recall_sent_at)

ENTREGABLES:

1. Backend:

   - SegmentService con segmentos calculados on-demand (queries eficientes, sin jobs pesados):

     * no_regresan: última cita completed > N días (default 90) sin cita futura

     * tratamiento_pendiente: items de presupuestos ACCEPTED no ejecutados (con valor $ pendiente por paciente)

     * cancelados_recientes: citas cancelled/no_show últimos 30 días

     * cumpleanos_mes / cumpleanos_semana

     * limpieza_vencida: última cita con tipo Limpieza > 6 meses (appointment_type por nombre o flag configurable)

     * recall_180: reusa lógica PASO 21

   - GET /crm/segments/{segment}?page= → pacientes + columnas relevantes (última visita, días sin regresar, valor pendiente, teléfono)

   - Migraciones: create_campaigns_table (id uuid, name, segment, channel [whatsapp/email], template_id FK notification_templates nullable, custom_message text nullable, status [draft/scheduled/sending/done/failed], scheduled_at nullable, stats JSON {sent, failed}, created_by, timestamps) · create_campaign_recipients_table (id uuid, campaign_id FK index, patient_id FK index, status [pending/sent/failed/skipped_optout], sent_at nullable)

   - CampaignService: preview(segment) → lista; launch(campaign) → job CampaignSendJob que itera recipients con rate limit (ej. 60/min), respeta contact_preferences del paciente y opt-out, envía por NotificationService (personalizando placeholders {{paciente}}, {{saldo}}, {{ultima_visita}}), actualiza stats en vivo

2. Frontend:

   - Nueva página /crm (sidebar; clinic_admin/receptionist):

     * Cards resumen por segmento (conteo) → click abre tabla de pacientes del segmento

     * Fila con acción "Enviar mensaje" individual (Dialog: elegir plantilla existente o texto libre → envía 1:1 por canal)

     * Botón "Crear campaña" desde un segmento: nombre, canal, plantilla o mensaje custom, programar ahora/más tarde → vista progreso con enviados/fallidos en vivo (polling)

     * Lista histórica de campañas con stats finales

REGLAS:

- SIEMPRE respetar contact_preferences/opt-out (recipients skipped_optout)

- Placeholders solo con datos no sensibles (nombre, saldo, fecha)

- Queries segmentadas paginadas; nada de cargar todos los pacientes en memoria

NO AVANCES AL PASO 25 HASTA QUE YO CONFIRME.

Dame comandos exactos (migraciones, build/dev) y verificación manual: revisar segmentos con datos seed → crear campaña de prueba → correr/enviar → ver stats y logs simulated.

```

---

## 📸 PASO 25 — Fotos y documentos del expediente

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 25: Galería de fotos (incluye antes/después) y documentos por paciente en R2, integrados al expediente.

CONTEXTO ACTUAL:

- Existe migración create_documents_table del PASO 1 — verificar sus columnas y ajustar con una migración adicional si falta algo

- Disk `r2` ya configurado; patrón de subida multipart ya usado para logo (client-api.ts soporta FormData)

ENTREGABLES:

1. Backend:

   - Asegurar tabla documents: id uuid, patient_id FK index, category (xray/photo_before_after/lab/legal/other), title nullable, file_path, file_name, mime_type, size_kb, tooth_number nullable, clinical_note_id nullable FK, taken_at date nullable (para antes/después), uploaded_by FK users, created_at/updated_at/deleted_at

   - DocumentController + DocumentService: index?patient_id=&category= · store (upload multipart → disk r2 prefijo {tenant}/patients/{id}/documents/, valida mime imagen/pdf, máx 10MB) · show/file (stream binario o URL firmada según patrón existente) · update (título/categoría/diente/taken_at) · destroy soft (borra archivo físico)

   - Endpoint emparejar antes/después: POST /documents/{beforeId}/pair {after_id} → guarda referencia JSON en ambos (pair_document_id)

2. Frontend:

   - Tab "Archivos" en expediente del paciente:

     * Filtros por categoría (chips) + búsqueda título

     * Grid de thumbnails (imágenes) / icono PDF; upload drag&drop + multi-archivo; Dialog detalle: preview, editar metadatos (título, categoría, diente opcional, fecha), descargar, eliminar

     * Sección "Antes / Después": slider comparativo simple (dos imágenes emparejadas, arrastre vertical) para ortodoncia/estética — componente reutilizable BeforeAfterSlider

     * Lightbox para ver foto grande con navegación ←/→

REGLAS:

- Todo a R2 con prefijo tenant; NADA en storage local

- Validar mime real del archivo; sanitizar nombres

- Solo dentistas/admin borran; recepción sube/consulta

NO AVANCES AL PASO 26 HASTA QUE YO CONFIRME.

Dame comandos exactos (migración si aplica, build/dev) y verificación manual: subir fotos+PDF → ver grid → emparejar antes/después → slider → eliminar.

```

---

## ✍️ PASO 26 — Consentimientos informados digitales

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 26: Consentimientos con plantilla → firma del paciente en pantalla → PDF almacenado en expediente con evidencia (fecha/hora/profesional/versión/IP).

CONTEXTO ACTUAL:

- Patrón PDF dompdf+R2 establecido; firma canvas ya estaba contemplada para portal (mismo componente reutilizable)

ENTREGABLES:

1. Backend:

   - Migraciones: create_consent_templates_table (id uuid, name, specialty nullable, content TEXT con placeholders {{paciente}}, {{dentista}}, {{fecha}}, version int default 1, is_active bool, timestamps) · create_consent_signatures_table (id uuid, patient_id FK index, consent_template_id FK, template_version int, dentist_id FK, appointment_id nullable FK, signature_data LONGTEXT (dataURL PNG), ip_address, user_agent, signed_at, pdf_path nullable, created_at/updated_at)

   - ConsentTemplateController (CRUD admin; seeders con textos base de: extracción, endodoncia, implantes, cirugía, ortodoncia, blanqueamiento, protección de datos personales, autorización de uso fotográfico — con nota "texto sujeto a revisión jurídica")

   - ConsentSignatureController + Service:

     * POST /consent-signatures {patient_id, consent_template_id, dentist_id, appointment_id?} → renderiza contenido con placeholders y devuelve texto listo para firmar

     * POST /consent-signatures/{id}/sign {signature_data} → guarda evidencia completa (IP, user agent, signed_at) + genera PDF (blade: consultorio, paciente, dentista+cédula, texto completo del consentimiento, imagen de la firma incrustada base64, fecha/hora, versión plantilla, leyenda de evidencia digital) → sube a R2

     * GET /consent-signatures/{id}/pdf · GET /consent-signatures?patient_id=

   - Firmado = inmutable (sin update/delete físicos)

2. Frontend:

   - Expediente paciente → tab o sección dentro de Archivos: lista consentimientos firmados (plantilla, versión, fecha, dentista, PDF)

   - Botón "Nuevo consentimiento": elegir plantilla → Sheet muestra el texto renderizado + canvas de firma (pointer events, trazo suave, botón limpiar) → Firmar (guarda) → toast + PDF descargable

   - Componente reutilizable SignaturePad (canvas responsive, export dataURL PNG)

   - En /settings sección "Plantillas de consentimiento" (clinic_admin): CRUD simple de plantillas activas

REGLAS:

- Textos seeders marcados como base editable por el consultorio — NUNCA prometer cumplimiento legal automático

- Firma obligatoria para emitir PDF; sin firma no hay documento

- Evidencia completa en DB (IP/UA/timestamps) para trazabilidad

NO AVANCES AL PASO 27 HASTA QUE YO CONFIRME.

Dame comandos exactos (migraciones si aplica, build/dev) y verificación manual: crear plantilla → generar consentimiento → firmar en canvas → PDF → re-descargar.

```

---

## 🔐 PASO 27 — Roles y permisos granulares

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 27: Migrar del control por rol simple a una matriz de permisos granular (spatie/laravel-permission ya instalado), para clínicas grandes con roles específicos.

CONTEXTO ACTUAL:

- spatie configurado en DB tenant; roles sembrados: clinic_admin, dentist, receptionist, assistant, accountant

- El menú del sidebar se filtra por rol (tenant-nav); endpoints NO validan permisos finos

ENTREGABLES:

1. Backend:

   - Definir catálogo de permisos resource.action (PermissionSeeder): patients.view/create/update/delete · appointments.view/create/update/delete · schedules.manage · waiting_list.view/manage · odontograms.view/edit · clinical_notes.view/create/sign · prescriptions.view/create · budgets.view/create/accept · invoices.view/create/cancel/pay · cash_closings.view/close · documents.view/upload/delete · consents.view/manage · inbox.view/reply · crm.view/send · catalog.manage · settings.manage · users.manage · reports.view

   - RolePermissionSeeder asignando matriz sensata por defecto:

     * clinic_admin = todo · dentist = clínico completo + presupuestos crear + facturas ver · receptionist = agenda/pacientes/inbox/caja/facturar · assistant = apoyo clínico lectura+cola · accountant = finanzas/reportes lectura

   - Proteger TODAS las rutas API existentes con can:permiso (o middleware propio PermissionMiddleware) — revisar ruta por ruta

   - GET /roles → lista roles + permisos asignados (lectura)

2. Frontend:

   - tenant-nav migrado de "rol" a "permiso" (usar lista de permisos del usuario que ya viene en /api/auth/me — agregarla ahí si falta)

   - /settings sección "Roles y permisos" (clinic_admin): vista matriz roles×permisos SOLO LECTURA (asignación custom diferida); sección Usuarios muestra el rol de cada usuario como hoy

REGLAS:

- Compatibilidad: usuarios existentes conservan acceso equivalente al actual (la matriz default debe cubrir lo que hoy hace cada rol)

- Si un endpoint no tiene permiso claro, usar el más restrictivo razonable

- Nada de UI de edición de permisos custom en este paso (diferido)

NO AVANCES AL PASO 28 HASTA QUE YO CONFIRME.

Dame comandos exactos (seeders, build/dev) y verificación manual: login como cada rol → verificar qué ve el sidebar → intentar endpoint prohibido vía curl → 403.

```

---

## 🛡️ PASO 28 — Auditoría y trazabilidad

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 28: Implementar auditoría real del expediente clínico (NOM-024/NOM-004): quién vio/creó/modificó qué, cuándo, con valores antes/después. La tabla audit_logs existe desde el PASO 1 pero sin implementación.

CONTEXTO ACTUAL:

- Migración create_audit_logs_table ya aplicada — verificar columnas (id, user_id, action, auditable_type/id, old_values JSON, new_values JSON, ip_address, user_agent, created_at) y ajustar si falta algo

ENTREGABLES:

1. Backend:

   - AuditLogger service: log(User, string $action, Model $auditable, array $old = [], array $new = []) → inserta registro inmutable

   - Observers de modelos clínicos clave: Patient, ClinicalNote, Odontogram (cada snapshot), Treatment, TreatmentPlan, Invoice, Payment, ConsentSignature → eventos created/updated/deleted capturando cambios relevantes (old/new solo columnas sensibles, excluyendo tokens/hash)

   - Trazabilidad de ACCESO a expediente: en PatientController@show y ClinicalNoteController@index/show registrar action=patient.viewed / clinical_notes.viewed (esto es lo que pide NOM-024: saber quién consultó un expediente)

   - El log NO se puede actualizar ni eliminar: sin rutas de mutación; soft delete deshabilitado en el modelo

2. Frontend:

   - En expediente paciente, tab "Actividad": timeline cronológico de eventos del paciente (quién, acción, fecha, detalle resumido antes→después legible) — GET /patients/{id}/audit (paginado, filtros acción/usuario/fecha)

   - En /settings sección "Bitácora" (clinic_admin): búsqueda global con filtros usuario/acción/modelo/rango fechas + export CSV simple

REGLAS:

- Auditoría SIEMPRE server-side; jamás confiar en el cliente

- Rendimiento: escritura de logs en cola (job) para no frenar requests; lectura paginada con índices (user_id, auditable_type/id, created_at)

- No auditar consultas masivas de listados (index) — solo show/detalle y mutaciones

NO AVANCES AL PASO 29 HASTA QUE YO CONFIRME.

Dame comandos exactos (migración si aplica, build/dev) y verificación manual: editar paciente → ver evento con old/new; abrir expediente → ver patient.viewed; bitácora filtra bien.

```

---

## 🏢 PASO 29 — Multi-sede mejorada

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 29: Las tablas de sucursales ya existen (branches, users.branch_id, patients/appointments/invoices con branch_id). Mejorar la experiencia multi-sede: contexto de sede activa y vista consolidada para el dueño. NO se re-hace nada, solo se mejora.

CONTEXTO ACTUAL:

- CRUD de sucursales en /settings/branches ya existe

- Los listados tienen branch_id pero la mayoría no filtra por sede activa

ENTREGABLES:

1. Backend:

   - GET /branches ya existe — agregar a la respuesta métricas básicas por sede cuando ?with_stats=1 (pacientes activos, citas hoy, ingresos del mes) para el consolidado

   - Filtros branch_id consistentes: appointments, patients, invoices, waiting-list ya lo soportan o se agregan (revisar Index requests)

   - El usuario con múltiples sucursales puede operar cualquiera; NO cambiar el modelo de datos salvo que falte un campo evidente

2. Frontend:

   - Selector de sede en el header (solo si >1 sucursal): guarda selección en Zustand + localStorage; los listados (agenda/pacientes/facturas/cola) filtran por la sede activa automáticamente; opción "Todas las sedes" solo para clinic_admin

   - Dashboard: si clinic_admin y "Todas", muestra comparativo simple por sede (cards: citas hoy · ingresos mes · no-show % por sede) usando with_stats; si hay una sede activa, dashboard normal filtrado

REGLAS:

- Mejora incremental: no tocar flujos existentes salvo agregar el filtro

- Default sensato: usuario de 1 sola sede nunca ve el selector

NO AVANCES AL PASO 30 HASTA QUE YO CONFIRME.

Dame comandos exactos (build/dev) y verificación manual: crear 2ª sucursal → selector aparece → agenda/facturas filtran → vista Todas con comparativo.

```

---

## 📦 PASO 30 — Inventario básico

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 30: Inventario simple y útil: insumos con stock mínimo, entradas/salidas y alertas. Proveedores/compras/lotes/caducidad quedan DIFERIDOS.

CONTEXTO ACTUAL:

- Migración create_inventory_items_table del PASO 1 ya aplicada — verificar columnas y ajustar si falta algo

ENTREGABLES:

1. Backend:

   - inventory_items: id uuid, branch_id nullable FK, name index, category nullable, unit, current_stock decimal, min_stock decimal, unit_cost decimal nullable, is_active bool, notes nullable, timestamps+softdeletes

   - Migración create_inventory_movements_table: id uuid, item_id FK index, type [in/out/adjust], quantity decimal >0, reason string, appointment_id nullable FK (futuro consumo por procedimiento), user_id FK, created_at

   - InventoryItemController + Service: CRUD + index?search=&category=&low_stock=1 · POST /inventory-items/{id}/movement {type, quantity, reason} en transacción actualiza stock (out valida stock suficiente) · GET /inventory-items/low-stock

   - Al quedar stock ≤ min_stock tras un movimiento → notificación in-app al staff (NotificationService existente)

2. Frontend:

   - Nueva página /inventario (sidebar; clinic_admin/receptionist/assistant):

     * Tabla items: nombre, categoría, sucursal, stock actual (badge rojo si ≤ min), costo, acciones

     * Dialog crear/editar item · Dialog movimiento (entrada/salida/ajuste + motivo) con stock resultante en vivo

     * Filtro rápido "Stock bajo"

     * Widget opcional en dashboard: "Insumos con stock bajo" (top 5)

REGLAS:

- Decimal para cantidades (no solo enteros); SIEMPRE transacción item+movement

- Historial de movimientos visible por item (expand o sheet)

NO AVANCES AL PASO 31 HASTA QUE YO CONFIRME.

Dame comandos exactos (migraciones, build/dev) y verificación manual: crear items → entrada → salida excesiva rechazada → stock bajo → alerta in-app.

```

---

## 📊 PASO 31 — Dashboard del dueño: embudo y métricas

```

Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 31: Evolucionar el dashboard de datos básicos a un dashboard que le importe al dueño: embudo de conversión comercial y dinero real del negocio (todo informativo).

CONTEXTO ACTUAL:

- DashboardOverview ya muestra citas hoy/próximas/facturado del mes

- Con PASOS 17-24 existen presupuestos aceptados/pendientes, pagos por método y CRM — hay datos para el embudo

ENTREGABLES:

1. Backend:

   - StatsService + GET /dashboard/stats?period=month|quarter → respuesta única cacheada (Redis, TTL 5 min):

     * Embudo del período: nuevos_pacientes → primeras_consultas (cita tipo Primera vez completed) → presupuestos_propuestos ($) → aceptados ($ y % conversión)

     * Dinero: ingresos por método (cash/card/transfer), facturado vs cobrado, saldo por cobrar total (cuentas con balance > 0)

     * Operación: citas por estado (% no_show, cancelaciones), ocupación por dentista (horas agendadas/schedule disponible), top procedimientos ejecutados

   - Todo calculado server-side con queries agregadas (counters/sums); NUNCA traer colecciones completas a PHP para sumar en memoria

2. Frontend:

   - DashboardOverview ampliado:

     * Fila superior: KPIs existentes + "Saldo por cobrar" + "% conversión presupuesto"

     * Sección "Embudo comercial": visualización horizontal simple (barras shadcn/Tailwind, sin librería de charts nueva salvo que yo pida otra cosa) con montos y % entre etapas

     * Sección "Ingresos por método" (barras) + "Top procedimientos" (lista con conteo)

     * Selector período: Mes | Trimestre

REGLAS:

- Cache Redis con invalidación simple por TTL (no over-engineer)

- Si faltan datos de un período → empty states claros, nunca errores

NO AVANCES AL SIGUIENTE PASO HASTA QUE YO CONFIRME.

Dame comandos exactos (build/dev) y verificación manual: dashboard con seed data mostrando embudo, métodos, top procedimientos; cambiar período; verificar cache (2ª carga rápida).

```

---

## 💳 PASO 31 — SaaS Billing System (MercadoPago)

```
Lee MASTER_CONTEXT.md completo.

OBJETIVO DEL PASO 31: Implementar el sistema de facturación del SaaS (pago de renta mensual de las clínicas) con trial gratuito, paquetes por clínica/usuarios, facturación mensual automatizada, integración MercadoPago (checkout + webhooks), y UI tanto en SuperAdmin (Inertia) como en dashboard del tenant (Next.js /billing).

DECISIONES CLAVE:
- Gateway: MercadoPago (sandbox → producción)
- Paquetes: por clínica con límites de clínicas Y usuarios (ej: Plan 1 = 1 clínica + 50 users, Plan 2 = 3 clínicas + 100 users)
- Trial: 15 días gratis al crear tenant (billing_start_date = created_at + 15d)
- Ciclo: postpaid mensual, día fijo (billing_cycle_day), grace period 3 días → desactivar tenant
- SuperAdmin: manual payment marking, CRUD packages, vista global pagos
- Tenant (Next.js): página /billing con plan actual, uso, pagos pendientes + botón "Pagar con MercadoPago", historial
- Notificaciones: email directo (Mail::to), NO NotificationService clínico
- Sin override de precio (monto_mensualidad)
- Migración: limpiar y resembrar (no migrar datos existentes)

ENTREGABLES:

### FASE 1 — Base de Datos Central
1.1 create_packages_table: id, slug, name, price, max_clinics, max_users, features(JSON), color, sort_order, is_active, timestamps
1.2 add_billing_to_tenants_table: package_id (FK), billing_start_date, billing_cycle_day (en tenants existente)
1.3 create_saas_payments_table: id, uuid, tenant_id, admin_id, amount, status, due_date, paid_at, billing_period_start, billing_period_end, user_count_snapshot, clinic_count_snapshot, mp_preference_id, mp_payment_id, payment_method, notes, processed_by_user_id, deleted_at, timestamps
1.4 PackageSeeder: 2-3 planes (según definición usuario)
1.5 CentralDatabaseSeeder: limpiar + resembrar packages + tenants prueba con billing_start_date = now()+15d

### FASE 2 — Modelos Centrales
2.1 Package: relations, scopes, features accessor
2.2 SaasPayment: status constants (pendiente/pagado/vencido/fallido/cancelado), scopes, relations
2.3 Tenant (actualizar): package relation, saasPayments, package_config accessor, canAddClinic/User, remainingSlots, usagePercentage

### FASE 3 — Configuración
3.1 config/packages.php: definiciones planes + default_package
3.2 config/saas_billing.php: free_days=15, grace_period_days=3, billing_type=postpaid, generation_hour=9
3.3 config/services.php: mercadopago (access_token, public_key, webhook_secret, sandbox)

### FASE 4 — Servicios (Central)
4.1 BillingService: generateMonthlyPayments(), deactivateOverdueTenants(), getTenantBillingData(), markPaymentAsPaid(), createPaymentForTenant()
4.2 MercadoPagoService: createCheckoutOrder(), processWebhook(), verifySignature(), getPayment()
4.3 SaasPaymentCreated notification (Mail::to directo)

### FASE 5 — Comandos + Scheduler
5.1 Command saas:generate-monthly-payments (daily 09:00)
5.2 Command saas:deactivate-overdue (daily 10:00)
5.3 routes/console.php: schedule both withoutOverlapping/onOneServer

### FASE 6 — API Tenant (para Next.js)
6.1 SaasBillingController::index() → tenant con package_config, pending_payments, payment_history, totals
6.2 SaasBillingResource
6.3 routes/api.php: GET /saas-billing (auth:sanctum + tenancy)

### FASE 7 — API Central (SuperAdmin Inertia)
7.1 TenantBillingController::show(), markPaymentAsPaid()
7.2 PackageController (CRUD completo)
7.3 SaasPaymentController (index global con filtros)
7.4 routes/central.php: protegidas super_admin

### FASE 8 — Frontend SuperAdmin (Inertia + React + Tailwind)
8.1 Pages/Tenants/Show.jsx: detalle billing (plan, uso clínicas/users, pagos pendientes/historial, botón marcar pagado)
8.2 Pages/Packages/Index.jsx: tabla CRUD planes (modal crear/editar)
8.3 Pages/SaasPayments/Index.jsx: tabla global pagos SaaS con filtros
8.4 Components/Tenants/BillingCard.jsx: badge estado, próximo vencimiento, plan, uso
8.5 Pages/Tenants/Index.jsx: columna "Estado SaaS" + link a Show

### FASE 9 — Frontend Tenant (Next.js)
9.1 lib/saas-billing.ts: hooks useSaasBilling, usePaySaasPayment, tipos TS
9.2 components/saas/SaasBillingPage.tsx: página /billing (plan, uso, pagos pendientes con botón MercadoPago, historial)
9.3 components/saas/MercadoPagoCheckout.tsx: redirect a checkout_url
9.4 tenant-nav.tsx: agregar "Facturación SaaS" en Configuración (solo clinic_admin)
9.5 app/(site)/billing/page.tsx: página dedicada

### FASE 10 — Webhook MercadoPago (Central, sin tenancy)
10.1 MercadoPagoWebhookController::handle(): verifica firma, actualiza SaasPayment, si approved → markPaymentAsPaid + reactiva tenant
10.2 routes/api.php central: POST /webhook/mercadopago (sin InitializeTenancyByDomain, sin auth:sanctum)

REGLAS:
- Nada de Filament
- SuperAdmin = Inertia + React + Tailwind en apps/api
- Tenant UI = Next.js + shadcn/ui + Tailwind
- API Resources para respuestas, Form Requests para validación, Services para lógica
- shadcn/ui SIEMPRE en Next.js (base-luma, @base-ui/render prop)
- Token Sanctum en cookie httpOnly, proxy /api/backend/*
- Commits Conventional, inglés en código, español MX en UI

NO AVANCES AL SIGUIENTE PASO HASTA QUE YO CONFIRME.

Dame comandos exactos para: migraciones central, seeders, build/dev, test manual (crear tenant → trial → cron → pago MP sandbox → activación/desactivación).
```

---

## 📌 Notas finales v2

- Mismo espíritu que PROMPTS.md: cada paso autocontenido, referencia MASTER_CONTEXT.md, **el usuario corre TODOS los comandos**

- Los bloques están ordenados por dependencia técnica y valor de negocio: primero se cierra el expediente y el dinero (A-B), luego la capa WhatsApp abstracta y su automatización (C-D), después expediente completo (E), gobierno (F) y administración (G)

- Al terminar cada paso: actualizar el checklist del PASO correspondiente en `MASTER_CONTEXT.md` (sección Progreso Actual v2)

- Pendientes históricos que NO se re-promptean aquí pero siguen abiertos de PROMPTS.md: PASO 13 (Portal del paciente) y PASO 14 (Deploy/Dokploy) — se ejecutarán cuando el usuario lo indique, con sus prompts originales
