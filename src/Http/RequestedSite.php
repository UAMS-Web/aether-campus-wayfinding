<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Http;

use Closure;
use Statamic\Facades\Site;
use Statamic\Sites\Site as SiteObject;

/**
 * The `site` parameter of the add-on's endpoints, whose addresses carry no
 * site prefix: it names the site whose places a request is about.
 */
final class RequestedSite
{
    /**
     * Whether a request names no site, or one this installation has.
     *
     * @param  mixed  $site  The `site` parameter.
     *
     * @phpstan-assert-if-true ?string $site
     */
    public static function accepts(mixed $site): bool
    {
        return $site === null || (is_string($site) && Site::get($site) instanceof SiteObject);
    }

    /**
     * Do some work within the named site, and leave the request's own site as it was.
     *
     * @template TResult
     *
     * @param  ?string  $site  The site's handle, or null for the request's own.
     * @param  Closure(): TResult  $work  The work.
     * @return TResult What the work returns.
     */
    public static function within(?string $site, Closure $work): mixed
    {
        $previous = Site::current();
        if ($site !== null) {
            Site::setCurrent($site);
        }
        try {
            return $work();
        } finally {
            if ($site !== null && $previous instanceof SiteObject) {
                Site::setCurrent($previous->handle());
            }
        }
    }
}
