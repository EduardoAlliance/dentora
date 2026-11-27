<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\WhatsApp;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\WhatsApp\ExchangeWhatsAppOauthRequest;
use App\Http\Resources\WhatsAppAccountResource;
use App\Models\WhatsAppAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

class MetaOnboardingController extends Controller
{
    /**
     * Embedded Signup exchange: the clinic's browser obtained a short-lived `code`
     * from Meta's JS SDK. We trade it for a (long-lived) access token and persist it
     * on the tenant's WhatsAppAccount so the driver sends from the clinic's own number.
     */
    public function exchange(ExchangeWhatsAppOauthRequest $request): JsonResponse
    {
        $appId = Config::get('services.meta.app_id');
        $appSecret = Config::get('services.meta.app_secret');
        $redirectUri = Config::get('services.meta.redirect_uri');

        if (empty($appId) || empty($appSecret) || empty($redirectUri)) {
            return response()->json([
                'message' => 'Faltan META_CLOUD_APP_ID / APP_SECRET / REDIRECT_URI en el servidor.',
            ], 422);
        }

        $tokenResponse = Http::post('https://graph.facebook.com/oauth/access_token', [
            'client_id' => $appId,
            'client_secret' => $appSecret,
            'redirect_uri' => $redirectUri,
            'code' => $request->input('code'),
        ]);

        if (! $tokenResponse->successful() || empty($tokenResponse->json('access_token'))) {
            return response()->json([
                'message' => 'No se pudo intercambiar el código de Meta.',
                'meta' => $tokenResponse->json(),
            ], 422);
        }

        $accessToken = $tokenResponse->json('access_token');
        $phoneNumberId = $request->input('phone_number_id');
        $wabaId = $request->input('waba_id');

        $account = WhatsAppAccount::query()
            ->forTenant(tenant()->id)
            ->where('phone_number_id', $phoneNumberId)
            ->first();

        if (! $account) {
            $account = WhatsAppAccount::create([
                'tenant_id' => tenant()->id,
                'phone_number' => $request->input('phone_number'),
                'phone_number_id' => $phoneNumberId,
                'display_name' => $request->input('display_name'),
                'branch_id' => $request->input('branch_id'),
            ]);
        }

        $account->update([
            'access_token' => $accessToken,
            'waba_id' => $wabaId ?? $account->waba_id,
            'status' => WhatsAppAccount::STATUS_CONNECTED,
            'last_error' => null,
        ]);

        return response()->json([
            'data' => new WhatsAppAccountResource($account),
        ], 200);
    }
}
