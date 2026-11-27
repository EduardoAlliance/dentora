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

class SendAppointmentReminders extends Command
{
    protected $signature = 'appointments:send-reminders';

    protected $description = 'Envía recordatorios de citas (24h / 2h) por el canal preferido del paciente.';

    public function handle(): int
    {
        $windows = [
            ['minutes' => 1440, 'flag' => 'reminder_24h_at', 'label' => '24h'],
            ['minutes' => 120, 'flag' => 'reminder_2h_at', 'label' => '2h'],
        ];

        foreach (Tenant::where('status', 'active')->cursor() as $tenant) {
            $tenant->run(function () use ($windows) {
                $now = now();

                foreach ($windows as $window) {
                    $target = $now->copy()->addMinutes($window['minutes']);

                    $appointments = Appointment::query()
                        ->whereIn('status', [Appointment::STATUS_SCHEDULED, Appointment::STATUS_CONFIRMED])
                        ->whereNull($window['flag'])
                        ->whereBetween('start_at', [
                            $target->copy()->subMinutes(10),
                            $target->copy()->addMinutes(10),
                        ])
                        ->with('patient')
                        ->get();

                    foreach ($appointments as $appointment) {
                        if (! $appointment->patient) {
                            continue;
                        }
                        $this->sendReminder($appointment, $window['label']);
                        $appointment->{$window['flag']} = $now;
                        $appointment->save();
                    }
                }
            });
        }

        $this->info('Recordatorios procesados.');

        return self::SUCCESS;
    }

    private function sendReminder(Appointment $appointment, string $label): void
    {
        /** @var MessagingManager $manager */
        $manager = app(MessagingManager::class);
        /** @var WhatsAppAccountResolver $resolver */
        $resolver = app(WhatsAppAccountResolver::class);

        $patient = $appointment->patient;
        $prefs = $this->preferences($patient);
        $when = $appointment->start_at->format('d/m/Y H:i');

        $channel = null;
        if (! empty($prefs['whatsapp']) && $resolver->resolveForPatient($patient->id)) {
            $channel = 'whatsapp';
        } elseif (! empty($prefs['email']) && $patient->email) {
            $channel = 'email';
        }

        if (! $channel) {
            return;
        }

        $domain = tenant()->domains()->oldest('id')->value('domain');
        if (! $domain) {
            return;
        }

        $scheme = app()->environment('local') ? 'http' : 'https';
        $link = "{$scheme}://{$domain}/api/appointments/confirm/{$appointment->confirmation_token}";
        $body = "Recordatorio ({$label}): tienes una cita el {$when}. Confirma tu asistencia aquí: {$link}";

        $message = new MessagingMessage(
            to: $channel === 'whatsapp' ? $patient->phone : $patient->email,
            channel: $channel,
            subject: 'Recordatorio de cita',
            body: $body,
            recipientType: 'patient',
            recipientId: $patient->id,
            tenantId: tenant()?->id,
            recipientName: $patient->first_name,
            actionLabel: 'Confirmar cita',
            actionUrl: $link,
        );

        $manager->driverForMessage($message)->send($message);
    }

    private function preferences(Patient $patient): array
    {
        $defaults = ['email' => true, 'sms' => true, 'whatsapp' => true];

        if (! $patient->contact_preferences) {
            return $defaults;
        }

        return array_merge($defaults, $patient->contact_preferences);
    }
}
