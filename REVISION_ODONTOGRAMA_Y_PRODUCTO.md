# Odontograma, historial y prioridades del SaaS dental

26 de noviembre de 2026 · Revisión para una clínica general con recepción y uno o varios dentistas

La prioridad es poder abrir una cita, registrar qué se observó y qué se realizó, y encontrarlo después por visita o por diente. El sistema ya tiene odontograma, periodontograma, notas clínicas, presupuestos, inventario y cobros. El mayor salto de producto está en conectar esos módulos con un destino visible para cada registro.

Revisión estática del código y comparación con documentación pública de XDentalCloud y Dentalink. Los hallazgos de código quedan pendientes de reproducir con datos de prueba. La revisión anterior cubre permisos y aislamiento multitenant. [Revisión técnica](REVISION_TECNICA.md)

## Qué pasa hoy al registrar un procedimiento

1. [Página del paciente](apps/web/src/app/(site)/patients/%5Bid%5D/page.tsx) carga `PatientDetailTabs`. La pestaña **Odontograma** muestra el gráfico y abre `ToothHistorySheet` al elegir una pieza. El panel combina estado de la pieza, registro de procedimientos e historial de notas vinculadas.
2. El usuario elige profesional y procedimiento, puede seleccionar superficie y materiales, y agrega el procedimiento a una lista temporal. Los materiales son opcionales por procedimiento. Si cambia de pieza o cierra el panel, se reinicia esa lista. [ToothHistorySheet](apps/web/src/components/odontogram/tooth-history-sheet.tsx)
3. **Registrar todo** llama a `POST /treatments` una vez por procedimiento. Laravel busca la nota desbloqueada más reciente del mismo paciente y dentista, sin filtrar por cita ni por fecha. Si no encuentra ninguna, crea una con asunto automático. El usuario no ve qué nota se eligió antes de guardar. [TreatmentService, método resolveDraftNote](apps/api/app/Services/Clinic/TreatmentService.php)
4. La API registra el tratamiento como realizado, puede vincularlo automáticamente con un ítem planeado, actualiza el estado de la pieza cuando el catálogo define un resultado y aplica el consumo de inventario. Esto sucede al registrar el procedimiento, aunque la nota todavía sea borrador. [TreatmentService](apps/api/app/Services/Clinic/TreatmentService.php)
5. **Historial** lista notas clínicas. El panel de la pieza toma esa misma primera página de notas y la filtra en el navegador. Por eso un tratamiento puede aparecer dentro de una nota anterior y una pieza con tratamientos antiguos puede verse sin historial si quedaron fuera de las primeras 25 notas. [Historial del paciente](apps/web/src/components/patients/patient-history-tab.tsx), [Consulta de notas](apps/web/src/lib/clinical-notes.ts)

## Errores y riesgos confirmados en código

| Prioridad | Hallazgo y efecto | Referencia |
| --- | --- | --- |
| P0 | Un borrador desbloqueado de otra visita puede recibir el procedimiento de hoy. El formulario del diente no envía un destino explícito y el servicio no acota la búsqueda a la cita. | `ToothHistorySheet:294–317`, `TreatmentService:188–207`. |
| P0 | **Registrar todo** guarda cada fila por separado. Si la segunda falla, la primera ya pudo afectar nota, diente y stock. La lista completa queda disponible para reintentar. | `ToothHistorySheet:294–330`, `TreatmentService:29–90`. |
| P0 | Guardar una nota llama a la sincronización de tratamientos incluso si el campo se omite. Las filas ausentes se eliminan y el inventario se revierte. Un editor abierto antes de un registro reciente puede enviar una lista desactualizada. El formulario SOAP además crea tratamientos por una ruta que no aplica la misma lógica de inventario, odontograma y plan aceptado. | `ClinicalNoteService:51–65,111–145`. |
| P0 | El panel oculta la opción de eliminar si la nota está bloqueada. La eliminación directa del tratamiento revierte consumo y borra la fila sin comprobar el bloqueo de la nota en el servicio. Tampoco recalcula ahí el estado de la pieza ni el avance del plan. | `ToothHistorySheet:855–871`, `TreatmentService:93–97`. |
| P0 | El consumo resta existencias sin comprobar disponibilidad, sucursal ni indicador de consumible en el servicio. Tampoco bloquea el artículo para coordinar actualizaciones simultáneas. | `InventoryItemService:128–163`. |
| P1 | El odontograma conserva un solo ítem aceptado por pieza en su mapa, de modo que un ítem sobrescribe a otro. El botón de ejecución envía nombre y catálogo, pero no el ID del ítem elegido ni sus materiales. La API elige la coincidencia más antigua sin comparar superficie. Desde **Presupuesto** ocurre lo mismo con la identificación del ítem y el consumo. | `OdontogramTab:58–80`, `ToothHistorySheet:263–279`, `TreatmentPlanTab:135–145`, `TreatmentService:106–155`. |
| P1 | Next.js usa la última versión guardada del odontograma. La API también ofrece un estado calculado con tratamientos, con reglas de precedencia propias. Además, el gráfico etiqueta como sano un diente sin dato. Cambiar de fuente sin definir precedencia puede ocultar diagnósticos nuevos o conservar resultados anulados. | `lib/odontograms.ts:174–186`, `odontogram-viewer.tsx:21–25`, `OdontogramController:52–76`, `OdontogramService:48–106`. |
| P1 | Emitir una factura puede cambiar la asociación de un tratamiento con el presupuesto y sustituir una fila planeada mediante coincidencia. El cobro y la ejecución clínica pueden acabar decidiendo el vínculo por caminos distintos. | `InvoiceService:92–99,114–156`. |

