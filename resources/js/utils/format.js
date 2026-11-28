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
