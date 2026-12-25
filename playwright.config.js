// Playwright runs the campus map block's browser tests (tests/Browser/*.spec.js) against the pages
// the Browser Pest suite writes to storage/browser-pages; `npm run test:browser` runs both, in
// that order. In CI the shared chain's browser-tests job installs Chromium first.
import { readFileSync } from 'node:fs'
import { defineConfig, devices } from '@playwright/test'

// The port the pages were written for, which the Browser Pest suite records for this working copy
// (browserPort() in tests/Browser/CampusMapPagesTest.php), so two copies can run at once.
let port
try {
    port = readFileSync(new URL('./storage/browser-port', import.meta.url), 'utf8').trim()
} catch (cause) {
    throw new Error('storage/browser-port is missing: run `npm run test:browser`, which writes the pages first.', { cause })
}
const origin = `http://127.0.0.1:${port}`

export default defineConfig({
    testDir: 'tests/Browser',
    testMatch: '*.spec.js',
    forbidOnly: !!process.env.CI,
    retries: 0,
    reporter: process.env.CI ? [['list'], ['github']] : 'list',
    use: {
        baseURL: origin,
        trace: 'retain-on-failure',
    },
    projects: [
        {
            name: 'chromium',
            use: {
                ...devices['Desktop Chrome'],
                // PLAYWRIGHT_CHANNEL=chrome runs an installed Chrome instead of Playwright's Chromium
                channel: process.env.PLAYWRIGHT_CHANNEL || undefined,
                // Headless Chromium draws WebGL in software only when asked to, by this flag
                // cspell:words swiftshader
                launchOptions: { args: ['--enable-unsafe-swiftshader'] },
            },
        },
    ],
    webServer: {
        command: `php -S 127.0.0.1:${port} -t storage/browser-pages`,
        url: `${origin}/style.json`,
        // A server already on the port is someone else's, serving someone else's pages
        reuseExistingServer: false,
        timeout: 30_000,
    },
})
