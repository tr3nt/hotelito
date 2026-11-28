/**
 * Helpers for calendar dates written as "YYYY-MM-DD" strings.
 * They work in UTC on purpose, so the user's browser time zone never shifts a day.
 */

const WEEKDAYS = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

function toUtc(isoDate) {
    const [year, month, day] = isoDate.split('-').map(Number);

    return Date.UTC(year, month - 1, day);
}

export function addDays(isoDate, days) {
    return new Date(toUtc(isoDate) + days * 86400000).toISOString().slice(0, 10);
}

/**
 * Number of nights from `from` to `to` (negative when `to` is earlier).
 */
export function diffDays(from, to) {
    return Math.round((toUtc(to) - toUtc(from)) / 86400000);
}

export function weekdayShort(isoDate) {
    return WEEKDAYS[new Date(toUtc(isoDate)).getUTCDay()];
}

export function monthShort(isoDate) {
    return MONTHS[Number(isoDate.slice(5, 7)) - 1];
}

export function isWeekend(isoDate) {
    const weekday = new Date(toUtc(isoDate)).getUTCDay();

    return weekday === 0 || weekday === 6;
}

/**
 * "2026-12-01" -> "01/12/2026"
 */
export function formatDay(isoDate) {
    if (!isoDate) {
        return '';
    }

    const [year, month, day] = isoDate.split('-');

    return `${day}/${month}/${year}`;
}

export function isValidStay(checkIn, checkOut) {
    return Boolean(checkIn) && Boolean(checkOut) && diffDays(checkIn, checkOut) > 0;
}
