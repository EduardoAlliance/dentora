<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\GoogleCalendar;

use App\Http\Controllers\Controller;
use App\Models\GoogleCalendarToken;
use App\Services\Calendar\GoogleCalendarService;
use Illuminate\Http\JsonResponse;

class GoogleCalendarController extends Controller
{
    public function __construct(
        private readonly GoogleCalendarService $calendar,
    ) {
    }

    public function status(): JsonResponse
    {
        $connected = GoogleCalendarToken::exists();

        return response()->json([
            'data' => [
                'connected' => $connected,
                'calendar_id' => $connected ? GoogleCalendarToken::first()->calendar_id : null,
                'connected_at' => $connected ? GoogleCalendarToken::first()->connected_at?->toISOString() : null,
            ],
        ]);
    }

    public function auth(): JsonResponse
    {
        return response()->json([
            'data' => [
                'url' => $this->calendar->authUrl(),
            ],
        ]);
    }

    public function callback(): JsonResponse
    {
        abort_unless(tenant()?->isActive(), 403);
        $state = (string) request()->query('state');

        // La tenancy ya fue inicializada por InitializeTenancy a partir del `state`.
        if (! tenancy()->initialized || (string) tenancy()->tenant?->id !== $state) {
            abort(403, 'Estado de OAuth inválido.');
        }

        $code = (string) request()->query('code');

        if (! $code) {
            abort(400, 'Falta el código de autorización de Google.');
        }

        $this->calendar->connect($code);

        return redirect()->away(
            config('services.google.frontend_url') . '/settings?google=connected',
        );
    }

    public function disconnect(): JsonResponse
    {
        GoogleCalendarToken::query()->delete();

        return response()->json([
            'message' => 'Google Calendar desconectado.',
        ]);
    }
}
