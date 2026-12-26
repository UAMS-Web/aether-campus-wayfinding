<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorPage;
use UAMSWeb\Aether\CampusWayfinding\Directory\DirectoryPage;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlanPage;
use UAMSWeb\Aether\CampusWayfinding\Http\Middleware\EnsureSitePrefix;
use UAMSWeb\Aether\CampusWayfinding\Http\Middleware\KeepRoutePagesUncached;
use UAMSWeb\Aether\CampusWayfinding\Http\SitePath;

/*
| The add-on's front-end pages, which Statamic serves from the site's root,
| ahead of its own pages, in the site's layout. A multisite host also serves
| them under each site's path prefix. Only the root routes are named: a link
| is the root address with the current site's prefix in front.
*/

foreach (['', ...SitePath::all()] as $site) {
    $page = static function (string $path, string $view, array|Closure $data, string $name, array $middleware = []) use ($site): void {
        $route = Route::statamic($site === '' ? $path : $site.'/'.$path, $view, $data);
        $route->middleware($middleware);
        if ($site === '') {
            $route->name($name);
        } else {
            $route->middleware(EnsureSitePrefix::class.':'.$site);
        }
    };

    // The place directory, and a page for each place, unless the host turned the pages off
    $prefix = DirectoryPage::prefix();
    if ($prefix !== null) {
        $page($prefix, DirectoryPage::LIST_VIEW, ['title' => DirectoryPage::TITLE], DirectoryPage::LIST_ROUTE);
        $page($prefix.'/{place}', DirectoryPage::PLACE_VIEW, static fn (string $place): array => DirectoryPage::place($place), DirectoryPage::PLACE_ROUTE);
    }

    // A building's floor plans, and one floor of them, unless the host turned the pages off
    $prefix = FloorPlanPage::prefix();
    if ($prefix !== null) {
        $page($prefix.'/{building}', FloorPlanPage::VIEW, static fn (string $building): array => FloorPlanPage::data($building, null), FloorPlanPage::BUILDING_ROUTE, [KeepRoutePagesUncached::class]);
        $page($prefix.'/{building}/floors/{floor}', FloorPlanPage::VIEW, static fn (string $building, string $floor): array => FloorPlanPage::data($building, $floor), FloorPlanPage::FLOOR_ROUTE, [KeepRoutePagesUncached::class]);
    }

    // A QR code start point's page, unless the host turned the pages off
    $prefix = AnchorPage::prefix();
    if ($prefix !== null) {
        $page($prefix.'/{code}', AnchorPage::VIEW, static fn (string $code): array => AnchorPage::data($code), AnchorPage::ROUTE);
    }
}
