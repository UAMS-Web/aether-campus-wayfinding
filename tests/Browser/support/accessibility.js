// What the browser tests share for accessibility (UAMS-Web/aether-campus-wayfinding#16): the
// automated scan's serious and critical findings, and moving through a page with the Tab key alone,
// checking that each stop shows where focus is: by an outline, or by a box shadow it does not have
// without focus. A box shadow it always has, as the map's markers' ring is, does not count.
import AxeBuilder from '@axe-core/playwright'
import { expect } from '@playwright/test'

/**
 * The serious and critical accessibility findings on the page as it stands, by rule and the elements it names.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @returns {Promise<{rule: string, impact: string, targets: string[]}[]>} The findings.
 */
export async function seriousFindings(page) {
    const { violations } = await new AxeBuilder({ page }).analyze()

    return violations
        .filter((violation) => violation.impact === 'serious' || violation.impact === 'critical')
        .map((violation) => ({ rule: violation.id, impact: violation.impact, targets: violation.nodes.map((node) => node.target.join(' ')) }))
}

/**
 * How the focused element shows its focus: an outline, or a box shadow other than the one it had
 * before Tab began, or nothing.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @returns {Promise<{element: string, indicator: string|null}>} The element, and its indicator.
 */
async function focusIndicator(page) {
    return page.evaluate(() => {
        const element = document.activeElement
        const style = getComputedStyle(element)
        const outline = style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0 ? `outline ${style.outlineStyle} ${style.outlineWidth}` : null
        const before = window.unfocusedShadows?.get(element)
        const shadow = style.boxShadow !== 'none' && before !== undefined && style.boxShadow !== before ? `box-shadow ${style.boxShadow}` : null
        const name = `${element.tagName.toLowerCase()}${element.id ? `#${element.id}` : ''} "${(element.getAttribute('aria-label') ?? element.textContent ?? '').trim().slice(0, 40)}"`

        return { element: name, indicator: outline ?? shadow }
    })
}

/**
 * Press Tab, from wherever focus is, until the target has focus, expecting every stop on the way
 * to show its focus, and the target to be reached within the limit (so focus is not trapped).
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {import('@playwright/test').Locator} target What to reach.
 * @param {number} limit The most presses allowed.
 * @returns {Promise<string[]>} Each stop, in order, ending with the target.
 */
export async function tabTo(page, target, limit = 40) {
    // Each element's box shadow without focus, so one it always has is not taken for a focus indicator
    await page.evaluate(() => {
        const focused = document.activeElement
        focused?.blur()
        window.unfocusedShadows = new Map([...document.querySelectorAll('*')].map((element) => [element, getComputedStyle(element).boxShadow]))
        focused?.focus()
    })
    const stops = []
    for (let press = 0; press < limit; press++) {
        await page.keyboard.press('Tab')
        const { element, indicator } = await focusIndicator(page)
        stops.push(element)
        expect(indicator, `focus on ${element} is not visible`).not.toBeNull()
        if (await target.evaluate((node) => node === document.activeElement)) {
            return stops
        }
    }
    throw new Error(`Tab did not reach the target in ${limit} presses; it stopped on: ${stops.join(', ')}`)
}
