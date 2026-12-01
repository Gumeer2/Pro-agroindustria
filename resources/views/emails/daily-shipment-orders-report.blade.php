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
            Prueba de envío automatizado de reporte por vía VECODE.
        </p>
        <p style="margin: 0 0 12px; font-size: 14px; font-style: italic; color: #1e3a8a;">
            Posdata: "No solo Damariz puede".
        </p>
        <p style="margin: 0 0 12px; font-size: 14px;">
            Se adjuntan los reportes diarios de <strong>Órdenes de Embarque</strong> correspondientes al día operativo
            <strong>{{ $reportDateFormatted }}</strong>:
        </p>
        <ul style="margin: 0 0 16px; padding-left: 20px; font-size: 14px;">
            <li><strong>OE_General_{{ $dateSlug }}.xlsx</strong> (Reporte General / Granel)</li>
            <li><strong>OE_SADER_{{ $dateSlug }}.xlsx</strong> (Reporte SADER)</li>
        </ul>
        <p style="margin: 0; font-size: 12px; color: #64748b;">
            Este correo fue generado automáticamente por el sistema.
        </p>
    </div>
</body>
</html>
