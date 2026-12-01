<?php

return [
    'my_id' => 'Tu ID de Telegram es: :chat_id. Compártelo con el administrador del hotel si eres parte del equipo.',
    'unsupported_reply' => 'Por ahora solo puedo leer mensajes de texto. ¿Me escribes tu pregunta?',
    'no_access' => 'Tu rol en el hotel no tiene acceso al asistente por Telegram. Si crees que es un error, avisa al administrador del hotel.',
    'settings_updated' => 'Guardamos la conexión con Telegram.',
    'cannot_write_from_panel' => 'Esta conversación es un chat de Telegram. El asistente contesta por ahí, no desde esta pantalla.',
    'sync_success' => 'Listo, conectamos el webhook con Telegram. Escríbele /mi-id a tu bot para probarlo.',
    'sync_failed' => 'No pudimos conectar el webhook con Telegram. Revisa el token del bot e inténtalo de nuevo.',
    'sync_failed_detail' => 'No pudimos conectar el webhook con Telegram (Telegram respondió: :detail). Revisa el token del bot y que la dirección sea pública con HTTPS.',
    'sync_needs_token' => 'Primero guarda el token de tu bot de Telegram.',
    'sync_needs_enabled' => 'Primero activa el bot de Telegram y guarda los cambios.',
    'validation' => [
        'enabled_required' => 'Indica si quieres activar el bot de Telegram.',
        'token_required' => 'Para activar el bot pega el token que te dio @BotFather.',
        'token_format' => 'Ese token no parece válido. Debe verse como 123456789:AAF-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx.',
        'token_max' => 'El token es muy largo, usa máximo 200 caracteres.',
        'chat_id_format' => 'El ID de Telegram solo lleva números. Pídele a la persona que envíe /mi-id al bot del hotel.',
        'chat_id_unique' => 'Ese ID de Telegram ya está asignado a otra persona del equipo.',
    ],
];
