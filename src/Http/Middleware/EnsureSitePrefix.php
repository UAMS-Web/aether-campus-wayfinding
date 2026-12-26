<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use UAMSWeb\Aether\CampusWayfinding\Http\SitePath;

/**
 * Keep a page served under a site's path prefix to that site: another host
 * name whose site has a different prefix, or none, finds nothing there.
 */
final class EnsureSitePrefix
{
    /**
     * Answer 404 unless the request's site has the route's prefix.
     *
     * @param  Request  $request  The request.
     * @param  Closure(Request): Response  $next  The rest of the request's handling.
     * @param  string  $prefix  The path prefix the route is served under.
     */
    public function handle(Request $request, Closure $next, string $prefix): Response
    {
        abort_unless(SitePath::of() === $prefix, 404);

        return $next($request);
    }
}
