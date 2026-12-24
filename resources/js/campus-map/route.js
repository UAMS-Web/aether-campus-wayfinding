// The campus map's route helpers (UAMS-Web/aether-campus-wayfinding#12): building the request to the
// route endpoint, reading its answer, and choosing the place nearest the visitor. They take plain
// values, so they run under Node in tests without a browser.

/**
 * The message shown when the endpoint cannot be reached or answers with something unreadable.
 */
export const UNREACHABLE = 'Routes cannot be reached right now. The list of places is complete.'

/**
 * The URL that asks the endpoint for a route.
 *
 * @param {string} endpoint The endpoint's URL, as the block renders it.
 * @param {{from: string, to: string, stepFree: boolean}} request The two places and the step-free option.
 * @param {string} origin The page's origin, which resolves a relative endpoint.
 * @returns {string} The request URL.
 */
export function routeRequestUrl(endpoint, request, origin) {
    const url = new URL(endpoint, origin)
    url.searchParams.set('from', request.from)
    url.searchParams.set('to', request.to)
    if (request.stepFree) {
        url.searchParams.set('step_free', '1')
    }

    return url.toString()
}

/**
 * Read the endpoint's answer as a route or a failure to show.
 *
 * @param {unknown} body The parsed JSON body, or null when it was not JSON.
 * @param {string|null} directoryUrl The directory link the block renders, for a failure that names none.
 * @returns {{ok: true, route: object}|{ok: false, message: string, directoryUrl: string|null}} What to show.
 */
export function readRouteAnswer(body, directoryUrl) {
    // A route needs its summary, line and steps
    const route = body && typeof body === 'object' ? body.route : null
    if (body?.status === 'ok' && isRoute(route)) {
        return { ok: true, route }
    }

    // A failure says what went wrong, or the page says the endpoint could not be read
    const message = body?.status === 'failed' && typeof body.message === 'string' && body.message.trim() !== '' ? body.message : UNREACHABLE
    const link = typeof body?.directory_url === 'string' && body.directory_url !== '' ? body.directory_url : directoryUrl

    return { ok: false, message, directoryUrl: link || null }
}

/**
 * Whether a value has what the page draws and lists.
 *
 * @param {unknown} route The candidate route.
 * @returns {boolean} Whether it is a route.
 */
function isRoute(route) {
    return (
        !!route &&
        typeof route.summary === 'string' &&
        typeof route.from?.title === 'string' &&
        typeof route.to?.title === 'string' &&
        Array.isArray(route.steps) &&
        route.steps.every((step) => typeof step?.instruction === 'string') &&
        Array.isArray(route.geometry?.coordinates) &&
        route.geometry.coordinates.length >= 2 &&
        route.geometry.coordinates.every((point) => Array.isArray(point) && Number.isFinite(point[0]) && Number.isFinite(point[1]))
    )
}

/**
 * A route as plain text, for the clipboard: its summary line, its notes, and its numbered steps.
 *
 * @param {{from: {title: string}, to: {title: string}, summary: string, notes?: unknown, steps: {instruction: string}[]}} route The route.
 * @returns {string} The text.
 */
export function routeText(route) {
    const notes = Array.isArray(route.notes) ? route.notes.filter((note) => typeof note === 'string') : []
    const steps = route.steps.map((step, index) => `${index + 1}. ${step.instruction}`)

    return [`${route.from.title} to ${route.to.title}: ${route.summary}`, ...(notes.length > 0 ? ['', ...notes] : []), '', ...steps].join('\n')
}

/**
 * The box around a route's line, as MapLibre's [lng, lat] pairs.
 *
 * @param {[number, number][]} coordinates The line.
 * @returns {[[number, number], [number, number]]} The south-west and north-east corners.
 */
export function routeBounds(coordinates) {
    const longitudes = coordinates.map((point) => point[0])
    const latitudes = coordinates.map((point) => point[1])

    return [
        [Math.min(...longitudes), Math.min(...latitudes)],
        [Math.max(...longitudes), Math.max(...latitudes)],
    ]
}

/**
 * The place nearest a position, by the distance on the ground.
 *
 * @param {{id: string, lat: number|null, lng: number|null}[]} places The places to choose from.
 * @param {number} lat The position's latitude.
 * @param {number} lng The position's longitude.
 * @returns {string|null} The nearest place's id, or null when none has a point.
 */
export function nearestPlace(places, lat, lng) {
    let best = null
    for (const place of places) {
        if (place.lat === null || place.lng === null) {
            continue
        }
        const meters = distance(lat, lng, place.lat, place.lng)
        if (best === null || meters < best.meters) {
            best = { id: place.id, meters }
        }
    }

    return best?.id ?? null
}

/**
 * The great-circle distance between two points, in meters, by the haversine formula.
 *
 * @param {number} lat1 The first latitude.
 * @param {number} lng1 The first longitude.
 * @param {number} lat2 The second latitude.
 * @param {number} lng2 The second longitude.
 * @returns {number} The distance.
 */
function distance(lat1, lng1, lat2, lng2) {
    const radians = Math.PI / 180
    const a = Math.sin(((lat2 - lat1) * radians) / 2) ** 2 + Math.cos(lat1 * radians) * Math.cos(lat2 * radians) * Math.sin(((lng2 - lng1) * radians) / 2) ** 2

    return 2 * 6371008.8 * Math.asin(Math.min(1, Math.sqrt(a)))
}
