<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\Appointment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppointmentConfirmationController
{
    public function __invoke(Request $request, string $token): JsonResponse
    {
        $appointment = Appointment::query()
            ->where('confirmation_token', $token)
            ->first();

        if (! $appointment) {
            return $this->respond($request, false, 'Enlace de confirmación inválido o expirado.', 404);
        }

        $alreadyConfirmed = $appointment->status === Appointment::STATUS_CONFIRMED;

        if (in_array($appointment->status, [Appointment::STATUS_SCHEDULED, Appointment::STATUS_CONFIRMED], true)) {
            $appointment->status = Appointment::STATUS_CONFIRMED;
            $appointment->confirmed_at = $appointment->confirmed_at ?? now();
            $appointment->save();
        }

        $when = $appointment->start_at?->format('d/m/Y H:i') ?? '';
        $message = $alreadyConfirmed
            ? "Tu cita para el {$when} ya estaba confirmada. ¡Te esperamos!"
            : "Cita confirmada para el {$when}. ¡Te esperamos!";

        return $this->respond($request, true, $message, 200, $appointment);
    }

    private function respond(
        Request $request,
        bool $ok,
        string $message,
        int $status,
        ?Appointment $appointment = null,
    ): JsonResponse {
        if (! $request->expectsJson() && str_contains($request->header('Accept', ''), 'text/html')) {
            return response()->view('appointments.confirm', [
                'ok' => $ok,
                'message' => $message,
                'appointment' => $appointment,
            ], $status);
        }

        return response()->json([
            'ok' => $ok,
            'message' => $message,
            'appointment' => $appointment ? [
                'start_at' => $appointment->start_at,
                'status' => $appointment->status,
            ] : null,
        ], $status);
    }
}
