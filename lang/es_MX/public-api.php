<?php

return [
    'invalid_credentials' => 'Credenciales de API inválidas o integración desactivada.',
    'origin_not_allowed' => 'Este sitio web no tiene permiso para usar la API del hotel.',
    'too_many_requests' => 'Demasiadas solicitudes. Espera un momento e inténtalo de nuevo.',
    'unavailable' => 'El servicio no está disponible por ahora. Inténtalo más tarde.',
    'honeypot' => 'No pudimos procesar tu solicitud.',

    'website_note' => 'Solicitud recibida desde el sitio web del hotel.',

    'room_type_not_found' => 'No encontramos ese tipo de habitación.',
    'rooms_unavailable' => 'Ya no hay habitaciones disponibles de ese tipo para las fechas elegidas. Prueba con otras fechas.',
    'room_over_capacity' => 'Este tipo de habitación admite hasta :max personas.',
    'max_stay' => 'La estancia máxima para solicitar en línea es de :nights noches. Comunícate con el hotel para estancias más largas.',
    'reservation_status_label' => 'Pendiente de confirmación',
    'reservation_received' => 'Solicitud de reserva recibida. El hotel confirmará tu estancia a la brevedad.',

    'space_not_found' => 'No encontramos ese espacio.',
    'space_over_capacity' => 'Este espacio admite hasta :capacity personas.',
    'space_unavailable' => 'El horario seleccionado no está disponible para este espacio.',
    'space_booking_status_label' => 'Por aprobar',
    'space_booking_received' => 'Tu solicitud de evento quedó registrada con estatus Por aprobar. El hotel revisará los detalles y se pondrá en contacto contigo para confirmar.',

    'settings' => [
        'key_generated' => 'Generamos tu nueva llave. Cópiala ahora: no volverá a mostrarse.',
        'updated' => 'Guardamos la configuración de la integración web.',
        'key_required' => 'Primero genera tu llave de acceso para activar la integración.',
        'origin_invalid' => 'Cada origen debe ser una dirección como https://www.mihotel.com, sin diagonal final ni ruta.',
        'origins_invalid' => 'Los orígenes permitidos deben ser una lista de direcciones.',
        'origins_max' => 'Puedes registrar hasta :max orígenes.',
        'enabled_invalid' => 'Indica si la integración está activa o no.',
    ],

    'attributes' => [
        'room_type_id' => 'tipo de habitación',
        'check_in' => 'fecha de entrada',
        'check_out' => 'fecha de salida',
        'guests' => 'número de personas',
        'guests_count' => 'número de personas',
        'guest_name' => 'nombre',
        'guest_phone' => 'teléfono',
        'guest_email' => 'correo electrónico',
        'notes' => 'notas',
        'space_id' => 'espacio',
        'event_name' => 'nombre del evento',
        'event_date' => 'fecha del evento',
        'start_time' => 'hora de inicio',
        'end_time' => 'hora de fin',
        'client_name' => 'nombre',
        'client_phone' => 'teléfono',
        'client_email' => 'correo electrónico',
    ],
];
