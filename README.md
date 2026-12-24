# Aether Campus Wayfinding

A Statamic add-on for accessible campus wayfinding: a searchable, keyboard-friendly place directory, outdoor routes between places with a text description of each route, static floor plans with floor switching, and QR code anchors for indoor start points.

The add-on is at its starting point: it holds the service provider, a configuration file with an empty group for each feature to come (`map`, `routing` and `directory`), and the tooling from [`UAMS-Web/statamic-addon-template`](https://github.com/UAMS-Web/statamic-addon-template). None of the features above exist yet. Each has its own issue in this repository, and this README lists a feature only once it exists.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later
- [`uams-web/aether-page-builder`](https://github.com/UAMS-Web/aether-page-builder) `0.9.1` or later (below `1.0`), installed with the add-on: the add-on's blocks will register through its `BlockRegistry`
- [`uams-web/aether-campus`](https://github.com/UAMS-Web/aether-campus) `0.3` or later (below `1.0`), installed with the add-on: it owns the buildings this add-on points to. It asks the host for the `statamic-blueprint-namespace-slash` patch from [`UAMS-Web/patches-statamic-cms`](https://github.com/UAMS-Web/patches-statamic-cms); its README says why

## What the neighboring add-ons keep

- **`uams-web/aether-campus`** keeps the `facilities` collection (buildings, building complexes and divisions, parking), its blueprints, and the address and parking resolvers. This add-on refers to a building by its handle and never copies its data, classes or configuration.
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

## License

MIT. See [`LICENSE`](LICENSE).

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: the repository guards, Pint, Rector, Larastan and Pest. `npm run test:scripts` runs the script tests.
