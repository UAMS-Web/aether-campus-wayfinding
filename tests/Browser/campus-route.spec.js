// The campus map block's walking routes in a browser (UAMS-Web/aether-campus-wayfinding#12, #13): the
// form hidden without JavaScript, a route listed as text and drawn on the map, the step-free
// option, an entrance as the destination, each failure shown with the page left whole, and the
// steps announced once, printed without the map and copied as text. The
// pages are the real tag's output and the answers are the real endpoint's, both written by
// tests/Browser/CampusMapPagesTest.php; the static server has no endpoint, so each test serves
// the recorded answer in its place.
import { expect, test } from '@playwright/test'
import { tabTo } from './support/accessibility.js'
import { serveRoutes } from './support/routes.js'

/**
 * Choose two places and ask for a route.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string} from The start's title.
 * @param {string} to The destination's title.
 * @param {boolean} stepFree Whether to ask for a step-free route.
 */
async function ask(page, from, to, stepFree = false) {
    await page.getByLabel('From', { exact: true }).selectOption({ label: from })
    await page.getByLabel('To', { exact: true }).selectOption({ label: to })
    await page.getByLabel(/Step-free route/).setChecked(stepFree)
    await page.getByRole('button', { name: 'Show route' }).click()
}

/**
 * Expect the map to hold a route, or none.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {boolean} drawn Whether a route should be drawn.
 */
async function expectDrawn(page, drawn) {
    await expect(page.locator('[data-campus-map]')).toHaveAttribute('data-campus-map-route-drawn', drawn ? /^[1-9]\d*$/ : '0')
}

