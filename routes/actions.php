<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use UAMSWeb\Aether\CampusWayfinding\Http\Controllers\RouteController;
use UAMSWeb\Aether\CampusWayfinding\ServiceProvider;

/*
| The add-on's front-end actions, which Statamic serves under
| `/!/aether-campus-wayfinding/`.
*/

// Plan a walking route between two places, at most the configured number per minute from one address
Route::get('route', RouteController::class)
    ->middleware('throttle:'.ServiceProvider::ROUTE_LIMITER)
    ->name('aether-campus-wayfinding.route');
