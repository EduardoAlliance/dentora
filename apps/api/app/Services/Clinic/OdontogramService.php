<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Models\Odontogram;
use App\Models\Patient;
use App\Models\Treatment;
use App\Models\Procedure;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class OdontogramService
{
    public function index(?string $patientId = null): Collection
    {
        return Odontogram::query()
            ->with(['patient:id,first_name,last_name', 'creator:id,name'])
            ->when($patientId, fn ($q) => $q->where('patient_id', $patientId))
            ->orderByDesc('version')
            ->get();
    }

    /**
     * Get the latest odontogram snapshot (diagnostic/manual changes only).
     * For the "living" current state, use {@see computeCurrentState()}.
     */
    public function latest(string $patientId): ?Odontogram
    {
        return Odontogram::query()
            ->with(['creator:id,name'])
            ->where('patient_id', $patientId)
            ->orderByDesc('version')
            ->first();
    }

    /**
     * Compute the current visual state of the odontogram for a patient.
     *
     * Priority:
     * 1. Treatment executed (completed) → Procedure.tooth_status_result (filling, crown, implant, absent, root_fragment)
     * 2. Manual diagnostic snapshot (Odontogram.data.teeth[*].global_status) → caries, fracture, healthy, etc.
     * 3. Default: healthy
     *
     * Returns array keyed by tooth_number with: number, global_status, surfaces, periodontal, notes, treatments_count
     */
    public function computeCurrentState(string $patientId): array
    {
        // 1. Load latest diagnostic snapshot (manual caries, fracture, etc.)
        $snapshot = $this->latest($patientId);
        $snapshotTeeth = $this->normalizeTeeth($snapshot?->data['teeth'] ?? []);

        // 2. Load completed treatments for this patient
        $treatments = Treatment::query()
            ->with('procedure:id,name,tooth_status_result')
            ->where('patient_id', $patientId)
            ->where('status', Treatment::STATUS_COMPLETED)
            ->whereNotNull('tooth_number')
            ->get()
            ->groupBy('tooth_number');

        // 3. Load periodontal data from snapshot
        $periodontal = $snapshot?->data['periodontal'] ?? [];

        $currentState = [];

        // FDI adult teeth 11-48
        for ($quadrant = 1; $quadrant <= 4; $quadrant++) {
            for ($position = 1; $position <= 8; $position++) {
                $toothNumber = (string) ($quadrant * 10 + $position);

                $snapshotTooth = $snapshotTeeth[$toothNumber] ?? [];
                $toothTreatments = $treatments->get($toothNumber, collect());

                // Determine global_status: treatment result wins over diagnostic snapshot
                $globalStatus = 'healthy';
                $statusSource = 'default';

                // Check treatments first (most recent completed treatment wins)
                if ($toothTreatments->isNotEmpty()) {
                    $latestTreatment = $toothTreatments->sortByDesc('performed_at')->first();
                    if ($latestTreatment->procedure?->tooth_status_result) {
                        $globalStatus = $latestTreatment->procedure->tooth_status_result;
                        $statusSource = 'treatment';
                    }
                }

                // Fallback to diagnostic snapshot (caries, fracture, etc.)
                if ($statusSource === 'default' && isset($snapshotTooth['global_status'])) {
                    $globalStatus = $snapshotTooth['global_status'];
                    $statusSource = 'diagnostic';
                }

                // Build surfaces from snapshot (diagnostic) + treatments
                $surfaces = $snapshotTooth['surfaces'] ?? [];

                // Add treatment info to surfaces if available
                foreach ($toothTreatments as $treatment) {
                    if ($treatment->surface) {
                        $surfaces[$treatment->surface] = [
                            'status' => $treatment->procedure?->tooth_status_result ?? 'treated',
                            'treatment' => $treatment->name,
                            'date' => $treatment->performed_at?->toDateString(),
                            'treatment_id' => $treatment->id,
                        ];
                    }
                }

                $currentState[$toothNumber] = [
                    'number' => $toothNumber,
                    'global_status' => $globalStatus,
                    'status_source' => $statusSource, // 'treatment' | 'diagnostic' | 'default'
                    'surfaces' => $surfaces,
                    'periodontal' => [
                        'pocket_depths' => $periodontal['pocket_depths'][$toothNumber] ?? null,
                        'bleeding' => $periodontal['bleeding'][$toothNumber] ?? null,
                        'mobility' => $periodontal['mobility'][$toothNumber] ?? null,
                    ],
                    'notes' => $snapshotTooth['notes'] ?? null,
                    'treatments_count' => $toothTreatments->count(),
                ];
            }
        }

        return $currentState;
    }

    /**
     * Get current state formatted for frontend chart (backward compatible).
     */
    public function toChartData(string $patientId): array
    {
        $state = $this->computeCurrentState($patientId);
        $snapshot = $this->latest($patientId);

        return [
            'teeth' => array_values($state),
            'periodontal' => $snapshot?->data['periodontal'] ?? [],
            'annotations' => $snapshot?->data['annotations'] ?? [],
            'metadata' => $snapshot?->data['metadata'] ?? [],
        ];
    }

    public function store(string $patientId, array $data, ?string $notes = null): Odontogram
    {
        $version = $this->nextVersion($patientId);

        if ($version > 1 && ! isset($data['metadata'])) {
            $data['metadata'] = [];
        }

        return Odontogram::create([
            'patient_id' => $patientId,
            'version' => $version,
            'created_by' => auth()->id(),
            'data' => $data,
            'notes' => $notes,
        ]);
    }

    public function destroy(Odontogram $odontogram): void
    {
        $odontogram->delete();
    }

    /**
     * Update a single tooth on the patient's current chart (diagnostic/manual only).
     * Persists as new immutable snapshot. Treatments drive the "living" state separately.
     */
    public function updateTooth(
        string $patientId,
        string $toothNumber,
        string $globalStatus,
        ?string $notes = null,
    ): Odontogram {
        $current = $this->latest($patientId);

        $data = is_array($current?->data) ? $current->data : [];

        $teeth = $this->normalizeTeeth($data['teeth'] ?? []);

        $tooth = $teeth[$toothNumber] ?? [];
        $tooth['number'] = $toothNumber;
        $tooth['global_status'] = $globalStatus;
        if ($notes !== null) {
            $tooth['notes'] = $notes;
        } elseif (! array_key_exists('notes', $tooth)) {
            $tooth['notes'] = null;
        }
        $teeth[$toothNumber] = $tooth;

        $data['teeth'] = array_values($teeth);

        return $this->store($patientId, $data, $current?->notes);
    }

    /**
     * Accept both shapes teeth may have been saved in — legacy maps
     * ({"11": {...}}) and lists of entries — and return them keyed by number.
     */
    private function normalizeTeeth(mixed $rawTeeth): array
    {
        if (! is_array($rawTeeth)) {
            return [];
        }

        $teeth = [];

        if (array_is_list($rawTeeth)) {
            foreach ($rawTeeth as $entry) {
                if (is_array($entry) && isset($entry['number'])) {
                    $teeth[(string) $entry['number']] = $entry;
                }
            }
        } else {
            foreach ($rawTeeth as $number => $entry) {
                if (is_array($entry)) {
                    $teeth[(string) $number] = $entry;
                }
            }
        }

        return $teeth;
    }

    public function updatePeriodontal(string $patientId, array $records): Odontogram
    {
        $current = $this->latest($patientId);

        $data = is_array($current?->data) ? $current->data : [];

        $periodontal = $data['periodontal'] ?? [];
        $pocketDepths = $periodontal['pocket_depths'] ?? [];
        $bleeding = $periodontal['bleeding'] ?? [];
        $mobility = $periodontal['mobility'] ?? [];

        foreach ($records as $record) {
            if (! is_array($record) || ! isset($record['number'])) {
                continue;
            }
            $number = (string) $record['number'];

            if (isset($record['pocket_depths']) && is_array($record['pocket_depths'])) {
                $pocketDepths[$number] = array_map(
                    fn ($v) => (int) $v,
                    array_slice($record['pocket_depths'], 0, 6)
                );
            }
            if (isset($record['bleeding']) && is_array($record['bleeding'])) {
                $bleeding[$number] = array_map(
                    fn ($v) => (bool) $v,
                    array_slice($record['bleeding'], 0, 6)
                );
            }
            if (array_key_exists('mobility', $record) && $record['mobility'] !== null) {
                $mobility[$number] = (int) $record['mobility'];
            }
        }

        $data['periodontal'] = [
            'pocket_depths' => $pocketDepths,
            'bleeding' => $bleeding,
            'mobility' => $mobility,
        ];

        return $this->store($patientId, $data, $current?->notes);
    }

    private function nextVersion(string $patientId): int
    {
        return (int) Odontogram::where('patient_id', $patientId)->max('version') + 1;
    }
}