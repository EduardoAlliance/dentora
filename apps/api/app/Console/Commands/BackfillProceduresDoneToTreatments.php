<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ClinicalNote;
use App\Models\Procedure;
use App\Models\Treatment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillProceduresDoneToTreatments extends Command
{
    protected $signature = 'clinical-notes:backfill-treatments 
                            {--tenant= : Run for specific tenant ID}
                            {--dry-run : Show what would be done without making changes}
                            {--force : Re-process even if already logged}';

    protected $description = 'Backfill clinical_notes.procedures_done JSON to treatments table (idempotent)';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $force = $this->option('force');
        $tenantId = $this->option('tenant');

        if ($tenantId) {
            $this->line("Running for tenant: {$tenantId}");
            // Tenant context would be set by tenancy middleware in real run
        }

        $query = ClinicalNote::query()
            ->where('is_locked', true)
            ->whereNotNull('procedures_done')
            ->where('procedures_done', '!=', '[]')
            ->with(['patient:id,first_name,last_name']);

        $notes = $query->get();
        $totalNotes = $notes->count();

        if ($totalNotes === 0) {
            $this->info('No locked notes with procedures_done found.');
            return self::SUCCESS;
        }

        $this->info("Found {$totalNotes} locked notes with procedures_done.");

        $created = 0;
        $skipped = 0;
        $errors = 0;

        $progress = $this->output->createProgressBar($totalNotes);
        $progress->start();

        foreach ($notes as $note) {
            $procedures = json_decode($note->procedures_done, true);

            if (! is_array($procedures) || empty($procedures)) {
                $progress->advance();
                continue;
            }

            foreach ($procedures as $proc) {
                if (! is_array($proc)) {
                    continue;
                }

                $toothNumber = $proc['tooth'] ?? $proc['tooth_number'] ?? null;
                $name = $proc['name'] ?? $proc['procedure'] ?? 'Procedimiento';
                $surface = $proc['surface'] ?? null;
                $price = isset($proc['price_mxn']) ? (float) $proc['price_mxn'] : 0;

                if (! $toothNumber) {
                    $errors++;
                    if (! $dryRun) {
                        $this->logBackfill($note->id, null, 'skipped_no_tooth', $proc, 'Missing tooth_number');
                    }
                    continue;
                }

                // Check existing
                $existing = Treatment::query()
                    ->where('clinical_note_id', $note->id)
                    ->where('tooth_number', $toothNumber)
                    ->where('name', $name)
                    ->first();

                if ($existing && ! $force) {
                    $skipped++;
                    if (! $dryRun) {
                        $this->logBackfill($note->id, $existing->id, 'skipped_exists', $proc);
                    }
                    continue;
                }

                // Find procedure_id
                $procedureId = null;
                if (! empty($name)) {
                    $procedure = Procedure::query()
                        ->where('name', 'like', "%{$name}%")
                        ->first();
                    $procedureId = $procedure?->id;
                }

                if (! $dryRun) {
                    $treatment = Treatment::create([
                        'patient_id' => $note->patient_id,
                        'dentist_id' => $note->dentist_id,
                        'appointment_id' => $note->appointment_id,
                        'clinical_note_id' => $note->id,
                        'procedure_id' => $procedureId,
                        'tooth_number' => $toothNumber,
                        'surface' => $surface,
                        'name' => $name,
                        'description' => $proc['description'] ?? null,
                        'status' => Treatment::STATUS_COMPLETED,
                        'price_mxn' => $price,
                        'performed_at' => $note->created_at?->toDateString() ?? now()->toDateString(),
                    ]);

                    $this->logBackfill($note->id, $treatment->id, 'created', $proc);
                }

                $created++;
            }

            $progress->advance();
        }

        $progress->finish();
        $this->newLine(2);

        $this->info("Resultados:");
        $this->line("  Creados: {$created}");
        $this->line("  Omitidos (ya existen): {$skipped}");
        $this->line("  Errores: {$errors}");

        if ($dryRun) {
            $this->warn('DRY RUN - No changes made. Run without --dry-run to apply.');
        }

        return self::SUCCESS;
    }

    private function logBackfill(
        string $noteId,
        ?string $treatmentId,
        string $status,
        array $sourceData,
        ?string $error = null
    ): void {
        DB::table('treatment_backfill_log')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'clinical_note_id' => $noteId,
            'treatment_id' => $treatmentId,
            'status' => $status,
            'source_data' => json_encode($sourceData),
            'error_message' => $error,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}