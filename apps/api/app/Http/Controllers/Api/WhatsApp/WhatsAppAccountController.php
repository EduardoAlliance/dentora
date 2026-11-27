<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\WhatsApp;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\WhatsApp\UpsertWhatsAppAccountRequest;
use App\Http\Resources\WhatsAppAccountResource;
use App\Models\WhatsAppAccount;
use Illuminate\Http\JsonResponse;

class WhatsAppAccountController extends Controller
{
    public function index(): JsonResponse
    {
        $accounts = WhatsAppAccount::query()
            ->forTenant(tenant()->id)
            ->orderBy('created_at')
            ->get();

        return response()->json([
            'data' => WhatsAppAccountResource::collection($accounts),
        ]);       
    }

    public function store(UpsertWhatsAppAccountRequest $request): JsonResponse
    {
        $account = WhatsAppAccount::create([
            'tenant_id' => tenant()->id,
            ...$request->validated(),
            'status' => WhatsAppAccount::STATUS_DISCONNECTED,
        ]);

        return response()->json([
            'data' => new WhatsAppAccountResource($account),
        ], 201);
    }

    public function update(UpsertWhatsAppAccountRequest $request, WhatsAppAccount $whatsappAccount): JsonResponse
    {
        $whatsappAccount->update($request->validated());

        return response()->json([
            'data' => new WhatsAppAccountResource($whatsappAccount),
        ]);
    }

    public function destroy(WhatsAppAccount $whatsappAccount): JsonResponse
    {
        $whatsappAccount->delete();

        return response()->json(['message' => 'Cuenta eliminada.']);
    }

}
