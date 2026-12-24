// Playwright runs the campus map block's browser tests (tests/Browser/*.spec.js) against the pages
// the Browser Pest suite writes to storage/browser-pages; `npm run test:browser` runs both, in
// that order. In CI the shared chain's browser-tests job installs Chromium first.
import { defineConfig, devices } from '@playwright/test'

// The origin the pages were written for (BROWSER_ORIGIN in tests/Browser/CampusMapPagesTest.php)
const origin = 'http://127.0.0.1:8765'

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
        command: 'php -S 127.0.0.1:8765 -t storage/browser-pages',
        url: `${origin}/style.json`,
        reuseExistingServer: !process.env.CI,
        timeout: 30_000,
    },
})
