// The campus map block's front end (UAMS-Web/aether-campus-wayfinding#11).
//
// The server renders the list of places; this draws the map over it as an enhancement. The
// list stays the content: every place is in it, in the order the markers follow, and selecting
// a marker or a list item selects the same place in both. Built by vite.frontend.config.js into
// resources/dist/frontend, which the host publishes to public/vendor/aether-campus-wayfinding.

import { Map as MapLibreMap, Marker, NavigationControl, Popup, addProtocol, setWorkerUrl } from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { Protocol } from 'pmtiles'
import './campus-map.css'
import { initialView, markerLabel, readNumber, readPlace, siblingUrl } from './campus-map/places.js'

// MapLibre's worker is shipped beside this file; the URL is built at run time so the bundler
// leaves it alone.
setWorkerUrl(siblingUrl(import.meta.url, 'maplibre-gl-worker.mjs'))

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

    const toggle = controls.querySelector('[data-campus-map-toggle]')
    const locate = controls.querySelector('[data-campus-map-locate]')
    let map = null
    let popup = null
    let selected = null
    let located = null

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
        canvas.hidden = !open
        toggle.setAttribute('aria-expanded', String(open))
        toggle.textContent = open ? 'Hide map' : 'Show map'
        if (open) {
            draw()
            map.resize()
        }
    }

    /**
     * Create the map the first time it is opened.
     */
    function draw() {
        if (map) {
            return
        }

        // Open where the block asks, or around its places
        const view = initialView(places, start)
        map = new MapLibreMap({
            container: canvas,
            style: styleUrl,
            ...(view && 'center' in view ? { center: view.center, zoom: POINT_ZOOM } : {}),
            ...(view && 'bounds' in view ? { bounds: view.bounds, fitBoundsOptions: { padding: 48 } } : {}),
        })
        map.addControl(new NavigationControl({ showCompass: false }), 'top-right')

        // A style or tile that fails leaves the list, and says so
        map.on('error', () => announce('Part of the map could not be loaded. The list of places is complete.'))

        // One marker per place with a point, in list order, each a button named for its place
        for (const place of places) {
            if (place.lat === null) {
                continue
            }

            const button = document.createElement('button')
            button.type = 'button'
            button.className = 'campus-map__marker'
            button.setAttribute('aria-label', markerLabel(place))
            button.setAttribute('aria-pressed', 'false')
            button.dataset.placeId = place.id
            button.addEventListener('click', (event) => {
                event.stopPropagation()
                select(place, false)
            })
            place.marker = button

            new Marker({ element: button }).setLngLat([place.lng, place.lat]).addTo(map)
        }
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
            selected.marker?.setAttribute('aria-pressed', 'false')
        }
        selected = place

        // Mark the place in the list
        place.item.setAttribute('aria-current', 'true')

        // Show it on the map, opening the map when the list asked
        if (fromList && canvas.hidden) {
            setOpen(true)
        }
        if (map && place.lat !== null) {
            place.marker?.setAttribute('aria-pressed', 'true')
            map.easeTo({ center: [place.lng, place.lat], zoom: Math.max(map.getZoom(), POINT_ZOOM) })
            popup?.remove()
            popup = new Popup({ offset: 24, closeButton: false, focusAfterOpen: false })
                .setLngLat([place.lng, place.lat])
                .setText(markerLabel(place))
                .addTo(map)
        }

        // Move focus where the person is going next, and say what was selected
        if (fromList) {
            place.marker?.focus()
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

// Enhance every campus map on the page
for (const root of document.querySelectorAll('[data-campus-map]')) {
    enhance(root)
}
