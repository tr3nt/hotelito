<?php

return [
    'link_sent' => 'Si existe una cuenta activa con ese correo, te enviaremos un enlace para restablecer tu contraseña.',
    'invalid_token' => 'El enlace para restablecer tu contraseña no es válido o ya venció. Solicita uno nuevo.',
    'reset_done' => 'Listo, cambiamos tu contraseña. Ya puedes iniciar sesión con la nueva.',

    'mail' => [
        'subject' => 'Restablece tu contraseña en Hotelito',
        'greeting' => '¡Hola, :name!',
        'intro' => 'Recibimos una solicitud para restablecer la contraseña de tu cuenta. Toca el botón para elegir una nueva.',
        'action' => 'Restablecer contraseña',
        'expiration' => 'Por tu seguridad, este enlace vence en :count minutos.',
        'ignore' => 'Si tú no lo pediste, no tienes que hacer nada: tu contraseña actual sigue funcionando.',
        'salutation' => 'Con cariño, el equipo de Hotelito',
    ],
];
