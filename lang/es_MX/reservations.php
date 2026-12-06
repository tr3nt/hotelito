<?php

return [
    'reservation_created' => 'Listo, creamos la reserva :code para «:guest».',
    'reservation_updated' => 'Guardamos los cambios de la reserva :code.',
    'invoice_updated' => 'Actualizamos la información de facturación de la reserva :code.',
    'status_confirmed' => 'La reserva :code quedó confirmada.',
    'status_checked_in' => 'Hicimos el check-in de «:guest» en la habitación «:room».',
    'status_checked_out' => 'Hicimos el check-out de «:guest». La habitación «:room» pasó a limpieza.',
    'status_cancelled' => 'Cancelamos la reserva :code. Las fechas quedaron libres.',
    'status_no_show' => 'Marcamos la reserva :code como «No se presentó». Las fechas quedaron libres.',
    'room_unavailable' => 'La habitación ya está reservada en las fechas seleccionadas.',
    'room_not_bookable' => 'La habitación no está disponible porque está inactiva o fuera de servicio.',
    'reservation_closed' => 'Esta reserva ya está cerrada y no se puede editar.',
    'invalid_transition' => 'No puedes cambiar una reserva de «:from» a «:to».',
    'paid_exceeds_total' => 'El anticipo no puede ser mayor al total de la reserva.',
];
