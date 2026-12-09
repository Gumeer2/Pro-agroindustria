<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $purpose === 'reset' ? 'Código de seguridad - VECODE' : 'Datos de acceso - VECODE' }}</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; background-color: #f8fafc; margin: 0; padding: 24px; color: #334155;">
    <div style="max-width: 520px; margin: 0 auto; background-color: #ffffff; border-radius: 8px; padding: 28px; border: 1px solid #e2e8f0;">
        <p style="margin: 0 0 16px 0; font-size: 16px; font-weight: 600; color: #0f172a;">
            {{ $purpose === 'reset' ? 'Restablecimiento de contraseña - VECODE' : 'Bienvenido a VECODE' }}
        </p>

        <p style="margin: 0 0 14px 0; font-size: 14px; line-height: 1.6;">
            Hola{{ $userName ? ' ' . $userName : '' }},
        </p>

        @if ($purpose !== 'reset')
            <p style="margin: 0 0 16px 0; font-size: 14px; line-height: 1.6;">
                Tu cuenta en el sistema <strong>VECODE</strong> de <strong>Proagroindustria</strong> ha sido registrada correctamente. A continuación encontrarás tus datos de ingreso:
            </p>

            <div style="background-color: #f1f5f9; border-radius: 6px; padding: 14px 16px; margin: 0 0 18px 0; font-size: 14px; line-height: 1.7; color: #1e293b;">
                @if (!empty($safeLoginUrl))
                    <div><strong>Acceso:</strong> <a href="{{ $safeLoginUrl }}" style="color: #2563eb; text-decoration: underline;">{{ $safeLoginUrl }}</a></div>
                @endif
                @if ($username)
                    <div><strong>Usuario:</strong> {{ $username }}</div>
                @endif
                @if ($plainPassword)
                    <div><strong>Contraseña asignada:</strong> {{ $plainPassword }}</div>
                @endif
            </div>

            <p style="margin: 0; font-size: 13px; color: #64748b; line-height: 1.5;">
                Por seguridad, te recomendamos cambiar tu contraseña al iniciar sesión mediante la opción "¿Olvidaste tu contraseña?" en la pantalla de acceso.
            </p>
        @else
            <p style="margin: 0 0 18px 0; font-size: 14px; line-height: 1.6;">
                Usa el siguiente código de 6 dígitos para completar el cambio de contraseña en VECODE:
            </p>

            <div style="text-align: center; margin: 20px 0;">
                <span style="display: inline-block; font-size: 26px; font-weight: 700; letter-spacing: 6px; color: #1e40af; background-color: #eff6ff; padding: 12px 24px; border-radius: 6px; border: 1px solid #bfdbfe;">
                    {{ $code }}
                </span>
            </div>

            <p style="margin: 0 0 8px 0; font-size: 12px; color: #64748b;">
                Vigencia del código: 15 minutos.
            </p>
            <p style="margin: 0; font-size: 12px; color: #94a3b8;">
                Si no solicitaste este cambio, puedes ignorar este correo.
            </p>
        @endif

        <hr style="border: none; border-top: 1px solid #e2e8f0; margin: 22px 0 14px 0;">
        <p style="margin: 0; font-size: 11px; color: #94a3b8;">
            VECODE · Sistema Integral de Logística
        </p>
    </div>
</body>
</html>
