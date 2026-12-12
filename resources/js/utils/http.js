/**
 * GET request that returns the `data` of a JSON resource response.
 * Used for small lookups (autocomplete, availability) that must not trigger an Inertia visit.
 */
export async function getJson(url, params = {}, signal = undefined) {
    const query = new URLSearchParams(
        Object.entries(params).filter(([, value]) => value !== null && value !== undefined && value !== ''),
    ).toString();

    const response = await fetch(query ? `${url}?${query}` : url, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        signal,
    });

    if (!response.ok) {
        throw new Error(`Request failed with status ${response.status}`);
    }

    return (await response.json()).data;
}

function xsrfToken() {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * Request to a JSON endpoint (not an Inertia page) that returns the whole JSON body.
 * Sends the CSRF token Laravel keeps in the XSRF-TOKEN cookie. On a failed status it throws an
 * error with `status` and `payload` (the JSON of the error, e.g. Laravel's validation errors).
 */
export async function requestJson(method, url, body = undefined) {
    const response = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
            ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
        },
        credentials: 'same-origin',
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    const payload = await response.json().catch(() => null);

    if (!response.ok) {
        const error = new Error(`Request failed with status ${response.status}`);
        error.status = response.status;
        error.payload = payload;

        throw error;
    }

    return payload;
}

function httpError(status, payload) {
    const error = new Error(`Request failed with status ${status}`);
    error.status = status;
    error.payload = payload;

    return error;
}

function sendForm(url, formData) {
    return fetch(url, {
        method: 'POST',
        // No Content-Type: the browser adds the multipart boundary itself.
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrfToken() },
        credentials: 'same-origin',
        body: formData,
    });
}

/**
 * Sends a `FormData` (with files) to a JSON endpoint and returns the whole JSON body.
 * On a failed status it throws an error with `status` and `payload`, like `requestJson`.
 */
export async function postFormJson(url, formData) {
    const response = await sendForm(url, formData);
    const payload = await response.json().catch(() => null);

    if (!response.ok) {
        throw httpError(response.status, payload);
    }

    return payload;
}

/**
 * Sends a `FormData` to an endpoint that answers with a file and returns `{ blob, filename }`.
 * A failure is read as JSON (Laravel's validation errors) and thrown like in `postFormJson`.
 */
export async function postFormBlob(url, formData) {
    const response = await sendForm(url, formData);

    if (!response.ok) {
        throw httpError(response.status, await response.json().catch(() => null));
    }

    const disposition = response.headers.get('Content-Disposition') ?? '';
    const filename = disposition.match(/filename\*?=(?:UTF-8'')?"?([^";]+)"?/i)?.[1] ?? 'factura.pdf';

    return { blob: await response.blob(), filename: decodeURIComponent(filename) };
}
