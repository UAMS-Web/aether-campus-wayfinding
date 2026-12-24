You want the add-on's configuration file in the site's own `config/` directory, to keep its settings with the site.

## Steps

1. From the site's root, run `php artisan vendor:publish --tag=aether-campus-wayfinding-config`.
2. Open `config/aether-campus-wayfinding.php` in the site. It holds the `map`, `routing` and `directory` groups, each empty in this release.
3. Commit the file with the site. A later release that adds keys to a group documents them on the [Reference](Reference.md) page; copy them into the published file then, because the site's copy is not updated for you.

## Reference

- [Reference](Reference.md): the configuration file's groups.
