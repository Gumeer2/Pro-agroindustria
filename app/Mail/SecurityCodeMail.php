<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

class SecurityCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public ?string $safeLoginUrl = null;

    public function __construct(
        public string $code = '',
        public string $purpose = 'welcome', // 'welcome' | 'reset'
        public string $userName = '',
        public ?string $username = null,
        public ?string $plainPassword = null,
        public ?string $loginUrl = null
    ) {
        $this->safeLoginUrl = $this->sanitizePublicUrl($loginUrl);
    }

    private function sanitizePublicUrl(?string $url): ?string
    {
        if (empty($url)) {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (
            $host === '' ||
            $host === 'localhost' ||
            $host === '127.0.0.1' ||
            str_starts_with($host, '192.168.') ||
            str_starts_with($host, '10.') ||
            preg_match('/^172\.(1[6-9]|2\d|3[0-1])\./', $host)
        ) {
            return null;
        }
        return $url;
    }

    public function envelope(): Envelope
    {
        $fromAddress = config('mail.from.address');
        $fromName = config('mail.from.name', 'Proagroindustria');

        $subject = $this->purpose === 'reset'
            ? "Código para restablecer tu contraseña - {$fromName} (VECODE)"
            : "Tu cuenta ha sido habilitada - {$fromName} (VECODE)";

        return new Envelope(
            from: $fromAddress ? new Address($fromAddress, $fromName) : null,
            subject: $subject,
            replyTo: $fromAddress ? [new Address($fromAddress, $fromName)] : [],
        );
    }

    public function headers(): Headers
    {
        return new Headers(
            text: [
                'X-Auto-Response-Suppress' => 'OOF, AutoReply',
            ],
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
