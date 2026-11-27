<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SaasBilling;

use App\Http\Controllers\Controller;
use App\Http\Resources\SaasBillingResource;
use App\Models\SaasPayment;
use App\Services\Saas\BillingService;
use App\Services\Saas\MercadoPagoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

class SaasBillingController extends Controller
{
    public function __construct(
        private readonly BillingService $billingService,
    ) {
    }

    public function index(): JsonResource|JsonResponse
    {
        // Get current tenant from tenancy
        $tenant = tenant();
        if (!$tenant) {
            return response()->json([
                'message' => 'Tenant no encontrado',
            ], 404);
        }

        $data = $this->billingService->getTenantBillingData($tenant->id);

        return new SaasBillingResource($data);
    }

    public function redirect(string $paymentKey): JsonResponse
    {
        if (config('saas_billing.payment_gateway') !== 'mercadopago') {
            return response()->json([
                'message' => 'Los pagos se registran manualmente por el administrador.',
            ], 422);
        }

        $tenant = tenant();
        
        if (!$tenant) {
            return response()->json([
                'message' => 'Tenant no encontrado',
            ], 404);
        }

        // The preference does not exist until the first checkout request creates it.
        $payment = SaasPayment::where('tenant_id', $tenant->id)
            ->where(function ($query) use ($paymentKey) {
                $query->where('id', $paymentKey)
                    ->orWhere('uuid', $paymentKey)
                    ->orWhere('mp_preference_id', $paymentKey);
            })
            ->first();

        if (!$payment) {
            return response()->json([
                'message' => 'Pago no encontrado',
            ], 404);
        }

        // Create checkout URL if not exists
        $mercadoPagoService = app(MercadoPagoService::class);
        if (!$payment->mp_preference_id) {
            $checkoutUrl = $mercadoPagoService->createCheckoutOrder($payment);
        } else {
            // Get existing preference
            $response = $mercadoPagoService->getCheckoutPreference($payment->mp_preference_id);
            if ($response->failed()) {
                return response()->json([
                    'message' => 'Error al obtener preferencia de MercadoPago',
                ], 500);
            }
            $checkoutUrl = $response->json()['init_point'] ?? $response->json()['sandbox_init_point'];
        }

        if (!$checkoutUrl) {
            return response()->json([
                'message' => 'No se pudo generar URL de pago',
            ], 500);
        }

        return response()->json([
            'checkout_url' => $checkoutUrl,
        ]);
    }
}