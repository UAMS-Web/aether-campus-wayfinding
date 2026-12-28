import { readFileSync } from 'node:fs'
import { expect, test } from '@playwright/test'
import { seriousFindings, tabTo } from './support/accessibility.js'

// The place directory (UAMS-Web/aether-campus-wayfinding#7), on the pages the Browser Pest suite
// writes (tests/Browser/CampusMapPagesTest.php). The static server answers every query with the
// plain list, so each search is answered here with the page the add-on rendered for it.

const list = '/campus/directory/'

/**
 * Answer each directory search with the page the add-on rendered for it.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
async function serveSearches(page) {
    await page.route(/\/campus\/directory\/?\?/, (route) => {
        // Name the answer by the fields filled in, as the add-on reads them
        const params = [...new URL(route.request().url()).searchParams].filter(([, value]) => value !== '')
        const query = params.map(([name, value]) => `${name}=${value}`).join('&')
        const body = readFileSync(`storage/browser-pages/directory-searches/${query}.html`, 'utf8')
        route.fulfill({ status: 200, contentType: 'text/html', body })
    })
}

test.describe('without JavaScript', () => {
    test.use({ javaScriptEnabled: false })

    test('searches and filters as plain page loads', async ({ page }) => {
        await serveSearches(page)
        await page.goto(list)
        await expect(page.getByRole('status')).toHaveText('5 places, A to Z.')

        await page.getByLabel('Name or keyword').fill('drugstore')
        await page.getByRole('button', { name: 'Search' }).click()
        await expect(page).toHaveURL(/\?q=drugstore&category=$/)
        await expect(page.getByRole('list', { name: 'Places' }).getByRole('listitem')).toHaveCount(1)
        await expect(page.getByRole('link', { name: 'Pharmacy' })).toBeVisible()
    })
})

test('searches in place, announces the count and keeps focus in the form', async ({ page }) => {
    await serveSearches(page)
    await page.goto(list)
    await page.evaluate(() => {
        window.notReloaded = true
    })

    // Search from the keyboard
    const field = page.getByLabel('Name or keyword')
    await field.fill('drugstore')
    await field.press('Enter')

    await expect(page.getByRole('status')).toHaveText('1 place found.')
    await expect(page).toHaveURL(/\?q=drugstore$/)
    await expect(page.getByRole('list', { name: 'Places' }).getByRole('listitem')).toHaveCount(1)
    await expect(field).toBeFocused()
    expect(await page.evaluate(() => window.notReloaded)).toBe(true)
})

test('filters by category, says when nothing is found, and returns with the back button', async ({ page }) => {
    await serveSearches(page)
    await page.goto(list)

    await page.getByLabel('Category').selectOption('food')
    await page.getByRole('button', { name: 'Search' }).click()
    await expect(page.getByRole('status')).toHaveText('2 places found.')

    await page.getByLabel('Category').selectOption('')
    await page.getByLabel('Name or keyword').fill('xylophone')
    await page.getByRole('button', { name: 'Search' }).click()
    await expect(page.getByRole('status')).toHaveText('No places found.')
    await expect(page.getByText('No place matches that search.')).toBeVisible()

    await page.goBack()
    await expect(page.getByRole('status')).toHaveText('2 places found.')
    await expect(page.getByLabel('Category')).toHaveValue('food')

    await page.goBack()
    await expect(page.getByRole('status')).toHaveText('5 places, A to Z.')
})

test('returns the search field to the search the back button shows, with focus still in it', async ({ page }) => {
    await serveSearches(page)
    await page.goto(list)
    const field = page.getByLabel('Name or keyword')
    await field.fill('drugstore')
    await field.press('Enter')
    await expect(page.getByRole('status')).toHaveText('1 place found.')
    await field.fill('xylophone')
    await field.press('Enter')
    await expect(page.getByRole('status')).toHaveText('No places found.')
    await expect(field).toBeFocused()

    await page.goBack()
    await expect(page.getByRole('status')).toHaveText('1 place found.')
    await expect(field).toHaveValue('drugstore')
})

test('keeps the latest search when an earlier one is answered last', async ({ page }) => {
    await serveSearches(page)
    // Hold the first search's answer until the second is shown
    let release
    const held = new Promise((resolve) => {
        release = resolve
    })
    await page.route(/\/campus\/directory\/?\?q=xylophone$/, async (route) => {
        await held
        await route.fallback()
    })
    await page.goto(list)
    const field = page.getByLabel('Name or keyword')
    await field.fill('xylophone')
    await field.press('Enter')
    await field.fill('drugstore')
    await field.press('Enter')
    await expect(page.getByRole('status')).toHaveText('1 place found.')

    const answered = page.waitForResponse(/q=xylophone$/)
    release()
    await (await answered).finished()
    await page.waitForTimeout(250)

    await expect(page.getByRole('status')).toHaveText('1 place found.')
    await expect(page.getByRole('list', { name: 'Places' }).getByRole('listitem')).toHaveCount(1)
    await expect(page).toHaveURL(/\?q=drugstore$/)
})

test('shows every place again from the link a search offers', async ({ page }) => {
    await serveSearches(page)
    await page.goto(list)
    await page.getByLabel('Name or keyword').fill('xylophone')
    await page.getByRole('button', { name: 'Search' }).click()
    await expect(page.getByRole('status')).toHaveText('No places found.')

    await page.getByRole('link', { name: 'Show every place' }).click()
    await expect(page.getByRole('status')).toHaveText('5 places, A to Z.')
    await expect(page.getByLabel('Name or keyword')).toHaveValue('')
    await expect(page.getByLabel('Name or keyword')).toBeFocused()
})

test.describe('the automated accessibility scan', () => {
    test('finds nothing serious or critical on the list', async ({ page }) => {
        await page.goto(list)
        await expect(page.getByRole('status')).toHaveText('5 places, A to Z.')

        expect(await seriousFindings(page)).toEqual([])
    })

    test('finds nothing serious or critical on a search with no results', async ({ page }) => {
        await serveSearches(page)
        await page.goto(list)
        await page.getByLabel('Name or keyword').fill('xylophone')
        await page.getByRole('button', { name: 'Search' }).click()
        await expect(page.getByRole('list', { name: 'Places' })).toHaveCount(0)

        expect(await seriousFindings(page)).toEqual([])
    })

    test("finds nothing serious or critical on a place's page", async ({ page }) => {
        await page.goto(`${list}poi-pharmacy/`)
        await expect(page.getByRole('heading', { name: 'Pharmacy' }).first()).toBeVisible()

        expect(await seriousFindings(page)).toEqual([])
    })
})

test.describe('from the keyboard alone', () => {
    test('searches, then opens a place and returns to the list', async ({ page }) => {
        await serveSearches(page)
        await page.goto(list)

        // Reach the search field, search, and reach the one place found
        await tabTo(page, page.getByLabel('Name or keyword'))
        await page.keyboard.type('drugstore')
        await page.keyboard.press('Enter')
        await expect(page.getByRole('status')).toHaveText('1 place found.')
        await tabTo(page, page.getByRole('link', { name: 'Pharmacy' }))
        await page.keyboard.press('Enter')

        // The place's page, and the way back
        await expect(page.getByRole('heading', { name: 'Pharmacy' }).first()).toBeVisible()
        await tabTo(page, page.getByRole('link', { name: 'Back to the campus directory' }))
        await page.keyboard.press('Enter')
        await expect(page.getByRole('status')).toHaveText('5 places, A to Z.')
    })
})
