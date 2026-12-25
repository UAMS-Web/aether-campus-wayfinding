// The route endpoint's recorded answers, served in its place: the static server the browser tests
// use has no endpoint. The answers are the real endpoint's, written by
// tests/Browser/CampusMapPagesTest.php to storage/browser-pages/routes.

/**
 * Answer the route endpoint with the recorded answer for each question, or abort it.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {{abort?: boolean, answer?: string, body?: string}} options Whether the endpoint cannot be
 *     reached, a recorded answer to give whatever is asked, or a body that is not JSON.
 * @returns {Promise<string[]>} The URLs the page asked, filled in as it asks.
 */
export async function serveRoutes(page, options = {}) {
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
            if (options.body !== undefined) {
                await route.fulfill({ status: 500, contentType: 'text/html', body: options.body })

                return
            }
            const name = options.answer ?? `${url.searchParams.get('from')}.${url.searchParams.get('to')}.${url.searchParams.get('step_free') === '1' ? '1' : '0'}`
            const file = `/routes/${name}.json`
            const recorded = await (await page.request.get(file)).json()
            await route.fulfill({ status: recorded.status, json: recorded.body })
        },
    )

    return asked
}
