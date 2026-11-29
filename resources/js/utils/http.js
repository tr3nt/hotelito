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
