<?php

return [
    'errors' => [
        'not_configured' => 'Falta configurar la llave de OpenRouter (OPENROUTER_API_KEY) para que la recepcionista IA pueda responder.',
        'unreachable' => 'No pudimos comunicarnos con la inteligencia artificial. Revisa tu conexión e inténtalo de nuevo en un momento.',
        'request_failed' => 'La inteligencia artificial no pudo responder en este momento (error :status). Inténtalo de nuevo en unos minutos.',
        'invalid_response' => 'La inteligencia artificial respondió de forma inesperada. Inténtalo de nuevo.',
    ],
    'conversation_not_active' => 'Esta conversación ya no está activa, así que no se pueden enviar más mensajes. Inicia una nueva conversación de prueba.',
    'still_replying' => 'La recepcionista todavía está respondiendo. Espera un momento y vuelve a intentarlo.',
    'message_required' => 'Escribe un mensaje para la recepcionista.',
    'message_max' => 'El mensaje es muy largo, usa máximo 1,000 caracteres.',
    'instructions_max' => 'Las instrucciones son muy largas, usa máximo 3,000 caracteres.',
    'fallback_reply' => 'Disculpa, tuve un problema para responderte. ¿Me lo puedes repetir o prefieres que te atienda alguien de recepción?',
    'test_guest_name' => 'Huésped de prueba',
    'conversation_created' => 'Listo, empezamos una conversación de prueba. Escribe como si fueras un huésped.',
    'conversation_closed' => 'Cerramos la conversación.',
    'instructions_updated' => 'Guardamos las instrucciones para la recepcionista IA.',
    'reservation_note' => 'Creada por la recepcionista IA (:channel).',

    'tool' => [
        'invalid_arguments' => 'Los datos de la herramienta no son válidos.',
        'unknown_tool' => 'La herramienta «:tool» no existe.',
        'failed' => 'No se pudo completar la acción. Ofrece pasar con recepción.',
        'past_date' => 'La fecha de llegada no puede ser anterior a hoy (:today).',
        'max_stay' => 'Las estancias de más de :nights noches las atiende recepción.',
        'no_rooms' => 'No hay habitaciones disponibles para esas fechas y esa cantidad de personas. Propón otras fechas o pasa con recepción.',
        'room_not_found' => 'No encontramos esa habitación en este hotel. Consulta la disponibilidad otra vez y usa un room_id de la lista.',
        'over_capacity' => 'La habitación :room admite máximo :max personas.',
        'reservation_pending' => 'Reserva pendiente de confirmación por el hotel. Todavía no tiene pagos registrados.',
        'handed_off' => 'La conversación se transfirió a recepción. Avisa al cliente que una persona lo atenderá pronto.',
        'dates' => [
            'check_in_date' => 'fecha de llegada',
            'check_out_date' => 'fecha de salida',
        ],
        'messages' => [
            'required' => 'Falta el dato «:attribute».',
            'date_format' => 'El dato «:attribute» debe tener el formato AAAA-MM-DD.',
            'after' => 'La fecha de salida debe ser posterior a la de llegada.',
            'integer' => 'El dato «:attribute» debe ser un número entero.',
            'min' => 'El dato «:attribute» es menor al permitido.',
            'max' => 'El dato «:attribute» es demasiado grande.',
            'string' => 'El dato «:attribute» debe ser texto.',
            'regex' => 'El teléfono solo puede llevar números, espacios y los signos + - ( ).',
        ],
    ],

    'timeline' => [
        'availability' => 'Consultó disponibilidad',
        'availability_options' => 'Consultó disponibilidad: :count opción(es)',
        'availability_none' => 'Consultó disponibilidad: sin habitaciones libres',
        'availability_error' => 'No pudo consultar la disponibilidad',
        'reservation_created' => 'Creó reserva :code',
        'reservation_error' => 'No pudo crear la reserva',
        'handoff' => 'Transferido a recepción',
        'other' => 'Ejecutó una acción',
    ],
];
