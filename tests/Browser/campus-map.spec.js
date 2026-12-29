// The campus map block in a browser (UAMS-Web/aether-campus-wayfinding#11): the list without
// JavaScript, the map and the list selecting the same place, keyboard use with no trap, and the
// list left whole when the map cannot be drawn. The pages are the real tag's output, written by
// tests/Browser/CampusMapPagesTest.php; `npm run test:browser` runs both.
import { expect, test } from '@playwright/test'
import { tabTo } from './support/accessibility.js'

// The seeded places in list order, and the two with a point of their own
const TITLES = ['Cafe 2', 'Cafe 10', 'Pharmacy']
const MARKERS = ['Cafe 10, Food', 'Pharmacy, Patient services']

/**
 * The block on the page.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
function block(page) {
    return page.locator('[data-campus-map]')
}

/**
 * A place's list item.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string} id The place's entry id.
 */
function item(page, id) {
    return page.locator(`[data-campus-map-place][data-place-id="${id}"]`)
}

test.describe('without JavaScript', () => {
    test.use({ javaScriptEnabled: false })

    test('lists every place, and shows no control that cannot work', async ({ page }) => {
        await page.goto('/map.html')

        await expect(block(page).locator('[data-campus-map-place] h3')).toHaveText(TITLES)
        await expect(block(page).getByRole('button')).toHaveCount(0)
        await expect(block(page).locator('[data-campus-map-canvas]')).toBeHidden()
    })
})

test.describe('with the map', () => {
    test('opens on the map, with one named marker for each place with a point', async ({ page }) => {
        await page.goto('/map.html')

        await expect(page.getByRole('button', { name: 'Hide map' })).toHaveAttribute('aria-expanded', 'true')
        await expect(block(page).locator('[data-campus-map-canvas]')).toBeVisible()
        await expect(page.getByLabel('Map: Campus map')).toBeVisible()
        await expect(block(page).locator('.campus-map__marker')).toHaveCount(MARKERS.length)
        for (const name of MARKERS) {
            await expect(page.getByRole('button', { name, exact: true })).toBeVisible()
        }
        await expect(block(page).locator('[data-campus-map-place] h3')).toHaveText(TITLES)
    })

    test('selecting a marker selects its place in the list', async ({ page }) => {
        await page.goto('/map.html')

        await page.getByRole('button', { name: 'Pharmacy, Patient services', exact: true }).click()

        await expect(item(page, 'poi-pharmacy')).toHaveAttribute('aria-current', 'true')
        await expect(item(page, 'poi-pharmacy')).toBeFocused()
        await expect(block(page).getByRole('status')).toHaveText('Selected Pharmacy, Patient services.')
    })

    test('showing a place from the list selects its marker', async ({ page }) => {
        await page.goto('/map.html')

        await page.getByRole('button', { name: 'Show Cafe 10 on the map' }).click()

        const marker = page.getByRole('button', { name: 'Cafe 10, Food', exact: true })
        await expect(marker).toHaveAttribute('aria-current', 'true')
        await expect(marker).toBeFocused()
        await expect(item(page, 'poi-cafe')).toHaveAttribute('aria-current', 'true')
        await expect(page.getByRole('button', { name: 'Pharmacy, Patient services', exact: true })).not.toHaveAttribute('aria-current')
    })

    test('showing a place from far down the list brings the map into view', async ({ page }) => {
        await page.setViewportSize({ width: 360, height: 480 })
        await page.goto('/map.html')
        await expect(block(page).locator('.campus-map__marker[tabindex="0"]')).toHaveCount(MARKERS.length)
        // Stand in for a long list: push the places a screen and a half below the map
        await page.addStyleTag({ content: '.campus-map__list { padding-block-start: 720px; }' })
        await page.getByRole('button', { name: 'Show Pharmacy on the map' }).scrollIntoViewIfNeeded()
        await expect(block(page).locator('[data-campus-map-canvas]')).not.toBeInViewport()

        await page.getByRole('button', { name: 'Show Pharmacy on the map' }).click()

        const marker = page.getByRole('button', { name: 'Pharmacy, Patient services', exact: true })
        await expect(marker).toBeFocused()
        await expect(marker).toBeInViewport()
    })

    test('starts on the list when the block asks, and opens the map from a place', async ({ page }) => {
        await page.goto('/list.html')

        const toggle = page.getByRole('button', { name: 'Show map' })
        await expect(toggle).toHaveAttribute('aria-expanded', 'false')
        await expect(block(page).locator('[data-campus-map-canvas]')).toBeHidden()

        await page.getByRole('button', { name: 'Show Pharmacy on the map' }).click()

        await expect(page.getByRole('button', { name: 'Hide map' })).toHaveAttribute('aria-expanded', 'true')
        await expect(page.getByRole('button', { name: 'Pharmacy, Patient services', exact: true })).toHaveAttribute('aria-current', 'true')
    })
})

