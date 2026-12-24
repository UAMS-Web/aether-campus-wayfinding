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
| Each group below is empty: the slice that builds the feature adds its keys,
| each with a comment saying what it does and a default that is safe to leave
| unset. Buildings come from `uams-web/aether-campus` by handle, so no group
| here holds building data.
|
*/

return [

    /*
    | The map: where it opens and where its tiles come from. Filled in by the
    | slice that adds the map.
    */
    'map' => [],

    /*
    | Outdoor routes between places. Filled in by the slice that adds routing.
    */
    'routing' => [],

    /*
    | The searchable place directory. Filled in by the slice that adds it.
    */
    'directory' => [],

];
