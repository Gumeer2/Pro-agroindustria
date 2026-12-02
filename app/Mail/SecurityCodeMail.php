<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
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
            : 'Datos de acceso a VECODE';

        $fromAddress = config('mail.from.address');
        $fromName = config('mail.from.name', 'VECODE');

        return new Envelope(
            subject: $subject,
            replyTo: $fromAddress ? [new Address($fromAddress, $fromName)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.security-code',
            text: 'emails.security-code-text',
        );
    }
}
