const moneyFormatter = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
});

/**
 * Formats an amount as Mexican pesos, e.g. "$1,450.00 MXN".
 */
export function formatMoney(amount) {
    return `${moneyFormatter.format(Number(amount))} MXN`;
}

/**
 * Formats a nightly rate, e.g. "$1,450.00 MXN / noche".
 */
export function formatNightlyRate(amount) {
    return `${formatMoney(amount)} / noche`;
}

/**
 * Builds a WhatsApp chat link from a phone number, ignoring every non-numeric character.
 * Ten-digit numbers are treated as Mexican and get the 52 country code. Returns null if the number is too short.
 * An optional message is pre-filled in the chat.
 */
export function whatsappUrl(phone, message = null) {
    const digits = String(phone ?? '').replace(/\D/g, '');

    if (digits.length < 10) {
        return null;
    }

    const url = `https://wa.me/${digits.length === 10 ? `52${digits}` : digits}`;

    return message ? `${url}?text=${encodeURIComponent(message)}` : url;
}

/**
 * Formats an ISO date as DD/MM/AAAA in the hotel's regional format.
 */
export function formatDate(isoDate) {
    if (!isoDate) {
        return '';
    }

    return new Intl.DateTimeFormat('es-MX', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        timeZone: 'America/Mexico_City',
    }).format(new Date(isoDate));
}

/**
 * Formats an ISO timestamp as "DD/MM/AAAA HH:MM" in the hotel's time zone.
 */
export function formatDateTime(isoDate) {
    if (!isoDate) {
        return '';
    }

    const time = new Intl.DateTimeFormat('es-MX', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone: 'America/Mexico_City',
    }).format(new Date(isoDate));

    return `${formatDate(isoDate)} ${time}`;
}

/**
 * Formats an amount in the currency it was issued in, e.g. "$1,160.00 MXN" or "US$1,160.00 USD".
 * Unlike `formatMoney` it never assumes pesos, which an invoice in dollars would make wrong.
 */
export function formatAmount(amount, currency = 'MXN') {
    try {
        return `${new Intl.NumberFormat('es-MX', { style: 'currency', currency }).format(Number(amount))} ${currency}`;
    } catch {
        return `$${Number(amount).toFixed(2)} ${currency}`;
    }
}