/**
 * The block's route result.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
function result(page) {
    return page.locator('[data-campus-map-route-result]')
}

test.describe('without JavaScript', () => {
    test.use({ javaScriptEnabled: false })

    test('shows no route form, and every place', async ({ page }) => {
        await page.goto('/route.html')

        await expect(page.locator('[data-campus-map-route]')).toBeHidden()
        await expect(result(page)).toBeHidden()
        await expect(page.locator('[data-campus-map-place]').first()).toBeVisible()
    })
})

test.describe('with the map', () => {
    test('lists the route as steps and draws it with both ends named', async ({ page }) => {
        const asked = await serveRoutes(page)
        await page.goto('/route.html')

        await ask(page, 'Cafe 10', 'Pharmacy')

        await expect(result(page).locator('[data-campus-map-route-summary]')).toHaveText('Cafe 10 to Pharmacy: 156 m, about 3 minutes on foot')
        await expect(result(page).locator('[data-campus-map-route-steps] li').first()).toHaveText('Start at Cafe 10.')
        await expect(result(page).locator('[data-campus-map-route-steps] li').last()).toHaveText('Arrive at Pharmacy.')
        await expect(page.getByRole('status').filter({ hasText: 'Route found.' })).toHaveText('Route found. Cafe 10 to Pharmacy: 156 m, about 3 minutes on foot')
        await expect(result(page).locator('[aria-live], [role="status"], [role="alert"]')).toHaveCount(0)
        await expect(result(page).locator('[data-campus-map-route-notes] li')).toHaveText(['This route has steps; the steps below say where.'])
        await expect(page.getByRole('img', { name: 'Start: Cafe 10' })).toBeVisible()
        await expect(page.getByRole('img', { name: 'Destination: Pharmacy' })).toBeVisible()
        await expectDrawn(page, true)
        expect(asked).toEqual(['/!/aether-campus-wayfinding/route?from=poi-cafe&to=poi-pharmacy'])
    })

    test('asks for a step-free route, and reaches a building at its step-free entrance', async ({ page }) => {
        const asked = await serveRoutes(page)
        await page.goto('/route.html')

        await ask(page, 'Cafe 10', 'Pharmacy', true)
        await expect(result(page).locator('[data-campus-map-route-summary]')).toHaveText('Cafe 10 to Pharmacy: 349 m, about 5 minutes on foot, step-free')
        await expect(result(page).locator('[data-campus-map-route-steps]')).toContainText('along Ramp')

        await ask(page, 'Pharmacy', 'Central Building', true)
        await expect(page.getByRole('img', { name: 'Destination: Central Building, East door' })).toBeVisible()
        await expect(page.getByRole('img', { name: /^Start:/ })).toHaveCount(1)
        expect(asked).toEqual([
            '/!/aether-campus-wayfinding/route?from=poi-cafe&to=poi-pharmacy&step_free=1',
            '/!/aether-campus-wayfinding/route?from=poi-pharmacy&to=building-1&step_free=1',
        ])
    })

    test('says plainly when no step-free route exists, links the directory, and clears the last route', async ({ page }) => {
        await serveRoutes(page)
        await page.goto('/route.html')
        await ask(page, 'Cafe 10', 'Pharmacy')
        await expect(page.getByRole('img', { name: 'Start: Cafe 10' })).toBeVisible()

        await ask(page, 'Cafe 10', 'Bell Tower', true)

        const error = result(page).locator('[data-campus-map-route-error]')
        await expect(error).toContainText('There is no step-free route from Cafe 10 to Bell Tower')
        await expect(error.getByRole('link', { name: 'Find the place in the directory' })).toHaveAttribute('href', '/places')
        await expect(result(page).locator('[data-campus-map-route-steps]')).toBeHidden()
        await expect(page.getByRole('button', { name: 'Print the route' })).toBeHidden()
        await expect(page.getByRole('img', { name: /^(Start|Destination):/ })).toHaveCount(0)
        await expectDrawn(page, false)
        await expect(page.locator('[data-campus-map-place]').first()).toBeVisible()
    })

    for (const [name, from, to, options, message] of [
        ['the same place', 'Cafe 10', 'Cafe 10', {}, 'The start and the destination are the same place. Choose a different destination.'],
        ['a place with no point', 'Cafe 2', 'Pharmacy', {}, 'Cafe 2 has no location on the map yet, so no route can start there.'],
        ['too many requests', 'Cafe 10', 'Pharmacy', { answer: 'rate-limited' }, 'Too many route requests. Wait a minute, then try again.'],
        ['routes unavailable', 'Cafe 10', 'Pharmacy', { answer: 'unavailable' }, 'Routes are not available right now.'],
        ['an answer that is not JSON', 'Cafe 10', 'Pharmacy', { body: '<html>Server error</html>' }, 'Routes cannot be reached right now. The list of places is complete.'],
    ]) {
        test(`shows the message for ${name}, with the directory link, and keeps the list`, async ({ page }) => {
            await serveRoutes(page, options)
            await page.goto('/route.html')

            await ask(page, from, to)

            const error = result(page).locator('[data-campus-map-route-error]')
            await expect(error).toContainText(message)
            await expect(error.getByRole('link', { name: 'Find the place in the directory' })).toHaveAttribute('href', '/places')
            await expect(page.locator('[data-campus-map-route-status]')).toHaveText(message)
            await expect(page.locator('[data-campus-map-place]').first()).toBeVisible()
        })
    }

    test('clears the route from a map still loading tiles', async ({ page }) => {
        // Answer tiles at once until the route is drawn, then hold them back
        const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64')
        let slow = false
        await page.route('**/tiles/**', async (route) => {
            if (slow) {
                await new Promise((resolve) => setTimeout(resolve, 8000))
            }
            await route.fulfill({ status: 200, contentType: 'image/png', body: png }).catch(() => {})
        })
        await serveRoutes(page)
        await page.goto('/route-tiles.html')
        await ask(page, 'Cafe 10', 'Pharmacy')
        await expectDrawn(page, true)

        // Move the map so it waits on tiles, then ask a question with no route
        slow = true
        await page.locator('[data-campus-map-place][data-place-id="poi-tower"] [data-campus-map-show]').click()
        await ask(page, 'Cafe 10', 'Bell Tower', true)

        await expect(result(page).locator('[data-campus-map-route-error]')).toContainText('There is no step-free route')
        await expectDrawn(page, false)
        await expect(page.getByRole('img', { name: /^(Start|Destination):/ })).toHaveCount(0)
    })

    test('drops an answer still on its way when a later question is asked wrongly', async ({ page }) => {
        // Hold the first answer until the second question has been asked
        let release
        const held = new Promise((resolve) => {
            release = resolve
        })
        await page.route(
            (url) => url.pathname === '/!/aether-campus-wayfinding/route',
            async (route) => {
                await held
                const recorded = await (await page.request.get('/routes/poi-cafe.poi-pharmacy.0.json')).json()
                await route.fulfill({ status: recorded.status, json: recorded.body })
            },
        )
        await page.goto('/route.html')
        await ask(page, 'Cafe 10', 'Pharmacy')
        await page.getByLabel('From', { exact: true }).selectOption('')
        await page.getByRole('button', { name: 'Show route' }).click()
        const response = page.waitForResponse((response) => response.url().includes('/route?'))
        release()
        // Give the page time to act on the late answer, if it were to
        await (await response).finished()
        await page.waitForTimeout(250)

        await expect(result(page).locator('[data-campus-map-route-error]')).toBeVisible()
        await expect(result(page).locator('[data-campus-map-route-error]')).toHaveText('Choose a start and a destination from the list of places.')
        await expect(page.locator('[data-campus-map-route-status]')).toHaveText('Choose a start and a destination from the list of places.')
        await expect(page.getByRole('img', { name: /^(Start|Destination):/ })).toHaveCount(0)
    })

    test('says so when the endpoint cannot be reached', async ({ page }) => {
        await serveRoutes(page, { abort: true })
        await page.goto('/route.html')

        await ask(page, 'Cafe 10', 'Pharmacy')

        await expect(result(page).locator('[data-campus-map-route-error]')).toContainText('Routes cannot be reached right now.')
        await expect(page.locator('[data-campus-map-place]').first()).toBeVisible()
    })

    test('asks for both places before asking the endpoint', async ({ page }) => {
        const asked = await serveRoutes(page)
        await page.goto('/route.html')

        await page.getByLabel('To', { exact: true }).selectOption({ label: 'Pharmacy' })
        await page.getByRole('button', { name: 'Show route' }).click()

        await expect(result(page).locator('[data-campus-map-route-error]')).toHaveText('Choose a start and a destination from the list of places.')
        await expect(page.getByLabel('From', { exact: true })).toBeFocused()
        expect(asked).toEqual([])
    })

    test('starts from the place nearest the visitor once asked', async ({ page, context }) => {
        await context.grantPermissions(['geolocation'])
        await context.setGeolocation({ latitude: 10.0509, longitude: -20.0209 })
        await page.goto('/route.html')

        await page.getByRole('button', { name: 'Start from the place nearest me' }).click()

        await expect(page.locator('[data-campus-map-route-status]')).toHaveText('Start set to Pharmacy, the place nearest you.')
        await expect(page.getByLabel('From', { exact: true })).toHaveValue('poi-pharmacy')
    })
})

test('lists the route as text on a site with walkways and no map', async ({ page }) => {
    await serveRoutes(page)
    await page.goto('/route-list.html')

    await ask(page, 'Cafe 10', 'Pharmacy')

    await expect(result(page).locator('[data-campus-map-route-summary]')).toHaveText('Cafe 10 to Pharmacy: 156 m, about 3 minutes on foot')
    await expect(result(page).locator('[data-campus-map-route-steps] li')).not.toHaveCount(0)
    await expect(page.locator('[data-campus-map-canvas]')).toBeHidden()
})

test.describe('printing and copying', () => {
    test('prints the steps in black without the map or the controls', async ({ page }) => {
        await serveRoutes(page)
        await page.goto('/route.html')
        await ask(page, 'Cafe 10', 'Pharmacy')
        await expect(result(page).locator('[data-campus-map-route-steps] li').first()).toHaveText('Start at Cafe 10.')

        // A site's own text color, which the print styles set aside
        await page.addStyleTag({ content: '.campus-map, .campus-map * { color: #c00; }' })
        await expect(result(page).locator('[data-campus-map-route-summary]')).toHaveCSS('color', 'rgb(204, 0, 0)')
        await page.emulateMedia({ media: 'print' })

        await expect(page.locator('[data-campus-map-canvas]')).toBeHidden()
        await expect(page.locator('[data-campus-map-route]')).toBeHidden()
        await expect(page.getByRole('button', { name: 'Print the route' })).toBeHidden()
        await expect(page.getByRole('img', { name: /^(Start|Destination):/ })).toHaveCount(0)
        await expect(result(page).locator('[data-campus-map-route-steps] li').first()).toBeVisible()
        await expect(result(page).locator('[data-campus-map-route-steps] li').first()).toHaveCSS('color', 'rgb(0, 0, 0)')
        await expect(result(page).locator('[data-campus-map-route-summary]')).toHaveCSS('color', 'rgb(0, 0, 0)')
    })

    test('"Print the route" prints the result alone, then puts the page back', async ({ page }) => {
        await page.addInitScript(() => {
            window.printed = []
            // Return at once, as a browser whose print dialog does not block does, and finish printing later
            window.print = () => {
                window.printed.push({
                    page: document.documentElement.hasAttribute('data-campus-map-printing'),
                    result: document.querySelector('[data-campus-map-route-result]').hasAttribute('data-campus-map-printing'),
                })
            }
            window.finishPrinting = () => window.dispatchEvent(new Event('afterprint'))
        })
        await serveRoutes(page)
        await page.goto('/route.html')
        await ask(page, 'Cafe 10', 'Pharmacy')

        await page.getByRole('button', { name: 'Print the route' }).click()

        // While printing, the page around the result is hidden; once printing ends it is back
        expect(await page.evaluate(() => window.printed)).toEqual([{ page: true, result: true }])
        await page.emulateMedia({ media: 'print' })
        await expect(page.locator('#before')).toHaveCSS('visibility', 'hidden')
        await expect(page.locator('[data-campus-map-place]').first()).toHaveCSS('visibility', 'hidden')
        await expect(result(page).locator('[data-campus-map-route-steps] li').first()).toHaveCSS('visibility', 'visible')
        await page.evaluate(() => window.finishPrinting())
        expect(await page.evaluate(() => document.querySelectorAll('[data-campus-map-printing]').length)).toBe(0)
        await expect(page.locator('#before')).toHaveCSS('visibility', 'visible')
    })

    test('copies the summary, notes and numbered steps as text', async ({ page, context }) => {
        await context.grantPermissions(['clipboard-read', 'clipboard-write'])
        await serveRoutes(page)
        await page.goto('/route.html')
        await ask(page, 'Cafe 10', 'Pharmacy')

        await page.getByRole('button', { name: 'Copy the steps' }).click()

        await expect(page.locator('[data-campus-map-route-status]')).toHaveText('The steps are copied.')
        // The clipboard keeps the platform's line breaks, which are CRLF on Windows
        expect((await page.evaluate(() => navigator.clipboard.readText())).replace(/\r\n/g, '\n')).toBe(
            [
                'Cafe 10 to Pharmacy: 156 m, about 3 minutes on foot',
                '',
                'This route has steps; the steps below say where.',
                '',
                '1. Start at Cafe 10.',
                '2. Head south-east along Stair Walk for 156 m. This part has steps.',
                '3. Arrive at Pharmacy.',
            ].join('\n'),
        )
    })
})

test('asks for a route and reads its steps from the keyboard alone', async ({ page }) => {
    await serveRoutes(page)
    await page.goto('/route-list.html')

    // Choose each place by typing its name on the focused list, as a keyboard user does
    await tabTo(page, page.getByLabel('From', { exact: true }))
    await page.keyboard.type('Cafe 10')
    await tabTo(page, page.getByLabel('To', { exact: true }))
    await page.keyboard.type('Pharmacy')
    await tabTo(page, page.getByRole('button', { name: 'Show route' }))
    await page.keyboard.press('Enter')

    await expect(page.getByRole('status').filter({ hasText: 'Route found.' })).toHaveText('Route found. Cafe 10 to Pharmacy: 156 m, about 3 minutes on foot')
    await expect(result(page).locator('[data-campus-map-route-steps] li').last()).toHaveText('Arrive at Pharmacy.')
    await tabTo(page, page.getByRole('button', { name: 'Copy the steps' }))
})

test('links to the floor plans only for a route that goes inside', async ({ page }) => {
    const address = '/campus/buildings/building-1?route_from=poi-cafe&route_to=poi-pharmacy'
    await serveRoutes(page)
    await page.goto('/route.html')
    const link = result(page).getByRole('link', { name: 'See this route on the floor plans' })

    await ask(page, 'Cafe 10', 'Pharmacy')
    await expect(result(page).locator('[data-campus-map-route-steps] li').first()).toHaveText('Start at Cafe 10.')
    await expect(link).toBeHidden()

    // The same answer, saying it goes inside
    await page.route(
        (url) => url.pathname === '/!/aether-campus-wayfinding/route',
        async (route) => {
            const recorded = await (await page.request.get('/routes/poi-cafe.poi-pharmacy.0.json')).json()
            recorded.body.route.floor_plans_url = address
            await route.fulfill({ status: recorded.status, json: recorded.body })
        },
    )
    await page.getByRole('button', { name: 'Show route' }).click()

    await expect(link).toHaveAttribute('href', address)
})
