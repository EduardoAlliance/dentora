<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Webhook;

use App\Http\Controllers\Controller;
use App\Services\Saas\MercadoPagoService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class MercadoPagoWebhookController extends Controller
{
    public function __construct(
    ) {
    }

    /**
     * Handle MercadoPago webhook notifications.
     * 
     * POST /webhook/mercadopago
     * 
     * This endpoint is PUBLIC (no auth, no tenancy) because MercadoPago
     * calls it directly. The webhook payload contains the payment info
     * and we find the SaasPayment by external_reference or mp_preference_id.
     */
    public function handle(Request $request): JsonResponse
    {
        if (config('saas_billing.payment_gateway') !== 'mercadopago') {
            return response()->json([
                'ok' => false,
                'message' => 'MercadoPago está deshabilitado en este entorno.',
            ], 404);
        }

        $payload = $request->all();
        
        Log::info('MercadoPago webhook received', [
            'topic' => $payload['topic'] ?? $payload['type'] ?? null,
            'resource_id' => $payload['data']['id'] ?? null,
            'action' => $payload['action'] ?? null,
        ]);

        // Process the webhook
        $success = app(MercadoPagoService::class)->processWebhook($payload);

        // Always return 200 to MercadoPago to avoid retries
        return response()->json(['ok' => true, 'processed' => $success], 200);
    }
}