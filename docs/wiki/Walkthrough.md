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

## 3. Build the map's tiles

This step is for a site that wants a drawn map and has its campus as GeoJSON. It needs a release with the tile builder.

```bash
php artisan aether-campus-wayfinding:build-tiles buildings.geojson walkways=paths.geojson --output=public/map/campus.pmtiles
```

Each file becomes one layer of the tiles. Serve the `.pmtiles` file from anywhere that answers range requests, name it in the site's MapLibre style as `pmtiles://` followed by its address, and set `AETHER_CAMPUS_WAYFINDING_MAP_STYLE_URL` to the style's address. The README's [Building the tile file](https://github.com/UAMS-Web/aether-campus-wayfinding#building-the-tile-file) section lists the command's inputs and limits.

## Go further

- [Task guide](Task-guide.md): publish the configuration file to the site.
