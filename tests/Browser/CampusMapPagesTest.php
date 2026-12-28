<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Entry;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * Write the pages the browser tests open, each holding the campus map block as
 * the real `{{ campus_map }}` tag renders it over the seeded campus, beside the
 * built front end and a map style that needs no network.
 *
 * This suite is not part of `composer test`: `npm run test:browser` runs it to
 * write `storage/browser-pages`, then serves that directory to Playwright
 * (`playwright.config.js`, `tests/Browser/*.spec.js`).
 *
 * @command  vendor/bin/pest --testsuite=Browser
 */

/**
 * The port Playwright serves the pages on, recorded in `storage/browser-port` for
 * `playwright.config.js`. Each working copy gets its own, so two can run at once:
 * `BROWSER_TEST_PORT` when set, else the one recorded before, else a free one.
 */
function browserPort(): int
{
    $record = dirname(__DIR__, 2).'/storage/browser-port';
    $port = getenv('BROWSER_TEST_PORT') ?: (is_file($record) ? trim((string) file_get_contents($record)) : '');

    // Ask the system for a free port when neither names one
    if ($port === '') {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $name = $socket === false ? false : stream_socket_get_name($socket, false);
        $port = $name === false ? '' : substr((string) strrchr($name, ':'), 1);
    }

    if (! ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
        throw new RuntimeException("No usable port for the browser tests: '{$port}'. Set BROWSER_TEST_PORT, or delete storage/browser-port.");
    }

    // A fresh checkout has no storage directory yet
    if (! is_dir(dirname($record))) {
        mkdir(dirname($record), 0o755, true);
    }

    if (file_put_contents($record, $port) === false) {
        throw new RuntimeException("Cannot record the browser tests' port in {$record}.");
    }

    return (int) $port;
}

/** The origin Playwright serves the pages from, which the tag's asset URLs must name. */
define('BROWSER_ORIGIN', 'http://127.0.0.1:'.browserPort());

/**
 * Wrap a rendered block in a page, with a link before and after it so a
 * keyboard test can enter and leave the block.
 *
 * @param  string  $block  The rendered block.
 * @return string The page.
 */
function browserPage(string $block): string
{
    return <<<HTML
        <!doctype html>
        <html lang="en">
        <head><meta charset="utf-8"><title>Campus map</title></head>
        <body>
        <main>
        <a href="#before" id="before">Before the map</a>
        {$block}
        <a href="#after" id="after">After the map</a>
        </main>
        </body>
        </html>
        HTML;
}

