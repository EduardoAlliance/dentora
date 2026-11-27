<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Notification;
use Illuminate\Broadcasting\InteractsWithBroadcasting;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

class NotificationCreated implements ShouldBroadcastNow
{
    use InteractsWithBroadcasting, SerializesModels;

    public function __construct(public Notification $notification)
    {
    }

    /**
     * Nombre limpio para el cliente (Echo escucha "NotificationCreated").
     * Sin esto Laravel emitiría "App\Events\NotificationCreated".
     */
    public function broadcastAs(): string
    {
        return 'NotificationCreated';
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("App.Models.User.{$this->notification->recipient_id}"),
        ];
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->notification->id,
            'type' => $this->notification->type,
            'level' => $this->notification->level ?? 'info',
            'title' => $this->notification->title,
            'body' => $this->notification->body,
            'data' => $this->notification->data,
            'created_at' => $this->notification->created_at?->toISOString(),
        ];
    }
}
