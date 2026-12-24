# Aether Campus Wayfinding

A Statamic add-on for accessible campus wayfinding: a searchable, keyboard-friendly place directory, outdoor routes between places with a text description of each route, static floor plans with floor switching, and QR code anchors for indoor start points.

The add-on is being built a feature at a time. So far it has the [campus map block](#campus-map-block): a list of places on campus, with a map drawn over it. The routes, floor plans and QR code anchors do not exist yet. Each has its own issue in this repository, and this README lists a feature only once it exists.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later
- [`uams-web/aether-page-builder`](https://github.com/UAMS-Web/aether-page-builder) `0.9.1` or later (below `1.0`), installed with the add-on: the add-on's blocks register through its `BlockRegistry`
- [`uams-web/aether-campus`](https://github.com/UAMS-Web/aether-campus) `0.4` or later (below `1.0`), installed with the add-on: it owns the buildings and points of interest this add-on points to, and the campus map block lists those points of interest. It asks the host for the `statamic-blueprint-namespace-slash` patch from [`UAMS-Web/patches-statamic-cms`](https://github.com/UAMS-Web/patches-statamic-cms); its README says why

## What the neighboring add-ons keep

- **`uams-web/aether-campus`**, a required dependency, keeps the campus location content: the `facilities` collection and its blueprints (buildings, building complexes and divisions, parking facilities and areas, and points of interest), the points-of-interest category taxonomy, building entrances, addresses and parking, and the resolvers that fill in what an entry inherits. This add-on reads them where they are and stores none of them: it never copies their data, classes or configuration, and reads a facility's address and parking only through the `ResolvesFacilityAddress` and `ResolvesFacilityParking` resolvers. Something a route needs that `aether-campus` does not carry is added there, not here.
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

## Campus map block

The **Campus Map** block appears in the page builder's Interactive group. Its fields:

| Field | What it does |
| --- | --- |
| Block Heading | The block's heading, which also names its map and its list. |
| Categories to Show | The point of interest categories to list. Empty lists every place. |
| Starting Building | The building the map opens on. Empty fits every place shown. |
| Default View | Whether the map is open when the page loads (`map`) or starts closed (`list`). The list shows either way. |

The block lists every published point of interest in the `facilities` collection, sorted by title, with its category, floor and short description. The list is the content and always renders, so a page without JavaScript, or a site with no map, still shows every place. A template can render the same thing with the `{{ campus_map }}` tag, which takes `heading`, `categories`, `start_building` and `default_view`.

The map is drawn over the list only when the site names a map style:

| Key | Environment variable | Default | What it does |
| --- | --- | --- | --- |
| `map.block` | `AETHER_CAMPUS_WAYFINDING_MAP_BLOCK` | `true` | Offers the block in the page builder. `false` keeps it out of the picker. |
| `map.style_url` | `AETHER_CAMPUS_WAYFINDING_MAP_STYLE_URL` | unset | The [MapLibre style](https://maplibre.org/maplibre-style-spec/) the map draws, which may name `pmtiles://` sources. It is the site's own URL; the add-on ships no tiles. Unset, the block is the list alone. |

The map's script and stylesheet load only on pages that carry the block. Publish them to `public/vendor/aether-campus-wayfinding/frontend` after installing or updating the add-on:

```bash
php artisan vendor:publish --tag=aether-campus-wayfinding --force
```

With the map shown:

- Each place with a point has a marker, a button named for the place and its category. Selecting a marker marks the place in the list, and each list item's "Show on the map" button selects its marker, so both always show the same place.
- When the browser cannot draw the map (no WebGL, or a style that does not load), the map and its controls are taken away and the list stays, with a status message saying so.
- Every control is a button that works from the keyboard, focus is always visible, and selection is shown by outline and weight as well as color.
- "Show my location" asks the browser for the visitor's position only when pressed. The add-on does not store, log or send the position. The map then moves to it, so the tiles around it are fetched from the site's tile server, as for any part of the map.

## License

MIT. See [`LICENSE`](LICENSE).

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: the repository guards, Pint, Rector, Larastan and Pest. `npm run test:scripts` runs the script tests.
