// The campus map block's front end (UAMS-Web/aether-campus-wayfinding#11, #12).
//
// The server renders the list of places; this draws the map over it as an enhancement. The
// list stays the content: every place is in it, in the order the markers follow, and selecting
// a marker or a list item selects the same place in both. When the site has walkways, the route
// form asks the route endpoint for a walking route, lists its steps as text, and draws it on the
// map when there is one. Built by vite.frontend.config.js into
// resources/dist/frontend, which the host publishes to public/vendor/aether-campus-wayfinding.

import { Map as MapLibreMap, Marker, NavigationControl, Popup, addProtocol } from 'maplibre-gl'
import 'maplibre-gl/dist/maplibre-gl.css'
import { Protocol } from 'pmtiles'
import './campus-map.css'
import { lockBearing, NO_ROTATE_OR_TILT } from './campus-map/gestures.js'
import { initialView, markerLabel, readNumber, readPlace } from './campus-map/places.js'
import { nearestPlace, readRouteAnswer, routeBounds, routeRequestUrl, routeText } from './campus-map/route.js'

// MapLibre starts its worker from `maplibre-gl-worker.mjs` beside this file, with its own version
// in the query; vite.frontend.config.js ships the worker there.

// The style names the campus tiles as a `pmtiles://` source.
addProtocol('pmtiles', new Protocol().tile)

// The zoom the map opens at on a single point.
const POINT_ZOOM = 17

// The source and layers that draw a route.
const ROUTE_SOURCE = 'campus-route'

// How far one press of a pan button moves the map, in screen pixels
const PAN_STEP = 120

/**
 * A map control of four buttons that move the map north, west, east or south by a fixed step, so
 * the map can be moved with single clicks or taps and not only by dragging (WCAG 2.5.7).
 *
 * @returns {import('maplibre-gl').IControl} The control.
 */
function panControl() {
    let container = null

    return {
        onAdd(map) {
            container = document.createElement('div')
            // MapLibre's own control classes, so the buttons match the zoom buttons; cspell:words maplibregl
            container.className = 'maplibregl-ctrl maplibregl-ctrl-group campus-map__pan'
            for (const [label, glyph, offset] of [
                ['Move map north', '\u2191', [0, -PAN_STEP]],
                ['Move map west', '\u2190', [-PAN_STEP, 0]],
                ['Move map east', '\u2192', [PAN_STEP, 0]],
                ['Move map south', '\u2193', [0, PAN_STEP]],
            ]) {
                const button = document.createElement('button')
                button.type = 'button'
                button.setAttribute('aria-label', label)
                button.title = label
                button.innerHTML = `<span aria-hidden="true">${glyph}</span>`
                button.addEventListener('click', () => map.panBy(offset))
                container.append(button)
            }

            return container
        },
        onRemove() {
            container?.remove()
        },
    }
}

/**
 * Draw the map over one block's list.
 *
 * @param {HTMLElement} root The block's `[data-campus-map]` element.
 * @returns {{showRoute: function(object): void, clearRoute: function(): void}|null} What the route form draws with, or null when there is no map.
 */
