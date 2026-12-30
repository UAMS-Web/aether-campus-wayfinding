One section per task. Each says what you want, then the steps. The [README](https://github.com/UAMS-Web/aether-campus-wayfinding#readme) has the full behavior of each feature.

- [Publish the configuration file](#publish-the-configuration-file)
- [Turn on walking routes](#turn-on-walking-routes)
- [Check a walkways file before uploading it](#check-a-walkways-file-before-uploading-it)
- [Add a building's floor plans](#add-a-buildings-floor-plans)
- [Print a QR code start point](#print-a-qr-code-start-point)
- [List beacons for an app](#list-beacons-for-an-app)
- [Build the map's tiles](#build-the-maps-tiles)
- [Add places from another package](#add-places-from-another-package)

## Publish the configuration file

You want the add-on's configuration file in the site's own `config/` directory, to keep its settings with the site.

1. From the site's root, run `php artisan vendor:publish --tag=aether-campus-wayfinding-config`.
2. Open `config/aether-campus-wayfinding.php` in the site. It holds the `map`, `routing`, `floor_plans`, `directory` and `anchors` groups; [Reference](Reference.md) lists their keys.
3. Commit the file with the site. A later release that adds keys documents them on the [Reference](Reference.md) page; copy them into the published file then, because the site's copy is not updated for you.

Every key also reads an environment variable, so a site that only changes values can set those instead of publishing the file.

## Turn on walking routes

You want the Campus Map block to offer a walking route form, and the route endpoint to answer.

1. Draw the campus walkways as a GeoJSON `FeatureCollection` of `LineString` or `MultiLineString` features that meet at shared points. A walkway may carry a `name`, `steps: true`, a `surface`, a `slope` and `closed: true`. Keep the file with the site; it never goes in the add-on.
2. Draw a point of a walkway within 75 meters (`routing.snap_distance`) of every place and building entrance it serves. A place joins at a point of a walkway, never partway along a straight stretch. Draw a point at the foot and the top of every flight of steps too, so a step-free route can tell which side of it a place is on.
3. Set `AETHER_CAMPUS_WAYFINDING_ROUTING_PATHS` to the file, absolute or relative to the site's root.
4. Run the check in the next section on the file.
5. Open a page with the Campus Map block: the route form appears above the list. Choose a start and a destination; the route is listed as text, and drawn on the map when the site has one.

To route inside buildings too, draw each building's corridors, connectors and entrances in the same file, as [`docs/INDOOR-AUTHORING.md`](https://github.com/UAMS-Web/aether-campus-wayfinding/blob/main/docs/INDOOR-AUTHORING.md) describes. Number each corridor's `level` as the building's floor plans number their Order.

## Check a walkways file before uploading it

You want to know a walkways file is sound before the site reads it.

1. Run `php artisan aether-campus-wayfinding:check-walkways path/to/walkways.geojson`. Without a path it checks the file `routing.paths` names.
2. Read each `- ` line: it names the feature by its index and `name` and says what is wrong, such as a corridor no route reaches or a connector that joins nothing. The command exits `1` when it finds a problem and `0` when it finds none, so a deploy script can stop on it.
3. On the site itself, add `--entrances` to also report an entrance point more than 2 meters from every entrance the site's buildings record. Routing counts such a point as no building's door; move it onto the entrance, or correct the building's record.

## Add a building's floor plans

You want a page per building that shows its floors one at a time.

1. Create a collection with the handle `floor_plans`. The add-on serves its **Floor Plan** blueprint.
2. Run `php artisan storage:link` once, if the site has not, so the uploaded plan files are reachable at `/storage/floor-plans`. The add-on creates its own `floor_plans` asset container after `statamic:install`; commit `content/assets/floor_plans.yaml` with the site's content.
3. Add an entry per floor: its Floor Label (`Level 2`), its Building, its Order, and a Text Description of the floor for anyone who cannot see the plan. Optionally upload a `.geojson` plan of the floor's rooms and corridors, at most 5 MB.
4. Open `/campus/buildings/{building}`, by the building's slug. It opens on the first floor, and the switcher moves between floors.

A point of interest is listed on a floor when its Building is that floor's building and its own Floor Label matches the floor's.

## Print a QR code start point

You want a printed code at a known spot, such as a lobby, that opens a page saying where the person is standing.

1. Create a collection with the handle `campus_anchors`. The add-on serves its blueprint.
2. Add an entry: a Name for editors, and the Place the code is posted at. The eight-character Code is given when the entry is first saved and never changes. A duplicated entry gets a code of its own.
3. In the Control Panel, open the entry's actions and choose **Download QR code**, then SVG or PNG and a width from 128 to 2400 pixels. Print it.
4. When the printed code is taken down, turn on **Retired**. A retired code opens a page saying it is not in use.

An app that scans a code downloads every code in use from `/!/aether-campus-wayfinding/anchors?site=<handle>` and matches it on the phone, so the site does not learn which code was scanned. [Reference](Reference.md#endpoints) lists the endpoint.

## List beacons for an app

You want an app that hears a Bluetooth beacon to learn which place it marks, without the site learning which beacon was heard.

1. Create a collection with the handle `campus_beacons`. The add-on serves its blueprint.
2. Add an entry per beacon: a Name for editors, the Beacon identifier the beacon broadcasts as the app reads it, and the Place it marks.
3. The app downloads the whole table from `/!/aether-campus-wayfinding/beacons?site=<handle>` and matches the beacon on the phone. [Reference](Reference.md#endpoints) lists the endpoint.

## Build the map's tiles

You want the Campus Map block to draw a map over its list, from the site's own campus data.

1. Have each layer as a GeoJSON `FeatureCollection` of up to 5 MB, such as the buildings and the walkways.
2. Create the directory the file goes in, such as `public/map`; the command does not create it. Then run `php artisan aether-campus-wayfinding:build-tiles buildings.geojson walkways=paths.geojson --output=public/map/campus.pmtiles`. Each file becomes one layer, named for the file or as `layer=path`.
3. Serve the `.pmtiles` file from anywhere that answers range requests, and name it in a [MapLibre style](https://maplibre.org/maplibre-style-spec/) as a source, `"url": "pmtiles://https://example.org/map/campus.pmtiles"`.
4. Set `AETHER_CAMPUS_WAYFINDING_MAP_STYLE_URL` to the style's address. The block now draws the map, with a marker for each place.

The README's [Building the tile file](https://github.com/UAMS-Web/aether-campus-wayfinding#building-the-tile-file) section lists the command's options and limits.

## Add places from another package

You want places another package keeps, such as clinics, to be found in the directory and routed to, without copying them into `points_of_interest`.

1. In that package's service provider, call `$this->callAfterResolving(PlaceSources::class, ...)` in `register()`, and register a named source on the `PlaceSources` it passes. The README's [Places from another package](https://github.com/UAMS-Web/aether-campus-wayfinding#places-from-another-package) section has the code. On a site without this add-on nothing runs.
2. Return a `SuppliedPlace` for each published place of the current site: an `id` that never changes, a `title`, and its web page as `url`. Since v0.6.0, give the other words people search by, such as its services, as `keywords`; the search lists the place under its own name.
3. Give `lat` and `lng` where a route should end, such as the main entrance of the building the place is in. A place without them is listed and has no marker.
4. When a place is the same place as a campus building, give that building's entry id as `coterminousBuilding`, on that one place only. Never give it for a place that is only inside a building. The two are listed once, with your name and web page and the building's entrances, and links and QR codes made for the building keep working.
5. Open `/campus/directory` and search for one of the places by name. If none is listed, see [Troubleshooting](Troubleshooting.md#places-from-another-package-are-missing).
