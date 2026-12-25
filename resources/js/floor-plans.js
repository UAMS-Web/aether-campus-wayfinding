// The floor plan view's front end (UAMS-Web/aether-campus-wayfinding#14).
//
// The server renders the floor asked for, with the others hidden, and a switcher of links to each
// floor's own page. This makes those links switch floors in place: it shows the chosen floor,
// marks its link as the current one, puts its address in the history so the back button and a
// copied address both work, and says the change in the status region. Built by
// vite.floor-plans.config.js into resources/dist/frontend, beside the campus map's build.

import './floor-plans.css'
import { announcement, floorAt, switchesInPlace } from './floor-plans/switcher.js'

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
    const building = root.dataset.building || ''

    /**
     * Show one floor and hide the rest.
     *
     * @param {string} slug The floor's slug.
     * @param {boolean} announce Whether to say the change in the status region.
     */
    const show = (slug, announce) => {
        let label = null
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
        if (announce && status && label !== null) {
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
                window.history.pushState({ floorPlans: link.dataset.floor }, '', link.href)
            }
            show(link.dataset.floor, true)
        })
    }

    // Follow the back and forward buttons to the floor their address names
    window.addEventListener('popstate', () => {
        const floor = floorAt(addresses, window.location.href, window.location.href)
        if (floor !== null) {
            show(floor, true)
        }
    })
}

for (const root of document.querySelectorAll('[data-floor-plans]')) {
    enhance(root)
}