export function enhance(root) {
    // Leave a block without a map style, or one already drawn, as it is
    const styleUrl = root.dataset.styleUrl
    const canvas = root.querySelector('[data-campus-map-canvas]')
    const controls = root.querySelector('[data-campus-map-controls]')
    const status = root.querySelector('[data-campus-map-status]')
    if (!styleUrl || !canvas || !controls || !status || root.dataset.campusMapReady) {
        return null
    }
    root.dataset.campusMapReady = 'true'

    // Read the places the list shows, keeping each with its list item
    const items = [...root.querySelectorAll('[data-campus-map-place]')]
    const places = items.map((item) => ({ ...readPlace(item.dataset), item }))
    const start = { lat: readNumber(root.dataset.centerLat), lng: readNumber(root.dataset.centerLng) }

    // With no point to show, a map would only show the world: leave the list alone
    const view = initialView(places, start)
    if (!view) {
        return null
    }

    const list = root.querySelector('[data-campus-map-list]')
    const toggle = controls.querySelector('[data-campus-map-toggle]')
    const locate = controls.querySelector('[data-campus-map-locate]')
    let map = null
    let popup = null
    let selected = null
    let located = null
    let failed = false
    let route = null
    let routeEnds = []
    let styled = false
    let loaded = false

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
     * Take the map away and leave the list, which holds every place, saying why. Focus on
     * anything that goes with the map moves to the place selected, or to the list.
     */
    function fail() {
        const held = root.contains(document.activeElement) && document.activeElement.closest('[data-campus-map-canvas], [data-campus-map-controls], [data-campus-map-show]')
        failed = true
        map?.remove()
        map = null
        loaded = false
        canvas.hidden = true
        controls.hidden = true
        for (const place of places) {
            const show = place.item.querySelector('[data-campus-map-show]')
            if (show) {
                show.hidden = true
            }
        }
        if (held && selected) {
            selected.item.focus()
        } else if (held && list) {
            list.tabIndex = -1
            list.focus()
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
                ...NO_ROTATE_OR_TILT,
                ...('center' in view ? { center: view.center, zoom: POINT_ZOOM } : {}),
                ...('bounds' in view ? { bounds: view.bounds, fitBoundsOptions: { padding: 48 } } : {}),
            })
            lockBearing(map)
        } catch {
            fail()

            return false
        }
        map.getCanvas().setAttribute('aria-label', `Map: ${root.querySelector('h2')?.textContent ?? ''}`)
        map.addControl(new NavigationControl({ showCompass: false }), 'top-right')
        map.addControl(panControl(), 'top-right')

        // A style that does not load takes the map away; a tile or icon that fails after it, even
        // before the map's own `load` event, leaves the map and is only reported
        map.on('style.load', () => {
            styled = true
        })
        map.on('load', () => {
            loaded = true
            paintRoute()
        })
        map.on('error', () => {
            if (styled) {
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

        // Keep Tab off markers outside the map's view, where focus could not be seen (WCAG 2.4.11)
        // cspell:words moveend
        map.on('load', reachInView)
        map.on('moveend', reachInView)

        return true
    }

    /**
     * Let Tab reach only the markers inside the map's view. A marker outside it can still take
     * focus from its place's "Show on the map" button, which brings it into view.
     */
    function reachInView() {
        const bounds = map.getBounds()
        for (const place of places) {
            if (place.marker) {
                place.marker.tabIndex = bounds.contains([place.lng, place.lat]) ? 0 : -1
            }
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
            selected.marker?.removeAttribute('aria-current')
        }
        selected = place

        // Mark the place in the list
        place.item.setAttribute('aria-current', 'true')

        // Show it on the map, opening the map when the list asked
        if (fromList && canvas.hidden) {
            setOpen(true)
        }
        // A map that failed on opening has said so; focus the place here too, since Safari does not
        // focus a button that is clicked, so `fail()` finds no focus to move
        if (failed) {
            place.item.focus()

            return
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
            canvas.scrollIntoView({ block: 'nearest' })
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

    /**
     * Draw the current route, or take the last one away, once the map has loaded. The map's own
     * `isStyleLoaded()` is false while any tile is loading, which would drop an answer, so this
     * waits only for the `load` event, after which a source and layers can always be added.
     * The block's `data-campus-map-route-drawn` says how many points of a route the map holds.
     */
    function paintRoute() {
        if (!map || !loaded) {
            return
        }

        // Clear the last route's line and ends
        for (const end of routeEnds) {
            end.remove()
        }
        routeEnds = []
        const data = route ? { type: 'Feature', properties: {}, geometry: route.geometry } : { type: 'FeatureCollection', features: [] }
        const source = map.getSource(ROUTE_SOURCE)
        if (source) {
            source.setData(data)
        } else {
            map.addSource(ROUTE_SOURCE, { type: 'geojson', data })
            const layout = { 'line-cap': 'round', 'line-join': 'round' }
            map.addLayer({ id: `${ROUTE_SOURCE}-casing`, type: 'line', source: ROUTE_SOURCE, layout, paint: { 'line-color': '#ffffff', 'line-width': 9 } })
            map.addLayer({ id: ROUTE_SOURCE, type: 'line', source: ROUTE_SOURCE, layout, paint: { 'line-color': '#00467f', 'line-width': 5 } })
        }
        root.dataset.campusMapRouteDrawn = String(route ? route.geometry.coordinates.length : 0)
        if (!route) {
            return
        }

        // Mark both ends, each named for what it is, and fit the route in view
        routeEnds = [
            routeEnd(route.from, 'Start', 'A', route.geometry.coordinates[0]),
            routeEnd(route.to, 'Destination', 'B', route.geometry.coordinates[route.geometry.coordinates.length - 1]),
        ]
        map.fitBounds(routeBounds(route.geometry.coordinates), { padding: 48, maxZoom: 18 })
    }

    /**
     * Mark one end of the route.
     *
     * @param {{title?: string, entrance?: string|null}} end The end.
     * @param {string} role "Start" or "Destination".
     * @param {string} letter The letter shown on the marker.
     * @param {[number, number]} point Where it is, as [lng, lat].
     * @returns {Marker} The marker.
     */
    function routeEnd(end, role, letter, point) {
        const mark = document.createElement('span')
        mark.className = `campus-map__route-end campus-map__route-end--${letter.toLowerCase()}`
        mark.setAttribute('role', 'img')
        mark.setAttribute('aria-label', `${role}: ${[end?.title, end?.entrance].filter(Boolean).join(', ')}`)
        mark.textContent = letter

        return new Marker({ element: mark }).setLngLat(point).addTo(map)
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

    return {
        showRoute(next) {
            route = next
            paintRoute()
        },
        clearRoute() {
            route = null
            paintRoute()
        },
    }
}

/**
 * Show one block's route form, and list each route it finds as text, drawing it on the map
 * when there is one.
 *
 * @param {HTMLElement} root The block's `[data-campus-map]` element.
 * @param {{showRoute: function(object): void, clearRoute: function(): void}|null} map The map to draw on, if any.
 */
export function enhanceRoutes(root, map) {
    // Leave a block without a route form, or one already wired, as it is
    const form = root.querySelector('[data-campus-map-route]')
    const result = root.querySelector('[data-campus-map-route-result]')
    if (!form || !result || form.dataset.campusMapRouteReady) {
        return
    }
    form.dataset.campusMapRouteReady = 'true'

    const from = form.querySelector('[data-campus-map-route-from]')
    const to = form.querySelector('[data-campus-map-route-to]')
    const stepFree = form.querySelector('[data-campus-map-route-step-free]')
    const here = form.querySelector('[data-campus-map-route-here]')
    const status = form.querySelector('[data-campus-map-route-status]')
    const summary = result.querySelector('[data-campus-map-route-summary]')
    const notes = result.querySelector('[data-campus-map-route-notes]')
    const steps = result.querySelector('[data-campus-map-route-steps]')
    const error = result.querySelector('[data-campus-map-route-error]')
    const tools = result.querySelector('[data-campus-map-route-tools]')
    const floors = result.querySelector('[data-campus-map-route-floors]')
    const directoryUrl = form.dataset.directoryUrl ?? null
    const options = [...from.options].filter((option) => option.value !== '').map((option) => ({
        id: option.value,
        title: option.textContent.trim(),
        lat: readNumber(option.dataset.lat),
        lng: readNumber(option.dataset.lng),
    }))
    let asked = 0
    let shown = null

    /**
     * Fill a list with one item per text.
     *
     * @param {HTMLElement} list The list.
     * @param {string[]} texts The items.
     */
    function fill(list, texts) {
        list.replaceChildren(
            ...texts.map((text) => {
                const item = document.createElement('li')
                item.textContent = text

                return item
            }),
        )
    }

    /**
     * Show a route: its summary, notes and steps, and its line on the map.
     *
     * @param {object} route The route the endpoint answered with.
     */
    function showRoute(route) {
        const line = `${route.from?.title ?? ''} to ${route.to?.title ?? ''}: ${route.summary}`
        summary.textContent = line
        const texts = Array.isArray(route.notes) ? route.notes.filter((note) => typeof note === 'string') : []
        fill(notes, texts)
        notes.hidden = texts.length === 0
        fill(steps, route.steps.map((step) => step.instruction))
        steps.hidden = false
        error.hidden = true
        tools.hidden = false
        // A route that goes inside links to the floor plans it is drawn on
        floors.hidden = typeof route.floor_plans_url !== 'string'
        floors.querySelector('a').setAttribute('href', floors.hidden ? '' : route.floor_plans_url)
        shown = route
        result.hidden = false
        status.textContent = `Route found. ${line}`
        map?.showRoute(route)
    }

    /**
     * Show why there is no route, with the directory link when there is one.
     *
     * @param {string} message What went wrong.
     * @param {string|null} link The directory's URL.
     */
    function showFailure(message, link) {
        summary.textContent = 'No route to show'
        fill(notes, [])
        notes.hidden = true
        fill(steps, [])
        steps.hidden = true
        error.replaceChildren(document.createTextNode(message))
        if (link) {
            const anchor = document.createElement('a')
            anchor.href = link
            anchor.textContent = 'Find the place in the directory'
            error.append(' ', anchor)
        }
        error.hidden = false
        tools.hidden = true
        floors.hidden = true
        shown = null
        result.hidden = false
        status.textContent = message
        map?.clearRoute()
    }

    // Ask for a route when the form is sent, showing only the answer to the latest question
    form.addEventListener('submit', async (event) => {
        event.preventDefault()

        // A new question, even one asked wrongly, makes any answer still on its way stale
        const question = ++asked
        if (from.value === '' || to.value === '') {
            showFailure('Choose a start and a destination from the list of places.', null)
            ;(from.value === '' ? from : to).focus()

            return
        }

        status.textContent = 'Finding a route.'
        let body = null
        try {
            const response = await fetch(routeRequestUrl(form.getAttribute('action'), { from: from.value, to: to.value, stepFree: stepFree.checked }, window.location.origin), {
                headers: { Accept: 'application/json' },
            })
            body = await response.json().catch(() => null)
        } catch {
            body = null
        }
        if (question !== asked) {
            return
        }

        const answer = readRouteAnswer(body, directoryUrl)
        if (answer.ok) {
            showRoute(answer.route)
        } else {
            showFailure(answer.message, answer.directoryUrl)
        }
    })

    // Print the route alone: the print styles show only the result marked for printing, and never the map.
    // The marks come off once printing is over, which a browser whose print() returns at once says only
    // through `afterprint` or the end of the print media query, never when print() returns
    tools.querySelector('[data-campus-map-route-print]').addEventListener('click', () => {
        const media = window.matchMedia('print')
        const done = () => {
            delete document.documentElement.dataset.campusMapPrinting
            delete result.dataset.campusMapPrinting
            window.removeEventListener('afterprint', done)
            media.removeEventListener('change', ended)
        }
        const ended = (event) => {
            if (!event.matches) {
                done()
            }
        }
        document.documentElement.dataset.campusMapPrinting = ''
        result.dataset.campusMapPrinting = ''
        window.addEventListener('afterprint', done)
        media.addEventListener('change', ended)
        window.print()
    })

    // Copy the steps as plain text, to paste into a message or a note
    tools.querySelector('[data-campus-map-route-copy]').addEventListener('click', async () => {
        if (!shown) {
            return
        }
        try {
            await navigator.clipboard.writeText(routeText(shown))
            status.textContent = 'The steps are copied.'
        } catch {
            status.textContent = 'The steps could not be copied here. Select them in the list to copy them.'
        }
    })

    // Start from the place nearest the visitor, once they ask; the position stays in this page
    here.addEventListener('click', () => {
        if (!('geolocation' in navigator)) {
            status.textContent = 'This browser cannot share your location. Choose a start from the list.'

            return
        }
        status.textContent = 'Finding your location.'
        navigator.geolocation.getCurrentPosition(
            (position) => {
                const id = nearestPlace(options, position.coords.latitude, position.coords.longitude)
                const place = options.find((option) => option.id === id)
                if (!place) {
                    status.textContent = 'No place with a location could be chosen. Choose a start from the list.'

                    return
                }
                from.value = place.id
                status.textContent = `Start set to ${place.title}, the place nearest you.`
            },
            () => {
                status.textContent = 'Your location could not be found. Choose a start from the list.'
            },
            { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 },
        )
    })

    form.hidden = false
}

// Enhance every campus map on the page; one that fails leaves the others, and its own list, alone
for (const root of document.querySelectorAll('[data-campus-map]')) {
    let map = null
    try {
        map = enhance(root)
    } catch (error) {
        console.error('Campus map: the map could not be drawn; the list of places is complete.', error)
    }
    try {
        enhanceRoutes(root, map)
    } catch (error) {
        console.error('Campus map: the route form could not be shown; the list of places is complete.', error)
    }
}
