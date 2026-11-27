<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Models\Appointment;
use App\Models\GoogleCalendarToken;
use Google\Client;
use Google\Service\Calendar as CalendarService;
use Google\Service\Calendar\Event;
use Google\Service\Calendar\EventDateTime;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

class GoogleCalendarService
{
    public function isConnected(): bool
    {
        return GoogleCalendarToken::exists();
    }

    public function authUrl(): string
    {
        $client = $this->baseClient();
        $client->setRedirectUri(config('services.google.redirect_uri'));
        $client->setScopes([CalendarService::CALENDAR_EVENTS]);
        $client->setAccessType('offline');
        $client->setApprovalPrompt('force');
        $client->setState((string) tenancy()->tenant?->id);

        return $client->createAuthUrl();
    }

    public function connect(string $code): void
    {
        $client = $this->baseClient();
        $client->setRedirectUri(config('services.google.redirect_uri'));

        $token = $client->fetchAccessTokenWithAuthCode($code);

        if (empty($token['access_token'])) {
            throw new RuntimeException('No se pudo obtener el token de Google.');
        }

        GoogleCalendarToken::query()->delete();
        GoogleCalendarToken::create([
            'access_token' => Crypt::encryptString(json_encode($token)),
            'calendar_id' => 'primary',
            'connected_at' => now(),
        ]);
    }

    public function syncAppointment(Appointment $appointment): void
    {
        if (! $appointment->start_at || ! $appointment->end_at) {
            return;
        }

        $tokenRow = GoogleCalendarToken::first();
        if (! $tokenRow) {
            return;
        }

        $service = $this->calendarService($tokenRow);
        $calendarId = $tokenRow->calendar_id ?: 'primary';

        $event = new Event();
        $event->setSummary($this->summary($appointment));
        $event->setDescription($this->description($appointment));

        $start = new EventDateTime();
        $start->setDateTime($appointment->start_at->toRfc3339String());
        $start->setTimeZone(config('app.timezone'));

        $end = new EventDateTime();
        $end->setDateTime($appointment->end_at->toRfc3339String());
        $end->setTimeZone(config('app.timezone'));

        $event->setStart($start);
        $event->setEnd($end);

        if ($appointment->google_event_id) {
            $service->events->update($calendarId, $appointment->google_event_id, $event);

            return;
        }

        $created = $service->events->insert($calendarId, $event);
        $appointment->google_event_id = $created->getId();
        $appointment->saveQuietly();
    }

    public function deleteAppointment(Appointment $appointment): void
    {
        if (! $appointment->google_event_id) {
            return;
        }

        $tokenRow = GoogleCalendarToken::first();
        if ($tokenRow) {
            $service = $this->calendarService($tokenRow);
            $calendarId = $tokenRow->calendar_id ?: 'primary';

            try {
                $service->events->delete($calendarId, $appointment->google_event_id);
            } catch (\Throwable) {
                // El evento pudo haber sido borrado en Google; continuamos igual.
            }
        }

        $appointment->google_event_id = null;
        $appointment->saveQuietly();
    }

    private function calendarService(GoogleCalendarToken $tokenRow): CalendarService
    {
        $client = $this->baseClient();
        $token = json_decode(Crypt::decryptString($tokenRow->access_token), true);
        $client->setAccessToken($token);

        if ($client->isAccessTokenExpired()) {
            $refresh = $token['refresh_token'] ?? null;

            if (! $refresh) {
                throw new RuntimeException('El token de Google expiró y no tiene refresh_token.');
            }

            $refreshed = $client->fetchAccessTokenWithRefreshToken($refresh);
            $refreshed['refresh_token'] = $refreshed['refresh_token'] ?? $refresh;

            $tokenRow->update([
                'access_token' => Crypt::encryptString(json_encode($refreshed)),
            ]);

            $client->setAccessToken($refreshed);
        }

        return new CalendarService($client);
    }

    private function baseClient(): Client
    {
        $client = new Client();
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $client->setRedirectUri(config('services.google.redirect_uri'));

        return $client;
    }

    /**
     * PENDIENTE (PASO 28.4): sincronización ENTRANTE desde Google Calendar.
     *
     * Aún no implementado. El flujo será:
     *  1. Registrar un watch en el calendario (Calendar API push notifications)
     *     apuntando a POST /api/webhooks/google (ruta global, firma HMAC).
     *  2. Al recibir el push, consultar los eventos modificados y aplicarlos
     *     a las citas (crear/actualizar/borrar) usando google_event_id como
     *     llave, con dedupe para evitar bucles de ida y vuelta.
     */
    public function handleInboundChange(string $channelId, string $resourceId): void
    {
        // Sin implementar: queda documentado para el PASO 28.4.
    }

    private function summary(Appointment $appointment): string
    {
        $appointment->loadMissing(['patient', 'dentist']);
        $patient = $appointment->patient;
        $dentist = $appointment->dentist;

        return 'Cita: '
            . ($patient ? "{$patient->first_name} {$patient->last_name}" : 'Paciente')
            . ($dentist ? " · {$dentist->name}" : '');
    }

    private function description(Appointment $appointment): string
    {
        $appointment->loadMissing(['patient', 'dentist', 'branch']);
        $patient = $appointment->patient;
        $dentist = $appointment->dentist;
        $branch = $appointment->branch;

        return 'Paciente: ' . ($patient ? "{$patient->first_name} {$patient->last_name}" : '—') . "\n"
            . 'Doctor(a): ' . ($dentist?->name ?? 'Por asignar') . "\n"
            . 'Sucursal: ' . ($branch?->name ?? '—') . "\n"
            . "Estado: {$appointment->status}";
    }
}
