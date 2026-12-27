<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Aether Campus Wayfinding configuration
|--------------------------------------------------------------------------
|
| Statamic merges this file into the application's config under the add-on's
| handle, so `config('aether-campus-wayfinding.map')` reads the first group.
| The host publishes it to its own `config/` directory with:
|
|     php artisan vendor:publish --tag=aether-campus-wayfinding-config
|
| A group that is still empty is filled by the slice that builds its feature,
| each key with a comment saying what it does and a default that is safe to
| leave unset. Buildings come from `uams-web/aether-campus` by handle, so no group
| here holds building data.
|
*/

return [

    /*
    | The campus map block.
    |
    | `block` offers the block in the page builder; set it to false to keep the
    | block out of the picker. A page that already carries the block still
    | renders it, so remove the block from those pages too.
    |
    | `style_url` is the MapLibre style the map draws, which names the PMTiles
    | file of the campus tiles. It is the host's own URL and never ships with the
    | add-on. Left unset, the block shows its list of places and no map.
    */
    'map' => [
        'block' => (bool) env('AETHER_CAMPUS_WAYFINDING_MAP_BLOCK', true),
        'style_url' => env('AETHER_CAMPUS_WAYFINDING_MAP_STYLE_URL'),
    ],

    /*
    | Outdoor walking routes between places, served at
    | `/!/aether-campus-wayfinding/route`.
    |
    | `paths` is the GeoJSON file of the campus walkways: a FeatureCollection of
    | LineString or MultiLineString features, drawn to meet at shared points, each
    | with optional `name`, `steps`, `surface` and `closed` properties. A relative
    | path is read from the application's base directory. The file is the host's
    | own and never ships with the add-on. Left unset, every route request answers
    | that routes are not available.
    |
    | `snap_distance` is how far, in meters, a place may be from the nearest
    | walkway point and still be routed from it. `walking_speed`, in meters a
    | second, sets the estimated time. `rate_limit` is how many route requests one
    | address may make a minute, and, each counted apart, how many place lists,
    | beacon tables and QR code lists. `directory_url` is the place directory's
    | page, which a failed route links to; left unset, no link is given.
    */
    'routing' => [
        'paths' => env('AETHER_CAMPUS_WAYFINDING_ROUTING_PATHS'),
        'snap_distance' => (float) env('AETHER_CAMPUS_WAYFINDING_ROUTING_SNAP_DISTANCE', 75),
        'walking_speed' => (float) env('AETHER_CAMPUS_WAYFINDING_ROUTING_WALKING_SPEED', 1.2),
        'rate_limit' => (int) env('AETHER_CAMPUS_WAYFINDING_ROUTING_RATE_LIMIT', 30),
        'directory_url' => env('AETHER_CAMPUS_WAYFINDING_DIRECTORY_URL'),
    ],

    /*
    | Floor plans, one floor at a time, from the `floor_plans` collection the
    | host creates; the add-on serves its blueprint.
    |
    | `url` is the path the floor plan pages are served under: a building's at
    | `/<url>/{building}` and a floor's at `/<url>/{building}/floors/{floor}`,
    | by the building's slug and the floor label's slug. Set it empty to serve
    | no pages; the `{{ campus_floor_plans }}` tag still renders.
    |
    | `container` is the handle of the asset container the floor plan files are
    | uploaded to. By default it is the add-on's own `floor_plans` container,
    | which the add-on creates after `statamic:install` on a disk of its own
    | (files under `storage/app/public/floor-plans`, public once the host has
    | run `php artisan storage:link`). Name another container to use it
    | instead; the add-on then creates none. The files are the host's own and
    | never ship with the add-on.
    */
    'floor_plans' => [
        'url' => env('AETHER_CAMPUS_WAYFINDING_FLOOR_PLANS_URL', 'campus/buildings'),
        'container' => env('AETHER_CAMPUS_WAYFINDING_FLOOR_PLANS_CONTAINER', 'floor_plans'),
    ],

    /*
    | The searchable place directory. `url` is the path its pages are served
    | under: the list at `/campus/directory` and each place at
    | `/campus/directory/{id}` by default. Set it empty to turn the pages off;
    | the `{{ campus_directory }}` tag still works.
    */
    'directory' => [
        'url' => env('AETHER_CAMPUS_WAYFINDING_DIRECTORY_PAGES_URL', 'campus/directory'),
    ],

    /*
    | QR code start points, from the `campus_anchors` collection the host
    | creates; the add-on serves its blueprint. `url` is the path each code's
    | page is served under: `/campus/at/{code}` by default. Set it empty to
    | serve no pages.
    */
    'anchors' => [
        'url' => env('AETHER_CAMPUS_WAYFINDING_ANCHORS_URL', 'campus/at'),
    ],

];
