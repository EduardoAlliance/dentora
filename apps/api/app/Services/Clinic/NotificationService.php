<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Contracts\Messaging\MessagingMessage;
use App\Events\NotificationCreated;
use App\Models\Notification;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\Patient;
use App\Models\User;
use App\Services\Messaging\MessagingManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Throwable;

class NotificationService
{
    public function inApp(string $recipientType, string $recipientId, array $filters): LengthAwarePaginator
    {
        return Notification::query()
            ->where('recipient_type', $recipientType)
            ->where('recipient_id', $recipientId)
            ->when(($filters['filter'] ?? null) === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->orderByDesc('created_at')
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();
    }

    public function unreadCount(string $recipientType, string $recipientId): int
    {
        return Notification::where('recipient_type', $recipientType)
            ->where('recipient_id', $recipientId)
            ->whereNull('read_at')
            ->count();
    }

    public function push(array $data): Notification
    {
        $level = $data['level'] ?? $this->inferLevel($data);

        $notification = Notification::create($data + [
            'level' => $level,
            'delivered_at' => now(),
        ]);

        // Reverb (tiempo real): el frontend se suscribe a su canal privado y
        // refleja el contador sin polling. ShouldBroadcastNow transmite de
        // inmediato (sin cola). Si Reverb está caído, la notificación ya
        // quedó persistida y el cliente la levanta en el próximo refetch.
        if ($notification->recipient_type === 'user') {
            logger()->debug('NotificationService::push → broadcast Reverb', [
                'notification_id' => $notification->id,
                'recipient_id' => $notification->recipient_id,
                'channel' => "App.Models.User.{$notification->recipient_id}",
            ]);

            try {
                broadcast(new NotificationCreated($notification));

                logger()->debug('NotificationService::push → broadcast enviado', [
                    'notification_id' => $notification->id,
                ]);
            } catch (Throwable $e) {
                logger()->warning('No se pudo transmitir la notificación en tiempo real.', [
                    'id' => $notification->id,
                    'error' => $e->getMessage(),
                ]);
            }
        } else {
            logger()->debug('NotificationService::push → sin broadcast (receptor no es user)', [
                'notification_id' => $notification->id,
                'recipient_type' => $notification->recipient_type,
            ]);
        }

        return $notification;
    }

    public function markRead(Notification $notification, string $currentUserId): bool
    {
        $this->guardOwner($notification, $currentUserId);

        return $notification->update(['read_at' => $notification->read_at ?? now()]);
    }

    public function readAll(string $recipientType, string $recipientId): int
    {
        return Notification::where('recipient_type', $recipientType)
            ->where('recipient_id', $recipientId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function destroy(Notification $notification, string $currentUserId): void
    {
        $this->guardOwner($notification, $currentUserId);
        $notification->delete();
    }

    public function send(array $data): NotificationLog
    {
        $template = isset($data['template_id'])
            ? NotificationTemplate::find($data['template_id'])
            : null;

        $body = $data['body'] ?? $this->renderTemplate($template->body, $data['variables'] ?? []);
        $subject = $data['subject'] ?? ($template->subject !== null
            ? $this->renderTemplate($template->subject, $data['variables'] ?? [])
            : 'Notificación');

        $recipient = $data['recipient_type'] === 'patient'
            ? Patient::find($data['recipient_id'])
            : User::find($data['recipient_id']);

        $to = $data['channel'] === 'email'
            ? $recipient?->email
            : $recipient?->phone;

        if ($to === null) {
            throw ValidationException::withMessages([
                'recipient_id' => "El destinatario no tiene ".($data['channel'] === 'email' ? 'email' : 'teléfono').' registrado.',
            ]);
        }

        $message = new MessagingMessage(
            to: $to,
            channel: $data['channel'],
            subject: $subject,
            body: $body,
            templateName: $template?->name,
            variables: $data['variables'] ?? [],
            recipientType: $data['recipient_type'],
            recipientId: $data['recipient_id'],
            tenantId: tenancy()->tenant?->id,
            recipientName: $recipient?->first_name ?? $recipient?->name,
        );

        /** @var MessagingManager $manager */
        $manager = app(MessagingManager::class);
        $result = $manager->driverForMessage($message)->send($message);

        $isReal = $data['channel'] === 'email'
            || ($result->raw['provider'] ?? null) === 'meta_cloud';

        $status = $result->ok
            ? ($isReal ? NotificationLog::STATUS_SENT : NotificationLog::STATUS_SIMULATED)
            : NotificationLog::STATUS_FAILED;
        $provider = $result->raw['provider']
            ?? ($data['channel'] === 'email' ? 'email' : 'stub');

        $log = NotificationLog::create([
            'recipient_type' => $data['recipient_type'],
            'recipient_id' => $data['recipient_id'],
            'channel' => $data['channel'],
            'template_id' => $template?->id,
            'recipient' => $to,
            'provider' => $provider,
            'status' => $status,
            'sent_at' => $result->ok ? now() : null,
            'failed_at' => $result->ok ? null : now(),
            'error_message' => $result->error,
            'attempts' => 1,
            'payload' => [
                'variables' => $data['variables'] ?? [],
                'subject' => $subject,
                'driver_result' => $result->raw,
            ],
        ]);

        if (($data['create_in_app'] ?? false) && $recipient instanceof Patient) {
            $this->push([
                'recipient_type' => 'patient',
                'recipient_id' => $recipient->id,
                'type' => $data['channel'],
                'title' => $data['in_app_title'] ?? $subject ?? 'Notificación',
                'body' => $body,
                'data' => ['payload' => $data['variables'] ?? []],
            ]);
        }

        return $log->load('template:id,name');
    }

    public function logs(array $filters): LengthAwarePaginator
    {
        return NotificationLog::query()
            ->with('template:id,name')
            ->when($filters['channel'] ?? null, fn ($q, $v) => $q->where('channel', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['recipient_type'] ?? null, fn ($q, $v) => $q->where('recipient_type', $v))
            ->when($filters['from'] ?? null, fn ($q) => $q->whereDate('created_at', '>=', $filters['from']))
            ->when($filters['to'] ?? null, fn ($q) => $q->whereDate('created_at', '<=', $filters['to']))
            ->orderByDesc('created_at')
            ->paginate($filters['per_page'] ?? 25)
            ->withQueryString();
    }

    public function renderTemplate(string $body, array $variables): string
    {
        return preg_replace_callback('/{{\s*(\w+)\s*}}/', function ($matches) use ($variables) {
            return (string) ($variables[$matches[1]] ?? '');
        }, $body);
    }

    /**
     * Deriva la severidad cuando el llamador no la envía explícitamente.
     * Mapa central: nuevo tipo de notificación solo necesita su `level`
     * (o coincidir aquí) para estilizarse en el frontend sin tocar el hook.
     */
    private function inferLevel(array $data): string
    {
        $title = strtolower($data['title'] ?? '');

        if (str_contains($title, 'cancel')) {
            return 'danger';
        }
        if (str_contains($title, 'no asist')) {
            return 'warning';
        }
        if (str_contains($title, 'reagend')) {
            return 'info';
        }
        if (str_contains($title, 'nueva cita') || str_contains($title, 'agend')) {
            return 'success';
        }

        return 'info';
    }

    private function guardOwner(Notification $notification, string $currentUserId): void
    {
        if ($notification->recipient_type !== 'user' || $notification->recipient_id !== $currentUserId) {
            throw ValidationException::withMessages([
                'notification' => 'No puedes modificar notificaciones de otro destinatario.',
            ]);
        }
    }
}