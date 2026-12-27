import { describe, expect, it } from 'vitest'
import { UNREACHABLE, nearestPlace, readRouteAnswer, routeBounds, routeRequestUrl, routeText } from './route.js'

const route = {
    from: { title: 'Cafe 10' },
    to: { title: 'Pharmacy' },
    summary: '156 m, about 3 minutes on foot',
    steps: [{ instruction: 'Start at Cafe 10.', meters: 0 }],
    geometry: { type: 'LineString', coordinates: [[-20.022, 10.052], [-20.021, 10.051]] },
}

describe('routeRequestUrl', () => {
    it('names both places, and the step-free option only when it is on', () => {
        expect(routeRequestUrl('/!/aether-campus-wayfinding/route', { from: 'a b', to: 'c', stepFree: true }, 'https://example.test')).toBe(
            'https://example.test/!/aether-campus-wayfinding/route?from=a+b&to=c&step_free=1',
        )
        expect(routeRequestUrl('/!/aether-campus-wayfinding/route', { from: 'a', to: 'c', stepFree: false }, 'https://example.test')).toBe(
            'https://example.test/!/aether-campus-wayfinding/route?from=a&to=c',
        )
    })
})

describe('readRouteAnswer', () => {
    it('reads a route', () => {
        expect(readRouteAnswer({ status: 'ok', route }, null)).toEqual({ ok: true, route })
    })

    it('reads a failure with its message and link', () => {
        expect(readRouteAnswer({ status: 'failed', reason: 'no_route', message: 'No route connects A and B.', directory_url: '/places' }, '/other')).toEqual({
            ok: false,
            message: 'No route connects A and B.',
            directoryUrl: '/places',
        })
    })

    it('falls back to the block\'s directory link, and to no link', () => {
        expect(readRouteAnswer({ status: 'failed', message: 'x', directory_url: null }, '/places').directoryUrl).toBe('/places')
        expect(readRouteAnswer({ status: 'failed', message: 'x', directory_url: null }, '').directoryUrl).toBeNull()
    })

    it('says the endpoint cannot be reached for anything it cannot read', () => {
        // Each route lacks one thing the page draws or lists
        const unreadable = [
            { summary: undefined },
            { from: { title: 3 } },
            { to: undefined },
            { steps: 'x' },
            { steps: [{}] },
            { geometry: { coordinates: 'x' } },
            { geometry: { coordinates: [[1, 2]] } },
            { geometry: { coordinates: [[1, 2], ['a', 2]] } },
        ].map((fault) => ({ status: 'ok', route: { ...route, ...fault } }))

        for (const body of [null, 'oops', { status: 'ok' }, ...unreadable, { status: 'failed', message: '  ' }]) {
            expect(readRouteAnswer(body, null)).toEqual({ ok: false, message: UNREACHABLE, directoryUrl: null })
        }
    })
})

describe('routeText', () => {
    it('writes the summary, the notes and the numbered steps', () => {
        expect(routeText({ ...route, notes: ['This route has steps; the steps below say where.'], steps: [{ instruction: 'Start at Cafe 10.' }, { instruction: 'Arrive at Pharmacy.' }] })).toBe(
            'Cafe 10 to Pharmacy: 156 m, about 3 minutes on foot\n\nThis route has steps; the steps below say where.\n\n1. Start at Cafe 10.\n2. Arrive at Pharmacy.',
        )
    })

    it('leaves out an empty or unreadable list of notes', () => {
        expect(routeText({ ...route, notes: [] })).toBe('Cafe 10 to Pharmacy: 156 m, about 3 minutes on foot\n\n1. Start at Cafe 10.')
        expect(routeText({ ...route, notes: 'x' })).toBe(routeText({ ...route, notes: [] }))
    })
})

describe('routeBounds', () => {
    it('boxes the line', () => {
        expect(routeBounds([[-20.022, 10.052], [-20.0225, 10.0505], [-20.021, 10.051]])).toEqual([[-20.0225, 10.0505], [-20.021, 10.052]])
    })
})

describe('nearestPlace', () => {
    it('chooses the nearest place with a point', () => {
        const places = [
            { id: 'far', lat: 10.06, lng: -20.03 },
            { id: 'none', lat: null, lng: null },
            { id: 'near', lat: 10.0511, lng: -20.0211 },
            { id: 'farther', lat: 10.07, lng: -20.04 },
        ]
        expect(nearestPlace(places, 10.051, -20.021)).toBe('near')
        expect(nearestPlace([{ id: 'none', lat: null, lng: null }], 10, 20)).toBeNull()
    })
})
