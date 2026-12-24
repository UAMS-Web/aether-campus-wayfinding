// The campus map's pure helpers: reading the places the server rendered into the list, and
// choosing where the map opens. They take plain objects (an element's `dataset`), so they run
// under Node in tests without a browser.

/**
 * Read a number from a data attribute.
 *
 * @param {string|undefined} value The attribute's text.
 * @returns {number|null} The number, or null when the text is missing or not a finite number.
 */
export function readNumber(value) {
    // Refuse a missing or blank attribute, which Number() would read as 0
    if (typeof value !== 'string' || value.trim() === '') {
        return null
    }

    const number = Number(value)

    return Number.isFinite(number) ? number : null
}

/**
 * Read one place from its list item's data attributes.
 *
 * @param {Record<string, string|undefined>} dataset The list item's `dataset`.
 * @returns {{id: string, title: string, category: string|null, lat: number|null, lng: number|null}} The place.
 */
export function readPlace(dataset) {
    // A place has a point only when both of its coordinates read as numbers
    const lat = readNumber(dataset.lat)
    const lng = readNumber(dataset.lng)
    const hasPoint = lat !== null && lng !== null && Math.abs(lat) <= 90 && Math.abs(lng) <= 180

    return {
        id: dataset.placeId ?? '',
        title: dataset.title ?? '',
        category: dataset.category ?? null,
        lat: hasPoint ? lat : null,
        lng: hasPoint ? lng : null,
    }
}

/**
 * The accessible name of a place's marker: its title, then its category when it has one.
 *
 * @param {{title: string, category: string|null}} place The place.
 * @returns {string} The marker's name.
 */
export function markerLabel(place) {
    return place.category ? `${place.title}, ${place.category}` : place.title
}

/**
 * Where the map opens: the starting building when the block names one, otherwise a box around
 * every place with a point, otherwise nowhere.
 *
 * @param {{lat: number|null, lng: number|null}[]} places The places in list order.
 * @param {{lat: number|null, lng: number|null}|null} start The starting building's point, if any.
 * @returns {{center: [number, number]}|{bounds: [[number, number], [number, number]]}|null} A center or a box, as MapLibre's [lng, lat] pairs.
 */
export function initialView(places, start) {
    // Open on the starting building when it has a point
    if (start && start.lat !== null && start.lng !== null) {
        return { center: [start.lng, start.lat] }
    }

    // Otherwise fit every place that has a point
    const points = places.filter((place) => place.lat !== null && place.lng !== null)
    if (points.length === 0) {
        return null
    }
    if (points.length === 1) {
        return { center: [points[0].lng, points[0].lat] }
    }

    const longitudes = points.map((place) => place.lng)
    const latitudes = points.map((place) => place.lat)

    return {
        bounds: [
            [Math.min(...longitudes), Math.min(...latitudes)],
            [Math.max(...longitudes), Math.max(...latitudes)],
        ],
    }
}

/**
 * The URL of a file beside another, such as MapLibre's worker beside the built script.
 *
 * @param {string} url The URL of the file it sits beside, query and fragment included.
 * @param {string} name The other file's name.
 * @returns {string} The other file's URL, with no query or fragment.
 */
export function siblingUrl(url, name) {
    return url.replace(/[^/?#]*([?#].*)?$/, name)
}
