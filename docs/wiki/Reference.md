The add-on's configuration file, `config/aether-campus-wayfinding.php`, read as `config('aether-campus-wayfinding')`. The site publishes its own copy with `php artisan vendor:publish --tag=aether-campus-wayfinding-config`.

In this release each group is empty: the release that builds the feature adds its keys, each with a default that is safe to leave unset.

| Group | Holds | Keys in this release |
| --- | --- | --- |
| `map` | where the campus map opens and where its tiles come from | none |
| `routing` | outdoor routes between places | none |
| `directory` | the searchable place directory | none |

No group holds building data: buildings come from `uams-web/aether-campus`, by their handle.

## Example

```php
// config/aether-campus-wayfinding.php
return [
    'map' => [],
    'routing' => [],
    'directory' => [],
];
```
