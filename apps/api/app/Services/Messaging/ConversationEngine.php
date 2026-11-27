<?php

declare(strict_types=1);

namespace App\Services\Messaging;

use App\Contracts\Messaging\MessagingMessage;
use App\Models\Appointment;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\Patient;
use App\Models\User;
use App\Services\Clinic\AppointmentService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class ConversationEngine
{
    public function __construct(
        private readonly AppointmentService $appointments,
        private readonly MessagingManager $manager,
        private readonly WhatsAppAccountResolver $resolver,
    ) {
    }

    public function handle(Conversation $conversation, string $inboundBody): void
    {
        $text = $this->normalize($inboundBody);
        $context = $conversation->context ?? [];

        try {
            if (($context['flow'] ?? null) === 'booking') {
                $this->continueBooking($conversation, $text, $context);

                return;
            }

            $intent = $this->detectIntent($text);

            match ($intent) {
                'book' => $this->startBooking($conversation, $context),
                'cancel' => $this->handleCancel($conversation),
                'location' => $this->send($conversation, $this->clinicAddress()),
                'hours' => $this->send($conversation, "Nuestro horario de atención es de lunes a sábado, 9:00 a 18:00. ¿Deseas agendar una cita? Responde AGENDAR."),
                'price' => $this->send($conversation, "Los precios dependen del tratamiento. ¿Quieres que un recepcionista te cotice? Responde RECEPCIÓN."),
                'human' => $this->handleHuman($conversation),
                default => $this->send($conversation, "Hola, soy el asistente virtual del consultorio. Puedo ayudarte a agendar, cancelar o reagendar citas. ¿En qué te apoyo? (responde AGENDAR, CANCELAR, UBICACIÓN o RECEPCIÓN)"),
            };
        } catch (\Throwable $e) {
            Log::error('ConversationEngine error', ['error' => $e->getMessage()]);
            $this->send($conversation, "Ocurrió un error procesando tu mensaje. Un recepcionista te contactará pronto.");
        }
    }

    private function startBooking(Conversation $conversation, array $context): void
    {
        if (empty($conversation->patient_id) && empty($context['data']['name'] ?? null)) {
            $context['flow'] = 'booking';
            $context['step'] = 'ask_name';
            $conversation->context = $context;
            $conversation->save();
            $this->send($conversation, "Con gusto agendamos tu cita. ¿Podrías indicarme tu nombre completo?");

            return;
        }

        $context['flow'] = 'booking';
        $context['step'] = 'ask_date';
        $conversation->context = $context;
        $conversation->save();
        $this->offerDates($conversation, $context);
    }

    private function continueBooking(Conversation $conversation, string $text, array $context): void
    {
        $step = $context['step'] ?? 'ask_name';

        if ($step === 'ask_name') {
            $context['data']['name'] = trim($text);
            $context['step'] = 'ask_date';
            $conversation->context = $context;
            $conversation->save();
            $this->offerDates($conversation, $context);

            return;
        }

        if ($step === 'ask_date') {
            $date = $this->parseDateOption($text, $context['options'] ?? []);
            if (! $date) {
                $this->send($conversation, "No entendí la fecha. Elige una de las opciones enviando el número.");

                return;
            }
            $context['data']['date'] = $date;
            $context['step'] = 'ask_slot';
            $conversation->context = $context;
            $conversation->save();
            $this->offerSlots($conversation, $context);

            return;
        }

        if ($step === 'ask_slot') {
            $slot = $this->parseSlotOption($text, $context['options'] ?? []);
            if (! $slot) {
                $this->send($conversation, "No entendí el horario. Elige una de las opciones enviando el número.");

                return;
            }
            $context['data']['slot'] = $slot;
            $context['step'] = 'ask_confirm';
            $conversation->context = $context;
            $conversation->save();
            $this->send(
                $conversation,
                "Confirmamos: cita el {$slot} para {$context['data']['name']}. Responde SÍ para confirmar o NO para cancelar.",
            );

            return;
        }

        if ($step === 'ask_confirm') {
            if (str_contains($text, 'si') || str_contains($text, 'sí') || $text === 's') {
                $this->createBooking($conversation, $context);
            } else {
                $conversation->context = ['flow' => null];
                $conversation->save();
                $this->send($conversation, "Cita no agendada. Cuando quieras, responde AGENDAR.");
            }
        }
    }

    private function offerDates(Conversation $conversation, array &$context): void
    {
        $dentist = $this->defaultDentist();
        if (! $dentist) {
            $this->send($conversation, "Por el momento no hay dentistas disponibles para agendar. Te contactará recepción.");

            return;
        }

        $options = [];
        $lines = [];
        $candidate = Carbon::today();
        $count = 0;
        while ($count < 3) {
            $candidate = $candidate->copy()->addDay();
            if ($candidate->isSunday()) {
                continue;
            }
            $dayStart = $candidate->copy()->setTime(9, 0);
            $dayEnd = $candidate->copy()->setTime(18, 0);
            $free = $this->appointments->availability($dentist->id, $dayStart, $dayEnd, 0, 30);
            if (! empty($free)) {
                $count++;
                $options[] = $candidate->toDateString();
                $lines[] = "{$count}) {$candidate->format('d/m/Y')}";
            }
        }

        $context['options'] = $options;
        $conversation->context = $context;
        $conversation->save();

        $this->send($conversation, "Estas son las próximas fechas con disponibilidad:\n".implode("\n", $lines)."\nResponde con el número de tu elección.");
    }

    private function offerSlots(Conversation $conversation, array &$context): void
    {
        $dentist = $this->defaultDentist();
        $date = Carbon::parse($context['data']['date'])->setTime(9, 0);
        $dayEnd = $date->copy()->setTime(18, 0);
        $free = $this->appointments->availability($dentist->id, $date, $dayEnd, 0, 30);

        $options = [];
        $lines = [];
        $count = 0;
        foreach ($free as $interval) {
            if ($count >= 5) {
                break;
            }
            $start = Carbon::parse($interval['start']);
            $options[] = $start->format('H:i');
            $lines[] = ($count + 1).") {$start->format('H:i')}";
            $count++;
        }

        $context['options'] = $options;
        $conversation->context = $context;
        $conversation->save();

        if ($count === 0) {
            $this->send($conversation, "Ese día ya no tiene horarios libres. Responde AGENDAR para intentar otra fecha.");

            return;
        }

        $this->send($conversation, "Horarios disponibles:\n".implode("\n", $lines)."\nResponde con el número de tu elección.");
    }

    private function createBooking(Conversation $conversation, array $context): void
    {
        $dentist = $this->defaultDentist();
        if (! $dentist) {
            $this->send($conversation, "No fue posible agendar. Te contactará recepción.");

            return;
        }

        $date = Carbon::parse($context['data']['date']);
        [$hour, $minute] = explode(':', $context['data']['slot']);
        $start = $date->copy()->setTime((int) $hour, (int) $minute);
        $end = $start->copy()->addMinutes(30);

        $patient = $conversation->patient;
        if (! $patient) {
            $patient = Patient::create([
                'first_name' => $context['data']['name'] ?? 'Paciente',
                'last_name' => '',
                'phone' => $conversation->contact_phone,
            ]);
            $conversation->patient_id = $patient->id;
        }

        $appointment = $this->appointments->store([
            'patient_id' => $patient->id,
            'dentist_id' => $dentist->id,
            'branch_id' => $dentist->branch_id,
            'appointment_type' => 'Control',
            'start_at' => $start->toDateTimeString(),
            'end_at' => $end->toDateTimeString(),
            'status' => Appointment::STATUS_SCHEDULED,
            'notes' => 'Agendada por WhatsApp (bot).',
        ]);

        $conversation->context = ['flow' => null];
        $conversation->patient_id = $patient->id;
        $conversation->save();

        $this->send(
            $conversation,
            "¡Cita confirmada! {$start->format('d/m/Y H:i')} con {$dentist->name}. Te enviaremos un recordatorio. Responde RECEPCIÓN si necesitas algo más.",
        );
    }

    private function handleCancel(Conversation $conversation): void
    {
        if (! $conversation->patient_id) {
            $this->send($conversation, "No encuentro citas asociadas a este número. Si deseas cancelar, confirma tus datos con RECEPCIÓN.");

            return;
        }

        $upcoming = Appointment::query()
            ->where('patient_id', $conversation->patient_id)
            ->whereIn('status', [Appointment::STATUS_SCHEDULED, Appointment::STATUS_CONFIRMED])
            ->where('start_at', '>', now())
            ->orderBy('start_at')
            ->get();

        if ($upcoming->isEmpty()) {
            $this->send($conversation, "No tienes citas futuras para cancelar.");

            return;
        }

        foreach ($upcoming as $appointment) {
            $this->appointments->changeStatus($appointment, Appointment::STATUS_CANCELLED, 'Cancelado por WhatsApp');
        }

        $this->send($conversation, "Cancelamos ".($upcoming->count() === 1 ? 'tu cita' : 'tus citas').". Sentimos que no puedas asistir. Responde AGENDAR para reprogramar.");
    }

    private function handleHuman(Conversation $conversation): void
    {
        $conversation->state = Conversation::STATE_HUMAN;
        $conversation->context = ['flow' => null];
        $conversation->save();

        $this->send($conversation, "Te conecto con recepción. Un miembro del equipo te responderá pronto.");
    }

    public function send(Conversation $conversation, string $body): void
    {
        $message = ConversationMessage::create([
            'conversation_id' => $conversation->id,
            'direction' => 'outbound',
            'body' => $body,
            'status' => ConversationMessage::STATUS_SIMULATED,
        ]);

        $account = $this->resolver->resolveForPatient($conversation->patient_id);
        $token = $account && ! empty($account->access_token)
            ? $account->access_token
            : config('services.meta.access_token');
        if ($account && $account->isConnected() && ! empty($token)) {
            $driver = new MetaCloudWhatsAppDriver($token, $account->phone_number_id);
            $result = $driver->send(new MessagingMessage(
                to: $conversation->contact_phone,
                channel: 'whatsapp',
                body: $body,
            ));
            $message->update([
                'status' => $result->ok ? ConversationMessage::STATUS_SENT : ConversationMessage::STATUS_FAILED,
                'external_message_id' => $result->providerMessageId,
            ]);
        }

        $conversation->last_message_at = now();
        $conversation->save();
    }

    private function detectIntent(string $text): string
    {
        if (str_contains($text, 'cancel')) {
            return 'cancel';
        }
        if (str_contains($text, 'reagendar') || (str_contains($text, 'cambiar') && str_contains($text, 'cita'))) {
            return 'reschedule';
        }
        if (str_contains($text, 'ubic') || str_contains($text, 'direcc') || str_contains($text, 'donde')) {
            return 'location';
        }
        if (str_contains($text, 'horari') || str_contains($text, 'abierto') || str_contains($text, 'hora')) {
            return 'hours';
        }
        if (str_contains($text, 'precio') || str_contains($text, 'cuanto') || str_contains($text, 'costo') || str_contains($text, 'cobra')) {
            return 'price';
        }
        if (str_contains($text, 'human') || str_contains($text, 'recepcion') || str_contains($text, 'agente') || str_contains($text, 'persona')) {
            return 'human';
        }
        if (str_contains($text, 'agendar') || str_contains($text, 'cita') || str_contains($text, 'reservar')) {
            return 'book';
        }

        return 'unknown';
    }

    private function parseDateOption(string $text, array $options): ?string
    {
        if (preg_match('/\d+/', $text, $m)) {
            $index = (int) $m[0] - 1;
            if (isset($options[$index])) {
                return $options[$index];
            }
        }

        return null;
    }

    private function parseSlotOption(string $text, array $options): ?string
    {
        if (preg_match('/\d+/', $text, $m)) {
            $index = (int) $m[0] - 1;
            if (isset($options[$index])) {
                return $options[$index];
            }
        }

        return null;
    }

    private function defaultDentist(): ?User
    {
        return User::query()->where('role', 'dentist')->first();
    }

    private function clinicAddress(): string
    {
        $settings = \App\Models\ClinicSetting::current();
        $parts = array_filter([
            $settings->address,
            $settings->city,
            $settings->state,
        ]);

        return $parts !== [] ? 'Nos encontramos en: '.implode(', ', $parts).'.' : 'Consulta nuestra ubicación en el mapa de la clínica.';
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower($value);
        $value = iconv('UTF-8', 'ASCII//TRANSLIT', $value) ?: $value;

        return trim($value);
    }
}
