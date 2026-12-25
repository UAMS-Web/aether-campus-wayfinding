<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Http;

use Illuminate\Support\Collection;
use Statamic\Facades\Site;
use Statamic\Sites\Site as SiteObject;

/**
 * The path prefix of a multisite host's sites, such as `fr` for a site at
 * `/fr/`, which the add-on serves its pages under and puts in their links.
 *
 * A host with one site has none, whatever its address, so its pages keep the
 * addresses they have at the root. A site that differs by domain has none
 * either.
 */
final class SitePath
{
    /**
     * A site's path prefix below the application's own address, without
     * slashes at either end; empty when it has none.
     *
     * @param  ?SiteObject  $site  The site, or null for the current one.
     */
    public static function of(?SiteObject $site = null): string
    {
        $site ??= Site::current();
        if (! Site::hasMultiple() || ! $site instanceof SiteObject) {
            return '';
        }

        // Leave out the folder the application itself is served from
        $address = $site->absoluteUrl();
        $path = is_string($address) ? trim((string) parse_url($address, PHP_URL_PATH), '/') : '';
        $base = trim((string) parse_url(url('/'), PHP_URL_PATH), '/');
        if ($base !== '' && ($path === $base || str_starts_with($path, $base.'/'))) {
            $path = trim(substr($path, strlen($base)), '/');
        }

        return $path;
    }

    /**
     * Every path prefix the host's sites have, each once.
     *
     * @return list<string> The prefixes.
     */
    public static function all(): array
    {
        $prefixes = [];
        /** @var Collection<array-key, mixed> $sites */
        $sites = Site::all();
        foreach ($sites as $site) {
            $prefix = $site instanceof SiteObject ? self::of($site) : '';
            if ($prefix !== '') {
                $prefixes[$prefix] = $prefix;
            }
        }

        return array_values($prefixes);
    }

    /**
     * A root-relative address as a site serves it.
     *
     * @param  string  $path  The address from the application's root, starting with a slash.
     * @param  ?SiteObject  $site  The site, or null for the current one.
     */
    public static function prefixed(string $path, ?SiteObject $site = null): string
    {
        $prefix = self::of($site);

        return $prefix === '' ? $path : '/'.$prefix.$path;
    }
}
