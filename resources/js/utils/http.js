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
