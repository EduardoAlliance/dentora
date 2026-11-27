<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\Messaging\MessagingMessage;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Tenant;
use App\Services\Messaging\MessagingManager;
use App\Services\Messaging\WhatsAppAccountResolver;
use Illuminate\Console\Command;

class SendAppointmentFollowups extends Command
{
    protected $signature = 'appointments:send-followups';

    protected $description = 'Envía mensaje de seguimiento tras completar una cita.';

    public function handle(): int
    {
        foreach (Tenant::where('status', 'active')->cursor() as $tenant) {
            $tenant->run(function () {
                $cutoff = now()->subHours(24);

                $appointments = Appointment::query()
                    ->where('status', Appointment::STATUS_COMPLETED)
                    ->whereNull('followup_sent_at')
                    ->where('updated_at', '<=', $cutoff)
                    ->with('patient')
                    ->get();

                foreach ($appointments as $appointment) {
                    if (! $appointment->patient) {
                        continue;
                    }
                    $this->sendFollowup($appointment);
                    $appointment->followup_sent_at = now();
                    $appointment->save();
                }
            });
        }

        $this->info('Seguimientos procesados.');

        return self::SUCCESS;
    }

    private function sendFollowup(Appointment $appointment): void
    {
        /** @var MessagingManager $manager */
        $manager = app(MessagingManager::class);
        /** @var WhatsAppAccountResolver $resolver */
        $resolver = app(WhatsAppAccountResolver::class);

        $patient = $appointment->patient;
        $prefs = $this->preferences($patient);

        $channel = null;
        if (! empty($prefs['whatsapp']) && $resolver->resolveForPatient($patient->id)) {
            $channel = 'whatsapp';
        } elseif (! empty($prefs['email']) && $patient->email) {
            $channel = 'email';
        }

        if (! $channel) {
            return;
        }

        $body = '¡Gracias por tu visita! Nos encantaría conocer tu opinión. Si necesitas agendar tu siguiente cita o tienes alguna duda, estamos para ayudarte.';

        $message = new MessagingMessage(
            to: $channel === 'whatsapp' ? $patient->phone : $patient->email,
            channel: $channel,
            subject: 'Gracias por tu visita',
            body: $body,
            recipientType: 'patient',
            recipientId: $patient->id,
            tenantId: tenant()?->id,
            recipientName: $patient->first_name,
        );

        $manager->driverForMessage($message)->send($message);
    }

    private function preferences(Patient $patient): array
    {
        $defaults = ['email' => true, 'sms' => true, 'whatsapp' => true];

        return $patient->contact_preferences ? array_merge($defaults, $patient->contact_preferences) : $defaults;
    }
}
