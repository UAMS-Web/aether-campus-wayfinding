<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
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

/** The origin Playwright serves the pages from, which the tag's asset URLs must name. */
const BROWSER_ORIGIN = 'http://127.0.0.1:8765';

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
    foreach ($routes as $file => $block) {
        File::put($pages.'/'.$file, browserPage($block));
        $written[$file] = $block;
    }

    // The endpoint's real answers, which the browser tests serve in its place: the static server has no endpoint
    File::ensureDirectoryExists($pages.'/routes');
    foreach ([['poi-cafe', 'poi-pharmacy', false], ['poi-cafe', 'poi-pharmacy', true], ['poi-cafe', 'poi-tower', true], ['poi-pharmacy', 'building-1', true]] as [$from, $to, $stepFree]) {
        $response = $this->getJson('/!/aether-campus-wayfinding/route?'.http_build_query(['from' => $from, 'to' => $to, 'step_free' => $stepFree ? '1' : '0']));
        File::put($pages."/routes/{$from}.{$to}.".($stepFree ? '1' : '0').'.json', json_encode(['status' => $response->status(), 'body' => $response->json()], JSON_THROW_ON_ERROR));
    }

    // Expect every page, holding its block and the built script it loads
    foreach (array_keys($written) as $file) {
        expect(File::get($pages.'/'.$file))->toContain('data-campus-map')->toContain(BROWSER_ORIGIN.'/vendor/aether-campus-wayfinding/frontend/campus-map.js?v=');
    }
    expect($frontend.'/campus-map.js')->toBeFile()->and($frontend.'/maplibre-gl-worker.mjs')->toBeFile()
        ->and(File::files($pages.'/routes'))->toHaveCount(4)
        ->and(File::get($pages.'/route-list.html'))->toContain('data-campus-map-route')->not->toContain('data-style-url');
});
