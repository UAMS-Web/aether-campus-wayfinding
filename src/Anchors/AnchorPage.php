<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Anchors;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Statamic\Sites\Site as SiteObject;
use UAMSWeb\Aether\CampusWayfinding\Http\SitePath;

/**
 * The page a QR code start point opens, at `/<prefix>/{code}`, where the
 * prefix is `aether-campus-wayfinding.anchors.url`.
 *
 * `routes/web.php` registers it with `Route::statamic()`, so it renders in the
 * site's layout. A code in use shows where the person is, with the walking
 * route's start set to that place; any other code shows a plain page that
 * says the code is not in use, with a link to the directory.
 */
final class AnchorPage
{
    /**
     * The template the page renders, under the add-on's view namespace.
     */
    public const string VIEW = 'aether-campus-wayfinding::anchor-page';

    /**
     * The route name of the page.
     */
    public const string ROUTE = 'aether-campus-wayfinding.anchor';

    /**
     * The page title for a code that is not in use.
     */
    public const string UNKNOWN_TITLE = 'Code not in use';

    /**
     * The path the pages are served under, without slashes at either end, or
     * null when the host has turned them off by setting it empty.
     */
    public static function prefix(): ?string
    {
        $prefix = config('aether-campus-wayfinding.anchors.url');
        $prefix = is_string($prefix) ? trim($prefix, " \t\n\r\0\x0B/") : '';

        return $prefix === '' ? null : $prefix;
    }

    /**
     * The data the page renders with: the code its template passes to the
     * tag, the place to start the route from, and the page's title.
     *
     * @param  string  $code  The code, from the address.
     * @return array{code: string, from: ?string, title: string} The data.
     */
    public static function data(string $code): array
    {
        $anchor = app(AnchorDirectory::class)->find($code);

        return [
            'code' => $code,
            'from' => $anchor?->place->id,
            'title' => $anchor === null ? self::UNKNOWN_TITLE : 'You are at '.$anchor->place->title,
        ];
    }

    /**
     * The full address a code's QR code holds, with nothing added to it; null
     * when the pages are turned off.
     *
     * @param  string  $code  The code.
     * @param  ?SiteObject  $site  The site the anchor belongs to, or null for the current one.
     */
    public static function url(string $code, ?SiteObject $site = null): ?string
    {
        if (! Route::has(self::ROUTE)) {
            return null;
        }
        $path = route(self::ROUTE, ['code' => $code], false);

        return Str::replaceLast($path, SitePath::prefixed($path, $site), route(self::ROUTE, ['code' => $code]));
    }
}
