<?php

declare(strict_types=1);

use Illuminate\Routing\Route as PageRoute;
use Illuminate\Support\Facades\Route;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorPage;
use UAMSWeb\Aether\CampusWayfinding\Directory\DirectoryPage;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlanPage;
use UAMSWeb\Aether\CampusWayfinding\Http\Controllers\PageController;
use UAMSWeb\Aether\CampusWayfinding\Http\Middleware\EnsureSitePrefix;
use UAMSWeb\Aether\CampusWayfinding\Http\Middleware\KeepRoutePagesUncached;
use UAMSWeb\Aether\CampusWayfinding\Http\SitePath;

/*
| The add-on's front-end pages, which Statamic serves from the site's root,
| ahead of its own pages, in the site's layout. A multisite host also serves
| them under each site's path prefix. Only the root routes are named: a link
| is the root address with the current site's prefix in front.
|
| A route's defaults hold strings and arrays only. A closure there cannot be
| written to Laravel's route cache, so `PageController` works out the data of
| a page that depends on its address.
*/

foreach (['', ...SitePath::all()] as $site) {
    $root = $site === '' ? '' : $site.'/';
    $page = static function (PageRoute $route, string $name) use ($site): void {
        if ($site === '') {
            $route->name($name);
        } else {
            $route->middleware(EnsureSitePrefix::class.':'.$site);
        }
    };

    // The place directory, and a page for each place, unless the host turned the pages off
    $prefix = DirectoryPage::prefix();
    if ($prefix !== null) {
        $page(Route::statamic($root.$prefix, DirectoryPage::LIST_VIEW, ['title' => DirectoryPage::TITLE]), DirectoryPage::LIST_ROUTE);
        $page(Route::get($root.$prefix.'/{place}', [PageController::class, 'place'])->defaults('view', DirectoryPage::PLACE_VIEW), DirectoryPage::PLACE_ROUTE);
    }

    // A building's floor plans, and one floor of them, unless the host turned the pages off
    $prefix = FloorPlanPage::prefix();
    if ($prefix !== null) {
        $page(Route::get($root.$prefix.'/{building}', [PageController::class, 'building'])->defaults('view', FloorPlanPage::VIEW)->middleware(KeepRoutePagesUncached::class), FloorPlanPage::BUILDING_ROUTE);
        $page(Route::get($root.$prefix.'/{building}/floors/{floor}', [PageController::class, 'floor'])->defaults('view', FloorPlanPage::VIEW)->middleware(KeepRoutePagesUncached::class), FloorPlanPage::FLOOR_ROUTE);
    }

    // A QR code start point's page, unless the host turned the pages off
    $prefix = AnchorPage::prefix();
    if ($prefix !== null) {
        $page(Route::get($root.$prefix.'/{code}', [PageController::class, 'anchor'])->defaults('view', AnchorPage::VIEW), AnchorPage::ROUTE);
    }
}
