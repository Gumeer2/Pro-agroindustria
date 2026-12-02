<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SecurityCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $code = '',
        public string $purpose = 'welcome', // 'welcome' | 'reset'
        public string $userName = '',
        public ?string $username = null,
        public ?string $plainPassword = null,
        public ?string $loginUrl = null
    ) {
    }

    public function envelope(): Envelope
    {
        $subject = $this->purpose === 'reset'
            ? 'Código para restablecer tu contraseña - VECODE'
            : 'Bienvenido a VECODE - Tus datos de acceso';

        return new Envelope(
            subject: $subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.security-code',
        );
    }
}
