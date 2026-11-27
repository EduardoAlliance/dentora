<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Notification;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Notification\SendNotificationRequest;
use App\Http\Requests\Api\Notification\StoreInAppNotificationRequest;
use App\Http\Resources\NotificationLogResource;
use App\Http\Resources\NotificationResource;
use App\Models\Notification;
use App\Services\Clinic\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {
    }

    public function index(): AnonymousResourceCollection
    {
        return NotificationResource::collection(
            $this->notifications->inApp(
                'user',
                (string) auth()->id(),
                request()->only(['filter', 'per_page']),
            )
        );
    }

    public function store(StoreInAppNotificationRequest $request): NotificationResource
    {
        return new NotificationResource($this->notifications->push($request->validated()));
    }

    public function send(SendNotificationRequest $request): NotificationLogResource
    {
        return new NotificationLogResource($this->notifications->send($request->validated()));
    }

    public function logs(): AnonymousResourceCollection
    {
        return NotificationLogResource::collection(
            $this->notifications->logs(request()->only(['channel', 'status', 'recipient_type', 'from', 'to', 'per_page']))
        );
    }

    public function unreadCount(): JsonResponse
    {
        return response()->json([
            'data' => $this->notifications->unreadCount('user', (string) auth()->id()),
        ]);
    }

    public function markRead(Notification $notification): JsonResponse
    {
        $this->notifications->markRead($notification, (string) auth()->id());

        return response()->json([
            'message' => 'Notificación marcada como leída.',
        ]);
    }

    public function readAll(): JsonResponse
    {
        $updated = $this->notifications->readAll('user', (string) auth()->id());

        return response()->json([
            'message' => "{$updated} notificación(es) marcadas como leídas.",
        ]);
    }

    public function destroy(Notification $notification): JsonResponse
    {
        $this->notifications->destroy($notification, (string) auth()->id());

        return response()->json([
            'message' => 'Notificación eliminada.',
        ]);
    }
}