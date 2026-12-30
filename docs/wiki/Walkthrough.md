By the end of this page the add-on will be installed in a Statamic site, its place directory will be served, and a page will carry the Campus Map block.

It assumes a Statamic 6.43.2 or later site on PHP 8.4 or later with the GD extension, where you can run Composer and `php artisan`. The add-on brings `uams-web/aether-campus` and `uams-web/aether-page-builder` with it; read `aether-campus`'s requirements first, because it asks the site for a patch to `statamic/cms`. The places come from `aether-campus`'s `points_of_interest` collection (a site whose collection is still `facilities` renames it first, as `aether-campus` describes), so the site needs a few published buildings and points of interest to see anything listed.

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

## 3. Publish the front-end files

```bash
php artisan vendor:publish --tag=aether-campus-wayfinding --force
```

The scripts and stylesheets of the map, the route form, the place directory and the floor plans are copied to `public/vendor/aether-campus-wayfinding/frontend`. Run it again after each update of the add-on.

## 4. Open the place directory

Open `/campus/directory` on the site. It lists every published place A to Z, with a search box and a category filter, and each place links to its own page. The search also finds a place by its search keywords and, since v0.5.0, a facility by its alternate names. Since v0.6.0, it finds a place another package supplies by the words that package gives it, such as its services.

## 5. Place the Campus Map block

Edit a page in the Control Panel and add the **Campus Map** block from the page builder's Interactive group. Save and open the page: it lists every published point of interest, and any places another package supplies, each with its category, floor and short description.

**Note:** the block shows a map only once the site names a map style ([Build the map's tiles](Task-guide.md#build-the-maps-tiles)), and a walking route form only once the site has walkways ([Turn on walking routes](Task-guide.md#turn-on-walking-routes)). Until then the list is the whole block.

## Go further

- [Task guide](Task-guide.md): turn on walking routes, add floor plans, print QR codes and build the map's tiles.
- [Reference](Reference.md): every configuration key and endpoint.
