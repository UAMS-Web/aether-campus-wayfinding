// A QR code start point's page in a browser (UAMS-Web/aether-campus-wayfinding#15, #16): its main
// task, asking the way from where the code is, done from the keyboard alone. The page is the
// add-on's own output, written by tests/Browser/CampusMapPagesTest.php with the route answer the
// test serves in the endpoint's place.
import { expect, test } from '@playwright/test'
import { tabTo } from './support/accessibility.js'
import { serveRoutes } from './support/routes.js'

test('asks the way from the code\'s place from the keyboard alone', async ({ page }) => {
    const asked = await serveRoutes(page)
    await page.goto('/campus/at/k7m2p9qx/')

    // The start is already the code's place; choose where to go, and ask
    await expect(page.getByLabel('From', { exact: true })).toHaveValue('poi-clinic')
    await tabTo(page, page.getByLabel('To', { exact: true }))
    await page.keyboard.type('Central')
    await tabTo(page, page.getByRole('button', { name: 'Show route' }))
    await page.keyboard.press('Enter')

    await expect(page.getByRole('status').filter({ hasText: 'Route found.' })).toContainText('Clinic to Central Building')
    expect(asked).toEqual(['/!/aether-campus-wayfinding/route?from=poi-clinic&to=building-1'])
})

test('reaches the floor plan and the directory entry from the keyboard alone', async ({ page }) => {
    await page.goto('/campus/at/k7m2p9qx/')

    const stops = await tabTo(page, page.getByRole('link', { name: 'Clinic in the campus directory' }))
    expect(stops.slice(0, 2)).toEqual(['a "See the floor plan"', 'a "Clinic in the campus directory"'])
})
