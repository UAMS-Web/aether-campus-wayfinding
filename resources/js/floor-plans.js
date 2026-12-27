// The floor plan view's front end (UAMS-Web/aether-campus-wayfinding#14).
//
// The server renders the floor asked for, with the others hidden, and a switcher of links to each
// floor's own page. This makes those links switch floors in place: it shows the chosen floor,
// marks its link as the current one, puts its address in the history so the back button and a
// copied address both work, and says the change in the status region. Built by
// vite.floor-plans.config.js into resources/dist/frontend, beside the campus map's build.

import './floor-plans.css'
import { announcement, floorAt, floorOf, retitled, switchesInPlace, withFloor } from './floor-plans/switcher.js'

/**
 * Make one view's switcher switch floors in place.
 *
 * @param {HTMLElement} root The view's `[data-floor-plans]` element.
 */
export function enhance(root) {
    // Leave a view already enhanced as it is
    if (root.dataset.floorPlansReady === 'true') {
        return
    }
    root.dataset.floorPlansReady = 'true'

    const links = [...root.querySelectorAll('[data-floor-plans-link]')]
    const floors = [...root.querySelectorAll('[data-floor-plans-floor]')]
    const status = root.querySelector('[data-floor-plans-status]')
    const fallback = root.querySelector('[data-floor-plans-fallback]')
    const building = root.dataset.building || ''
    const current = links.find((link) => link.getAttribute('aria-current') === 'page')

    /**
     * Show one floor and hide the rest; a floor this view does not have changes nothing.
     *
     * @param {string} slug The floor's slug.
     * @param {boolean} announce Whether to say the change in the status region.
     */
    const show = (slug, announce) => {
        if (!floors.some((floor) => floor.dataset.floor === slug)) {
            return
        }
        let label = null
        const before = links.find((link) => link.getAttribute('aria-current') === 'page')
        for (const floor of floors) {
            floor.hidden = floor.dataset.floor !== slug
        }
        for (const link of links) {
            if (link.dataset.floor === slug) {
                link.setAttribute('aria-current', 'page')
                label = link.textContent.trim()
            } else {
                link.removeAttribute('aria-current')
            }
        }
        if (label === null) {
            return
        }

        // Name the new floor in the page's title, and drop the notice about the floor not found
        if (before && before.dataset.floor !== slug) {
            document.title = retitled(document.title, before.textContent.trim(), label)
            if (fallback) {
                fallback.hidden = true
            }
        }
        if (announce && status) {
            status.textContent = announcement(label, building)
        }
    }

    const addresses = links.map((link) => ({ floor: link.dataset.floor, href: link.href }))

    // Switch on a plain click, and put the floor's address in the history
    for (const link of links) {
        link.addEventListener('click', (event) => {
            if (!switchesInPlace(event)) {
                return
            }
            event.preventDefault()
            if (link.getAttribute('aria-current') !== 'page') {
                window.history.pushState(withFloor(window.history.state, root.id, link.dataset.floor), '', link.href)
            }
            show(link.dataset.floor, true)
        })
    }

    // Remember the floor the page opened on, whatever its address, so the back button can return to it
    if (current) {
        window.history.replaceState(withFloor(window.history.state, root.id, current.dataset.floor), '')
    }

    // Follow the back and forward buttons to the floor their entry recorded for this view, or their
    // address names; a view that stays on its floor says nothing
    window.addEventListener('popstate', (event) => {
        const floor = floorOf(event.state, root.id) ?? floorAt(addresses, window.location.href, window.location.href)
        const shown = links.find((link) => link.getAttribute('aria-current') === 'page')
        if (floor !== null && floor !== shown?.dataset.floor) {
            show(floor, true)
        }
    })
}

for (const root of document.querySelectorAll('[data-floor-plans]')) {
    enhance(root)
}
