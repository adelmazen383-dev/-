<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminWhatsAppAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  string  $alertType  'gateway_disconnected' | 'delivery_failed'
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public string $alertType,
        public string $alertTitle,
        public string $alertSummary,
        public string $actionUrl,
        public string $actionLabel,
        public array $details = []
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'تنبيه عاجل — ' . $this->alertTitle . ' | منصة ثقة',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.admin-whatsapp-alert',
        );
    }
}
