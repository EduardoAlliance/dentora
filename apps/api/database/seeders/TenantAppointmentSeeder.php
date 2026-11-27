<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Schedule;
use App\Models\User;
use App\Services\Clinic\AppointmentService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TenantAppointmentSeeder extends Seeder
{
    public function run(?string $dentistId = null): void
    {
        if (! app()->environment('local', 'testing') || ! tenancy()->initialized) {
            return;
        }

        DB::transaction(function () use ($dentistId): void {
            $dentist = User::where('role', 'dentist')->where('is_active', true)
                ->when($dentistId, fn ($query) => $query->whereKey($dentistId), fn ($query) => $query->where('email', 'dentista@clinic.test'))
                ->lockForUpdate()->first();
            if (! $dentist) {
                return;
            }

            if ($dentistId === null && ! Schedule::withTrashed()->where('user_id', $dentist->id)->exists()) {
                foreach (range(1, 5) as $weekday) {
                    Schedule::create([
                        'user_id' => $dentist->id,
                        'day_of_week' => $weekday,
                        'is_working_day' => true,
                        'start_time' => '09:00',
                        'end_time' => '18:00',
                    ]);
                }
            }

            $patient = Patient::firstOrCreate(
                ['email' => "agenda-{$dentist->id}@example.test"],
                ['first_name' => 'Paciente', 'last_name' => 'Demo Agenda', 'branch_id' => $dentist->branch_id],
            );
            $types = [
                'Valoración de prueba' => Appointment::STATUS_CONFIRMED,
                'Seguimiento de prueba' => Appointment::STATUS_SCHEDULED,
            ];
            $day = now('America/Mexico_City')->startOfDay()->addDay();
            $service = app(AppointmentService::class);

            foreach ($types as $type => $status) {
                if (Appointment::where('patient_id', $patient->id)->where('dentist_id', $dentist->id)
                    ->where('appointment_type', $type)->where('start_at', '>', now())->inActiveStatuses()->exists()) {
                    continue;
                }

                for ($offset = 0; $offset < 14; $offset++, $day->addDay()) {
                    $slots = $service->availability($dentist->id, $day->copy()->utc(), $day->copy()->endOfDay()->utc(), $day->offsetMinutes);
                    $slot = $slots[0] ?? null;
                    if ($slot === null) {
                        continue;
                    }

                    Appointment::create([
                        'patient_id' => $patient->id,
                        'dentist_id' => $dentist->id,
                        'branch_id' => $dentist->branch_id,
                        'appointment_type' => $type,
                        'status' => $status,
                        'start_at' => Carbon::parse($slot['start'])->utc(),
                        'end_at' => Carbon::parse($slot['end'])->utc(),
                        'reminder_24h_at' => now(),
                        'reminder_2h_at' => now(),
                    ]);
                    $day->addDay();
                    break;
                }
            }
        });
    }
}
