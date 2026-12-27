<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Directory;

use Illuminate\Support\Facades\Route;
use UAMSWeb\Aether\CampusWayfinding\Http\SitePath;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;

/**
 * The add-on's place directory pages: the searchable list at `/<prefix>`, and
 * one page per place at `/<prefix>/{id}`, where the prefix is
 * `aether-campus-wayfinding.directory.url`.
 *
 * Both render in the site's layout: `routes/web.php` registers the list with
 * `Route::statamic()`, and `PageController` serves a place's page. The list renders `{{ campus_directory }}`, and a place's
 * page `{{ campus_directory:place }}`. A place the directory does not list,
 * such as a draft, is a 404.
 */
final class DirectoryPage
{
    /**
     * The template the list renders, under the add-on's view namespace.
     */
    public const string LIST_VIEW = 'aether-campus-wayfinding::directory-page';

    /**
     * The template a place's page renders.
     */
    public const string PLACE_VIEW = 'aether-campus-wayfinding::directory-place-page';

    /**
     * The route name of the list.
     */
    public const string LIST_ROUTE = 'aether-campus-wayfinding.directory';

    /**
     * The route name of a place's page.
     */
    public const string PLACE_ROUTE = 'aether-campus-wayfinding.directory.place';

    /**
     * The list's heading and page title.
     */
    public const string TITLE = 'Campus directory';

    /**
     * The path the pages are served under, without slashes at either end, or
     * null when the host has turned them off by setting it empty.
     */
    public static function prefix(): ?string
    {
        $prefix = config('aether-campus-wayfinding.directory.url');
        $prefix = is_string($prefix) ? trim($prefix, " \t\n\r\0\x0B/") : '';

        return $prefix === '' ? null : $prefix;
    }

    /**
     * The data a place's page renders with: the place its template passes to
     * the tag, and the page's title.
     *
     * @param  string  $place  The place's entry id, from the address.
     * @return array{place: string, title: string} The data.
     */
    public static function place(string $place): array
    {
        // Answer a place the directory does not list as a page that is not there
        $found = app(PlaceDirectory::class)->find($place);
        abort_if($found === null, 404);

        return ['place' => $place, 'title' => $found['place']->title];
    }

    /**
     * The address of the list, or of one place's page, relative to the site;
     * null when the pages are turned off.
     *
     * @param  ?string  $place  The place's entry id, or null for the list.
     */
    public static function url(?string $place = null): ?string
    {
        // Name the route for a place, or for the list
        $name = $place === null ? self::LIST_ROUTE : self::PLACE_ROUTE;
        if (! Route::has($name)) {
            return null;
        }

        return SitePath::prefixed(route($name, $place === null ? [] : ['place' => $place], false));
    }
}
