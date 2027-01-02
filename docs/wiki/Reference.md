The add-on's configuration keys, endpoints, tags and commands. The [README](https://github.com/UAMS-Web/aether-campus-wayfinding#readme) describes each in full.

## Configuration

The configuration file is `config/aether-campus-wayfinding.php`, read as `config('aether-campus-wayfinding')`. The site publishes its own copy with `php artisan vendor:publish --tag=aether-campus-wayfinding-config`. Every key reads the environment variable beside it, and each default is safe to leave unset.

| Key | Environment variable | Default | What it does |
| --- | --- | --- | --- |
| `map.block` | `AETHER_CAMPUS_WAYFINDING_MAP_BLOCK` | `true` | Offers the Campus Map block in the page builder. `false` keeps it out of the picker. |
| `map.style_url` | `AETHER_CAMPUS_WAYFINDING_MAP_STYLE_URL` | unset | The MapLibre style the map draws. Unset, the block is the list alone. |
| `routing.paths` | `AETHER_CAMPUS_WAYFINDING_ROUTING_PATHS` | unset | The walkways file, absolute or relative to the site. Unset, every route request answers `unavailable`. |
| `routing.snap_distance` | `AETHER_CAMPUS_WAYFINDING_ROUTING_SNAP_DISTANCE` | `75` | How far, in meters, a place may be from the nearest walkway point and still be routed from it. |
| `routing.walking_speed` | `AETHER_CAMPUS_WAYFINDING_ROUTING_WALKING_SPEED` | `1.2` | The walking speed, in meters a second, behind the estimated time. |
| `routing.rate_limit` | `AETHER_CAMPUS_WAYFINDING_ROUTING_RATE_LIMIT` | `30` | Requests one address may make a minute to the route endpoint, and, each counted apart, to the places, beacons and anchors endpoints. |
| `routing.directory_url` | `AETHER_CAMPUS_WAYFINDING_DIRECTORY_URL` | unset | The place directory's page, which a failed route links to. |
| `floor_plans.url` | `AETHER_CAMPUS_WAYFINDING_FLOOR_PLANS_URL` | `campus/buildings` | The path the floor plan pages are served under. Empty serves no pages. |
| `floor_plans.container` | `AETHER_CAMPUS_WAYFINDING_FLOOR_PLANS_CONTAINER` | `floor_plans` | The asset container plan files are uploaded to. |
| `directory.url` | `AETHER_CAMPUS_WAYFINDING_DIRECTORY_PAGES_URL` | `campus/directory` | The path the directory's pages are served under. Empty turns the pages off. |
| `anchors.url` | `AETHER_CAMPUS_WAYFINDING_ANCHORS_URL` | `campus/at` | The path each QR code's page is served under. Empty serves no pages and offers no download. |

No key holds building data: buildings come from `uams-web/aether-campus`.

## Collections

The site creates each collection; the add-on serves its blueprint.

| Handle | One entry is | Used by |
| --- | --- | --- |
| `floor_plans` | one floor of a building | the floor plan pages and routes indoors |
| `campus_anchors` | one printed QR code | the QR code pages and the anchors endpoint |
| `campus_beacons` | one Bluetooth beacon | the beacons endpoint |

## Endpoints

Each answers JSON with `version` (now `1`) and `status`, and takes `site=<handle>` to name the site on a multisite host.

| Endpoint | Answers |
| --- | --- |
| `GET /!/aether-campus-wayfinding/places` | every place the directory lists, with its id, title, kind, category, floor, point and, since v0.5.0, `keywords` (its other names and search keywords and, since v0.6.0, the words another package supplies for it, or an empty list), and the `url` of a place another package supplies with one |
| `GET /!/aether-campus-wayfinding/route?from=<id>&to=<id>&step_free=1` | a walking route between two places, with its line, distance, time, steps, floors, notes and closures, or a `reason` it failed |
| `GET /!/aether-campus-wayfinding/beacons` | every beacon in use and the place id it marks |
| `GET /!/aether-campus-wayfinding/anchors` | every QR code in use and the place id it marks |

The README's [Route endpoint](https://github.com/UAMS-Web/aether-campus-wayfinding#route-endpoint) section lists each failure `reason` and its status.

## Pages and tags

| Page | Tag | What it shows |
| --- | --- | --- |
| `/campus/directory`, `/campus/directory/{id}` | `{{ campus_directory }}`, `{{ campus_directory:place :id="id" }}` | the list of places, searchable by name and search keyword, and one place. Since v0.5.0, the search also reads a facility's alternate names, and lists a match on the name first. Since v0.6.0 it also reads the words another package supplies for a place, such as its services, and lists a match that needs one of them last. |
| any page with the Campus Map block | `{{ campus_map }}` | the list of places, the map and the route form |
| `/campus/buildings/{building}`, `.../floors/{floor}` | `{{ campus_floor_plans }}` | a building's floors, one at a time |
| `/campus/at/{code}` | `{{ campus_anchor :code="code" }}` | where a QR code is posted, with links to its floor plan and its place in the directory. The page adds the campus map and, when the site has walkways, a route form starting there. |

## Extension points

| Class | What another package does with it |
| --- | --- |
| `UAMSWeb\Aether\CampusWayfinding\Places\PlaceSources` | Registers a named source of places with `register(string $name, Closure $source)`. The closure gives the current site's `SuppliedPlace` objects. |
| `UAMSWeb\Aether\CampusWayfinding\Places\SuppliedPlace` | Describes one place: `id`, `title`, and optionally `url`, `lat` and `lng`, and `coterminousBuilding`, the entry id of the campus building that is the same place. Since v0.6.0, also `keywords`, a list of other words to find the place by. |

[Add places from another package](Task-guide.md#add-places-from-another-package) has the steps.

## Commands

| Command | What it does |
| --- | --- |
| `php artisan aether-campus-wayfinding:check-walkways [path] [--entrances]` | Checks a walkways file and exits `1` when it finds a problem. |
| `php artisan aether-campus-wayfinding:build-tiles <inputs...> --output=<file>` | Builds a PMTiles file of the map's tiles from GeoJSON. `--min-zoom` (default 10) and `--max-zoom` (default 16) set the zooms built. |

## Example

The published file replaces the add-on's groups whole, so a group in it keeps every one of its keys. This one sets the walkways file and leaves the rest of `routing` at its defaults:

```php
// config/aether-campus-wayfinding.php, the routing group
'routing' => [
    'paths' => 'resources/campus/walkways.geojson',
    'snap_distance' => (float) env('AETHER_CAMPUS_WAYFINDING_ROUTING_SNAP_DISTANCE', 75),
    'walking_speed' => (float) env('AETHER_CAMPUS_WAYFINDING_ROUTING_WALKING_SPEED', 1.2),
    'rate_limit' => (int) env('AETHER_CAMPUS_WAYFINDING_ROUTING_RATE_LIMIT', 30),
    'directory_url' => env('AETHER_CAMPUS_WAYFINDING_DIRECTORY_URL'),
],
```
