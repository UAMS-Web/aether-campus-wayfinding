<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorPage;
use UAMSWeb\Aether\CampusWayfinding\Directory\DirectoryPage;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlanPage;

/*
| The add-on's front-end pages, which Statamic serves from the site's root,
| ahead of its own pages, in the site's layout.
*/

// The place directory, and a page for each place, unless the host turned the pages off
$prefix = DirectoryPage::prefix();
if ($prefix !== null) {
    Route::statamic($prefix, DirectoryPage::LIST_VIEW, ['title' => DirectoryPage::TITLE])
        ->name(DirectoryPage::LIST_ROUTE);
    Route::statamic($prefix.'/{place}', DirectoryPage::PLACE_VIEW, static fn (string $place): array => DirectoryPage::place($place))
        ->name(DirectoryPage::PLACE_ROUTE);
}

// A building's floor plans, and one floor of them, unless the host turned the pages off
$prefix = FloorPlanPage::prefix();
if ($prefix !== null) {
    Route::statamic($prefix.'/{building}', FloorPlanPage::VIEW, static fn (string $building): array => FloorPlanPage::data($building, null))
        ->name(FloorPlanPage::BUILDING_ROUTE);
    Route::statamic($prefix.'/{building}/floors/{floor}', FloorPlanPage::VIEW, static fn (string $building, string $floor): array => FloorPlanPage::data($building, $floor))
        ->name(FloorPlanPage::FLOOR_ROUTE);
}

// A QR code start point's page, unless the host turned the pages off
$prefix = AnchorPage::prefix();
if ($prefix !== null) {
    Route::statamic($prefix.'/{code}', AnchorPage::VIEW, static fn (string $code): array => AnchorPage::data($code))
        ->name(AnchorPage::ROUTE);
}
