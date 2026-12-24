By the end of this page the add-on will be installed in a Statamic site, and the site will list it among its add-ons.

It assumes a Statamic 6.43.2 or later site on PHP 8.4 or later, where you can run Composer and `php artisan`. The add-on brings `uams-web/aether-campus` and `uams-web/aether-page-builder` with it; read `aether-campus`'s requirements first, because it asks the site for a patch to `statamic/cms`.

## 1. Require the package

From the site's root:

```bash
composer require uams-web/aether-campus-wayfinding
```

Composer installs the add-on and the two add-ons it requires. Its output ends with a `Discovered Addon:` line for each, including `uams-web/aether-campus-wayfinding`. Statamic registers the service provider on its own; there is nothing to add to the site's configuration.

## 2. Confirm the site loaded it

```bash
php artisan tinker --execute='echo \Statamic\Facades\Addon::all()->map->package()->implode(",");'
```

The list includes `uams-web/aether-campus-wayfinding`.

**Note:** in this release the add-on adds no collection, block, page or Control Panel screen, so installing it changes nothing a visitor or an editor sees.

## Go further

- [Task guide](Task-guide.md): publish the configuration file to the site.