test('moves the map in each direction with single clicks, without dragging', async ({ page }) => {
    await page.goto('/map.html')
    const marker = page.getByRole('button', { name: 'Cafe 10, Food', exact: true })
    await expect(block(page).locator('.campus-map__marker[tabindex="0"]')).toHaveCount(MARKERS.length)

    // Where the marker is once the map has stopped moving
    const settled = async () => {
        let last = null
        for (;;) {
            const box = await marker.boundingBox()
            if (last && box.x === last.x && box.y === last.y) {
                return box
            }
            last = box
            await page.waitForTimeout(300)
        }
    }

    // Each button moves the view one step that way, so the marker moves the other way on screen
    for (const [name, dx, dy] of [['Move map east', -1, 0], ['Move map west', 1, 0], ['Move map south', 0, -1], ['Move map north', 0, 1]]) {
        const before = await settled()
        await page.getByRole('button', { name, exact: true }).click()
        await expect
            .poll(async () => {
                const after = await marker.boundingBox()
                return [Math.sign(Math.round((after.x - before.x) / 60)), Math.sign(Math.round((after.y - before.y) / 60))]
            })
            .toEqual([dx, dy])
    }
})

test('keeps the map north-up and flat under a right-drag and the Shift-arrow keys', async ({ page }) => {
    await page.goto('/map.html')
    await expect(block(page).locator('.campus-map__marker[tabindex="0"]')).toHaveCount(MARKERS.length)

    // The angle from one marker to the other, which a rotation would change
    const angle = async () => {
        const [a, b] = await Promise.all(MARKERS.map((name) => page.getByRole('button', { name, exact: true }).boundingBox()))
        return Math.round((Math.atan2(b.y - a.y, b.x - a.x) * 180) / Math.PI)
    }
    const before = await angle()

    // A right-drag across the map, which MapLibre's defaults read as a rotation
    const canvas = await page.getByRole('region', { name: 'Map: Campus map' }).boundingBox()
    await page.mouse.move(canvas.x + canvas.width / 2, canvas.y + canvas.height / 2)
    await page.mouse.down({ button: 'right' })
    await page.mouse.move(canvas.x + canvas.width / 2 + 200, canvas.y + canvas.height / 2 + 120, { steps: 10 })
    await page.mouse.up({ button: 'right' })

    // And Shift with the arrow keys, the keyboard's rotation
    await page.getByRole('region', { name: 'Map: Campus map' }).focus()
    for (let press = 0; press < 4; press++) {
        await page.keyboard.press('Shift+ArrowLeft')
    }
    await page.waitForTimeout(1000)

    expect(await angle()).toBe(before)
})

