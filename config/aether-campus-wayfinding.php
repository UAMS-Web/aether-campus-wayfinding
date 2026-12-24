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
    | Outdoor routes between places. Filled in by the slice that adds routing.
    */
    'routing' => [],

    /*
    | The searchable place directory. Filled in by the slice that adds it.
    */
    'directory' => [],

];
