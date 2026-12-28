import { describe, expect, it } from 'vitest'
import { announcement, floorAt, floorOf, retitled, switchesInPlace, withFloor } from './switcher.js'

const base = 'https://example.test/campus/buildings/central/floors/level-1'
const links = [
    { floor: 'level-1', href: '/campus/buildings/central/floors/level-1' },
    { floor: 'level-2', href: 'https://example.test/campus/buildings/central/floors/level-2' },
]

describe('announcement', () => {
    it('names the floor and the building', () => {
        expect(announcement('Level 2', 'Central Building')).toBe('Showing Level 2, Central Building.')
    })

    it('names the floor alone when there is no building name', () => {
        expect(announcement('Level 2', '')).toBe('Showing Level 2.')
    })
})

describe('floorAt', () => {
    it('finds the floor whose link has the address, relative or absolute', () => {
        expect(floorAt(links, '/campus/buildings/central/floors/level-2', base)).toBe('level-2')
        expect(floorAt(links, base, base)).toBe('level-1')
    })

    it('reads an address with a trailing slash as the same page', () => {
        expect(floorAt(links, '/campus/buildings/central/floors/level-2/', base)).toBe('level-2')
    })

    it('ignores the query and fragment', () => {
        expect(floorAt(links, '/campus/buildings/central/floors/level-2?from=qr#top', base)).toBe('level-2')
    })

    it('finds nothing for an address no link has', () => {
        expect(floorAt(links, '/campus/buildings/central', base)).toBeNull()
        expect(floorAt(links, '/campus/buildings/central/floors/level-3', base)).toBeNull()
    })
})

describe('withFloor and floorOf', () => {
    it("records a floor beside other views' floors and the rest of the state", () => {
        const state = withFloor(withFloor({ other: 1 }, 'floor-plans-1', 'level-1'), 'floor-plans-2', 'level-4')

        expect(state).toEqual({ other: 1, floorPlans: { 'floor-plans-1': 'level-1', 'floor-plans-2': 'level-4' } })
        expect(floorOf(withFloor(state, 'floor-plans-1', 'level-2'), 'floor-plans-1')).toBe('level-2')
        expect(floorOf(withFloor(state, 'floor-plans-1', 'level-2'), 'floor-plans-2')).toBe('level-4')
    })

    it('finds nothing where the entry recorded nothing for the view', () => {
        for (const state of [null, undefined, 'text', {}, { floorPlans: 'level-1' }, { floorPlans: { 'floor-plans-2': 'level-1' } }]) {
            expect(floorOf(state, 'floor-plans-1')).toBeNull()
        }
        expect(withFloor({ floorPlans: 'level-1' }, 'floor-plans-1', 'level-2')).toEqual({ floorPlans: { 'floor-plans-1': 'level-2' } })
    })
})

describe('switchesInPlace', () => {
    const click = { button: 0, metaKey: false, ctrlKey: false, shiftKey: false, altKey: false, defaultPrevented: false }

    it('switches on a plain primary click', () => {
        expect(switchesInPlace(click)).toBe(true)
    })

    it('leaves a modified, secondary or already handled click to the browser', () => {
        for (const change of [{ metaKey: true }, { ctrlKey: true }, { shiftKey: true }, { altKey: true }, { button: 1 }, { defaultPrevented: true }]) {
            expect(switchesInPlace({ ...click, ...change })).toBe(false)
        }
    })
})

describe('retitled', () => {
    it('swaps the floor at the start of the title', () => {
        expect(retitled('Level 1, Central Building floor plans', 'Level 1', 'Level 2')).toBe('Level 2, Central Building floor plans')
    })

    it('keeps a title that does not start with the floor', () => {
        expect(retitled('Visit us', 'Level 1', 'Level 2')).toBe('Visit us')
        expect(retitled('Level 10, Central Building floor plans', 'Level 1', 'Level 2')).toBe('Level 10, Central Building floor plans')
        expect(retitled('Level 1, Central Building floor plans', '', 'Level 2')).toBe('Level 1, Central Building floor plans')
    })
})
