<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SecurePasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $resetUrl,
        public readonly int $ttlMinutes = 15,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'رابط إعادة تعيين كلمة المرور — منصة ثقة',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.secure-password-reset',
        );
    }
}
