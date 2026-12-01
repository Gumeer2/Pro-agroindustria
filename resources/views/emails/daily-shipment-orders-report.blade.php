<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte Diario de Órdenes de Embarque</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1e293b; line-height: 1.5; margin: 0; padding: 20px; background-color: #f8fafc;">
    <div style="max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 24px;">
        <h2 style="margin: 0 0 12px; color: #1e3a8a; font-size: 18px;">
            PRO-AGROINDUSTRIA S.A. DE C.V.
        </h2>
        <p style="margin: 0 0 12px; font-size: 14px;">
            Se adjuntan los reportes diarios de <strong>Órdenes de Embarque</strong> correspondientes al día operativo
            <strong>{{ $reportDateFormatted }}</strong>:
        </p>
        <ul style="margin: 0 0 16px; padding-left: 20px; font-size: 14px;">
            <li><strong>OE_General_{{ $dateSlug }}.xlsx</strong> (Reporte General / Granel)</li>
            <li><strong>OE_SADER_{{ $dateSlug }}.xlsx</strong> (Reporte SADER)</li>
        </ul>
        <hr style="border: none; border-top: 1px solid #e2e8f0; margin: 20px 0 16px;" />

        <table cellpadding="0" cellspacing="0" border="0" style="width: 100%; border-collapse: collapse;">
            <tr>
                @if(isset($message) && file_exists(public_path('img/Proagro2.png')))
                <td style="width: 150px; vertical-align: middle; padding-right: 16px;">
                    <img src="{{ $message->embed(public_path('img/Proagro2.png')) }}" alt="Pro-Agroindustria" style="max-width: 140px; height: auto; display: block;" />
                </td>
                @endif
                <td style="vertical-align: middle; font-family: Arial, sans-serif; color: #0f172a;">
                    <div style="font-size: 13px; color: #334155; margin-bottom: 4px; padding-left: 48px;">
                        Atentamente
                    </div>
                    <div style="font-size: 15px; font-weight: 700; color: #0f172a; margin-bottom: 2px;">
                        Ing. Juan Carlos Villegas Castillo
                    </div>
                    <div style="font-size: 13px; color: #1e293b; margin-bottom: 6px;">
                        Supervisor de básculas
                    </div>
                    <table cellpadding="0" cellspacing="0" border="0">
                        <tr>
                            <td style="vertical-align: middle; padding-right: 6px;">
                                <span style="display: inline-block; width: 20px; height: 20px; line-height: 20px; text-align: center; border-radius: 50%; background-color: #b8004c; color: #ffffff; font-size: 11px; font-weight: bold;">
                                    &#9742;
                                </span>
                            </td>
                            <td style="vertical-align: middle; font-size: 13px; color: #1e293b;">
                                Ext. 234
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
