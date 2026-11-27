<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Log table to track backfill progress (idempotent, can re-run).
     */
    public function up(): void
    {
        Schema::create('treatment_backfill_log', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('clinical_note_id');
            $table->uuid('treatment_id')->nullable();
            $table->string('status'); // 'created', 'skipped_exists', 'error'
            $table->json('source_data')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index('clinical_note_id');
            $table->index('status');
        });

        // Backfill: procedures_done JSON → treatments table
        // Only for LOCKED (signed) notes to preserve NOM-004 integrity
        $notes = DB::table('clinical_notes')
            ->where('is_locked', true)
            ->whereNotNull('procedures_done')
            ->where('procedures_done', '!=', '[]')
            ->get(['id', 'patient_id', 'dentist_id', 'appointment_id', 'procedures_done', 'created_at']);

        foreach ($notes as $note) {
            $procedures = json_decode($note->procedures_done, true);

            if (! is_array($procedures) || empty($procedures)) {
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
                    // Log skipped
                    DB::table('treatment_backfill_log')->insert([
                        'id' => (string) \Illuminate\Support\Str::uuid(),
                        'clinical_note_id' => $note->id,
                        'treatment_id' => null,
                        'status' => 'skipped_no_tooth',
                        'source_data' => json_encode($proc),
                        'error_message' => 'Missing tooth_number',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    continue;
                }

                // Check if treatment already exists for this note + tooth + name
                $existing = DB::table('treatments')
                    ->where('clinical_note_id', $note->id)
                    ->where('tooth_number', $toothNumber)
                    ->where('name', $name)
                    ->first();

                if ($existing) {
                    DB::table('treatment_backfill_log')->insert([
                        'id' => (string) \Illuminate\Support\Str::uuid(),
                        'clinical_note_id' => $note->id,
                        'treatment_id' => $existing->id,
                        'status' => 'skipped_exists',
                        'source_data' => json_encode($proc),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    continue;
                }

                // Find procedure_id by name if possible
                $procedureId = null;
                if (! empty($name)) {
                    $procedure = DB::table('procedures')
                        ->where('name', 'like', "%{$name}%")
                        ->first();
                    $procedureId = $procedure?->id;
                }

                $treatmentId = (string) \Illuminate\Support\Str::uuid();

                DB::table('treatments')->insert([
                    'id' => $treatmentId,
                    'patient_id' => $note->patient_id,
                    'dentist_id' => $note->dentist_id,
                    'appointment_id' => $note->appointment_id,
                    'clinical_note_id' => $note->id,
                    'procedure_id' => $procedureId,
                    'tooth_number' => $toothNumber,
                    'surface' => $surface,
                    'name' => $name,
                    'description' => $proc['description'] ?? null,
                    'status' => 'completed',
                    'price_mxn' => $price,
                    'performed_at' => $note->created_at?->toDateString() ?? now()->toDateString(),
                    'created_at' => $note->created_at ?? now(),
                    'updated_at' => $note->created_at ?? now(),
                ]);

                DB::table('treatment_backfill_log')->insert([
                    'id' => (string) \Illuminate\Support\Str::uuid(),
                    'clinical_note_id' => $note->id,
                    'treatment_id' => $treatmentId,
                    'status' => 'created',
                    'source_data' => json_encode($proc),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('treatment_backfill_log');
        // Note: We don't delete created treatments on rollback to preserve data integrity
        // The log table allows tracking what was done
    }
};