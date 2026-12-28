// Pure helpers for the floor switcher (resources/js/floor-plans.js), kept apart so Vitest can test
// them without a browser.

/**
 * What the status region says when the floor shown changes.
 *
 * @param {string} floor The floor's label, such as "Level 2".
 * @param {string} building The building's name.
 * @returns {string} The announcement.
 */
export function announcement(floor, building) {
    return building === '' ? `Showing ${floor}.` : `Showing ${floor}, ${building}.`
}

/**
 * The floor whose link points at an address, matched by path alone, with or without a trailing
 * slash.
 *
 * @param {Array<{floor: string, href: string}>} links The switcher's links, each with its floor's slug and its address.
 * @param {string} address The address to match, absolute or relative.
 * @param {string} base The page's own address, which a relative address is read against.
 * @returns {string|null} The floor's slug, or null when no link points there.
 */
export function floorAt(links, address, base) {
    const path = (href) => new URL(href, base).pathname.replace(/\/+$/, '')
    const found = links.find((link) => path(link.href) === path(address))

    return found ? found.floor : null
}

/**
 * The history state that records one view's floor, keeping the rest of the state and what other
 * views on the page recorded.
 *
 * @param {unknown} state The entry's state, `history.state`.
 * @param {string} view The view's id.
 * @param {string} floor The floor's slug.
 * @returns {object} The new state.
 */
export function withFloor(state, view, floor) {
    const kept = state && typeof state === 'object' ? state : {}
    const floors = kept.floorPlans && typeof kept.floorPlans === 'object' ? kept.floorPlans : {}

    return { ...kept, floorPlans: { ...floors, [view]: floor } }
}

/**
 * The floor a history entry recorded for one view.
 *
 * @param {unknown} state The entry's state.
 * @param {string} view The view's id.
 * @returns {string|null} The floor's slug, or null when the entry recorded none for it.
 */
export function floorOf(state, view) {
    const floor = state && typeof state === 'object' ? state.floorPlans?.[view] : null

    return typeof floor === 'string' ? floor : null
}

/**
 * Whether a click on a link should switch floors in place, rather than being left to the browser:
 * a plain primary-button click, not one that opens a new tab or window or downloads.
 *
 * @param {{button: number, metaKey: boolean, ctrlKey: boolean, shiftKey: boolean, altKey: boolean, defaultPrevented: boolean}} event The click.
 * @returns {boolean} Whether to switch in place.
 */
export function switchesInPlace(event) {
    return !event.defaultPrevented && event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey
}

/**
 * The page's title for a new floor: the old floor's label, where the title starts with it, swapped
 * for the new one, as the floor plan pages title themselves ("Level 1, Central Building floor
 * plans"). A title that does not start with the old label is kept.
 *
 * @param {string} title The page's title.
 * @param {string} from The label of the floor shown until now.
 * @param {string} to The label of the floor now shown.
 * @returns {string} The new title.
 */
export function retitled(title, from, to) {
    return from !== '' && title.startsWith(`${from}, `) ? `${to}${title.slice(from.length)}` : title
}
