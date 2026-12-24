// The campus map block's front end (UAMS-Web/aether-campus-wayfinding#11).
//
// The server renders the list of places; this draws the map over it as an enhancement. The
// list stays the content: every place is in it, in the order the markers follow, and selecting
// a marker or a list item selects the same place in both. Built by vite.frontend.config.js into
// resources/dist/frontend, which the host publishes to public/vendor/aether-campus-wayfinding.

import { Map as MapLibreMap, Marker, NavigationControl, Popup, addProtocol } from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { Protocol } from 'pmtiles'
import './campus-map.css'
import { initialView, markerLabel, readNumber, readPlace } from './campus-map/places.js'

// MapLibre starts its worker from `maplibre-gl-worker.mjs` beside this file, with its own version
// in the query; vite.frontend.config.js ships the worker there.

// The style names the campus tiles as a `pmtiles://` source.
addProtocol('pmtiles', new Protocol().tile)

// The zoom the map opens at on a single point.
const POINT_ZOOM = 17

/**
 * Draw the map over one block's list.
 *
 * @param {HTMLElement} root The block's `[data-campus-map]` element.
 */
export function enhance(root) {
    // Leave a block without a map style, or one already drawn, as it is
    const styleUrl = root.dataset.styleUrl
    const canvas = root.querySelector('[data-campus-map-canvas]')
    const controls = root.querySelector('[data-campus-map-controls]')
    const status = root.querySelector('[data-campus-map-status]')
    if (!styleUrl || !canvas || !controls || !status || root.dataset.campusMapReady) {
        return
    }
    root.dataset.campusMapReady = 'true'

    // Read the places the list shows, keeping each with its list item
    const items = [...root.querySelectorAll('[data-campus-map-place]')]
    const places = items.map((item) => ({ ...readPlace(item.dataset), item }))
    const start = { lat: readNumber(root.dataset.centerLat), lng: readNumber(root.dataset.centerLng) }

    // With no point to show, a map would only show the world: leave the list alone
    const view = initialView(places, start)
    if (!view) {
        return
    }

    const toggle = controls.querySelector('[data-campus-map-toggle]')
    const locate = controls.querySelector('[data-campus-map-locate]')
    let map = null
    let popup = null
    let selected = null
    let located = null
    let failed = false

    /**
     * Say something to a screen reader through the block's status line.
     *
     * @param {string} message What to say.
     */
    function announce(message) {
        status.textContent = message
    }

    /**
     * Open or close the map.
     *
     * @param {boolean} open Whether the map should show.
     */
    function setOpen(open) {
        if (open && !draw()) {
            return
        }
        canvas.hidden = !open
        toggle.setAttribute('aria-expanded', String(open))
        toggle.textContent = open ? 'Hide map' : 'Show map'
        if (open) {
            map.resize()
        }
    }

    /**
     * Take the map away and leave the list, which holds every place, saying why.
     */
    function fail() {
        failed = true
        map?.remove()
        map = null
        canvas.hidden = true
        controls.hidden = true
        for (const place of places) {
            const show = place.item.querySelector('[data-campus-map-show]')
            if (show) {
                show.hidden = true
            }
        }
        announce('The map cannot be shown here. The list of places is complete.')
    }

    /**
     * Create the map the first time it is opened.
     *
     * @returns {boolean} Whether there is a map to show.
     */
    function draw() {
        if (map || failed) {
            return !failed
        }

        // Open where the block asks, or around its places; a browser without WebGL refuses here
        try {
            map = new MapLibreMap({
                container: canvas,
                style: styleUrl,
                ...('center' in view ? { center: view.center, zoom: POINT_ZOOM } : {}),
                ...('bounds' in view ? { bounds: view.bounds, fitBoundsOptions: { padding: 48 } } : {}),
            })
        } catch {
            fail()

            return false
        }
        map.getCanvas().setAttribute('aria-label', `Map: ${root.querySelector('h2')?.textContent ?? ''}`)
        map.addControl(new NavigationControl({ showCompass: false }), 'top-right')

        // A style that fails before the map loads takes the map away; a tile that fails later is only reported
        let loaded = false
        map.on('load', () => {
            loaded = true
        })
        map.on('error', () => {
            if (loaded) {
                announce('Part of the map could not be loaded. The list of places is complete.')
            } else {
                fail()
            }
        })

        // One marker per place with a point, in list order, each a button named for its place
        for (const place of places) {
            if (place.lat === null) {
                continue
            }

            const button = document.createElement('button')
            button.type = 'button'
            button.className = 'campus-map__marker'
            button.setAttribute('aria-label', markerLabel(place))
            button.dataset.placeId = place.id
            button.addEventListener('click', (event) => {
                event.stopPropagation()
                select(place, false)
            })
            place.marker = button

            new Marker({ element: button }).setLngLat([place.lng, place.lat]).addTo(map)
        }

        return true
    }

    /**
     * Select a place in both the list and the map.
     *
     * @param {object} place The place.
     * @param {boolean} fromList Whether the list asked, so focus moves to the marker.
     */
    function select(place, fromList) {
        // Clear the previous selection
        if (selected) {
            selected.item.removeAttribute('aria-current')
            selected.marker?.removeAttribute('aria-current')
        }
        selected = place

        // Mark the place in the list
        place.item.setAttribute('aria-current', 'true')

        // Show it on the map, opening the map when the list asked
        if (fromList && canvas.hidden) {
            setOpen(true)
        }
        if (map && place.lat !== null) {
            place.marker?.setAttribute('aria-current', 'true')
            map.easeTo({ center: [place.lng, place.lat], zoom: Math.max(map.getZoom(), POINT_ZOOM) })
            popup?.remove()
            popup = new Popup({ offset: 24, closeButton: false, focusAfterOpen: false })
                .setLngLat([place.lng, place.lat])
                .setText(markerLabel(place))
                .addTo(map)
        }

        // Move focus where the person is going next, and say what was selected
        if (fromList && map) {
            place.marker?.focus({ preventScroll: true })
        } else {
            place.item.scrollIntoView({ block: 'nearest' })
            place.item.focus()
        }
        announce(`Selected ${markerLabel(place)}.`)
    }

    /**
     * Show where the person is, once, after they ask. The position stays in this page: it
     * is not stored, logged or sent anywhere.
     */
    function showLocation() {
        if (!('geolocation' in navigator)) {
            announce('This browser cannot share your location.')

            return
        }

        announce('Finding your location.')
        navigator.geolocation.getCurrentPosition(
            (position) => {
                const point = [position.coords.longitude, position.coords.latitude]
                if (canvas.hidden) {
                    setOpen(true)
                }
                if (!map) {
                    return
                }
                located?.remove()
                const dot = document.createElement('span')
                dot.className = 'campus-map__you'
                dot.setAttribute('role', 'img')
                dot.setAttribute('aria-label', 'Your location')
                located = new Marker({ element: dot }).setLngLat(point).addTo(map)
                map.easeTo({ center: point, zoom: Math.max(map.getZoom(), POINT_ZOOM) })
                announce('Your location is shown on the map.')
            },
            () => announce('Your location could not be found.'),
            { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 },
        )
    }

    // Wire the controls and the list's "show on the map" buttons
    toggle.addEventListener('click', () => setOpen(canvas.hidden))
    locate.addEventListener('click', showLocation)
    for (const place of places) {
        const show = place.item.querySelector('[data-campus-map-show]')
        if (show && place.lat !== null) {
            show.hidden = false
            show.addEventListener('click', () => select(place, true))
        }
    }

    // Show the controls, and open the map unless the block starts on the list
    controls.hidden = false
    setOpen(root.dataset.defaultView !== 'list')
}

// Enhance every campus map on the page; one that fails leaves the others, and its own list, alone
for (const root of document.querySelectorAll('[data-campus-map]')) {
    try {
        enhance(root)
    } catch (error) {
        console.error('Campus map: the map could not be drawn; the list of places is complete.', error)
    }
}
