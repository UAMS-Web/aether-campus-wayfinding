import { readFileSync } from 'node:fs'
import AxeBuilder from '@axe-core/playwright'
import { expect, test } from '@playwright/test'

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

/**
 * The serious and critical accessibility findings on the page as it stands, by rule and the elements it names.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @returns {Promise<{rule: string, impact: string, targets: string[]}[]>} The findings.
 */
async function seriousFindings(page) {
    const { violations } = await new AxeBuilder({ page }).analyze()

    return violations
        .filter((violation) => violation.impact === 'serious' || violation.impact === 'critical')
        .map((violation) => ({ rule: violation.id, impact: violation.impact, targets: violation.nodes.map((node) => node.target.join(' ')) }))
}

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
