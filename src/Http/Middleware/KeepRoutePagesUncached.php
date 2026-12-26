<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keep a floor plan page with a route on it out of Statamic's static cache: the
 * route depends on the walkways file, and a refusal such as the rate limit's
 * must not be served to the next visitor.
 */
final class KeepRoutePagesUncached
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->query('route_from') !== null) {
            $response->headers->set('X-Statamic-Uncacheable', 'true');
        }

        return $response;
    }
}
