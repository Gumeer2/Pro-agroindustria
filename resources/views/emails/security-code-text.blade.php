{{ $purpose === 'reset' ? 'Restablecer Contraseña - VECODE' : 'Bienvenido a VECODE' }}

Hola{{ $userName ? ' ' . $userName : '' }},

@if ($purpose !== 'reset')
Tu cuenta en el sistema VECODE de Proagroindustria ha sido registrada correctamente. A continuación encontrarás tus datos de ingreso:

@if (!empty($safeLoginUrl))
Acceso: {{ $safeLoginUrl }}
@endif
@if ($username)
Usuario: {{ $username }}
@endif
@if ($plainPassword)
Contraseña asignada: {{ $plainPassword }}
@endif

Por seguridad, te recomendamos cambiar tu contraseña al iniciar sesión mediante la opción "¿Olvidaste tu contraseña?" en la pantalla de acceso.
@else
Recibimos una solicitud para cambiar tu contraseña en VECODE.

Tu código de verificación es: {{ $code }}

Este código expirará en 15 minutos.
Si no solicitaste este código, puedes ignorar este mensaje.
@endif

--
VECODE - Sistema Integral de Logística
