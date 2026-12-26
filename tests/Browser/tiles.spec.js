// The file the add-on's tile builder writes, read by the libraries a map reads it with: PMTiles
// for the file, and the vector tile reader MapLibre uses for its tiles. tests/Browser/
// CampusMapPagesTest.php builds it from tests/Fixtures/campus-data; `npm run test:browser` runs both.
import { expect, test } from '@playwright/test'
import { VectorTile } from '@mapbox/vector-tile'
import { PbfReader as Pbf } from 'pbf'
import { readFile } from 'node:fs/promises'
import { PMTiles } from 'pmtiles'

const file = new URL('../../storage/browser-pages/campus.pmtiles', import.meta.url)

/**
 * The tile holding a place, at a zoom.
 *
 * @param {number} lng The longitude.
 * @param {number} lat The latitude.
 * @param {number} zoom The zoom.
 */
function tileAt(lng, lat, zoom) {
    const scale = 2 ** zoom
    const y = (1 - Math.asinh(Math.tan((lat * Math.PI) / 180)) / Math.PI) / 2

    return [zoom, Math.floor(((lng + 180) / 360) * scale), Math.floor(y * scale)]
}

test('a map library reads the built tiles', async () => {
    const bytes = await readFile(file)
    const archive = new PMTiles({
        getKey: () => 'campus',
        getBytes: async (offset, length) => ({ data: new Uint8Array(bytes.subarray(offset, offset + length)).slice().buffer }),
    })

    const header = await archive.getHeader()
    expect([header.minZoom, header.maxZoom, header.tileType]).toEqual([14, 16, 1])
    expect(header.minLon).toBeCloseTo(-20.03, 5)
    expect(header.maxLat).toBeCloseTo(10.06, 5)
    expect((await archive.getMetadata()).vector_layers.map((layer) => layer.id)).toEqual(['buildings', 'paths'])

    for (const zoom of [14, 15, 16]) {
        const answer = await archive.getZxy(...tileAt(-20.0205, 10.0505, zoom))
        const tile = new VectorTile(new Pbf(new Uint8Array(answer.data)))
        const [z, x, y] = tileAt(-20.0205, 10.0505, zoom)

        const hall = tile.layers.buildings.feature(0)
        expect(hall.properties).toEqual({ name: 'Example Hall', levels: 3, height: 12.5, open: true })
        const rings = hall.toGeoJSON(x, y, z).geometry
        expect(rings.type).toBe('Polygon')
        expect(rings.coordinates).toHaveLength(2)

        const features = Array.from({ length: tile.layers.paths.length }, (_, i) => tile.layers.paths.feature(i))
        const door = features.find((feature) => feature.properties.name === 'Example Door').toGeoJSON(x, y, z)
        expect(door.properties.floor).toBe(-1)
        expect(door.geometry.coordinates[0]).toBeCloseTo(-20.0205, 4)
        expect(door.geometry.coordinates[1]).toBeCloseTo(10.0505, 4)
        expect(features.some((feature) => feature.properties.name === 'Example Walk' && feature.type === 2)).toBe(true)
    }
})
