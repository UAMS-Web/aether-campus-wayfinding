import { describe, expect, it } from 'vitest'
import { searchesInPlace, searchQuery } from './search.js'

describe('searchQuery', () => {
    it('keeps the filled fields, trimmed and encoded', () => {
        expect(searchQuery([['q', '  main pharmacy '], ['category', 'services']])).toBe('?q=main+pharmacy&category=services')
    })

    it('drops a field left empty or blank', () => {
        expect(searchQuery([['q', '   '], ['category', 'food']])).toBe('?category=food')
    })

    it('asks for the plain list when every field is empty', () => {
        expect(searchQuery([['q', ''], ['category', '']])).toBe('')
    })

    it('encodes characters a query would otherwise misread', () => {
        expect(searchQuery([['q', 'a&b=c <d>']])).toBe('?q=a%26b%3Dc+%3Cd%3E')
    })
})

describe('searchesInPlace', () => {
    it('searches in place for a plain click or submit', () => {
        expect(searchesInPlace({})).toBe(true)
        expect(searchesInPlace({ button: 0 })).toBe(true)
    })

    it('leaves a click that asks for a new tab or window to the browser', () => {
        for (const key of ['metaKey', 'ctrlKey', 'shiftKey', 'altKey']) {
            expect(searchesInPlace({ button: 0, [key]: true })).toBe(false)
        }
        expect(searchesInPlace({ button: 1 })).toBe(false)
    })
})
