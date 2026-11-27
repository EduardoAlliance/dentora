<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Models\Appointment;
use App\Models\ClinicalNote;
use App\Models\Patient;
use App\Models\Procedure;
use App\Models\Treatment;
use App\Models\TreatmentPlan;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TreatmentService
{
    /**
     * Plan de tratamiento ACCEPTED cuyo item pendiente coincidió con este
     * tratamiento ejecutado (paciente + diente + procedimiento). Se usa para
     * mostrar el toast "vinculado al presupuesto" en el frontend.
     */
    public ?string $lastMatchedPlanId = null;

    public function __construct(
        private readonly OdontogramService $odontograms,
        private readonly InventoryItemService $inventory,
    ) {
    }

    public function store(array $data): Treatment
    {
        return DB::transaction(function () use ($data) {
            $note = $this->lockDestination($data);
            $rows = $this->inventory->prepareTreatmentConsumptions(
                [$data['consumptions'] ?? []], $this->inventoryBranch($note), null,
            );
            $treatment = $this->storeForNote($note, $data, $rows[0], null);
            $this->inventory->alertAfterTreatmentCommit($rows);

            return $treatment;
        }, attempts: 3);
    }

    public function storeBatch(array $data, Closure $serializeTreatment): array
    {
        $key = ['actor_id' => auth()->id(), 'operation_id' => $data['operation_id']];
        unset($data['operation_id']);
        $fingerprint = hash('sha256', json_encode($this->sortObjectKeys($data), JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($key, $data, $fingerprint, $serializeTreatment): array {
            $operations = DB::table('treatment_batch_operations');
            $operations->insertOrIgnore($key + ['fingerprint' => $fingerprint, 'created_at' => now()]);
            $operation = $operations->where($key)->lockForUpdate()->first();
            abort_unless($operation->fingerprint === $fingerprint, 409, 'La clave ya corresponde a otro lote.');
            if ($operation->result !== null) {
                return json_decode($operation->result, true, flags: JSON_THROW_ON_ERROR);
            }

            $shortageReason = $data['inventory_shortage_reason'] ?? null;
            if ($shortageReason !== null) {
                abort_unless(auth()->user()->can('inventory.manage'), 403, 'Necesitas permiso para reportar faltantes.');
            }

            Patient::findOrFail($data['patient_id']);
            $note = $this->lockDestination($data);
            $items = $this->resolveBatchProcedures($data['items']);
            $rows = $this->inventory->prepareTreatmentConsumptions(
                array_map(fn (array $item) => $item['consumptions'] ?? [], $items),
                $this->inventoryBranch($note),
                $shortageReason,
            );

            $treatments = [];
            foreach ($items as $index => $item) {
                $treatment = $this->storeForNote($note, ['patient_id' => $note->patient_id] + $item, $rows[$index], $shortageReason);
                $treatments[] = ['client_id' => $item['client_id']] + $serializeTreatment($treatment);
            }

            $result = [
                'clinical_note_id' => $note->id,
                'note' => $note->only(['id', 'subject', 'appointment_id']),
                'treatments' => $treatments,
            ];
            $operations->where($key)->update(['result' => json_encode($result, JSON_THROW_ON_ERROR)]);
            $this->inventory->alertAfterTreatmentCommit($rows);

            return $result;
        }, attempts: 5);
    }

    private function sortObjectKeys(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }

        return array_map(fn ($value) => is_array($value) ? $this->sortObjectKeys($value) : $value, $data);
    }

    private function resolveBatchProcedures(array $items): array
    {
        $procedures = Procedure::active()->whereKey(array_column($items, 'procedure_id'))->get()->keyBy('id');
        foreach ($items as $index => $item) {
            if (isset($item['procedure_id']) && ! isset($item['plan_item_id'])) {
                $procedure = $procedures->get($item['procedure_id']);
                if (! $procedure) {
                    throw ValidationException::withMessages(["items.{$index}.procedure_id" => 'Selecciona un procedimiento activo.']);
                }
                $items[$index]['name'] ??= $procedure->name;
                $items[$index]['price_mxn'] ??= $procedure->default_price_mxn;
            }
        }

        return $items;
    }

    private function lockDestination(array $data): ClinicalNote
    {
        $note = isset($data['clinical_note_id'])
            ? ClinicalNote::where('patient_id', $data['patient_id'])->lockForUpdate()->findOrFail($data['clinical_note_id'])
            : $this->resolveDraftForTreatment($data);
        abort_unless($note->dentist_id, 422, 'La nota no tiene un profesional asignado.');
        $this->authorizeVisit($note->patient_id, $note->dentist_id, $note->appointment_id);
        abort_if($note->is_locked, 409, 'La nota clínica está firmada.');
        abort_if(isset($data['dentist_id']) && $data['dentist_id'] !== $note->dentist_id, 422,
            'El profesional no coincide con la nota clínica.');
        abort_if(array_key_exists('appointment_id', $data) && $data['appointment_id'] !== $note->appointment_id, 422,
            'La cita no coincide con la nota clínica.');

        return $note;
    }

    private function inventoryBranch(ClinicalNote $note): ?string
    {
        return $note->appointment?->branch_id ?? $note->dentist?->branch_id ?? $note->patient?->branch_id;
    }

    private function storeForNote(ClinicalNote $note, array $data, array $consumptions, ?string $shortageReason): Treatment
    {
        $this->lastMatchedPlanId = null;

        // Auto-match silencioso: si el procedimiento ejecutado coincide con
        // un item planeado (planned) de un plan ACCEPTED, se PROMUEVE esa
        // misma fila a ejecutada (en lugar de crear una duplicada). Así la
        // pieza queda con una sola fila de tratamiento y el anillo punteado
        // del odontograma se limpia al ejecutar.
        $hasExplicitItem = isset($data['plan_item_id']);
        $match = $hasExplicitItem ? $this->findExactPlanItem($data) : $this->findAcceptedPlanMatch($data);

        if ($match) {
            if ($hasExplicitItem) {
                $data = array_replace($data, $match->only(['procedure_id', 'name', 'description', 'tooth_number', 'surface', 'price_mxn']));
            }

            $match->update([
                'clinical_note_id' => $note->id,
                'dentist_id' => $note->dentist_id,
                'appointment_id' => $note->appointment_id,
                'procedure_id' => $data['procedure_id'] ?? $match->procedure_id,
                'name' => $data['name'],
                'description' => $data['description'] ?? $match->description,
                'surface' => array_key_exists('surface', $data) ? $data['surface'] : $match->surface,
                'status' => Treatment::STATUS_COMPLETED,
                'price_mxn' => $data['price_mxn'] ?? $match->price_mxn,
                'performed_at' => $data['performed_at'] ?? now()->toDateString(),
            ]);

            $this->lastMatchedPlanId = $match->treatment_plan_id;
            $this->syncToothStatus($data);
            $this->inventory->consumeForTreatment($match, $consumptions, $shortageReason);

            app(TreatmentPlanService::class)->completeIfFullyExecuted($match->treatment_plan_id, currentRead: true);

            return $match;
        }

        $treatment = Treatment::create([
            'patient_id' => $data['patient_id'],
            'dentist_id' => $note->dentist_id,
            'procedure_id' => $data['procedure_id'] ?? null,
            'appointment_id' => $note->appointment_id,
            'clinical_note_id' => $note->id,
            'tooth_number' => $data['tooth_number'] ?? null,
            'surface' => $data['surface'] ?? null,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'status' => Treatment::STATUS_COMPLETED,
            'price_mxn' => $data['price_mxn'] ?? 0,
            'performed_at' => $data['performed_at'] ?? now()->toDateString(),
        ]);

        $this->syncToothStatus($data);
        $this->inventory->consumeForTreatment($treatment, $consumptions, $shortageReason);

        return $treatment;
    }

    public function destroy(Treatment $treatment): void
    {
        DB::transaction(function () use ($treatment): void {
            $treatment = Treatment::lockForUpdate()->findOrFail($treatment->id);
            $this->inventory->reverseForTreatment($treatment);
            $treatment->delete();
        }, attempts: 3);
    }

    private function findExactPlanItem(array $data): Treatment
    {
        $candidate = Treatment::query()->where('patient_id', $data['patient_id'])->find($data['plan_item_id']);
        $item = $candidate ? $this->lockAcceptedPlanItem($candidate) : null;

        if ($item === null) {
            throw ValidationException::withMessages([
                'plan_item_id' => 'La partida debe estar pendiente y pertenecer a un presupuesto aceptado del paciente.',
            ]);
        }

        return $item;
    }

    private function lockAcceptedPlanItem(Treatment $candidate): ?Treatment
    {
        $plan = TreatmentPlan::whereKey($candidate->treatment_plan_id)
            ->where('patient_id', $candidate->patient_id)
            ->where('status', TreatmentPlan::STATUS_ACCEPTED)->lockForUpdate()->first();

        return $plan ? Treatment::whereKey($candidate->id)->where('treatment_plan_id', $plan->id)
            ->where('patient_id', $candidate->patient_id)->where('status', Treatment::STATUS_PLANNED)
            ->lockForUpdate()->first() : null;
    }

    /**
     * Busca un item (planned) de un plan ACCEPTED para el mismo paciente +
     * diente, a punto de ser ejecutado. Coincide por procedure_id cuando ambos
     * lo tienen; si el item planeado no trae procedure_id (p. ej. el usuario
     * escribió el nombre a mano en vez de elegir del catálogo), cae back a
     * coincidir por nombre del tratamiento + diente.
     */
    private function findAcceptedPlanMatch(array $data): ?Treatment
    {
        $query = $this->planItemMatchQuery(
            $data['patient_id'],
            $data['tooth_number'] ?? null,
            $data['name'] ?? null,
            $data['procedure_id'] ?? null,
        );

        if (! $query) {
            return null;
        }

        $candidate = $query->orderBy('created_at')->orderBy('id')->first();

        return $candidate ? $this->lockAcceptedPlanItem($candidate) : null;
    }

    private function planItemMatchQuery(
        string $patientId,
        ?string $toothNumber,
        ?string $name,
        ?string $procedureId,
    ): ?\Illuminate\Database\Eloquent\Builder {
        $query = Treatment::query()
            ->where('patient_id', $patientId)
            ->where('status', Treatment::STATUS_PLANNED)
            ->whereNotNull('treatment_plan_id')
            ->whereHas('plan', fn ($q) => $q->where('status', TreatmentPlan::STATUS_ACCEPTED));

        // Tooth-scoped items match by tooth; tooth-less items (anesthesia,
        // prophylaxis, whitening…) match each other by absence of tooth.
        if ($toothNumber !== null && $toothNumber !== '') {
            $query->where('tooth_number', $toothNumber);
        } else {
            $query->whereNull('tooth_number');
        }

        if (! empty($procedureId)) {
            $query->where(function ($q) use ($procedureId, $name) {
                $q->where('procedure_id', $procedureId);
                if (! empty($name)) {
                    $q->orWhere('name', trim($name));
                }
            });
        } elseif (! empty($name)) {
            $query->where('name', trim($name));
        } else {
            return null;
        }

        return $query;
    }

    /**
     * If the procedure maps to a resulting tooth status (e.g. filling ->
     * filling, extraction -> absent), update the tooth on the patient's
     * odontogram as a new snapshot.
     */
    private function syncToothStatus(array $data): void
    {
        if (empty($data['tooth_number']) || empty($data['procedure_id'])) {
            return;
        }

        $result = Procedure::query()
            ->whereKey($data['procedure_id'])
            ->value('tooth_status_result');

        if ($result === null || $result === '') {
            return;
        }

        $this->odontograms->updateTooth(
            $data['patient_id'],
            $data['tooth_number'],
            $result,
        );
    }

    public function editableDrafts(string $patientId, string $dentistId, ?string $appointmentId): Builder
    {
        return ClinicalNote::query()
            ->where('patient_id', $patientId)
            ->where('dentist_id', $dentistId)
            ->where('appointment_id', $appointmentId)
            ->where('is_locked', false)
            ->latest()
            ->orderByDesc('id');
    }

    public function openDraft(string $patientId, string $dentistId, ?string $appointmentId): ClinicalNote
    {
        return DB::transaction(function () use ($patientId, $dentistId, $appointmentId): ClinicalNote {
            $this->authorizeVisit($patientId, $dentistId, $appointmentId, lockAppointment: true);

            if ($appointmentId !== null) {
                $drafts = $this->editableDrafts($patientId, $dentistId, $appointmentId)->limit(2)->lockForUpdate()->get();
                abort_if($drafts->count() > 1, 409, 'Selecciona uno de los borradores de la cita.');

                if ($drafts->isNotEmpty()) {
                    return $drafts->first();
                }
            }

            return $this->createDraft($patientId, $dentistId, $appointmentId);
        });
    }

    private function resolveDraftForTreatment(array $data): ClinicalNote
    {
        $patientId = $data['patient_id'];
        $dentistId = $data['dentist_id'] ?? auth()->id();
        $appointmentId = $data['appointment_id'] ?? null;
        $this->authorizeVisit($patientId, $dentistId, $appointmentId, lockAppointment: true);

        $query = $this->editableDrafts($patientId, $dentistId, $appointmentId);
        if ($appointmentId === null) {
            Patient::query()->lockForUpdate()->findOrFail($patientId);
            $today = now('America/Mexico_City')->startOfDay();
            $query->where('created_at', '>=', $today->copy()->utc())->where('created_at', '<', $today->addDay()->utc());
        }

        $drafts = $query->lockForUpdate()->get();
        if ($drafts->count() > 1) {
            throw new HttpResponseException(response()->json([
                'message' => 'Hay varios borradores para esta atención. Selecciona dónde guardar el procedimiento.',
                'drafts' => $drafts->map->only(['id', 'subject', 'created_at']),
            ], 409));
        }

        return $drafts->first() ?? $this->createDraft($patientId, $dentistId, $appointmentId);
    }

    private function createDraft(string $patientId, string $dentistId, ?string $appointmentId): ClinicalNote
    {
        return ClinicalNote::create([
            'patient_id' => $patientId,
            'dentist_id' => $dentistId,
            'appointment_id' => $appointmentId,
            'subject' => $appointmentId ? 'Evolución de cita' : 'Consulta sin cita',
        ]);
    }

    public function authorizeVisit(string $patientId, string $dentistId, ?string $appointmentId, bool $lockAppointment = false): void
    {
        abort_unless($dentistId === auth()->id() || auth()->user()->role === 'clinic_admin', 403);
        abort_unless(User::whereKey($dentistId)->where('is_active', true)
            ->whereIn('role', ['dentist', 'clinic_admin'])->exists(), 422, 'Selecciona un profesional activo.');

        if ($appointmentId !== null) {
            $appointment = Appointment::where('patient_id', $patientId)
                ->where('dentist_id', $dentistId)
                ->when($lockAppointment, fn (Builder $query) => $query->lockForUpdate())
                ->find($appointmentId);
            abort_unless($appointment, 422, 'La cita no corresponde al paciente y profesional seleccionados.');
        }
    }
}
