import { formatDay } from './dates';
import { formatMoney } from './format';

/**
 * Friendly WhatsApp message (es-MX) that confirms a reservation to the guest,
 * with the hotel's own check-in and check-out times.
 */
export function confirmationMessage(reservation, hotel) {
    const nights = `${reservation.nights} ${reservation.nights === 1 ? 'noche' : 'noches'}`;
    const balance = reservation.balance_due > 0
        ? formatMoney(reservation.balance_due)
        : `${formatMoney(0)} (tu reserva ya está pagada)`;

    return [
        `¡Hola ${reservation.guest?.full_name}! Te escribimos de ${hotel?.name} para confirmar tu reservación.`,
        '',
        `Reserva: ${reservation.code}`,
        `Habitación: ${reservation.room?.name}${reservation.room?.room_type_name ? ` (${reservation.room.room_type_name})` : ''}`,
        `Entrada: ${formatDay(reservation.check_in_date)}, a partir de las ${hotel?.check_in_time} h`,
        `Salida: ${formatDay(reservation.check_out_date)}, hasta las ${hotel?.check_out_time} h`,
        `Estancia: ${nights}`,
        `Total: ${formatMoney(reservation.total_amount)}`,
        `Saldo pendiente: ${balance}`,
        '',
        '¡Te esperamos con gusto! Si necesitas algo, responde a este mensaje.',
    ].join('\n');
}
