# Aether Campus Wayfinding

A Statamic add-on for accessible campus wayfinding: a searchable, keyboard-friendly place directory, outdoor routes between places with a text description of each route, static floor plans with floor switching, and QR code anchors for indoor start points.

The add-on is at its starting point: it holds the service provider and the tooling from [`UAMS-Web/statamic-addon-template`](https://github.com/UAMS-Web/statamic-addon-template), and none of the features above yet. Each feature has its own issue in this repository, and this README lists a feature only once it exists.

## Requirements

PHP 8.4 or later and Statamic 6.43.2 or later.

## Installation

```bash
composer require uams-web/aether-campus-wayfinding
```

Statamic discovers the service provider through `extra.laravel.providers` in `composer.json`, so there is nothing to register by hand. To change the add-on's settings, publish its configuration to the host's `config/` directory:

```bash
php artisan vendor:publish --tag=aether-campus-wayfinding-config
```

## License

None yet. The choice waits on the general decision from UAMS legal in [`UAMS-Web/uams-statamic#261`](https://github.com/UAMS-Web/uams-statamic/issues/261).

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: the repository guards, Pint, Rector, Larastan and Pest. `npm run test:scripts` runs the script tests.
