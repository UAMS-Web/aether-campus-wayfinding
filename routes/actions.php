<?php

declare(strict_types=1);

use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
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

// Return the whole beacon table, for a phone to match the beacon it hears, under a limit of its own of the same size.
// It runs without the session and its cookies, so no caller is given a session that records the request. Laravel also
// leaves out a host's subclass of each, such as its own CSRF middleware, which would otherwise need the session.
Route::get('beacons', BeaconsController::class)
    ->middleware('throttle:'.ServiceProvider::BEACONS_LIMITER)
    ->withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])
    ->name('aether-campus-wayfinding.beacons');
