# Aether Campus Wayfinding

A Statamic add-on for accessible campus wayfinding: a searchable, keyboard-friendly place directory, outdoor routes between places with a text description of each route, static floor plans with floor switching, and QR code anchors for indoor start points.

It has the [place directory](#place-directory); the [campus map block](#campus-map-block), a list of places on campus with a map drawn over it and walking routes described in text; the [places](#places-endpoint), [beacons](#beacons-endpoint), [anchors](#anchors-endpoint) and [route](#route-endpoint) endpoints for an app; [QR code start points](#qr-code-start-points); and [floor plans](#floor-plans), a page per building with its floors one at a time, which routes enter. This README lists a feature only once it exists.

## Requirements

- PHP 8.4 or later, with the GD extension (for the PNG QR codes)
- Statamic 6.43.2 or later
- [`uams-web/aether-page-builder`](https://github.com/UAMS-Web/aether-page-builder) `0.9.1` or later (below `1.0`), installed with the add-on: the add-on's blocks register through its `BlockRegistry`
- [`uams-web/aether-campus`](https://github.com/UAMS-Web/aether-campus) `0.7` or later (below `1.0`), installed with the add-on: it owns the buildings and points of interest this add-on points to, and the campus map block lists those points of interest, with any [places from another package](#places-from-another-package). It asks the host for the `statamic-blueprint-namespace-slash` patch from [`UAMS-Web/patches-statamic-cms`](https://github.com/UAMS-Web/patches-statamic-cms); its README says why

## What the neighboring add-ons keep

- **`uams-web/aether-campus`**, a required dependency, keeps the campus location content: the `points_of_interest` collection and its blueprints (buildings, building complexes and divisions, parking facilities and areas, and points of interest), the points-of-interest category taxonomy, building entrances, addresses and parking, and the resolvers that fill in what an entry inherits. This add-on reads them where they are and stores none of them: it never copies their data, classes or configuration, and reads a facility's address and parking only through the `ResolvesFacilityAddress` and `ResolvesFacilityParking` resolvers. Something a route needs that `aether-campus` does not carry is added there, not here. The add-on reads the collection by that handle only: a site whose collection is still `facilities` renames it first, as `aether-campus` describes.
- **This add-on** keeps what is built on those places: the place directory, the campus map, routes and floor plans.
- **[`uams-web/aether-geography`](https://github.com/UAMS-Web/aether-geography)** keeps the `geographic_locations` collection and the fieldset that links content to a geographic location. This add-on does not hold geographic locations.
- **[`uams-web/aether-map-embeds`](https://github.com/UAMS-Web/aether-map-embeds)**, still being set up, keeps the purpose-neutral map of one point that editors place on a page, with its configuration, tag and Page Builder block. This add-on's maps serve wayfinding: the directory, routes and floor plans.

## Installation

```bash
composer require uams-web/aether-campus-wayfinding
```

Statamic discovers the service provider through `extra.laravel.providers` in `composer.json`, so there is nothing to register by hand. To change the add-on's settings, publish its configuration to the host's `config/` directory:

```bash
php artisan vendor:publish --tag=aether-campus-wayfinding-config
```

## Place directory

The add-on serves a searchable list of every place the directory holds at `/campus/directory`, A to Z, and a page for each place at `/campus/directory/{id}`. Both render in the site's layout.

- Search finds places whose name, search keywords or, for a facility, alternate names hold every word typed, in any order, ignoring case and accents. A place whose own name holds every word is listed before one that needs another name or a keyword, and one that needs a [word another package supplies](#places-from-another-package), such as a service, comes after both. The category filter offers each point of interest category and each kind of facility. Both are one plain GET form (`?q=…&category=…`), so they work without JavaScript, and a search's address can be shared.
- With JavaScript, a search replaces the results in place, keeps the address in step for the back button, and announces the new count ("2 places found.") in a status region. A search that cannot be fetched loads the page as it would without JavaScript.
- A place's page gives its description, category, building (linked to the building's own page), floor, address and parking where they apply, its accessibility notes, and each step-free entrance of its building with the entrance's arrival description. A place with no coordinate is listed and has a page, which says it is not yet on the campus map. A draft or unknown place is a 404.
- `{{ campus_directory }}` renders the same list on any page. `categories` limits it to those category slugs (a list, or `|`-separated), `heading` sets its heading (default "Campus directory"), and `heading_level` (1 to 4, default 2) sets the level it starts at. `{{ campus_directory:place :id="…" }}` renders one place.

| Key | Environment variable | Default | What it does |
| --- | --- | --- | --- |
| `directory.url` | `AETHER_CAMPUS_WAYFINDING_DIRECTORY_PAGES_URL` | `campus/directory` | The path the directory's pages are served under. Set it empty to turn the pages off; the tag still lists places, without links except to the web page of a [place from another package](#places-from-another-package). |

### Places from another package

Another package can add its own places, so they are listed, found by name and usable as a start or destination without this add-on reading their collection. It registers a source from its service provider:

```php
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceSources;
use UAMSWeb\Aether\CampusWayfinding\Places\SuppliedPlace;

public function register(): void
{
    parent::register();

    $this->callAfterResolving(PlaceSources::class, function (PlaceSources $sources): void {
        $sources->register('clinics', static fn (): array => [
            new SuppliedPlace(id: 'clinic-1', title: 'Heart Clinic', url: '/clinics/heart', lat: 10.05, lng: -20.02),
            new SuppliedPlace(id: 'clinic-2', title: 'Emergency Department', url: '/emergency', coterminousBuilding: 'the-building-entry-id'),
        ]);
    });
}
```

A package that only suggests this add-on needs no check first: the class name is not loaded, and the callback never runs, on a site without it.

| `SuppliedPlace` | What it is |
| --- | --- |
| `id` | The place's identifier, the same on every read: letters, digits, `.`, `_`, `:` and `-`, such as an entry id, and not dots alone. |
| `title` | The name it is listed and found by. |
| `url` | Optional. Its own web page: an `http` or `https` address, or a path on this site that starts with one `/`. |
| `lat`, `lng` | Optional. The point a route goes to. Without one the place is listed and has no marker, as a campus place is. |
| `coterminousBuilding` | Optional. The entry id of the `points_of_interest` building that **is** this same place, sharing its whole footprint. Leave it out for a place that is only inside a building, and give that building's entrance as the point. |
| `keywords` | Optional. Other words the search finds the place by, such as the services offered there. The `places` endpoint lists them in the place's `keywords`, and the search lists the place under its own name. Anything that is not text, is blank, repeats or is not valid UTF-8 is dropped. |

- A place that names a building is listed once, under the building's id, with the supplied name and web page and the building's entrances, address, category and point; the supplied point is used only when the building has none. Both ids find it, so links and QR codes made for the building keep working, and a search for the building's own name still finds it. Name a building on one place only: when two name it, the first is listed as the building, the other is listed on its own with the building's entrances, and a warning is logged. So a package whose places inherit a building from a parent names it only on the parent. A place whose building the directory does not list is listed on its own too.
- The source is called when the directory is read, at most once a request for each site, and gives the places of `Site::current()`. A source that reads this add-on's `PlaceDirectory` fails, since that would call it again.
- A source that throws, or gives anything but `SuppliedPlace` objects, adds no places; every other place stays, and the error is logged with the source's name. A place with no name, a name that is not valid UTF-8, or an identifier that is unusable or taken is left out with a warning.
- Supplied places have no category, so a category filter leaves them out unless they are a building.

## Campus map block

The **Campus Map** block appears in the page builder's Interactive group. Its fields:

| Field | What it does |
| --- | --- |
| Block Heading | The block's heading, which also names its map and its list. |
| Categories to Show | The point of interest categories to list. Empty lists every place. |
| Starting Building | The building the map opens on. Empty fits every place shown. |
| Default View | Whether the map is open when the page loads (`map`) or starts closed (`list`). The list shows either way. |

The block lists every published point of interest in the `points_of_interest` collection, and every [place from another package](#places-from-another-package), sorted by title, with its category, floor and short description. The list is the content and always renders, so a page without JavaScript, or a site with no map, still shows every place. A template can render the same thing with the `{{ campus_map }}` tag, which takes `heading`, `categories`, `start_building`, `default_view` and `from`.

The map is drawn over the list only when the site names a map style:

| Key | Environment variable | Default | What it does |
| --- | --- | --- | --- |
| `map.block` | `AETHER_CAMPUS_WAYFINDING_MAP_BLOCK` | `true` | Offers the block in the page builder. `false` keeps it out of the picker. |
| `map.style_url` | `AETHER_CAMPUS_WAYFINDING_MAP_STYLE_URL` | unset | The [MapLibre style](https://maplibre.org/maplibre-style-spec/) the map draws, which may name `pmtiles://` sources. It is the site's own URL; the add-on ships no tiles. Unset, the block is the list alone. |

### Building the tile file

The add-on builds a [PMTiles](https://docs.protomaps.com/pmtiles/) file of vector tiles from a site's own GeoJSON, with no other tool to install:

```bash
php artisan aether-campus-wayfinding:build-tiles buildings.geojson walkways=paths.geojson --output=public/map/campus.pmtiles
```

- Each input is a GeoJSON `FeatureCollection` and becomes one layer, named for the file or as `layer=path`. It may hold `Point`, `LineString` and `Polygon` features and their `Multi` forms, at latitudes up to 85.05 degrees. Text, number and true or false properties go into the tiles; a list or an object is refused.
- Zooms 10 to 16 are built, changed with `--min-zoom` and `--max-zoom` (20 at most). MapLibre stretches the highest zoom for closer views.
- The directory `--output` names must exist; the command does not create it.
- Nothing is published. Put the file wherever the site serves static files with range requests, and name it in the site's map style as a source, `"url": "pmtiles://https://example.org/map/campus.pmtiles"`, with `source-layer` set to a layer's name. `map.style_url` above is the setting that holds the style's address.
- Each input file is read whole, up to 5 MB, and one build writes at most 100,000 tiles. Reading a file takes about twenty times its size in memory, so a file near the limit needs a PHP `memory_limit` above 128 MB.
- A line or area that crosses the 180th meridian is refused; split it there.

The map's script and stylesheet load only on pages that carry the block. They, the place directory's and the floor plans' are served from `public/vendor/aether-campus-wayfinding/frontend`, so publish them there after installing or updating the add-on:

```bash
php artisan vendor:publish --tag=aether-campus-wayfinding --force
```

With the map shown:

- Each place with a point has a marker, a button named for the place and its category. Selecting a marker marks the place in the list, and each list item's "Show on the map" button selects its marker, so both always show the same place.
- When the browser cannot draw the map (no WebGL, or a style that does not load), the map and its controls are taken away and the list stays, with a status message saying so.
- Every control is a button that works from the keyboard, focus is always visible, and selection is shown by outline and weight as well as color.
- "Show my location" asks the browser for the visitor's position only when pressed. The add-on does not store, log or send the position. The map then moves to it, so the tiles around it are fetched from the site's tile server, as for any part of the map.

When the site has walkways (`routing.paths`, see the [route endpoint](#route-endpoint)), the block also offers a walking route form above the list, with its script, even when no map style is set:

- "From" and "To" offer every place the directory lists, buildings included. "Step-free route" asks for a route with no steps that reaches a building at a step-free entrance where one is recorded.
- The route is listed as text before the map: a summary with the distance and time, any notes, and each step. The text alone is enough to follow the route; with the map shown, the route is also drawn on it, with its start and destination marked and named. Screen readers hear the new summary once when the route changes, not each step.
- "Print the route" prints the summary, notes and steps alone, in black on white and without the map; printing the whole page leaves the map and the controls out too. "Copy the steps" copies them as plain text.
- A route that cannot be found shows the endpoint's message, and a link to the directory when `routing.directory_url` is set. The list of places stays either way.
- "Start from the place nearest me" asks the browser for the visitor's position only when pressed, and sets "From" to the nearest place with a point. The position stays in the page; only the chosen place's id is sent.
- Without JavaScript the form is hidden, since it needs the script to ask for a route.

## Places endpoint

`GET /!/aether-campus-wayfinding/places?site=<handle>` lists every place the directory lists, in its order, so a client can offer a start and a destination without reading the Campus Map block. Its one parameter, `site`, is the [route endpoint](#route-endpoint)'s: it names the site whose places are listed, and a site that is not configured is refused as `invalid_request`. It leaves out drafts and scheduled or expired entries, as the directory does. Each `id` is one the route endpoint takes as `from` and `to`.

```json
{
    "version": 1,
    "status": "ok",
    "places": [
        {
            "id": "a1b2c3",
            "title": "Pharmacy",
            "kind": "point_of_interest",
            "category": {"slug": "services", "title": "Patient services"},
            "floor": "Level 1",
            "lat": 10.051,
            "lng": -20.021,
            "keywords": ["drugstore", "medicine"]
        }
    ]
}
```

`kind` is the entry's blueprint handle (`building`, `point_of_interest` and the other facility blueprints). `kind` is `supplied` for a [place from another package](#places-from-another-package) that is no campus building. `category` is a point of interest's category term, or a facility's blueprint, and `null` when a place has neither. `keywords` lists the other words the directory's own search finds the place by, and is empty when it has none: a point of interest's search keywords; a facility's alternate names, without the ones an editor has turned off; the campus name of a building listed under a name another package supplies; and then the words that package supplies for the place, such as its services. A client that searches the list should match them as well as `title`, and put a match on `title` first. A supplied place with a web page also has its address as `url`; no other place has the key. `floor`, `lat` and `lng` are `null` when the place has none. A site with no places answers an empty list. The endpoint has a rate limit of its own, of `routing.rate_limit` requests a minute from one address, and answers `429` with `reason: rate_limited` past it, like the route endpoint.

## Beacons endpoint

A phone that hears a Bluetooth beacon can learn which place the beacon marks without telling the site which beacon it heard. It downloads the whole beacon table and matches the beacon on the phone, so its position never leaves the phone.

Create a collection with the handle `campus_beacons`; the add-on serves its blueprint, as it does for QR code start points. Each entry is one beacon:

- **Name**: where the beacon is mounted, for editors. It is not published.
- **Beacon identifier**: the identifier the beacon broadcasts, as the wayfinding app reads it, in lower-case letters and digits joined by hyphens, colons, dots or underscores. No two beacons of one site can share one, so a duplicated entry has none until an editor gives it one.
- **Place**: the place in the `points_of_interest` collection the beacon marks.

`GET /!/aether-campus-wayfinding/beacons?site=<handle>` returns every beacon in use, in identifier order. Its one parameter is `site`, as for the [places endpoint](#places-endpoint); it takes no parameter that names a beacon and ignores any other, so every caller of one site gets the same answer. It runs without the host's session and cookies, so no session records the request, and the add-on logs nothing about it. The rate limit below counts requests by address, so the cache holds each caller's address for a minute; the web server's own access log is the host's to configure.

```json
{
    "version": 1,
    "status": "ok",
    "beacons": [
        {"beacon": "0f0e0d0c-0b0a-4908-8706-050403020100-1-2", "place": "a1b2c3"}
    ]
}
```

`place` is the id the places endpoint gives the place, so the phone reads the place's name, floor and point from that list. A beacon is left out when its entry is a draft, scheduled or expired, or another site's, or when the place it marks is one the directory does not list. On a multisite host, localize a beacon to each site it should be listed on; `place` is then the id of that site's localization of the place. A host with no `campus_beacons` collection answers an empty list. The answer carries the route endpoint's `version`, and the endpoint has a rate limit of its own of `routing.rate_limit` requests a minute from one address, like the places endpoint.

## Anchors endpoint

An app that scans a posted [QR code](#qr-code-start-points) can learn which place the code marks without opening the website or telling it which code was scanned. It downloads every code in use and matches the scanned one on the phone.

`GET /!/aether-campus-wayfinding/anchors?site=<handle>` returns every code in use, in code order. Its one parameter is `site`, as for the [places endpoint](#places-endpoint); it takes no parameter that names a code and ignores any other, so every caller of one site gets the same answer. Like the beacons endpoint, it runs without the host's session and cookies, and the add-on logs nothing about the request.

```json
{
    "version": 1,
    "status": "ok",
    "anchors": [
        {"code": "ab23cd45", "place": "a1b2c3"}
    ]
}
```

`code` is the last part of the address a printed code holds, `/campus/at/{code}` unless `anchors.url` changes the path, in lower case. `place` is the id the places endpoint gives the place. A code is listed when its page would say where the person is: one that is retired, a draft, scheduled or expired, or whose place the directory does not list, is left out. The list lets anyone read the codes in use, which name only places the places endpoint already lists. On a multisite host, a code is listed for each site its entry is localized to, and `place` is then the id of that site's localization of the place. A host with no `campus_anchors` collection answers an empty list. The answer carries the route endpoint's `version`, and the endpoint has a rate limit of its own of `routing.rate_limit` requests a minute from one address, like the places endpoint.

## Route endpoint

`GET /!/aether-campus-wayfinding/route?from=<id>&to=<id>&step_free=1&site=<handle>` plans a walking route between two places the directory lists, named by their entry ids. It never takes a free coordinate. A building is reached at an entrance from `uams-web/aether-campus`: a step-free one when `step_free` is on and the building has one, and its main one otherwise, with a note saying so when a step-free one was wanted. On a step-free route, a point of interest with no map point of its own is reached by its building's entrance in the same way.

`site` names the Statamic site whose places the ids are. The endpoint's address carries no site prefix, so without `site` a multisite host whose sites differ by a path prefix looks places up in its default site; the Campus Map block names its page's site when there is more than one.

A route answers `200` with `status: ok` and the route: its two ends, its line as GeoJSON, its distance in meters, its estimated time in seconds, a one-line summary, its steps and any notes. A step-free route never follows a walkway marked as having steps.

Each step has an `instruction`, the `meters` it covers and a `coordinate`: the index in `geometry.coordinates` of the point where the step begins. The first step begins at the line's first point and the last (the arrival) at its last, so a client that knows where a person is on the line can tell which step they are on.

Each step, and each of `from` and `to`, also has a `floor`: the floor it is on, or for a step the floor where it begins, as `{"level": 2, "label": "Level 2"}`, or `null` outdoors. The `level` is the walkways file's level, which is the floor plan's Order, and the `label` is that floor plan's title, or "Level" and the number where the building has no floor plan for it or the route crosses into another building indoors. The route's `floors` lists the floors it passes through, in order, with `null` for each time it is outdoors, so a route that changes floors has two or more floors in it that are not `null`; a route outdoors has `[null]`.

The steps never depend on the map or on color. The first says where to start; each next one gives the turn in words with a compass heading ("Turn left onto Garden Path, heading west, for 120 m."), says when the stretch has steps and what its `surface` and `slope` are, and names the nearest listed point of interest within 30 m of the stretch with the side it is on ("Pass Cafe 10 on your right."). A new step begins where the walkway changes, and at a junction where the way turns by 20 degrees or more or another way leaves within 45 degrees of straight ahead, so every choice is said. A walkway that bends 60 degrees or more from the heading its step set off on starts a new step with the new heading ("Follow Riverside Path as it bends right, heading east, for 380 m."), while a gentle curve drawn with many short legs stays one step. A walk of 5 m or more between a place and the walkways is a step of its own, with its heading ("Walk 40 m north to Main Walk."). The last step names the destination and adds its entrance's arrival description. When a route has steps, a note says so. Anything else answers with `status: failed`, a `reason`, a `message` a person can read, and the `directory_url`:

The route's `closures` lists the closed walkways, connectors and entrances the route goes around, the ones its notes name, so a client can draw them. Each is `{"name": "Stair Walk", "geometry": {...}}`: the feature's `name`, or `null` when it has none, and its GeoJSON geometry, with positions as `[longitude, latitude]`. The geometry is a `LineString` or `MultiLineString` for a walkway, as the walkways file draws the whole feature, and a `Point` for a connector or entrance. The list is empty when no closure changes the route, and closures the route does not go around are not listed.

| Reason | Status | When |
| --- | --- | --- |
| `invalid_request` | 422 | `from` or `to` is missing, or `site` is not a configured site. |
| `unknown_place` | 422 | An id is not a listed place. |
| `same_place` | 422 | `from` and `to` are one place. |
| `same_point` | 422 | `from` and `to` are different places at the same point on the map, such as a building's entrance and a place inside it with no point of its own. |
| `no_coordinate` | 422 | A place has no point on the map. |
| `no_route` | 404 | No walkway connects the two places. |
| `no_step_free_route` | 404 | Walkways connect them, but every way has steps or, when an end is indoors, an entrance recorded as not step-free. |
| `unavailable` | 503 | No path file is set, or it cannot be read; a file that cannot be read is logged as an error naming the fault. |
| `rate_limited` | 429 | One address asked for too many routes in a minute. |

Every answer, success or failure and the `429` included, carries `version`, the version of this contract (now `1`), so an installed app can tell which shape a site serves. The places, beacons and anchors endpoints' answers carry the same version, and the same rule raises it for a change to any of the four. The version is raised only by a change an existing client could misread: a field or a reason removed or renamed, a field's type or meaning changed, or a reason's status changed. It is not raised by a new field, a new reason, or new wording in `message`, `summary`, `notes` or the steps, so a client ignores fields it does not know and shows the `message` of a reason it does not know.

The walkways come from a GeoJSON file the site provides: a `FeatureCollection` of `LineString` or `MultiLineString` features, one per walkway, drawn so that walkways meet at shared points. Each may have a `name`, which the steps use, `steps: true` for a walkway with steps, a `surface` and a `slope` in words (such as `brick` or `steep`), which the steps mention, and `closed: true` to leave it out of every route. A route that goes around a closed walkway, connector or entrance says so in its notes, naming it when it has a `name`. A place joins the walkways at a point of a walkway (a vertex), never partway along a straight stretch, so draw a point within `routing.snap_distance` of every place and entrance a walkway serves, and one at the foot and the top of every flight of steps. It joins at the nearest point, or at the other end of the stretch from that point when it stands beside one, and at a farther point only when no way leads on from the nearest. When that may cross steps on a step-free route, a note says so. The file is parsed once per change and kept in the application cache.

The same file can describe the inside of buildings. Give each indoor line a whole-number `level` (such as `1`, or `-1` for a basement): its points join only lines on the same level, and a line without one is outdoors. Join levels with a connector, a `Point` feature with a `kind` (`stairs`, `elevator`, `escalator` or `ramp`) and `levels`, the two or more levels it serves, drawn where a line on each of those levels has a point. A connector may have a `name`, and `closed: true` takes it out of use. Stairs and escalators count as steps. A route counts an elevator's wait, so it takes the stairs beside one for up to three levels and the elevator for more, and a step-free route never takes stairs or escalators. Join a building to the walkways outside with a `Point` of kind `entrance`, with the `level` it opens onto, drawn where an outdoor line and a line on that level both have a point; set `steps: true` on one with a step. Draw it at the building's entrance point, so a step-free route avoids an entrance the building records as not step-free.

A route goes inside to a point of interest that has its own map point and is on a floor plan (by its Building and Floor Label), when a line on that floor's level has a point within 30 meters of it. **The level is the floor plan's Order**, so number a building's floor plans with the same numbers as the levels in this file. Other places are reached outdoors. A route between two outdoor places never cuts through a building.

Indoor directions give turns and no compass heading, name a point of interest on the same floor as it is passed, and say each change of floor in one step, such as "Take the elevator to Level 3.", by the floor plan's Floor Label.

A route that goes inside a building with floor plans links to them from the map, as `floor_plans_url` in the route answer. The page draws each floor's part of the route on that floor's plan, lists the steps, and opens on the first floor the route crosses; its address carries the route (`route_from`, `route_to`, `route_step_free`), and planning it is limited to the same number of requests a minute as the route endpoint. A page with a route on it is left out of Statamic's static cache; a site that turns on `ignore_query_strings` there serves the cached page without the route.

[`docs/INDOOR-AUTHORING.md`](docs/INDOOR-AUTHORING.md) says how to draw a building's corridors, connectors and entrances in a GIS tool, and `php artisan aether-campus-wayfinding:check-walkways [path]` checks a file before it is uploaded: it reports corridors no route reaches and connectors and entrances that join nothing, naming each feature, and exits non-zero when it finds one. With `--entrances` it also reports an entrance point more than 2 m from every entrance the site's buildings record, which routing counts as no building's door.

The rate limit counts requests by the visitor's address as Laravel reads it. Behind a load balancer or proxy, configure the application's trusted proxies, or every visitor shares the proxy's address and one limit.

| Key | Environment variable | Default | What it does |
| --- | --- | --- | --- |
| `routing.paths` | `AETHER_CAMPUS_WAYFINDING_ROUTING_PATHS` | unset | The walkways file, absolute or relative to the application. Unset, every request answers `unavailable`. |
| `routing.snap_distance` | `AETHER_CAMPUS_WAYFINDING_ROUTING_SNAP_DISTANCE` | `75` | How far, in meters, a place may be from the nearest walkway point and still be routed from it. |
| `routing.walking_speed` | `AETHER_CAMPUS_WAYFINDING_ROUTING_WALKING_SPEED` | `1.2` | The walking speed, in meters a second, behind the estimated time. |
| `routing.rate_limit` | `AETHER_CAMPUS_WAYFINDING_ROUTING_RATE_LIMIT` | `30` | Route requests one address may make a minute, and, each counted apart, requests to the places, beacons and anchors endpoints. |
| `routing.directory_url` | `AETHER_CAMPUS_WAYFINDING_DIRECTORY_URL` | unset | The place directory's page, which a failed route links to. |

## QR code start points

A printed QR code at a known spot, such as a building lobby, tells the site where someone is standing, on any phone and with no location permission. Scanning one opens a page that says where the person is, links to the floor plan and to the place in the directory, and shows the campus map. When the site has walkways (`routing.paths`), the walking route form is on the page too, already starting from that place.

Create a collection with the handle `campus_anchors`; the add-on serves its blueprint, as it does for floor plans. Each entry is one posted code:

- **Name**: where the code is posted, for editors. It is not printed.
- **Place**: the place in the `points_of_interest` collection the code is posted at.
- **Code**: eight characters, given when the entry is first saved and never changed, so a printed code keeps working. Codes are random, so one tells nothing about another. A duplicated entry gets a code of its own.
- **Retired**: turn it on when the printed code is taken down.

To print a code, open the entry's actions in the Control Panel and choose **Download QR code**, then SVG or PNG and a width from 128 to 2400 pixels. The image holds the page's full address and nothing else, with the place's name printed under the code; the SVG carries a title naming the place and the address for assistive technology.

A code that was never issued, is retired, is a draft, or names a place the directory does not list opens a plain page that says the code is not in use and links to the directory. The page answers the same way for each, so it never tells whether a code existed. An app reads the codes in use from the [anchors endpoint](#anchors-endpoint).

| Key | Environment variable | Default | What it does |
| --- | --- | --- | --- |
| `anchors.url` | `AETHER_CAMPUS_WAYFINDING_ANCHORS_URL` | `campus/at` | The path each code's page is served under, as `/campus/at/{code}`. Empty serves no pages, and the download action is not offered. |

On a multisite host, localize an anchor to each site its printed code should work on. The localizations share the origin's code, place and retired setting; a site with no localization of an anchor says its code is not in use.

The `{{ campus_map }}` tag also takes `from`, a place's entry id, to choose the walking route's start, which is how the code's page sets it.

## Floor plans

Each building has a page of its floor plans, one floor at a time, with a floor switcher, each floor's text description and the places on it:

- `/campus/buildings/{building}` opens on the building's first floor, by the building's slug.
- `/campus/buildings/{building}/floors/{floor}` opens one floor, by its label's slug (`Level 2` is `level-2`). An unknown floor opens the first floor and says so; an unknown building is a 404.

The pages render in the site's layout with the `{{ campus_floor_plans }}` tag, which a template can also use: it takes `building` (an entry, its id or its slug), `floor` (a slug) and `heading_level` (1 to 4, default 2). Floor plans come from a `floor_plans` collection that the site creates; the add-on serves its **Floor Plan** blueprint, as `aether-campus` serves the `points_of_interest` blueprints, so the host needs the same `statamic-blueprint-namespace-slash` patch. A floor plan has:

| Field | What it does |
| --- | --- |
| Floor Label | How the floor is named on signs, such as `Level 2`. A point of interest is listed on this floor when its own Floor Label matches, ignoring case and extra spaces, and its Building is this floor's building. |
| Building | The building the floor is in. |
| Order | Where the floor comes in the switcher, lowest first; floors with the same order follow their labels. A route inside the building uses the same number as the level of the floor, so give each floor its own. |
| Text Description | Required. What is on the floor and how to find your way around it, for anyone who cannot see the plan. |
| Floor Plan (GeoJSON) | Optional. A `.geojson` file of the floor's rooms and corridors (`Polygon`, `MultiPolygon`, `LineString` and `MultiLineString` features, each with an optional `name`), at most 5 MB. A file that cannot be drawn is refused when the entry is saved. |

On the page:

- The switcher is a list of links, one per floor, named by the floor label, with the floor shown marked as the current page. With JavaScript, a link switches floors in place, keeps the floor's address in the browser's history so the back button and a copied address both work, and a status message says which floor is now shown. Without it, each link opens that floor's page.
- Each floor's text description and its list of places, with each place's category and short description, are always on the page; the plan is drawn above the list as an image of the rooms and corridors, north up, when the floor has one. Places with their own map point on the plan are numbered on it and in the list. A plan that cannot be drawn is logged as a warning, and the floor is shown as its text.
- The building's places on no floor with a plan are listed after the floors. A building with no floor plans says plans are not available and lists its places.

| Key | Environment variable | Default | What it does |
| --- | --- | --- | --- |
| `floor_plans.url` | `AETHER_CAMPUS_WAYFINDING_FLOOR_PLANS_URL` | `campus/buildings` | The path the floor plan pages are served under. Empty serves no pages; the tag still renders, with every floor shown and the switcher linking to each floor's section. |
| `floor_plans.container` | `AETHER_CAMPUS_WAYFINDING_FLOOR_PLANS_CONTAINER` | `floor_plans` | The asset container plan files are uploaded to. The files are the site's own; the add-on ships none. |

The switcher's script and stylesheet are published with the campus map's, by the same `vendor:publish` command.

On a multisite host, localize the campus and floor plan entries to each site. A localization holds only what differs, and every other field, including which building a floor or place is in, comes from its origin. The add-on's directory, floor plan and QR code pages are served at the root and, for a site whose address has a path prefix such as `/fr/`, under that prefix too, and the links on a site's pages stay on that site. A downloaded QR code holds the address of the anchor's own site. After changing the sites, or `directory.url`, `floor_plans.url` or `anchors.url`, run `php artisan route:cache` again on a site that caches its routes.

### The floor plans container

The add-on owns the asset container plan files are uploaded to, so a site has none to set up:

- **The disk.** The add-on adds a disk named `aether-campus-wayfinding-floor-plans` to the site's filesystems, unless the site's `config/filesystems.php` already defines one of that name. Its files are under `storage/app/public/floor-plans` and served at `/storage/floor-plans`, so the site needs `php artisan storage:link` once, as for any public disk under `storage/app/public`. To keep the files elsewhere, define a disk of that name in the site's config.
- **The container.** After each `statamic:install`, which a Statamic site runs from Composer's `post-autoload-dump`, the add-on creates the `floor_plans` container on that disk if it does not exist, writing `content/assets/floor_plans.yaml`. Commit that file with the site's content. When the container already exists, whatever its disk, nothing changes.
- **Uploads.** Statamic accepts only the file extensions it knows, and `.geojson` is not one of them. The add-on adds it to `statamic.assets.additional_uploadable_extensions`, which applies to every asset container of the site.
- **Another container.** Set `AETHER_CAMPUS_WAYFINDING_FLOOR_PLANS_CONTAINER` to the handle of a container the site already has; the add-on then creates none and points the plan field at that one.

## License

MIT. See [`LICENSE`](LICENSE).

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: the repository guards, Pint, Rector, Larastan and Pest. `npm run test:scripts` runs the script tests.
