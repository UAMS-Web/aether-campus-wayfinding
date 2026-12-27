<?php

declare(strict_types=1);

use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Facades\Collection;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorDirectory;
use UAMSWeb\Aether\CampusWayfinding\Tests\TestCase;

/**
 * Every page the add-on serves, from routes Laravel has cached, at the root
 * and under a second site's path prefix.
 *
 * `php artisan route:cache` starts a second application from the host's own
 * `bootstrap/app.php`, which Testbench's skeleton does not register this
 * add-on in. `cacheRoutes()` therefore takes the command's own steps over the
 * routes this test's application holds: prepare each one, write them all to a
 * PHP file, and load that file in their place.
 *
 * @command  vendor/bin/pest tests/Integration/CachedRoutesTest.php
 */

// cspell:words Clinique

// Have the two sites in place before the add-on registers its routes, for this file's tests alone
beforeAll(function (): void {
    TestCase::$bootSites = [
        'default' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => '/fr/', 'locale' => 'fr_FR'],
    ];
});

afterAll(function (): void {
    TestCase::$bootSites = null;
});

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * Cache the application's routes and serve from the cache, as `route:cache`
 * and the next request do.
 */
function cacheRoutes(): void
{
    $router = app(Router::class);
    $routes = $router->getRoutes();
    if (! $routes instanceof RouteCollection) {
        throw new LogicException('The routes are cached already.');
    }

    // Write the routes as the command writes them, to a file of this test's own
    foreach ($routes->getRoutes() as $route) {
        $route->prepareForSerialization();
    }
    $file = tempnam(sys_get_temp_dir(), 'routes');
    if ($file === false) {
        throw new RuntimeException('No temporary file for the cached routes.');
    }
    file_put_contents($file, "<?php\n\napp('router')->setCompiledRoutes(\n    ".var_export($routes->compile(), true)."\n);\n");

    // Load it, as Laravel does at the start of a request
    try {
        require $file;
    } finally {
        unlink($file);
    }
}

beforeEach(function (): void {
    seedAnchors();
    foreach (['points_of_interest', 'floor_plans', AnchorDirectory::COLLECTION] as $handle) {
        /** @var StatamicCollection $collection */
        $collection = Collection::findByHandle($handle);
        $collection->sites(['default', 'fr']);
        $collection->save();
    }

    localizeFr('building-1');
    localizeFr('floor-central-1');
    localizeFr('poi-clinic', ['title' => 'Clinique']);
    localizeFr('anchor-clinic');

    cacheRoutes();
});

it("serves each page in the site's layout from cached routes", function (string $path, string $title): void {
    // The page comes from the cache, and not from the routes it replaced
    expect(app(Router::class)->getRoutes())->toBeInstanceOf(CompiledRouteCollection::class);

    $this->get($path)->assertOk()->assertSee("<title>{$title}</title>", false);
})->with([
    'the directory' => ['/campus/directory', 'Campus directory'],
    'a place' => ['/campus/directory/poi-clinic', 'Clinic'],
    "a building's floors" => ['/campus/buildings/building-1', 'Basement, Central Building floor plans'],
    'one floor' => ['/campus/buildings/building-1/floors/level-2', 'Level 2, Central Building floor plans'],
    'a QR code' => ['/campus/at/k7m2p9qx', 'You are at Clinic'],
    'a QR code not in use' => ['/campus/at/zzzzzzzz', 'Code not in use'],
    'the directory on the second site' => ['/fr/campus/directory', 'Campus directory'],
    'a place on the second site' => ['/fr/campus/directory/poi-clinic-fr', 'Clinique'],
    "a building's floors on the second site" => ['/fr/campus/buildings/building-1', 'Level 1, Central Building floor plans'],
    'one floor on the second site' => ['/fr/campus/buildings/building-1/floors/level-1', 'Level 1, Central Building floor plans'],
    'a QR code on the second site' => ['/fr/campus/at/k7m2p9qx', 'You are at Clinique'],
]);

it('answers an unknown place or building as not found from cached routes', function (string $path): void {
    $this->get($path)->assertNotFound();
})->with([
    'a place' => ['/campus/directory/nowhere'],
    'a building' => ['/campus/buildings/nowhere'],
    "a building's floor" => ['/campus/buildings/nowhere/floors/level-1'],
]);

it('keeps a floor plan page with a route on it out of the page cache from cached routes', function (string $path): void {
    $this->get($path.'?route_from=poi-clinic&route_to=poi-lab')->assertOk()->assertHeader('X-Statamic-Uncacheable');
    $this->get($path)->assertOk()->assertHeaderMissing('X-Statamic-Uncacheable');
})->with([
    'a building' => ['/campus/buildings/building-1'],
    'one floor' => ['/campus/buildings/building-1/floors/level-1'],
]);
