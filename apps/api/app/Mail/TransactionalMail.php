<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\ClinicSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

/**
 * Mailable transaccional unificado: toda la mensajería de email del sistema
 * pasa por aquí (recordatorios, confirmaciones, seguimiento, recall, recetas,
 * notificaciones al personal). Renderiza un template HTML con el branding del
 * consultorio (logo, nombre, pie) más una versión texto plano.
 */
class TransactionalMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        string $subject,
        public string $body,
        public ?string $recipientName = null,
        public ?string $actionLabel = null,
        public ?string $actionUrl = null,
    ) {
        $this->subject = $subject;
    }

    public function content(): Content
    {
        $settings = ClinicSetting::current();

        return new Content(
            view: 'emails.transactional',
            text: 'emails.transactional-plain',
            with: [
                'clinicName' => $settings->clinic_name ?? config('app.name'),
                'clinicPhone' => $settings->phone,
                'clinicEmail' => $settings->email,
                'clinicAddress' => trim(
                    implode(', ', array_filter([
                        $settings->address,
                        $settings->city,
                        $settings->state,
                    ])),
                ) ?: null,
                'footerNote' => $settings->footer_note,
                'logoBase64' => $this->logoBase64($settings->logo_path),
                'greetingName' => $this->recipientName,
                'actionLabel' => $this->actionLabel,
                'actionUrl' => $this->actionUrl,
            ],
        );
    }

    /**
     * Inline the clinic logo as base64 so email clients render it without
     * loading remote assets (most block external images by default).
     */
    private function logoBase64(?string $logoPath): ?string
    {
        if (! $logoPath) {
            return null;
        }

        try {
            $contents = Storage::disk('r2')->get($logoPath);

            if ($contents === null) {
                return null;
            }

            $mime = Storage::disk('r2')->mimeType($logoPath) ?: 'image/png';

            return 'data:'.$mime.';base64,'.base64_encode($contents);
        } catch (\Throwable) {
            return null;
        }
    }
}