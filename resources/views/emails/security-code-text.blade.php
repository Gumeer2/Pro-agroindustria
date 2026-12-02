{{ $purpose === 'reset' ? 'Restablecer Contraseña - VECODE' : 'Bienvenido a VECODE' }}

Hola{{ $userName ? ' ' . $userName : '' }},

@if ($purpose !== 'reset')
Tu cuenta ha sido dada de alta en VECODE. Aquí tienes tus datos para iniciar sesión:

@if ($loginUrl)
Liga de acceso: {{ $loginUrl }}
@endif
@if ($username)
Usuario: {{ $username }}
@endif
@if ($plainPassword)
Contraseña: {{ $plainPassword }}
@endif

Si olvidas tu contraseña, podrás restablecerla desde la liga de acceso usando la opción "¿Olvidaste tu contraseña?".
@else
Recibimos una solicitud para cambiar tu contraseña en VECODE.

Tu código de verificación es: {{ $code }}

Este código expirará en 15 minutos.
Si no solicitaste este código, puedes ignorar este mensaje.
@endif

--
VECODE - Sistema Integral de Logística
