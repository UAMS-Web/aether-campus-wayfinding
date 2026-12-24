import { describe, expect, it } from 'vitest'
import { initialView, markerLabel, readNumber, readPlace, siblingUrl } from './places.js'

describe('readNumber', () => {
    it('reads a finite number', () => {
        expect(readNumber('34.75')).toBe(34.75)
        expect(readNumber('-92.32')).toBe(-92.32)
        expect(readNumber('0')).toBe(0)
    })

    it('refuses missing, blank and non-numeric text rather than reading it as 0', () => {
        expect(readNumber(undefined)).toBeNull()
        expect(readNumber('')).toBeNull()
        expect(readNumber('  ')).toBeNull()
        expect(readNumber('north')).toBeNull()
        expect(readNumber('Infinity')).toBeNull()
    })
})

describe('readPlace', () => {
    it('reads a place with a point', () => {
        expect(readPlace({ placeId: 'a', title: 'Pharmacy', category: 'Services', lat: '34.75', lng: '-92.32' })).toEqual({
            id: 'a',
            title: 'Pharmacy',
            category: 'Services',
            lat: 34.75,
            lng: -92.32,
        })
    })

    it('drops a half or out-of-range point, keeping the place for the list', () => {
        expect(readPlace({ placeId: 'a', title: 'A', lat: '34.75' })).toMatchObject({ lat: null, lng: null, category: null })
        expect(readPlace({ placeId: 'a', title: 'A', lat: '91', lng: '0' })).toMatchObject({ lat: null, lng: null })
        expect(readPlace({ placeId: 'a', title: 'A', lat: '0', lng: '-181' })).toMatchObject({ lat: null, lng: null })
        expect(readPlace({ placeId: 'a', title: 'A', lat: '90', lng: '-180' })).toMatchObject({ lat: 90, lng: -180 })
    })
})

describe('markerLabel', () => {
    it('names the place, then its category when it has one', () => {
        expect(markerLabel({ title: 'Pharmacy', category: 'Services' })).toBe('Pharmacy, Services')
        expect(markerLabel({ title: 'Pharmacy', category: null })).toBe('Pharmacy')
    })
})

describe('initialView', () => {
    const a = { lat: 34.75, lng: -92.32 }
    const b = { lat: 34.76, lng: -92.3 }
    const none = { lat: null, lng: null }

    it('opens on the starting building when it has a point', () => {
        expect(initialView([a, b], { lat: 1, lng: 2 })).toEqual({ center: [2, 1] })
    })

    it('fits the places when the starting building has no point', () => {
        expect(initialView([a, none, b], none)).toEqual({ bounds: [[-92.32, 34.75], [-92.3, 34.76]] })
        expect(initialView([b, a], null)).toEqual({ bounds: [[-92.32, 34.75], [-92.3, 34.76]] })
    })

    it('centers on a single place', () => {
        expect(initialView([none, a], null)).toEqual({ center: [-92.32, 34.75] })
    })

    it('has no view when nothing has a point', () => {
        expect(initialView([none], null)).toBeNull()
        expect(initialView([], { lat: 1, lng: null })).toBeNull()
    })
})

describe('siblingUrl', () => {
    it('names a file beside another, dropping the query and fragment', () => {
        expect(siblingUrl('https://example.test/vendor/x/frontend/campus-map.js', 'w.mjs')).toBe('https://example.test/vendor/x/frontend/w.mjs')
        expect(siblingUrl('https://example.test/f/campus-map.js?v=2#top', 'w.mjs')).toBe('https://example.test/f/w.mjs')
        expect(siblingUrl('https://example.test/f/', 'w.mjs')).toBe('https://example.test/f/w.mjs')
    })
})