test.describe('from the keyboard', () => {
    test('reaches every control in order, and leaves the block both ways', async ({ page }) => {
        await page.goto('/map.html')
        await expect(block(page).locator('.campus-map__marker')).toHaveCount(MARKERS.length)

        // Tab from the link before the block until focus reaches the link after it
        await page.locator('#before').focus()
        const visited = []
        for (let step = 0; step < 40; step++) {
            await page.keyboard.press('Tab')
            const name = await page.evaluate(() => {
                const el = document.activeElement
                return el?.id === 'after' ? '#after' : (el?.getAttribute('aria-label') ?? el?.textContent?.trim() ?? '')
            })
            visited.push(name)
            if (name === '#after') {
                break
            }
        }

        expect(visited.at(-1)).toBe('#after')
        for (const name of ['Hide map', 'Show my location', 'Map: Campus map', 'Zoom in', 'Zoom out', ...MARKERS, 'Show Cafe 10 on the map', 'Show Pharmacy on the map']) {
            expect(visited).toContain(name)
        }
        expect(visited.indexOf('Hide map')).toBeLessThan(visited.indexOf('Show Cafe 10 on the map'))
        expect(visited.indexOf(MARKERS[0])).toBeLessThan(visited.indexOf(MARKERS[1]))

        // And back out the other way
        for (let step = 0; step < visited.length; step++) {
            await page.keyboard.press('Shift+Tab')
        }
        await expect(page.locator('#before')).toBeFocused()
    })

    test('moves between a place and its marker with Enter', async ({ page }) => {
        await page.goto('/map.html')

        await page.getByRole('button', { name: 'Show Cafe 10 on the map' }).focus()
        await page.keyboard.press('Enter')
        const marker = page.getByRole('button', { name: 'Cafe 10, Food', exact: true })
        await expect(marker).toBeFocused()

        await page.keyboard.press('Enter')
        await expect(item(page, 'poi-cafe')).toBeFocused()
        await expect(item(page, 'poi-cafe')).toHaveAttribute('aria-current', 'true')
    })

    test('finds a place on the map from the page start, showing focus at every stop', async ({ page }) => {
        await page.goto('/map.html')
        await expect(block(page).locator('.campus-map__marker')).toHaveCount(MARKERS.length)

        // Through the map's controls, canvas and markers to the place, then to its marker
        await tabTo(page, page.getByRole('button', { name: 'Show Pharmacy on the map' }))
        await page.keyboard.press('Enter')
        await expect(page.getByRole('button', { name: 'Pharmacy, Patient services', exact: true })).toBeFocused()
        await tabTo(page, page.locator('#after'))
    })

    test('keeps Tab off markers outside the map after it is panned and zoomed', async ({ page }) => {
        await page.goto('/map.html')
        await expect(block(page).locator('.campus-map__marker')).toHaveCount(MARKERS.length)

        // Once the map has loaded, both markers are in view and reachable
        await expect(block(page).locator('.campus-map__marker[tabindex="0"]')).toHaveCount(MARKERS.length)

        // Zoom in and move the map from the keyboard until neither marker is inside the visible map
        const outside = () =>
            page.evaluate(() => {
                const view = document.querySelector('[data-campus-map-canvas]').getBoundingClientRect()
                return [...document.querySelectorAll('.campus-map__marker')].every((marker) => {
                    const box = marker.getBoundingClientRect()
                    return box.right <= view.left || box.left >= view.right || box.bottom <= view.top || box.top >= view.bottom
                })
            })
        await page.getByRole('region', { name: 'Map: Campus map' }).focus()
        for (let press = 0; press < 60 && !(await outside()); press++) {
            await page.keyboard.press(press % 3 === 0 ? 'Equal' : 'ArrowLeft')
            await page.waitForTimeout(250)
        }
        expect(await outside()).toBe(true)
        await expect(block(page).locator('.campus-map__marker[tabindex="0"]')).toHaveCount(0)

        // Every stop on the way out of the block is inside the visible map, or outside the map altogether
        const stops = await tabTo(page, page.locator('#after'))
        expect(stops.filter((stop) => MARKERS.some((name) => stop.includes(name)))).toEqual([])

        // A place's button still brings its marker into view, with focus on it
        await page.getByRole('button', { name: 'Show Pharmacy on the map' }).click()
        const marker = page.getByRole('button', { name: 'Pharmacy, Patient services', exact: true })
        await expect(marker).toBeFocused()
        await expect(marker).toBeInViewport()
        await expect(marker).toHaveAttribute('tabindex', '0')
    })

    test('closes and reopens the map from its toggle', async ({ page }) => {
        await page.goto('/map.html')

        await page.getByRole('button', { name: 'Hide map' }).focus()
        await page.keyboard.press('Enter')
        await expect(page.getByRole('button', { name: 'Show map' })).toHaveAttribute('aria-expanded', 'false')
        await expect(block(page).locator('[data-campus-map-canvas]')).toBeHidden()

        await page.keyboard.press('Enter')
        await expect(page.getByRole('button', { name: 'Hide map' })).toHaveAttribute('aria-expanded', 'true')
        await expect(block(page).locator('[data-campus-map-canvas]')).toBeVisible()
    })
})

