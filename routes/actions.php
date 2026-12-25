<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use UAMSWeb\Aether\CampusWayfinding\Http\Controllers\BeaconsController;
use UAMSWeb\Aether\CampusWayfinding\Http\Controllers\PlacesController;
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

// List the places a route may start or end at, under a limit of its own of the same size
Route::get('places', PlacesController::class)
    ->middleware('throttle:'.ServiceProvider::PLACES_LIMITER)
    ->name('aether-campus-wayfinding.places');

// Return the whole beacon table, for a phone to match the beacon it hears, under a limit of its own of the same size
Route::get('beacons', BeaconsController::class)
    ->middleware('throttle:'.ServiceProvider::BEACONS_LIMITER)
    ->name('aether-campus-wayfinding.beacons');
