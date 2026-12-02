<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title><?php echo e($purpose === 'reset' ? 'Código de Seguridad' : 'Datos de Acceso'); ?></title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; background-color: #f3f4f6; margin: 0; padding: 24px;">
    <div style="max-width: 520px; margin: 0 auto; background-color: #ffffff; border-radius: 12px; padding: 32px; border: 1px solid #e5e7eb;">
        <h2 style="margin: 0 0 12px 0; color: #1e293b; font-size: 20px;">
            <?php echo e($purpose === 'reset' ? 'Restablecer Contraseña' : 'Bienvenido a VECODE'); ?>

        </h2>

        <p style="margin: 0 0 16px 0; color: #475569; font-size: 14px; line-height: 1.5;">
            Hola<?php echo e($userName ? ' ' . $userName : ''); ?>,
        </p>

        <?php if($purpose !== 'reset'): ?>
            <p style="margin: 0 0 14px 0; color: #475569; font-size: 14px; line-height: 1.5;">
                Tu cuenta ha sido dada de alta en <strong>VECODE</strong>. Aquí tienes tus datos para iniciar sesión:
            </p>

            <div style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; margin: 0 0 20px 0; font-size: 14px; color: #1e293b;">
                <?php if($loginUrl): ?>
                    <div style="margin-bottom: 10px;">
                        <strong>Liga de acceso:</strong><br>
                        <a href="<?php echo e($loginUrl); ?>" style="color: #1d4ed8; word-break: break-all;"><?php echo e($loginUrl); ?></a>
                    </div>
                <?php endif; ?>
                <?php if($username): ?>
                    <div style="margin-bottom: 6px;">
                        <strong>Usuario:</strong> <?php echo e($username); ?>

                    </div>
                <?php endif; ?>
                <?php if($plainPassword): ?>
                    <div>
                        <strong>Contraseña:</strong> <?php echo e($plainPassword); ?>

                    </div>
                <?php endif; ?>
            </div>

            <p style="margin: 0; color: #64748b; font-size: 12px;">
                Si olvidas tu contraseña, podrás restablecerla desde la liga de acceso usando la opción <strong>¿Olvidaste tu contraseña?</strong>.
            </p>
        <?php else: ?>
            <p style="margin: 0 0 20px 0; color: #475569; font-size: 14px; line-height: 1.5;">
                Recibimos una solicitud para cambiar tu contraseña en <strong>VECODE</strong>. Ingresa el siguiente código de 6 dígitos para continuar:
            </p>

            <div style="text-align: center; margin: 24px 0;">
                <span style="display: inline-block; font-size: 30px; font-weight: bold; letter-spacing: 8px; color: #1d4ed8; background-color: #eff6ff; padding: 14px 28px; border-radius: 10px; border: 1px solid #bfdbfe;">
                    <?php echo e($code); ?>

                </span>
            </div>

            <p style="margin: 0 0 8px 0; color: #64748b; font-size: 12px;">
                Este código expirará en 15 minutos.
            </p>
            <p style="margin: 0; color: #94a3b8; font-size: 12px;">
                Si no solicitaste este código, puedes ignorar este mensaje de forma segura.
            </p>
        <?php endif; ?>
    </div>
</body>
</html>
<?php /**PATH C:\xampp\htdocs\Proagroindustria2\resources\views/emails/security-code.blade.php ENDPATH**/ ?>