<?php

return [
    'unsupported_reply' => 'Por el momento solo puedo leer mensajes de texto. ¿Me podrías escribir en qué te puedo ayudar?',
    'unsupported_note' => '[El huésped envió un mensaje de tipo «:type», que no se puede leer.]',
    'conversation_resumed' => 'Listo, la recepcionista IA volvió a atender esta conversación.',
    'conversation_not_handed_off' => 'Esta conversación no está transferida a recepción, así que no hay nada que reactivar.',
    'cannot_write_from_panel' => 'Esta conversación es de un huésped real por WhatsApp. La recepcionista IA le contesta por ahí, no desde esta pantalla.',
    'settings_updated' => 'Guardamos la conexión con WhatsApp.',
    'validation' => [
        'enabled_required' => 'Indica si quieres activar la recepcionista IA en WhatsApp.',
        'phone_number_id_format' => 'El Phone Number ID solo lleva números. Cópialo tal cual de Meta.',
        'phone_number_id_max' => 'El Phone Number ID es muy largo, usa máximo 32 caracteres.',
        'phone_number_id_unique' => 'Ese Phone Number ID ya está conectado a otro hotel.',
        'phone_number_id_required' => 'Para activar WhatsApp escribe el Phone Number ID de tu número.',
        'access_token_max' => 'El token es muy largo, usa máximo 1,000 caracteres.',
        'access_token_required' => 'Para activar WhatsApp escribe el Access Token.',
    ],
];
