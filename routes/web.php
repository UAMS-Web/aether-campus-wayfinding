<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use UAMSWeb\Aether\CampusWayfinding\Directory\DirectoryPage;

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
