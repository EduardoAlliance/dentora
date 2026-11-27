<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Conversation;

use App\Http\Resources\ConversationResource;
use App\Models\Conversation;
use App\Services\Messaging\ConversationEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConversationController
{
    public function index(Request $request): JsonResponse
    {
        $query = Conversation::query()
            ->with(['patient:id,first_name,last_name'])
            ->withCount(['messages' => fn ($q) => $q->where('direction', 'inbound')])
            ->orderByDesc('last_message_at');

        if ($request->filled('state')) {
            $query->where('state', $request->string('state'));
        }

        $conversations = $query->paginate($request->integer('per_page', 25));

        return response()->json(ConversationResource::collection($conversations)->response()->getData(true));
    }

    public function show(Conversation $conversation): JsonResponse
    {
        $conversation->load(['patient:id,first_name,last_name', 'messages']);

        return response()->json(new ConversationResource($conversation));
    }

    public function send(Request $request, Conversation $conversation): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:4096'],
        ]);

        /** @var ConversationEngine $engine */
        $engine = app(ConversationEngine::class);
        $engine->send($conversation, $data['body']);

        $conversation->load(['patient:id,first_name,last_name', 'messages']);

        return response()->json(new ConversationResource($conversation));
    }

    public function update(Request $request, Conversation $conversation): JsonResponse
    {
        $data = $request->validate([
            'state' => ['sometimes', 'in:bot,human,archived'],
            'assignee_id' => ['sometimes', 'nullable', 'exists:users,id'],
        ]);

        $conversation->update($data);
        $conversation->load(['patient:id,first_name,last_name', 'messages']);

        return response()->json(new ConversationResource($conversation));
    }
}
