import { formatDay } from './dates';

/**
 * Whether the room of a reservation that has not started yet (pending or confirmed) is ready for the guest.
 * Returns `null` when everything is fine, otherwise what the front desk should know:
 * a message, an alert type (warning/error when the guest arrives today or is late, info when it is still ahead),
 * an icon and the failure the housekeeper reported, if any.
 *
 * The room is ready when its cleaning status is "available" (shown as «Limpia / Lista»).
 */
export function roomReadiness(reservation, today) {
    const room = reservation?.room;

    if (!room || !['pending', 'confirmed'].includes(reservation.status) || room.status === 'available') {
        return null;
    }

    const arrivesLater = reservation.check_in_date > today;

    const copy = {
        cleaning: {
            title: `La habitación ${room.name} aún no está lista`,
            text: 'Está en limpieza. Espera a que la marquen como «Limpia / Lista» antes de entregarla.',
            type: 'warning',
            icon: 'mdi-broom',
        },
        maintenance: {
            title: `La habitación ${room.name} está en mantenimiento`,
            text: 'No la entregues hasta que la reparen y la marquen como «Limpia / Lista».',
            type: 'error',
            icon: 'mdi-wrench-outline',
        },
        out_of_service: {
            title: `La habitación ${room.name} está fuera de servicio`,
            text: 'No se puede usar hasta que la vuelvan a activar. Considera mover la reserva a otra habitación.',
            type: 'error',
            icon: 'mdi-cancel',
        },
    }[room.status];

    if (!copy) {
        return null;
    }

    return {
        ...copy,
        status: room.status,
        label: room.status_label,
        type: arrivesLater ? 'info' : copy.type,
        // A guest arriving in the future still has time: say so instead of raising an alarm.
        later: arrivesLater ? `El huésped llega el ${formatDay(reservation.check_in_date)}, todavía hay tiempo.` : null,
        reportedIssue: room.status === 'maintenance' ? room.notes : null,
    };
}
