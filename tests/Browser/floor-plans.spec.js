// A building's floor plans in a browser (UAMS-Web/aether-campus-wayfinding#14): the floor switcher
// used by keyboard, naming the floor shown and announcing a change, the back button returning to
// the floor before, and the switcher's links working without JavaScript. The pages are the real
// route's output, written by tests/Browser/CampusMapPagesTest.php; `npm run test:browser` runs both.
import { expect, test } from '@playwright/test'
import { tabTo } from './support/accessibility.js'

const LEVEL_1 = '/campus/buildings/building-1/floors/level-1/'

/**
 * A floor's link in the switcher.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string} label The floor's label.
 */
function floorLink(page, label) {
    return page.getByRole('navigation', { name: 'Floors of Central Building' }).getByRole('link', { name: label, exact: true })
}

/**
 * A floor's section.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string} slug The floor's slug.
 */
function floor(page, slug) {
    return page.locator(`[data-floor-plans-floor][data-floor="${slug}"]`)
}

test('names the floor shown, and shows it alone', async ({ page }) => {
    await page.goto(LEVEL_1)

    await expect(floorLink(page, 'Level 1')).toHaveAttribute('aria-current', 'page')
    await expect(floorLink(page, 'Level 2')).not.toHaveAttribute('aria-current', /.*/)
    await expect(floor(page, 'level-1')).toBeVisible()
    await expect(floor(page, 'level-1').getByRole('img', { name: /^Plan of Level 1, Central Building\./ })).toBeVisible()
    await expect(floor(page, 'level-2')).toBeHidden()
    await expect(floor(page, 'basement')).toBeHidden()
})

test('switches floors by keyboard, and announces the change', async ({ page }) => {
    await page.goto(LEVEL_1)

    // Tab from the current floor's link to the next one, and choose it
    await floorLink(page, 'Level 1').focus()
    await page.keyboard.press('Tab')
    await expect(floorLink(page, 'Level 2')).toBeFocused()
    await page.keyboard.press('Enter')

    await expect(page.getByRole('status')).toHaveText('Showing Level 2, Central Building.')
    await expect(floorLink(page, 'Level 2')).toHaveAttribute('aria-current', 'page')
    await expect(floorLink(page, 'Level 1')).not.toHaveAttribute('aria-current', /.*/)
    await expect(floor(page, 'level-2')).toBeVisible()
    await expect(floor(page, 'level-2').getByRole('list', { name: 'Places on Level 2' })).toContainText('Blood draw lab')
    await expect(floor(page, 'level-1')).toBeHidden()
    await expect(floorLink(page, 'Level 2')).toBeFocused()
    await expect(page).toHaveURL(/\/campus\/buildings\/building-1\/floors\/level-2$/)
})

test('reaches another floor from the page start, showing focus at every stop', async ({ page }) => {
    await page.goto(LEVEL_1)

    await tabTo(page, floorLink(page, 'Level 2'))
    await page.keyboard.press('Enter')

    await expect(page.getByRole('status')).toHaveText('Showing Level 2, Central Building.')
    await expect(floor(page, 'level-2')).toBeVisible()
})

test('returns to the floor before with the back button', async ({ page }) => {
    await page.goto(LEVEL_1)
    await floorLink(page, 'Basement').click()
    await expect(floor(page, 'basement')).toBeVisible()

    await page.goBack()

    await expect(page).toHaveURL(new RegExp(`${LEVEL_1}$`))
    await expect(floor(page, 'level-1')).toBeVisible()
    await expect(floor(page, 'basement')).toBeHidden()
    await expect(floorLink(page, 'Level 1')).toHaveAttribute('aria-current', 'page')
    await expect(page.getByRole('status')).toHaveText('Showing Level 1, Central Building.')
})

test('returns to the floor a building\'s own address opened on, and names the floor in the title', async ({ page }) => {
    await page.goto('/campus/buildings/building-1/floors/level-9/')
    await expect(page.getByText('That floor was not found, so the first floor is shown.')).toBeVisible()
    await expect(page).toHaveTitle('Basement, Central Building floor plans')

    await floorLink(page, 'Level 2').click()
    await expect(page).toHaveTitle('Level 2, Central Building floor plans')
    await expect(page.getByText('That floor was not found, so the first floor is shown.')).toBeHidden()

    await page.goBack()

    await expect(floor(page, 'basement')).toBeVisible()
    await expect(floor(page, 'level-2')).toBeHidden()
    await expect(floorLink(page, 'Basement')).toHaveAttribute('aria-current', 'page')
    await expect(page).toHaveTitle('Basement, Central Building floor plans')
})

test('two buildings on one page each keep their own floor with the back and forward buttons', async ({ page }) => {
    await page.goto('/two-floor-plans.html')
    const central = page.locator('[data-floor-plans][data-building="Central Building"]')
    const old = page.locator('[data-floor-plans][data-building="Old Building"]')
    const shown = (view) => view.locator('[data-floor-plans-floor]:visible')
    await expect(shown(central)).toHaveAttribute('data-floor', 'basement')
    await expect(shown(old)).toHaveAttribute('data-floor', 'level-1')

    await floorLink(page, 'Level 2').click()
    await expect(shown(central)).toHaveAttribute('data-floor', 'level-2')

    await page.goBack()
    await expect(shown(central)).toHaveAttribute('data-floor', 'basement')
    await expect(shown(old)).toHaveAttribute('data-floor', 'level-1')

    await page.goForward()
    await expect(shown(central)).toHaveAttribute('data-floor', 'level-2')
    await expect(shown(old)).toHaveAttribute('data-floor', 'level-1')
})

test('choosing the floor already shown adds no history', async ({ page }) => {
    await page.goto(LEVEL_1)
    const length = await page.evaluate(() => window.history.length)

    await floorLink(page, 'Level 1').click()

    await expect(page.getByRole('status')).toHaveText('Showing Level 1, Central Building.')
    expect(await page.evaluate(() => window.history.length)).toBe(length)
})

test.describe('without JavaScript', () => {
    test.use({ javaScriptEnabled: false })

    test('opens each floor\'s own page from the switcher', async ({ page }) => {
        await page.goto(LEVEL_1)
        await floorLink(page, 'Level 2').click()

        await expect(page).toHaveURL(/\/campus\/buildings\/building-1\/floors\/level-2\/?$/)
        await expect(floorLink(page, 'Level 2')).toHaveAttribute('aria-current', 'page')
        await expect(floor(page, 'level-2')).toBeVisible()
        await expect(floor(page, 'level-1')).toBeHidden()
    })
})
