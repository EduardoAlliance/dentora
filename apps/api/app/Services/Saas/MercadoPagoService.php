<?php

declare(strict_types=1);

namespace App\Services\Saas;

use App\Models\SaasPayment;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MercadoPagoService
{
    private string $accessToken;
    private string $publicKey;
    private string $webhookSecret;
    private bool $sandbox;
    private string $baseUrl;

    public function __construct()
    {
        $this->accessToken = config('services.mercadopago.access_token') ?? '';
        $this->publicKey = config('services.mercadopago.public_key') ?? '';
        $this->webhookSecret = config('services.mercadopago.webhook_secret') ?? '';
        $this->sandbox = config('services.mercadopago.sandbox', true);
        
        $this->baseUrl = $this->sandbox 
            ? 'https://api.mercadopago.com' 
            : 'https://api.mercadopago.com';
    }

    /**
     * Create a checkout preference for a SaaS payment.
     * Returns the checkout URL (init_point).
     */
    public function createCheckoutOrder(SaasPayment $payment): string
    {
        $tenant = $payment->tenant;
        $packageConfig = $tenant->package_config;

        $preferenceData = [
            'items' => [
                [
                    'id' => $payment->uuid,
                    'title' => "Suscripción SGD - Plan {$packageConfig['name']}",
                    'description' => "Período: {$payment->billing_period_start->format('d/m/Y')} - {$payment->billing_period_end->format('d/m/Y')}",
                    'quantity' => 1,
                    'currency_id' => 'MXN',
                    'unit_price' => (float) $payment->amount,
                ],
            ],
            'payer' => [
                'email' => $tenant->data['admin_email'] ?? 'cliente@ejemplo.com',
            ],
            'back_urls' => [
                'success' => config('app.url') . '/billing/success?payment=' . $payment->uuid,
                'failure' => config('app.url') . '/billing/failure?payment=' . $payment->uuid,
                'pending' => config('app.url') . '/billing/pending?payment=' . $payment->uuid,
            ],
            'auto_return' => 'approved',
            'external_reference' => $payment->uuid,
            'notification_url' => config('app.url') . '/api/webhook/mercadopago',
            'metadata' => [
                'tenant_id' => $tenant->id,
                'payment_id' => $payment->id,
                'type' => 'saas_subscription',
            ],
        ];

        $response = $this->post('/checkout/preferences', $preferenceData);

        if ($response->failed()) {
            Log::error('MercadoPago create preference failed', [
                'payment_id' => $payment->id,
                'status' => $response->status(),
                'body' => $response->json(),
            ]);
            throw new \RuntimeException('Error al crear preferencia de pago en MercadoPago');
        }

        $data = $response->json();
        
        // Update payment with MercadoPago preference ID
        $payment->update([
            'mp_preference_id' => $data['id'],
            'payment_method' => 'mercadopago',
        ]);

        return $data['init_point'] ?? $data['sandbox_init_point'];
    }

    /**
     * Process MercadoPago webhook notification.
     */
    public function processWebhook(array $webhookData): bool
    {
        if (! $this->verifySignature($webhookData)) {
            Log::warning('MercadoPago webhook signature verification failed');
            return false;
        }

        $topic = $webhookData['topic'] ?? $webhookData['type'] ?? null;
        $resourceId = $webhookData['data']['id'] ?? null;

        if (!$topic || !$resourceId) {
            Log::warning('MercadoPago webhook missing topic or resource', ['data' => $webhookData]);
            return false;
        }

        // We only care about payment notifications
        if ($topic === 'payment') {
            return $this->handlePaymentNotification($resourceId);
        }

        return true; // Acknowledge other topics
    }

    /**
     * Handle payment status update from MercadoPago.
     */
    private function handlePaymentNotification(string $mpPaymentId): bool
    {
        $paymentInfo = $this->getPayment($mpPaymentId);
        
        if (!$paymentInfo) {
            return false;
        }

        $externalReference = $paymentInfo['external_reference'] ?? null;
        $status = $paymentInfo['status'] ?? null;
        $paymentMethodId = $paymentInfo['payment_method_id'] ?? null;

        if (!$externalReference) {
            Log::warning('MercadoPago payment missing external_reference', ['mp_payment_id' => $mpPaymentId]);
            return false;
        }

        // Find our payment by MercadoPago preference ID or external reference
        $payment = SaasPayment::where('mp_preference_id', $paymentInfo['preference_id'] ?? '')
            ->orWhere('uuid', $externalReference)
            ->first();

        if (!$payment) {
            Log::warning('SaaS payment not found for MercadoPago payment', [
                'mp_payment_id' => $mpPaymentId,
                'external_reference' => $externalReference,
            ]);
            return false;
        }

        // Update payment based on MercadoPago status
        return match ($status) {
            'approved' => $this->handlePaymentApproved($payment, $mpPaymentId, $paymentMethodId),
            'rejected' => $this->handlePaymentFailed($payment, $mpPaymentId, 'Rechazado por MercadoPago'),
            'pending', 'in_process' => $this->handlePaymentPending($payment, $mpPaymentId),
            default => false,
        };
    }

    private function handlePaymentApproved(SaasPayment $payment, string $mpPaymentId, ?string $paymentMethodId): bool
    {
        $payment->update([
            'status' => SaasPayment::STATUS_PAID,
            'paid_at' => now(),
            'mp_payment_id' => $mpPaymentId,
            'payment_method' => $paymentMethodId ?? 'mercadopago',
        ]);

        // Reactivate tenant if it was inactive
        $this->syncTenantAccessStatus($payment->tenant_id);

        Log::info('MercadoPago payment approved', [
            'saas_payment_id' => $payment->id,
            'mp_payment_id' => $mpPaymentId,
            'tenant_id' => $payment->tenant_id,
        ]);

        return true;
    }

    private function handlePaymentFailed(SaasPayment $payment, string $mpPaymentId, string $reason): bool
    {
        $payment->update([
            'status' => SaasPayment::STATUS_FAILED,
            'mp_payment_id' => $mpPaymentId,
            'notes' => ($payment->notes ? $payment->notes . "\n" : '') . "Falló: {$reason}",
        ]);

        Log::info('MercadoPago payment failed', [
            'saas_payment_id' => $payment->id,
            'mp_payment_id' => $mpPaymentId,
            'reason' => $reason,
        ]);

        return true;
    }

    private function handlePaymentPending(SaasPayment $payment, string $mpPaymentId): bool
    {
        $payment->update([
            'mp_payment_id' => $mpPaymentId,
            'notes' => ($payment->notes ? $payment->notes . "\n" : '') . 'Pago pendiente en MercadoPago',
        ]);

        return true;
    }

    /**
     * Sync tenant access status based on payment status.
     */
    public function syncTenantAccessStatus(string $tenantId): void
    {
        app(BillingService::class)->reactivateSettledTenant($tenantId);
    }

    /**
     * Get payment details from MercadoPago API.
     */
    public function getPayment(string $mpPaymentId): ?array
    {
        $response = $this->get("/v1/payments/{$mpPaymentId}");

        if ($response->failed()) {
            Log::error('MercadoPago get payment failed', [
                'mp_payment_id' => $mpPaymentId,
                'status' => $response->status(),
            ]);
            return null;
        }

        return $response->json();
    }

    /**
     * Create a test preference for $10 MXN.
     */
    public function createTestPreference(): string
    {
        $preferenceData = [
            'items' => [
                [
                    'id' => 'test-' . Str::random(8),
                    'title' => 'Test SGD SaaS',
                    'quantity' => 1,
                    'currency_id' => 'MXN',
                    'unit_price' => 10.00,
                ],
            ],
            'back_urls' => [
                'success' => config('app.url') . '/billing/test-success',
                'failure' => config('app.url') . '/billing/test-failure',
                'pending' => config('app.url') . '/billing/test-pending',
            ],
            'auto_return' => 'approved',
            'external_reference' => 'test-' . Str::random(8),
        ];

        $response = $this->post('/checkout/preferences', $preferenceData);

        if ($response->failed()) {
            throw new \RuntimeException('Error al crear preferencia de prueba');
        }

        return $response->json()['sandbox_init_point'] ?? $response->json()['init_point'];
    }

    /**
     * Verify webhook signature (MercadoPago uses x-signature header).
     */
    public function verifySignature(array $webhookData): bool
    {
        // MercadoPago sends x-signature header with the signature
        // The verification depends on the webhook setup
        // For now, we'll implement basic verification
        
        $requestSignature = request()->header('x-signature');
        if (!$requestSignature) {
            return false;
        }

        // Parse signature: ts=timestamp,v1=signature
        $parts = explode(',', $requestSignature);
        $signatureData = [];
        foreach ($parts as $part) {
            [$key, $value] = explode('=', $part, 2);
            $signatureData[$key] = $value;
        }

        $timestamp = $signatureData['ts'] ?? null;
        $signature = $signatureData['v1'] ?? null;

        if (!$timestamp || !$signature) {
            return false;
        }

        // Check timestamp is recent (within 5 minutes)
        if (abs(time() - (int)$timestamp) > 300) {
            return false;
        }

        // Build manifest to verify
        $dataId = $webhookData['data']['id'] ?? '';
        $requestId = $webhookData['id'] ?? '';
        $manifest = "id:{$dataId};request-id:{$requestId};ts:{$timestamp};";
        
        $expectedSignature = hash_hmac('sha256', $manifest, $this->webhookSecret);

        return hash_equals($expectedSignature, $signature);
    }

    public function getCheckoutPreference(string $preferenceId): Response
    {
        return $this->get("/checkout/preferences/{$preferenceId}");
    }

    private function get(string $endpoint): Response
    {
        return Http::withToken($this->accessToken)
            ->timeout(30)
            ->get($this->baseUrl . $endpoint);
    }

    private function post(string $endpoint, array $data): Response
    {
        return Http::withToken($this->accessToken)
            ->timeout(30)
            ->post($this->baseUrl . $endpoint, $data);
    }
}
