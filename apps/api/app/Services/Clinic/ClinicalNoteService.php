<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Models\Appointment;
use App\Models\ClinicalNote;
use App\Models\Treatment;
use App\Services\Clinic\InventoryItemService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClinicalNoteService
{
    public function __construct(
        private readonly InventoryItemService $inventory,
    ) {
    }

    public function index(array $filters): LengthAwarePaginator
    {
        return ClinicalNote::query()
            ->with(['patient:id,first_name,last_name', 'appointment:id,start_at,appointment_type', 'dentist:id,name', 'template:id,name', 'treatments.consumptions.item'])
            ->when($filters['patient_id'] ?? null, fn ($q, $v) => $q->where('patient_id', $v))
            ->when($filters['dentist_id'] ?? null, fn ($q, $v) => $q->where('dentist_id', $v))
            ->when($filters['appointment_id'] ?? null, fn ($q, $v) => $q->where('appointment_id', $v))
            ->when(isset($filters['is_locked']), fn ($q) => $q->where('is_locked', (bool) $filters['is_locked']))
            ->when($filters['appointment_id'] ?? null, fn ($q) => $q->orderBy('is_locked'))
            ->latest('created_at')
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();
    }

    public function store(array $data): ClinicalNote
    {
        $data['dentist_id'] ??= auth()->id();
        $treatments = $data['treatments'] ?? null;
        unset($data['treatments']);

        return DB::transaction(function () use ($data, $treatments) {
            if ($appointmentId = $data['appointment_id'] ?? null) {
                $appointment = Appointment::where('patient_id', $data['patient_id'])
                    ->where('dentist_id', $data['dentist_id'])
                    ->lockForUpdate()
                    ->find($appointmentId);

                if (! $appointment) {
                    throw ValidationException::withMessages([
                        'appointment_id' => 'La cita no corresponde al paciente y profesional seleccionados.',
                    ]);
                }

                if (ClinicalNote::where('appointment_id', $appointmentId)->where('is_locked', false)->exists()) {
                    throw ValidationException::withMessages([
                        'appointment_id' => 'Ya existe un borrador para la cita. Continúa desde Historial.',
                    ]);
                }
            }

            $note = ClinicalNote::create($data);

            if ($treatments !== null) {
                $this->syncTreatments($note, $treatments);
            }

            return $note;
        });
    }

    public function update(ClinicalNote $note, array $data): bool
    {
        $replaceTreatments = array_key_exists('treatments', $data);
        $treatments = $data['treatments'] ?? [];
        unset($data['treatments']);

        return DB::transaction(function () use ($note, $data, $replaceTreatments, $treatments) {
            $note = ClinicalNote::lockForUpdate()->findOrFail($note->id);
            $this->guardUnlocked($note);

            // Update first so re-created treatments take the (possibly new)
            // dentist_id from the note.
            $note->update($data);

            if ($replaceTreatments) {
                $this->syncTreatments($note, $treatments);
            }

            return true;
        });
    }

    public function destroy(ClinicalNote $note): void
    {
        $this->guardUnlocked($note);
        $note->delete();
    }

    public function sign(ClinicalNote $note): ClinicalNote
    {
        if ($note->is_locked) {
            throw ValidationException::withMessages([
                'note' => 'La nota ya está firmada y bloqueada.',
            ]);
        }

        $note->update([
            'signed_at' => now(),
            'signed_by' => auth()->id(),
            'is_locked' => true,
        ]);

        return $note;
    }

    private function guardUnlocked(ClinicalNote $note): void
    {
        if ($note->is_locked) {
            throw ValidationException::withMessages([
                'note' => 'La nota está firmada (NOM-004). No se puede modificar ni eliminar.',
            ]);
        }
    }

    /**
     * Sincroniza los procedimientos de la nota preservando el inventario:
     * - Procedimientos enviados CON id -> se actualizan (conservan su consumo).
     * - Procedimientos enviados SIN id -> se crean (sin consumo; los materiales
     *   se eligen al ejecutar desde el odontograma).
     * - Procedimientos existentes que ya no vienen -> se revierte su inventario
     *   consumido y se eliminan.
     *
     * @param  array<int, array<string, mixed>>  $treatments
     */
    private function syncTreatments(ClinicalNote $note, array $treatments): void
    {
        $existing = $note->treatments()->get()->keyBy('id');
        $submittedIds = [];

        foreach ($treatments as $treatment) {
            $id = $treatment['id'] ?? null;

            if ($id && $existing->has($id)) {
                $model = $existing->get($id);
                $model->update([
                    'procedure_id' => $treatment['procedure_id'] ?? null,
                    'name' => $treatment['name'],
                    'description' => $treatment['description'] ?? null,
                    'tooth_number' => $treatment['tooth_number'] ?? null,
                    'surface' => $treatment['surface'] ?? null,
                    'price_mxn' => $treatment['price_mxn'] ?? 0,
                    'performed_at' => $treatment['performed_at'] ?? $model->performed_at,
                ]);
                $submittedIds[] = $id;
            } else {
                $note->treatments()->create($treatment + [
                    'patient_id' => $note->patient_id,
                    'dentist_id' => $note->dentist_id,
                    'status' => Treatment::STATUS_COMPLETED,
                    'performed_at' => $treatment['performed_at'] ?? now()->toDateString(),
                ]);
            }
        }

        foreach ($existing as $model) {
            if (! in_array($model->id, $submittedIds, true)) {
                $this->inventory->reverseForTreatment($model);
                $model->delete();
            }
        }
    }
}