it('writes the campus map pages the browser tests open', function (): void {
    $root = dirname(__DIR__, 2);
    $pages = $root.'/storage/browser-pages';
    $frontend = $pages.'/vendor/aether-campus-wayfinding/frontend';

    // Start from an empty directory holding the built front end
    File::deleteDirectory($pages);
    File::ensureDirectoryExists($frontend);
    File::copyDirectory($root.'/resources/dist/frontend', $frontend);

    // A style with only a background, so the map draws without fetching tiles
    $style = ['version' => 8, 'sources' => (object) [], 'layers' => [['id' => 'background', 'type' => 'background', 'paint' => ['background-color' => '#e8eef2']]]];
    File::put($pages.'/style.json', json_encode($style, JSON_THROW_ON_ERROR));

    // Render the block as the browser will be served it
    URL::forceRootUrl(BROWSER_ORIGIN);
    config(['aether-campus-wayfinding.map.style_url' => BROWSER_ORIGIN.'/style.json']);
    seedCampus();
    $written = [
        'map.html' => renderCampusMap(['heading' => 'Campus map']),
        'list.html' => renderCampusMap(['heading' => 'Campus map', 'default_view' => 'list']),
        'missing-style.html' => (function (): string {
            config(['aether-campus-wayfinding.map.style_url' => BROWSER_ORIGIN.'/missing-style.json']);

            return renderCampusMap(['heading' => 'Campus map']);
        })(),
        'missing-style-list.html' => renderCampusMap(['heading' => 'Campus map', 'default_view' => 'list']),
    ];
    foreach ($written as $file => $block) {
        File::put($pages.'/'.$file, browserPage($block));
    }

    // With walkways, the route form over the routing campus, with and without a map
    seedRoutes();
    config(['aether-campus-wayfinding.routing.directory_url' => '/places']);
    config(['aether-campus-wayfinding.map.style_url' => BROWSER_ORIGIN.'/style.json']);
    $routes = ['route.html' => renderCampusMap(['heading' => 'Campus map'])];
    config(['aether-campus-wayfinding.map.style_url' => null]);
    $routes['route-list.html'] = renderCampusMap(['heading' => 'Campus map']);

    // A style with a raster source, whose tiles a test can hold back to keep the map busy
    $tiles = ['version' => 8, 'sources' => ['tiles' => ['type' => 'raster', 'tiles' => [BROWSER_ORIGIN.'/tiles/{z}/{x}/{y}.png'], 'tileSize' => 256]], 'layers' => [['id' => 'tiles', 'type' => 'raster', 'source' => 'tiles']]];
    File::put($pages.'/tiles-style.json', json_encode($tiles, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    config(['aether-campus-wayfinding.map.style_url' => BROWSER_ORIGIN.'/tiles-style.json']);
    $routes['route-tiles.html'] = renderCampusMap(['heading' => 'Campus map']);
    foreach ($routes as $file => $block) {
        File::put($pages.'/'.$file, browserPage($block));
        $written[$file] = $block;
    }

    // The route form over a place whose name is longer than a phone's screen is wide
    saveFacility('poi-long', 'point_of_interest', ['title' => 'Center for the Study of Rehabilitation and Community Health Services', 'map' => ['lat' => 10.052, 'lng' => -20.022]]);
    config(['aether-campus-wayfinding.map.style_url' => null]);
    File::put($pages.'/route-long.html', browserPage(renderCampusMap(['heading' => 'Campus map'])));
    $long = Entry::find('poi-long');
    if ($long instanceof StatamicEntry) {
        $long->delete();
    }

    // The endpoint's real answers, which the browser tests serve in its place: the static server has no endpoint
    File::ensureDirectoryExists($pages.'/routes');
    $record = function (string $file, string $from, string $to, bool $stepFree = false) use ($pages): void {
        $response = $this->getJson('/!/aether-campus-wayfinding/route?'.http_build_query(['from' => $from, 'to' => $to, 'step_free' => $stepFree ? '1' : '0']));
        File::put($pages.'/routes/'.$file.'.json', json_encode(['status' => $response->status(), 'body' => $response->json()], JSON_THROW_ON_ERROR));
    };
    foreach ([['poi-cafe', 'poi-pharmacy', false], ['poi-cafe', 'poi-pharmacy', true], ['poi-cafe', 'poi-tower', true], ['poi-pharmacy', 'building-1', true], ['poi-cafe', 'poi-cafe', false], ['poi-cafe-2', 'poi-pharmacy', false]] as [$from, $to, $stepFree]) {
        $record("{$from}.{$to}.".($stepFree ? '1' : '0'), $from, $to, $stepFree);
    }

    // The answers that do not depend on the places: too many requests, and no usable path file
    config(['aether-campus-wayfinding.routing.rate_limit' => 1]);
    $record('discarded', 'poi-cafe', 'poi-pharmacy');
    $record('rate-limited', 'poi-cafe', 'poi-pharmacy');
    File::delete($pages.'/routes/discarded.json');
    config(['aether-campus-wayfinding.routing.rate_limit' => 30]);
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.8']);
    config(['aether-campus-wayfinding.routing.paths' => $pages.'/no-such-walkways.geojson']);
    $record('unavailable', 'poi-cafe', 'poi-pharmacy');

    // Expect every page, holding its block and the built script it loads
    foreach (array_keys($written) as $file) {
        expect(File::get($pages.'/'.$file))->toContain('data-campus-map')->toContain(BROWSER_ORIGIN.'/vendor/aether-campus-wayfinding/frontend/campus-map.js?v=');
    }
    expect($frontend.'/campus-map.js')->toBeFile()->and($frontend.'/maplibre-gl-worker.mjs')->toBeFile()
        ->and(File::files($pages.'/routes'))->toHaveCount(8)
        ->and(json_decode(File::get($pages.'/routes/rate-limited.json'), true))->toMatchArray(['status' => 429])
        ->and(json_decode(File::get($pages.'/routes/unavailable.json'), true))->toMatchArray(['status' => 503])
        ->and(File::get($pages.'/route-list.html'))->toContain('data-campus-map-route')->not->toContain('data-style-url');
});

it('writes the floor plan pages the browser tests open', function (): void {
    $pages = dirname(__DIR__, 2).'/storage/browser-pages';

    // Serve each of Central Building's floor pages as the add-on's route renders it, at its own address
    URL::forceRootUrl(BROWSER_ORIGIN);
    seedFloors();
    $written = [];
    foreach (['basement', 'level-1', 'level-2', 'level-9'] as $floor) {
        $address = "campus/buildings/building-1/floors/{$floor}";
        $html = $this->get('/'.$address)->assertOk()->getContent();
        File::ensureDirectoryExists($pages.'/'.$address);
        File::put($pages.'/'.$address.'/index.html', is_string($html) ? $html : '');
        $written[] = $pages.'/'.$address.'/index.html';
    }

    // Two buildings' plans on one page, as a site's own template can show them
    File::put($pages.'/two-floor-plans.html', browserPage(renderFloorPlans(['building' => 'building-1']).renderFloorPlans(['building' => 'building-2'])));
    $written[] = $pages.'/two-floor-plans.html';

    // Expect each page to hold the view and the built switcher it loads
    foreach ($written as $file) {
        expect(File::get($file))->toContain('data-floor-plans-link')->toContain(BROWSER_ORIGIN.'/vendor/aether-campus-wayfinding/frontend/floor-plans.js?v=');
    }
    expect($pages.'/vendor/aether-campus-wayfinding/frontend/floor-plans.js')->toBeFile();
});

it('writes the place directory pages the browser tests open', function (): void {
    $pages = dirname(__DIR__, 2).'/storage/browser-pages';
    URL::forceRootUrl(BROWSER_ORIGIN);
    seedDirectory();

    // The list, which the static server serves for every query, and each search's answer, which the tests serve in its place
    $written = ['campus/directory/index.html' => '/campus/directory'];
    foreach (['q=drugstore', 'category=food', 'q=xylophone'] as $query) {
        $written['directory-searches/'.$query.'.html'] = '/campus/directory?'.$query;
    }
    foreach ($written as $file => $address) {
        File::ensureDirectoryExists(dirname($pages.'/'.$file));
        File::put($pages.'/'.$file, (string) $this->get($address)->assertOk()->getContent());
    }

    // The list with a category whose name is longer than a phone's screen is wide
    $long = str_replace('>Food</option>', '>Rehabilitation, community health and long-term support services</option>', File::get($pages.'/campus/directory/index.html'), $renamed);
    File::put($pages.'/directory-long.html', $long);
    expect($renamed)->toBe(1);

    // Expect each page to hold the directory and load its built script
    foreach (array_keys($written) as $file) {
        expect(File::get($pages.'/'.$file))->toContain('data-campus-directory-form')->toContain(BROWSER_ORIGIN.'/vendor/aether-campus-wayfinding/frontend/campus-directory.js?v=');
    }
    expect($pages.'/vendor/aether-campus-wayfinding/frontend/campus-directory.js')->toBeFile();

    // A place's page, for the accessibility scan
    File::ensureDirectoryExists($pages.'/campus/directory/poi-pharmacy');
    File::put($pages.'/campus/directory/poi-pharmacy/index.html', (string) $this->get('/campus/directory/poi-pharmacy')->assertOk()->getContent());
    expect(File::get($pages.'/campus/directory/poi-pharmacy/index.html'))->toContain('Pharmacy');
});

it('writes the QR code start point pages the browser tests open', function (): void {
    $pages = dirname(__DIR__, 2).'/storage/browser-pages';
    URL::forceRootUrl(BROWSER_ORIGIN);
    config(['aether-campus-wayfinding.map.style_url' => BROWSER_ORIGIN.'/style.json']);
    seedAnchors();

    // A code in use, with the route form starting at its place, and a code not in use
    $written = ['campus/at/k7m2p9qx/index.html' => '/campus/at/k7m2p9qx', 'campus/at/zzzzzzzz/index.html' => '/campus/at/zzzzzzzz'];
    foreach ($written as $file => $address) {
        File::ensureDirectoryExists(dirname($pages.'/'.$file));
        File::put($pages.'/'.$file, (string) $this->get($address)->assertOk()->getContent());
    }

    // The endpoint's answer for the route the keyboard test asks, from the code's place
    $response = $this->getJson('/!/aether-campus-wayfinding/route?'.http_build_query(['from' => 'poi-clinic', 'to' => 'building-1', 'step_free' => '0']));
    File::put($pages.'/routes/poi-clinic.building-1.0.json', json_encode(['status' => $response->status(), 'body' => $response->json()], JSON_THROW_ON_ERROR));

    // Expect the code's page to hold the block starting at its place, and the other page none
    expect(File::get($pages.'/campus/at/k7m2p9qx/index.html'))->toContain('<h1>You are at Clinic</h1>')->toContain('data-campus-map')
        ->and(File::get($pages.'/campus/at/zzzzzzzz/index.html'))->toContain('<h1>This code is not in use</h1>')->not->toContain('data-campus-map')
        ->and($response->status())->toBe(200);
});

it('builds the tile file the browser tests read', function (): void {
    $pages = dirname(__DIR__, 2).'/storage/browser-pages';
    $fixtures = __DIR__.'/../Fixtures/campus-data';
    File::ensureDirectoryExists($pages);

    $code = Artisan::call('aether-campus-wayfinding:build-tiles', [
        'input' => [$fixtures.'/buildings.geojson', $fixtures.'/paths.geojson'],
        '--output' => $pages.'/campus.pmtiles',
        '--min-zoom' => '14',
        '--max-zoom' => '16',
    ]);

    expect($code)->toBe(0);
});
