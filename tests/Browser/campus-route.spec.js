// The campus map block's walking routes in a browser (UAMS-Web/aether-campus-wayfinding#12): the
// form hidden without JavaScript, a route listed as text and drawn on the map, the step-free
// option, an entrance as the destination, and each failure shown with the page left whole. The
// pages are the real tag's output and the answers are the real endpoint's, both written by
// tests/Browser/CampusMapPagesTest.php; the static server has no endpoint, so each test serves
// the recorded answer in its place.
import { expect, test } from '@playwright/test'

/**
 * Answer the route endpoint with the recorded answer for each question, or abort it.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {{abort?: boolean}} options Whether the endpoint cannot be reached.
 * @returns {Promise<string[]>} The URLs the page asked, filled in as it asks.
 */
async function serveRoutes(page, options = {}) {
    const asked = []
    await page.route(
        (url) => url.pathname === '/!/aether-campus-wayfinding/route',
        async (route) => {
            const url = new URL(route.request().url())
            asked.push(url.pathname + url.search)
            if (options.abort) {
                await route.abort()

                return
            }
            const file = `/routes/${url.searchParams.get('from')}.${url.searchParams.get('to')}.${url.searchParams.get('step_free') === '1' ? '1' : '0'}.json`
            const recorded = await (await page.request.get(file)).json()
            await route.fulfill({ status: recorded.status, json: recorded.body })
        },
    )

    return asked
}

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
        await expect(page.getByRole('img', { name: 'Start: Cafe 10' })).toBeVisible()
        await expect(page.getByRole('img', { name: 'Destination: Pharmacy' })).toBeVisible()
        expect(await page.evaluate(() => document.querySelector('[data-campus-map-canvas] canvas') !== null)).toBe(true)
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
        await expect(page.getByRole('img', { name: /^(Start|Destination):/ })).toHaveCount(0)
        await expect(page.locator('[data-campus-map-place]').first()).toBeVisible()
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
