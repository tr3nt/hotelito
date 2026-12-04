<?php

declare(strict_types=1);

return [
    'space_type_created' => 'Listo, creamos el tipo de espacio «:name».',
    'space_type_updated' => 'Guardamos los cambios de «:name».',
    'space_type_deleted' => 'Eliminamos el tipo de espacio «:name».',
    'space_type_has_spaces' => 'No puedes eliminar «:name» porque tiene espacios asignados. Cambia o elimina esos espacios primero, o desactiva el tipo.',
    'space_created' => 'Listo, agregamos el espacio «:name».',
    'space_updated' => 'Guardamos los cambios del espacio «:name».',
    'space_deleted' => 'Eliminamos el espacio «:name».',
    'space_has_bookings' => 'No puedes eliminar «:name» porque tiene eventos registrados. Si ya no lo rentas, desactívalo.',
    'space_inactive' => 'El espacio «:name» está desactivado. Elige otro o actívalo primero.',
    'over_capacity' => 'El espacio «:name» tiene capacidad para :capacity personas. Reduce el número de invitados o elige otro espacio.',
    'overlap' => 'El espacio «:name» ya está ocupado de :from a :to ese día por «:event». Elige otro horario o revisa si ese evento sigue vigente.',
    'booking_created' => 'Listo, registramos el evento «:name».',
    'booking_updated' => 'Guardamos los cambios del evento «:name».',
    'booking_closed' => 'Este evento ya está :status y no se puede editar.',
    'status_updated' => 'El evento «:name» ahora está: :status.',
    'cannot_change_status' => 'Un evento :from no puede pasar a :to.',
    'payment_recorded' => 'Registramos el pago de :amount del evento «:name».',
    'payment_on_cancelled' => 'No puedes registrar pagos en un evento cancelado.',
    'payment_exceeds_balance' => 'El monto es mayor al saldo pendiente del evento, que es :balance.',
];
