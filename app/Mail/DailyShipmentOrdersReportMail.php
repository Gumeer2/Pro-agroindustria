<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DailyShipmentOrdersReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $reportDateFormatted;
    public string $dateSlug;

    public function __construct(
        public string $reportDate,
        protected string $generalExcelContent,
        protected string $saderExcelContent,
    ) {
        $carbonDate = \Carbon\Carbon::parse($reportDate);
        $this->reportDateFormatted = $carbonDate->format('d/m/Y');
        $this->dateSlug = $carbonDate->format('Ymd');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Reporte Diario de Órdenes de Embarque (Gral y SADER) - {$this->reportDateFormatted}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.daily-shipment-orders-report',
        );
    }

    public function attachments(): array
    {
        $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return [
            Attachment::fromData(fn () => $this->generalExcelContent, "OE_General_{$this->dateSlug}.xlsx")
                ->withMime($mime),
            Attachment::fromData(fn () => $this->saderExcelContent, "OE_SADER_{$this->dateSlug}.xlsx")
                ->withMime($mime),
        ];
    }
}
