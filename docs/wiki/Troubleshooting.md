One entry per symptom: the message or behavior, its cause, and the fix.

- [Composer reports a missing `gd`, `zip` or `xmlreader` extension](#composer-reports-a-missing-gd-zip-or-xmlreader-extension)
- [The Campus Map block shows the list but no map](#the-campus-map-block-shows-the-list-but-no-map)
- [The block has no route form, or every route says routes are not available](#the-block-has-no-route-form-or-every-route-says-routes-are-not-available)
- [A step-free route says the way to the walkways may have steps](#a-step-free-route-says-the-way-to-the-walkways-may-have-steps)
- [Every visitor is told they asked for too many routes](#every-visitor-is-told-they-asked-for-too-many-routes)
- [A floor plan page shows the text but no plan image](#a-floor-plan-page-shows-the-text-but-no-plan-image)
- [A place is listed after the floors instead of on its floor](#a-place-is-listed-after-the-floors-instead-of-on-its-floor)
- [A QR code opens a page saying it is not in use](#a-qr-code-opens-a-page-saying-it-is-not-in-use)
- [Places from another package are missing](#places-from-another-package-are-missing)
- [Fixed](#fixed)

## Composer reports a missing `gd`, `zip` or `xmlreader` extension

`composer require uams-web/aether-campus-wayfinding` or `composer install` stops with:

```text
Your lock file does not contain a compatible set of packages. Please run composer update.
  - phpoffice/phpspreadsheet 5.13.0 requires ext-gd * -> it is missing from your system. Install or enable PHP's gd extension.
```

or the same line naming another extension that library requires, such as `ext-zip`.

**Cause:** the add-ons this one requires bring in a spreadsheet library that needs those three PHP extensions, and the PHP that runs Composer does not have one of them enabled. The PHP that ships on a Windows machine often lacks `gd` and `zip`.

**Fix:** enable the extension named in the message in the `php.ini` that `php --ini` reports (on Windows, uncomment `extension=gd` or `extension=zip`), then run the command again.

## The Campus Map block shows the list but no map

**Cause:** one of five:

- the site names no map style, so the block is the list alone by design;
- the browser cannot draw the map (no WebGL, or a style that does not load), and the block then says so in a status message;
- no place the block lists has a point on the map, and the block names no starting building with one;
- the block's Default View is the list, so the map stays closed until **Show map** is pressed;
- the front-end files were never published, or are from an older release, so the map's script does not load.

**Fix:** set `AETHER_CAMPUS_WAYFINDING_MAP_STYLE_URL` to the style's address, check that the style and the tile file it names load in the browser, and run `php artisan vendor:publish --tag=aether-campus-wayfinding --force` after each update of the add-on.

## The block has no route form, or every route says routes are not available

The route form is missing from the Campus Map block, or the route endpoint answers `reason: unavailable` with status `503`.

**Cause:** for either, the site names no walkways file. The form is also missing when the front-end files were never published, since their script shows it, and in a browser without JavaScript. The endpoint also answers `unavailable` when the file cannot be read, which is logged as an error naming the fault.

**Fix:** set `AETHER_CAMPUS_WAYFINDING_ROUTING_PATHS` to the file, absolute or relative to the site's root, and run `php artisan aether-campus-wayfinding:check-walkways` to see what is wrong with it. If only the form is missing, run `php artisan vendor:publish --tag=aether-campus-wayfinding --force`.

## A step-free route says the way to the walkways may have steps

The route's notes say "The way between Bell Tower and the walkways may have steps.", with the name of its start or its destination.

**Cause:** the walkways file does not show which side of nearby stairs the place is on. The straight way from the place to the route crosses a walkway with steps, or passes a nearer point that no step-free way leads from.

**Fix:** in the walkways file, draw a point at the foot and at the top of each flight of steps, and a step-free walkway with a point near the place. If the only way there has steps, the note is right.

## Every visitor is told they asked for too many routes

Routes, the places list, the beacon table or the QR code list answer `reason: rate_limited` with status `429` for everyone at once.

**Cause:** the limit counts requests by the visitor's address as Laravel reads it. Behind a load balancer or proxy that Laravel does not trust, every visitor has the proxy's address and shares one limit.

**Fix:** configure the application's trusted proxies, so Laravel reads each visitor's own address.

## A floor plan page shows the text but no plan image

The floor's text description and places show, but its uploaded plan does not.

**Cause:** the add-on could not draw the plan: its asset container cannot be found, the file is missing, or the file is not rooms and corridors it can draw. It logs a warning, `Campus wayfinding: a floor plan cannot be drawn, so its floor is shown as text.`, with the floor plan's id and the reason.

**Fix:** read the warning's reason. For a container that cannot be found, set `AETHER_CAMPUS_WAYFINDING_FLOOR_PLANS_CONTAINER` to a container the site has, or leave it unset to use the add-on's own; otherwise upload the floor's plan again as a `.geojson` file of `Polygon`, `MultiPolygon`, `LineString` and `MultiLineString` features.

## A place is listed after the floors instead of on its floor

**Cause:** a point of interest is listed on a floor only when its Building is that floor's building and its own Floor Label matches the floor plan's, ignoring case and extra spaces. A place whose label matches no floor plan of its building is listed after the floors.

**Fix:** set the place's Floor Label to the floor plan's, or its Building to the floor's building.

## A QR code opens a page saying it is not in use

**Cause:** the code's entry is retired, a draft, scheduled or expired, the place it names is one the directory does not list, or, on a multisite host, the site the code was scanned on has no localization of the anchor. The page answers the same way for each, so it never tells whether a code existed.

**Fix:** check the anchor's entry in the Control Panel: turn **Retired** off for a code still posted, publish it, check its dates, check that its place is published, and localize it to each site its printed code should work on.

## Places from another package are missing

The campus's own places are listed, but some or all of those another package supplies are not.

**Cause:** the package's source failed, which logs the error `Campus wayfinding: a source of places failed, so its places are not listed.` with the source's name, or one place could not be listed, which logs the warning `Campus wayfinding: a supplied place is not listed.` with its identifier and the reason. A place that names a campus building is not missing: it is listed once, under the supplied name.

**Fix:** read the logged error or reason, and correct it in the package that supplies the places.

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted.

### A `.geojson` floor plan cannot be uploaded

Choosing a `.geojson` file in a Floor Plan entry failed with Statamic's general upload error, because Statamic did not know the extension. Before the fix, add `geojson` to `additional_uploadable_extensions` in the site's `config/statamic/assets.php`.

**Fixed in v0.5.0:** the add-on allows the extension.

### A printed QR code stops working after its entry is duplicated

A copy made with **Duplicate** kept the code of the original, so the printed code could open the copy instead. A copied beacon kept its identifier in the same way.

**Fixed in v0.5.0:** a copied start point gets a code of its own, and a copied beacon has no identifier until you give it one. A copy made earlier still shares its code: delete the copy and create a new entry.

### Every page fails after `php artisan route:cache`

A site serving the add-on's place, floor plan or QR code pages stopped answering every request and Artisan command once its routes were cached, with `Call to undefined method Closure::__set_state()`.

**Fixed in v0.5.0:** the routes can be cached with every group of pages on.

### A downloaded QR code opens the wrong site

On a multisite host whose sites have their own domains, a QR code held the domain it was downloaded from instead of the domain of its anchor's site.

**Fixed in v0.5.0:** the code holds its own site's address. Codes printed before keep the address they were printed with, so scan each one, and download and print again any that opens the wrong site.
