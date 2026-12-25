// The place directory's pure helpers (UAMS-Web/aether-campus-wayfinding#7), which need no browser.

/**
 * The query string a search form submits, without the fields left empty, so
 * an empty search asks for the plain list.
 *
 * @param {Iterable<[string, FormDataEntryValue]>} entries The form's entries.
 * @returns {string} The query string, with its leading "?", or "" for none.
 */
export function searchQuery(entries) {
    const params = new URLSearchParams()
    for (const [name, value] of entries) {
        if (typeof value === 'string' && value.trim() !== '') {
            params.append(name, value.trim())
        }
    }
    const query = params.toString()

    return query === '' ? '' : `?${query}`
}

/**
 * Whether a link or form opens in this page: a plain left click or a submit,
 * with no modifier key that asks for a new tab or window.
 *
 * @param {{button?: number, metaKey?: boolean, ctrlKey?: boolean, shiftKey?: boolean, altKey?: boolean}} event The click.
 * @returns {boolean} Whether to search in place.
 */
export function searchesInPlace(event) {
    return (event.button ?? 0) === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey
}