## Qué tomar de XDentalCloud y Dentalink

La comparación se basa en funciones publicadas y manuales oficiales. Las decisiones de producto se adaptan al flujo y los datos que ya existen en este proyecto.

| Función | Referencia pública | Decisión para este SaaS |
| --- | --- | --- |
| Diagnóstico, versiones y correcciones | Dentalink documenta lesiones y preexistencias por pieza o superficie, revisión de versiones y anulación que conserva el registro. | Priorizar «Sin explorar», hallazgos por superficie, versiones consultables y correcciones con motivo. Conservar FDI. [Manual del odontograma de Dentalink](https://ayuda.softwaredentalink.com/es/articles/9493218-como-usar-el-odontograma) |
| Plan con seguimiento | Dentalink documenta prestaciones por pieza, superficie o sin pieza, organización por fases, descuentos y presupuesto imprimible. | Ya existe presupuesto, aceptación y PDF. Primero mostrar todos los ítems por pieza y ejecutar el ítem exacto. Agregar fases sencillas si el piloto las necesita. [Manual de planes de Dentalink](https://ayuda.softwaredentalink.com/es/articles/9493223-como-crear-un-plan-de-tratamiento) |
| Expediente con imágenes y consentimientos | XDentalCloud publica documentos, radiografías, visor y consentimientos. Dentalink ofrece expediente y presupuestos para clínicas en México. | Próxima capacidad clínica tras estabilizar el registro. MVP con fotos, PDF, radiografías exportadas como imagen y documentos de consentimiento. El proyecto mantiene archivos y consentimientos pausados hasta confirmación. [XDentalCloud](https://xdentalcloud.com/precios/), [Dentalink México](https://contenido.softwaredentalink.com/conoce-dentalink-m%C3%A9xico), [Contexto del proyecto](master_context.md) |
| Agenda y seguimiento | Dentalink México publica confirmaciones y recordatorios. XDentalCloud anuncia portal, control de espera y seguimiento de pacientes. | Aprovechar la agenda, cola, portal y recall existentes. Cerrar el recorrido agenda → visita → próxima cita. Verificar que recepción sepa quién ya confirmó y quién requiere seguimiento. [Dentalink México](https://contenido.softwaredentalink.com/conoce-dentalink-m%C3%A9xico), [XDentalCloud](https://xdentalcloud.com/precios/) |
| Administración de clínica | XDentalCloud publica presupuestos, stock, arqueos y estadísticas. | Reusar inventario, caja y documentos de cobro informativos. Priorizar saldo del paciente, anticipos o abonos según las reglas existentes y reportes básicos de cobros y producción. [XDentalCloud](https://xdentalcloud.com/precios/) |

Para la primera versión, concentrar el alcance en consulta ambulatoria general. Quirófano, hospitalización y telemedicina quedan fuera por alcance del producto. Dejar para una etapa posterior IA clínica, integración radiológica, sincronización con laboratorios, contabilidad y ortodoncia especializada. [Catálogo de módulos de XDentalCloud](https://xdentalcloud.com/precios/)

## Flujo propuesto dentro del expediente

Reutilizar la pestaña **Odontograma** y la nota clínica que ya existen. El enlace **Atender cita** desde Agenda o Citas abre la ficha en el odontograma con la cita seleccionada. El modo **Consulta sin cita** permite elegir o abrir el borrador de esa visita. Dar contexto a la escritura sin reintroducir la pantalla de Consulta Única que el proyecto retiró. [Decisión de arquitectura del proyecto](master_context.md)

```mermaid
flowchart LR
    A["Atender cita o abrir consulta sin cita"] --> B["Ver paciente, profesional y nota activa"]
    B --> C["Registrar hallazgo"]
    C --> D["Agregar al plan si queda pendiente"]
    B --> E["Registrar procedimiento realizado"]
    E --> F["Confirmar pieza, ítem del plan e insumos opcionales"]
    F --> G["Guardar en la nota activa"]
    G --> H["Completar y firmar evolución"]
    H --> I["Revisar saldo y agendar seguimiento"]
```

- **Antes de registrar.** Encabezado con paciente, cita o «Sin cita», profesional y alergias o antecedentes relevantes que ya existen en la ficha. Mostrar «Borrador del 26 nov · Consulta de control» con acción **Ver nota**. Si hay más de un borrador elegible, pedir selección. El dentista se precarga desde la cita o la sesión autorizada.
- **Al tocar un diente.** Mostrar pieza, caras y estado. Dar tres acciones visibles y distintas: **Registrar hallazgo**, **Agregar al plan**, **Registrar realizado**. La primera guarda observaciones, la segunda cotiza y la tercera registra un acto efectuado. Admitir procedimientos generales desde el encabezado para limpieza u otros actos sin pieza.
- **Al registrar realizado.** Ofrecer los pendientes aceptados de esa pieza y luego el catálogo. Destacar la superficie cuando aplique. Materiales en un bloque desplegable con stock de la sucursal, unidad y cantidad. Mostrar precio acordado cuando proviene del plan y destino clínico antes de confirmar.
- **Al revisar.** Odontograma con modos **Actual** y **Versión anterior**, distinción visible de hallazgo, pendiente y realizado. Usar texto, símbolo y color, con piezas accesibles por teclado y cómodas de tocar. El panel de pieza muestra el evento más reciente primero y permite filtrar por fecha, tipo y profesional. En móvil, usar una sola hoja de altura completa y conservar el borrador al navegar.
- **Al cerrar la visita.** El historial agrupa por cita o nota de consulta sin cita. Cada grupo muestra fecha de atención, profesional, procedimientos, insumos y estado de firma con enlaces al diente y al presupuesto. Mantener una acción para nota de evolución sin procedimiento. La firma bloquea la edición y una corrección posterior deja una adenda o anulación trazable. El cobro y el siguiente control permanecen como acciones independientes.

## Tareas para Codex

### 1 · P0 · Vincular procedimientos con la visita correcta

1. Reusar `clinical_note_id` y `appointment_id`. Incorporar al contrato de ejecución una nota objetivo validada o creación explícita de la nota de esa visita. Validar tenant, paciente, cita, profesional, permisos y estado editable en Laravel.
2. Llevar el destino a Odontograma, Presupuesto y la entrada desde agenda. Revisar borradores históricos sin reasignarlos automáticamente. Aplicar primero los controles de expediente de la [revisión técnica](REVISION_TECNICA.md).
3. **Listo cuando** dos citas del mismo paciente y dentista tienen evoluciones separadas. El procedimiento de hoy no cambia el borrador anterior y la UI confirma la nota utilizada.

### 2 · P0 · Unificar registro, inventario y correcciones

1. Usar una operación común para ejecutar procedimientos desde nota, diente y plan. Guardar el lote en una transacción por tenant con clave de idempotencia, bloqueos de nota e inventario y validación de stock. Descontar una vez por consumo confirmado y emitir alertas después de confirmar la escritura.
2. Hacer que el guardado de texto clínico conserve tratamientos ausentes del payload. Exponer operaciones explícitas para agregar, corregir o anular. La anulación requiere motivo y debe coordinar inventario, estado visible de la pieza y avance del plan. Si el tratamiento está cobrado, resolverlo según el estado del documento de cobro.
3. Registrar consumo al confirmar la ejecución. Permitir «Sin insumos» y, si falta stock en un trabajo que ya se realizó, separar el registro clínico de una incidencia de inventario visible para el responsable. Evitar stock negativo silencioso.
4. **Listo cuando** un reintento no duplica tratamientos ni movimientos, dos sesiones concurrentes no descuentan de más, editar SOAP conserva procedimientos y una nota firmada mantiene intacto su contenido original.

### 3 · P1 · Ejecutar el ítem exacto del plan

1. Mostrar todos los ítems aceptados por diente y una sección para procedimientos generales. Enviar el ID del ítem elegido, comprobar paciente, plan y estado en API y respetar superficie y precio aceptado.
2. Usar el mismo formulario para registrar desde odontograma o presupuesto. Reservar el flujo de cobro para tratamientos elegibles e impedir que el documento de cobro resuelva coincidencias ambiguas.
3. **Listo cuando** dos resinas en superficies distintas de la misma pieza se pueden completar por separado, el plan refleja la elegida y la factura no cambia la ejecución.

### 4 · P1 · Historial completo y odontograma legible

1. Paginar historial de paciente y consultar tratamientos de una pieza desde API con sus vínculos. Mantener la lectura de `procedures_done` históricos hasta verificar el backfill por tenant. Dar acceso al detalle de nota desde cada evento.
2. Definir una fuente coherente para la vista actual y las versiones. Conservar fecha, autor y procedencia del hallazgo y del resultado. Distinguir «Sin explorar» de «Sano». Mostrar una versión inicial y las modificaciones posteriores, incluidas anulaciones.
3. **Listo cuando** una pieza muestra entradas anteriores a la nota número 25, un hallazgo posterior sigue visible tras un tratamiento anterior y la vista actual y las versiones explican cuándo cambió el estado.

### 5 · P1 · Piloto de clínica general y siguientes módulos

1. Probar con dentista y recepción usando una consulta espontánea y una agendada. Medir tiempo hasta guardar, pasos que requieren volver atrás, errores de nota destino y tiempo para localizar un procedimiento antiguo.
2. Completar accesos a saldo, recibo, próxima cita y alertas clínicas. Si se reactiva el trabajo de archivos, implementar primero carga y vista privada por paciente con autorización por tenant. Después, incorporar consentimiento por plantilla y evidencia de archivo o firma como tarea propia.
3. **Listo cuando** el dentista completa una visita por el expediente y recepción puede revisar el saldo y agendar el seguimiento con su nivel de acceso. El piloto identifica qué mejora posterior aporta más valor entre imágenes, consentimientos, importación de pacientes, agenda por sillón o reportes.

## Funciones siguientes por valor para una clínica general

| Orden recomendado | Entrega inicial |
| --- | --- |
| 1. Expediente operativo | Destacar alergias desde el encabezado y registrar cuándo se revisaron los antecedentes. Si se retoma el trabajo de archivos, adjuntar fotos y radiografías a paciente, visita o pieza. |
| 2. Consentimientos | Si se retoma el módulo, reutilizar plantillas por procedimiento, conservar la versión aceptada y mostrar su estado al atender. Permitir adjuntar el documento firmado en papel como primer paso. |
| 3. Seguimiento de tratamiento | Mostrar pendientes aceptados sin cita, próxima cita y presupuestos pendientes de respuesta. Reusar agenda y recall. |
| 4. Agenda e incorporación | Importar pacientes por CSV con vista previa y detección de duplicados. Añadir sillones y detección de conflictos de recurso si el piloto tiene varios consultorios simultáneos. |
| 5. Gestión diaria | Reporte por fecha, profesional y sucursal de citas, tratamientos realizados y cobros. Separar producción, cobrado y pendiente. Para inventario, empezar con entradas, ajustes, unidades y alertas por sucursal. Evaluar lotes o caducidad si la operación los requiere. |
| 6. Odontología familiar | Extender el odontograma a dentición temporal y mixta si pediatría es parte habitual de las clínicas piloto. Conservar los registros FDI de adultos y sus versiones. |

## Pruebas de aceptación para el primer cambio

| Caso | Resultado esperado |
| --- | --- |
| Paciente con borrador de ayer y cita hoy | El procedimiento aparece en la nota elegida para hoy. |
| Dos procedimientos y falla el segundo | Se informa el error y no queda un lote parcialmente registrado. Si aplica una incidencia de stock, se muestra expresamente al finalizar. |
| Reintento de la misma operación | Mismos IDs de tratamiento y sin un segundo descuento de materiales. |
| Editor de nota abierto mientras se registra desde el diente | Guardar el texto conserva los procedimientos nuevos. |
| Nota firmada o tratamiento ya cobrado | La edición directa queda bloqueada y cualquier corrección sigue un flujo auditable. |
| Pieza sin exploración, pieza tratada y pieza con hallazgo posterior | El gráfico distingue los tres casos y permite consultar el evento que explica el estado. |
| Dos clínicas y dos roles | Cada clínica ve sus datos. Recepción puede operar agenda y cobro según permisos y el dentista conserva la autoría clínica. |

Ejecutar pruebas de Laravel por tarea con `php artisan test --filter=<ClaseDePrueba>` en `apps/api`, con bases desechables. Probar el flujo de Next.js con pacientes ficticios en escritorio y móvil. Validar la UI con el odontograma actual y la ruta habitual del expediente.
