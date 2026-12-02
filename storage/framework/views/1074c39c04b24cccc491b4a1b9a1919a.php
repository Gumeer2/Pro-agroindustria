<?php echo e($purpose === 'reset' ? 'Restablecer Contraseña - VECODE' : 'Bienvenido a VECODE'); ?>


Hola<?php echo e($userName ? ' ' . $userName : ''); ?>,

<?php if($purpose !== 'reset'): ?>
Tu cuenta ha sido dada de alta en VECODE. Aquí tienes tus datos para iniciar sesión:

<?php if($loginUrl): ?>
Liga de acceso: <?php echo e($loginUrl); ?>

<?php endif; ?>
<?php if($username): ?>
Usuario: <?php echo e($username); ?>

<?php endif; ?>
<?php if($plainPassword): ?>
Contraseña: <?php echo e($plainPassword); ?>

<?php endif; ?>

Si olvidas tu contraseña, podrás restablecerla desde la liga de acceso usando la opción "¿Olvidaste tu contraseña?".
<?php else: ?>
Recibimos una solicitud para cambiar tu contraseña en VECODE.

Tu código de verificación es: <?php echo e($code); ?>


Este código expirará en 15 minutos.
Si no solicitaste este código, puedes ignorar este mensaje.
<?php endif; ?>

--
VECODE - Sistema Integral de Logística
<?php /**PATH C:\xampp\htdocs\Proagroindustria2\resources\views/emails/security-code-text.blade.php ENDPATH**/ ?>