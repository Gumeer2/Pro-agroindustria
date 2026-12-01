<?php

namespace App\Console\Commands;

use App\Exports\ShipmentOrdersExport;
use App\Mail\DailyShipmentOrdersReportMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

class SendDailyShipmentOrdersReport extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'shipment-orders:send-daily-report {--date= : Fecha operativa YYYY-MM-DD (por defecto ayer)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Envía por correo los reportes Excel (General y SADER) de órdenes de embarque del día anterior.';

    public function handle(): int
    {
        $rawRecipients = (string) config('mail.shipment_report_recipients', '');
        $recipients = array_values(array_filter(array_map('trim', explode(',', $rawRecipients))));

        if (empty($recipients)) {
            $msg = 'No hay destinatarios configurados en SHIPMENT_REPORT_RECIPIENTS.';
            $this->warn($msg);
            Log::warning($msg);
            return self::FAILURE;
        }

        $targetDate = $this->option('date') ?: now()->subDay()->toDateString();

        $generalBinary = Excel::raw(
            new ShipmentOrdersExport(['is_sader' => false, 'date' => $targetDate]),
            ExcelFormat::XLSX
        );

        $saderBinary = Excel::raw(
            new ShipmentOrdersExport(['is_sader' => true, 'date' => $targetDate]),
            ExcelFormat::XLSX
        );

        Mail::to($recipients)->send(
            new DailyShipmentOrdersReportMail($targetDate, $generalBinary, $saderBinary)
        );

        $this->info("Reporte diario ({$targetDate}) enviado correctamente a: " . implode(', ', $recipients));

        return self::SUCCESS;
    }
}
