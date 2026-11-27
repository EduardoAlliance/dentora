<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\Messaging\MessagingMessage;
use App\Models\Appointment;
use App\Models\ClinicSetting;
use App\Models\Patient;
use App\Models\Tenant;
use App\Services\Messaging\MessagingManager;
use App\Services\Messaging\WhatsAppAccountResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecallPatients extends Command
{
    protected $signature = 'patients:recall';

    protected $description = 'Contacta pacientes inactivos para invitarlos a regresar.';

    public function handle(): int
    {
        $defaultDays = 180;

        foreach (Tenant::where('status', 'active')->cursor() as $tenant) {
            $tenant->run(function () use ($defaultDays) {
                $settings = ClinicSetting::current();
                $days = $settings->recall_days ?? $defaultDays;
                $since = now()->subDays($days);

                $activePatientIds = Appointment::query()
                    ->where('start_at', '>=', $since)
                    ->pluck('patient_id')
                    ->unique();

                $patients = Patient::query()
                    ->whereNotIn('id', $activePatientIds)
                    ->whereNotNull('phone')
                    ->get();

                /** @var MessagingManager $manager */
                $manager = app(MessagingManager::class);
                /** @var WhatsAppAccountResolver $resolver */
                $resolver = app(WhatsAppAccountResolver::class);

                foreach ($patients as $patient) {
                    $prefs = $this->preferences($patient);

                    $channel = null;
                    if (! empty($prefs['whatsapp']) && $resolver->resolveForPatient($patient->id)) {
                        $channel = 'whatsapp';
                    } elseif (! empty($prefs['email']) && $patient->email) {
                        $channel = 'email';
                    }

                    if (! $channel) {
                        continue;
                    }

                    $body = 'Hace tiempo que no te vemos y nos gustaría verte de nuevo. Agenda tu próxima cita y cuida tu salud bucal.';

                    $message = new MessagingMessage(
                        to: $channel === 'whatsapp' ? $patient->phone : $patient->email,
                        channel: $channel,
                        subject: 'Te extrañamos',
                        body: $body,
                        recipientType: 'patient',
                        recipientId: $patient->id,
                        tenantId: tenant()?->id,
                        recipientName: $patient->first_name,
                    );

                    $manager->driverForMessage($message)->send($message);
                }
            });
        }

        $this->info('Recall procesado.');

        return self::SUCCESS;
    }

    private function preferences(Patient $patient): array
    {
        $defaults = ['email' => true, 'sms' => true, 'whatsapp' => true];

        return $patient->contact_preferences ? array_merge($defaults, $patient->contact_preferences) : $defaults;
    }
}