/**
 * Take WebGL away from the page, as a browser without it has none.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
async function withoutWebGl(page) {
    await page.addInitScript(() => {
        const getContext = HTMLCanvasElement.prototype.getContext
        HTMLCanvasElement.prototype.getContext = function (type, ...rest) {
            return /webgl/i.test(type) ? null : getContext.call(this, type, ...rest)
        }
    })
}

test.describe('when the map cannot be drawn', () => {
    const FAILED = 'The map cannot be shown here. The list of places is complete.'

    test('a place asked for without WebGL takes focus, and the message stays', async ({ page }) => {
        await withoutWebGl(page)
        await page.goto('/list.html')
        await page.getByRole('button', { name: 'Show Pharmacy on the map' }).click()

        await expect(item(page, 'poi-pharmacy')).toBeFocused()
        await expect(block(page).getByRole('status')).toHaveText(FAILED)
    })

    test('a place asked for without WebGL takes focus in a browser that does not focus a clicked button', async ({ page }) => {
        await withoutWebGl(page)
        await page.goto('/list.html')

        // A click from a script leaves the focus where it is, as a click does in Safari
        await page.getByRole('button', { name: 'Show Pharmacy on the map' }).evaluate((button) => button.click())

        await expect(item(page, 'poi-pharmacy')).toBeFocused()
        await expect(block(page).getByRole('status')).toHaveText(FAILED)
    })

    test('a place asked for from a style that fails to load takes focus back from its marker', async ({ page }) => {
        await page.goto('/missing-style-list.html')
        await page.getByRole('button', { name: 'Show Pharmacy on the map' }).click()

        await expect(block(page).getByRole('status')).toHaveText(FAILED)
        await expect(item(page, 'poi-pharmacy')).toBeFocused()
    })

    test('the map opened from its toggle leaves focus on the list', async ({ page }) => {
        await withoutWebGl(page)
        await page.goto('/list.html')
        await page.getByRole('button', { name: 'Show map' }).click()

        await expect(block(page).getByRole('status')).toHaveText(FAILED)
        await expect(block(page).locator('[data-campus-map-list]')).toBeFocused()
    })

    test('a map that fails while the page loads leaves focus alone', async ({ page }) => {
        await page.goto('/missing-style.html')

        await expect(block(page).getByRole('status')).toHaveText(FAILED)
        await expect(page.locator('body')).toBeFocused()
    })

    test('a tile that fails while the map opens leaves the map, and says so', async ({ page }) => {
        await page.route('**/tiles/**', (route) => route.fulfill({ status: 500, body: '' }))
        await page.goto('/route-tiles.html')

        await expect(block(page).locator('[data-campus-map-status]')).toHaveText('Part of the map could not be loaded. The list of places is complete.')
        await expect(block(page).locator('[data-campus-map-canvas]')).toBeVisible()
        await expect(page.getByRole('button', { name: 'Hide map' })).toBeVisible()
    })

    test('a browser without WebGL keeps the whole list and loses the map controls', async ({ page }) => {
        await withoutWebGl(page)
        await page.goto('/map.html')

        await expect(block(page).getByRole('status')).toHaveText('The map cannot be shown here. The list of places is complete.')
        await expect(block(page).getByRole('button')).toHaveCount(0)
        await expect(block(page).locator('[data-campus-map-canvas]')).toBeHidden()
        await expect(block(page).locator('[data-campus-map-place] h3')).toHaveText(TITLES)
    })

    test('a map style that fails to load keeps the whole list and loses the map controls', async ({ page }) => {
        await page.goto('/missing-style.html')

        await expect(block(page).getByRole('status')).toHaveText('The map cannot be shown here. The list of places is complete.')
        await expect(block(page).getByRole('button')).toHaveCount(0)
        await expect(block(page).locator('[data-campus-map-place] h3')).toHaveText(TITLES)
    })
})
