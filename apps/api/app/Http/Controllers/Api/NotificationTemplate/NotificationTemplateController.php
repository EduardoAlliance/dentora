<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\NotificationTemplate;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\NotificationTemplate\StoreNotificationTemplateRequest;
use App\Http\Requests\Api\NotificationTemplate\UpdateNotificationTemplateRequest;
use App\Http\Resources\NotificationTemplateResource;
use App\Models\NotificationTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NotificationTemplateController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return NotificationTemplateResource::collection(
            NotificationTemplate::query()
                ->when(request()->query('channel'), fn ($q, $v) => $q->where('channel', $v))
                ->when(isset(request()->query()['is_active']), fn ($q) => $q->where('is_active', (bool) request()->query('is_active')))
                ->orderBy('name')
                ->get()
        );
    }

    public function store(StoreNotificationTemplateRequest $request): NotificationTemplateResource
    {
        return new NotificationTemplateResource(NotificationTemplate::create($request->validated()));
    }

    public function update(
        UpdateNotificationTemplateRequest $request,
        NotificationTemplate $template,
    ): NotificationTemplateResource {
        $template->update($request->validated());

        return new NotificationTemplateResource($template->fresh());
    }

    public function destroy(NotificationTemplate $template): JsonResponse
    {
        $template->delete();

        return response()->json([
            'message' => 'Plantilla eliminada.',
        ]);
    }
}