// The automated accessibility scan over every public view (UAMS-Web/aether-campus-wayfinding#16),
// each in the state a visitor reaches it in: no serious or critical finding is allowed. The place
// directory's list, a search with no result and a place's page are scanned in
// campus-directory.spec.js. The pages are the add-on's own output, written by
// tests/Browser/CampusMapPagesTest.php; what automation cannot check is in docs/ACCESSIBILITY.md.
import { expect, test } from '@playwright/test'
import { seriousFindings } from './support/accessibility.js'
import { serveRoutes } from './support/routes.js'

test.describe('the campus map block', () => {
    test('opening on the map', async ({ page }) => {
        await page.goto('/map.html')
        await expect(page.locator('[data-campus-map-canvas]')).toBeVisible()
        await expect(page.locator('.campus-map__marker').first()).toBeVisible()

        expect(await seriousFindings(page)).toEqual([])
    })

    test('opening on the list', async ({ page }) => {
        await page.goto('/list.html')
        await expect(page.locator('[data-campus-map-list]')).toBeVisible()

        expect(await seriousFindings(page)).toEqual([])
    })
})

test.describe('the route description', () => {
    test('a route shown on the map', async ({ page }) => {
        await serveRoutes(page)
        await page.goto('/route.html')
        await page.getByLabel('From', { exact: true }).selectOption({ label: 'Cafe 10' })
        await page.getByLabel('To', { exact: true }).selectOption({ label: 'Pharmacy' })
        await page.getByRole('button', { name: 'Show route' }).click()
        await expect(page.locator('[data-campus-map-route-steps] li').last()).toHaveText('Arrive at Pharmacy.')

        expect(await seriousFindings(page)).toEqual([])
    })

    test('a route listed as text on a site with no map', async ({ page }) => {
        await serveRoutes(page)
        await page.goto('/route-list.html')
        await page.getByLabel('From', { exact: true }).selectOption({ label: 'Cafe 10' })
        await page.getByLabel('To', { exact: true }).selectOption({ label: 'Pharmacy' })
        await page.getByRole('button', { name: 'Show route' }).click()
        await expect(page.locator('[data-campus-map-route-steps] li').last()).toHaveText('Arrive at Pharmacy.')

        expect(await seriousFindings(page)).toEqual([])
    })

    test('a route that cannot be found', async ({ page }) => {
        await serveRoutes(page, { answer: 'poi-cafe.poi-tower.1' })
        await page.goto('/route.html')
        await page.getByLabel('From', { exact: true }).selectOption({ label: 'Cafe 10' })
        await page.getByLabel('To', { exact: true }).selectOption({ label: 'Pharmacy' })
        await page.getByRole('button', { name: 'Show route' }).click()
        await expect(page.locator('[data-campus-map-route-error]')).toBeVisible()

        expect(await seriousFindings(page)).toEqual([])
    })
})

test('the floor plans', async ({ page }) => {
    await page.goto('/campus/buildings/building-1/floors/level-1/')
    await expect(page.getByRole('img', { name: /^Plan of Level 1, Central Building\./ })).toBeVisible()

    expect(await seriousFindings(page)).toEqual([])
})

test.describe('the QR code start point page', () => {
    test('for a code in use', async ({ page }) => {
        await page.goto('/campus/at/k7m2p9qx/')
        await expect(page.getByRole('heading', { name: 'You are at Clinic' })).toBeVisible()

        expect(await seriousFindings(page)).toEqual([])
    })

    test('for a code not in use', async ({ page }) => {
        await page.goto('/campus/at/zzzzzzzz/')
        await expect(page.getByRole('heading', { name: 'This code is not in use' })).toBeVisible()

        expect(await seriousFindings(page)).toEqual([])
    })
})

// Every view, for the checks that do not depend on its state
const VIEWS = ['/map.html', '/list.html', '/route-list.html', '/route-long.html', '/campus/directory/', '/campus/directory/poi-pharmacy/', '/campus/buildings/building-1/floors/level-1/', '/campus/at/k7m2p9qx/', '/campus/at/zzzzzzzz/']

test.describe('reflow and text spacing (1.4.10, 1.4.12)', () => {
    for (const view of ['/route.html', '/route-list.html']) {
        test(`${view} fits 320 CSS pixels with a route shown`, async ({ page }) => {
            await serveRoutes(page)
            await page.setViewportSize({ width: 320, height: 640 })
            await page.goto(view)
            await page.getByLabel('From', { exact: true }).selectOption({ label: 'Cafe 10' })
            await page.getByLabel('To', { exact: true }).selectOption({ label: 'Pharmacy' })
            await page.getByRole('button', { name: 'Show route' }).click()
            await expect(page.locator('[data-campus-map-route-steps] li').last()).toHaveText('Arrive at Pharmacy.')

            expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBe(0)
        })
    }

    test('the directory fits 320 CSS pixels with a long category name', async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 640 })
        await page.goto('/campus/directory/')
        await page.getByLabel('Category').evaluate((select) => {
            select.options[1].textContent = 'Rehabilitation, community health and long-term support services'
        })

        expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBe(0)
    })

    for (const view of VIEWS) {
        test(`${view} fits 320 CSS pixels and clips no text under wider spacing`, async ({ page }) => {
            // 320 CSS pixels wide is a 1280-pixel window at 400 percent zoom
            await page.setViewportSize({ width: 320, height: 640 })
            await page.goto(view)
            await expect(page.locator('h1, h2').first()).toBeVisible()
            expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBe(0)

            // The spacing 1.4.12 names, then any visible element that now hides what overflows it,
            // leaving out the map's canvas and the text kept off screen on purpose
            await page.addStyleTag({ content: '* { line-height: 1.5 !important; letter-spacing: 0.12em !important; word-spacing: 0.16em !important; } p { margin-bottom: 2em !important; }' })
            const clipped = await page.evaluate(() =>
                [...document.querySelectorAll('body *')]
                    .filter((element) => element.offsetParent !== null && !element.matches('[data-campus-map-canvas], [data-campus-map-canvas] *, [class*="visually-hidden"]'))
                    .filter((element) => ['hidden', 'clip'].includes(getComputedStyle(element).overflow))
                    .filter((element) => element.scrollWidth > element.clientWidth + 1 || element.scrollHeight > element.clientHeight + 1)
                    .map((element) => element.className || element.tagName),
            )
            expect(clipped).toEqual([])
        })
    }
})
