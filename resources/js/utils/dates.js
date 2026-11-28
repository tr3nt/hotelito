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

/**
 * Monday of the week that contains the date.
 */
export function startOfWeek(isoDate) {
    const weekdayFromMonday = (new Date(toUtc(isoDate)).getUTCDay() + 6) % 7;

    return addDays(isoDate, -weekdayFromMonday);
}

export function endOfWeek(isoDate) {
    return addDays(startOfWeek(isoDate), 6);
}

export function startOfMonth(isoDate) {
    return `${isoDate.slice(0, 8)}01`;
}

export function endOfMonth(isoDate) {
    const [year, month] = isoDate.split('-').map(Number);

    return new Date(Date.UTC(year, month, 0)).toISOString().slice(0, 10);
}

/**
 * First and last day of the month before the one that contains the date.
 */
export function previousMonthRange(isoDate) {
    const lastDay = addDays(startOfMonth(isoDate), -1);

    return [startOfMonth(lastDay), lastDay];
}

/**
 * ISO 8601 week number (weeks start on Monday).
 */
export function isoWeekNumber(isoDate) {
    const target = new Date(toUtc(isoDate));

    target.setUTCDate(target.getUTCDate() - ((target.getUTCDay() + 6) % 7) + 3);
    const thursdayOfWeek = target.valueOf();

    target.setUTCMonth(0, 1);
    if (target.getUTCDay() !== 4) {
        target.setUTCMonth(0, 1 + ((4 - target.getUTCDay() + 7) % 7));
    }

    return 1 + Math.ceil((thursdayOfWeek - target) / 604800000);
}

const MONTH_NAMES = [
    'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
    'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre',
];

/**
 * "2026-11-28" -> "Noviembre 2026"
 */
export function monthYearLabel(isoDate) {
    return `${MONTH_NAMES[Number(isoDate.slice(5, 7)) - 1]} ${isoDate.slice(0, 4)}`;
}

/**
 * Adds calendar months to a date, keeping the day of the month or, if the target month is shorter,
 * its last day: 2026-01-31 plus one month is 2026-02-28.
 */
export function addMonths(isoDate, months) {
    const [year, month, day] = isoDate.split('-').map(Number);
    const lastDayOfTarget = new Date(Date.UTC(year, month - 1 + months + 1, 0)).getUTCDate();

    return new Date(Date.UTC(year, month - 1 + months, Math.min(day, lastDayOfTarget))).toISOString().slice(0, 10);
}
