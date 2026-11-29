<?php

return [
    'user_role' => [
        'owner' => 'Dueño',
        'manager' => 'Encargado',
        'receptionist' => 'Recepcionista',
        'housekeeping' => 'Limpieza / Camarista',
    ],
    'ai_conversation_channel' => [
        'simulator' => 'Asistente IA',
        'whatsapp' => 'WhatsApp',
    ],
    'ai_conversation_status' => [
        'active' => 'Activa',
        'handed_off' => 'Transferida a humano',
        'closed' => 'Cerrada',
    ],
    'seasonal_rate_type' => [
        'percentage' => 'Porcentaje sobre tarifa base',
        'fixed_price' => 'Precio fijo por noche (MXN)',
    ],
    'expense_category' => [
        'utilities' => 'Servicios (luz, agua, internet, gas)',
        'supplies' => 'Insumos y limpieza',
        'maintenance' => 'Mantenimiento y reparaciones',
        'laundry' => 'Lavandería y blancos',
        'rent' => 'Renta',
        'taxes_permits' => 'Impuestos y permisos',
        'other' => 'Otros gastos',
    ],
    'charge_category' => [
        'room_service' => 'Servicio a la habitación / Restaurante',
        'bar' => 'Bar / Minibar',
        'laundry' => 'Lavandería',
        'spa' => 'Spa / Amenidades',
        'late_checkout' => 'Late check-out / Early check-in',
        'extra_guest' => 'Persona o cama extra',
        'other' => 'Otros cargos',
    ],
    'room_status' => [
        'available' => 'Limpia / Lista',
        'cleaning' => 'En limpieza',
        'maintenance' => 'Mantenimiento',
        'out_of_service' => 'Fuera de servicio',
    ],
    'document_type' => [
        'ine' => 'INE / IFE',
        'passport' => 'Pasaporte',
        'drivers_license' => 'Licencia de conducir',
        'other' => 'Otro',
    ],
    'reservation_status' => [
        'pending' => 'Pendiente',
        'confirmed' => 'Confirmada',
        'checked_in' => 'Hospedado',
        'checked_out' => 'Finalizada',
        'cancelled' => 'Cancelada',
        'no_show' => 'No se presentó',
    ],
    'reservation_source' => [
        'direct' => 'Directa / Mostrador',
        'whatsapp' => 'WhatsApp',
        'phone' => 'Teléfono',
        'booking' => 'Booking.com',
        'airbnb' => 'Airbnb',
        'other' => 'Otro',
    ],
    'payment_method' => [
        'cash' => 'Efectivo',
        'card' => 'Tarjeta',
        'transfer' => 'Transferencia (SPEI)',
        'other' => 'Otro',
    ],
    'payment_type' => [
        'payment' => 'Pago / Anticipo',
        'refund' => 'Devolución',
    ],
    'user_role_description' => [
        'owner' => 'Control total del hotel, incluido el equipo de trabajo.',
        'manager' => 'Opera todo el hotel, pero no administra al equipo.',
        'receptionist' => 'Atiende el mostrador: reservas, huéspedes, cobros y limpieza de habitaciones.',
        'housekeeping' => 'Solo ve el tablero de limpieza: marca habitaciones como limpias o reporta fallas. No entra a reservas, huéspedes ni pagos.',
    ],
    'pay_frequency' => [
        'daily' => 'Diario',
        'weekly' => 'Semanal',
        'biweekly' => 'Quincenal',
        'monthly' => 'Mensual',
    ],
    'staff_payment_type' => [
        'salary' => 'Sueldo',
        'tip' => 'Propina',
        'bonus' => 'Bono / Extra',
        'advance' => 'Adelanto',
    ],
    'subscription_plan' => [
        'posada' => 'Plan Posada',
        'boutique' => 'Plan Boutique',
    ],
    'supply_category' => [
        'bathroom' => 'Baño (papel, jabón, shampoo)',
        'cleaning' => 'Limpieza (cloro, detergente)',
        'linens' => 'Blancos y toallas',
        'amenities' => 'Amenidades (café, agua de cortesía)',
        'minibar' => 'Frigobar (bebidas y snacks a la venta)',
        'other' => 'Otros insumos',
    ],
    'supply_status' => [
        'sufficient' => 'Suficiente',
        'low' => 'Por terminarse',
        'out_of_stock' => 'Agotado',
    ],
];
