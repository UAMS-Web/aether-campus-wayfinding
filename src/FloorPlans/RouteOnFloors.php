<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\FloorPlans;

use Illuminate\Support\Facades\RateLimiter;
use Statamic\Entries\Entry;
use Statamic\Facades\Blink;
use Statamic\Facades\Entry as Entries;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;
use UAMSWeb\Aether\CampusWayfinding\Routing\Route;
use UAMSWeb\Aether\CampusWayfinding\Routing\RouteFailure;
use UAMSWeb\Aether\CampusWayfinding\Routing\RoutePlanner;
use UAMSWeb\Aether\CampusWayfinding\ServiceProvider;

/**
 * The route a floor plan page is asked to draw, by `route_from`, `route_to`
 * and `route_step_free` in its address, and where it falls on a building's
 * floors. The page plans it under a limit of the same size as the route
 * endpoint's, counted apart.
 */
final readonly class RouteOnFloors
{
    public function __construct(private RoutePlanner $planner) {}

    /**
     * The address of a building's floor plans with a route drawn on them.
     *
     * @param  string  $building  The building's entry id.
     * @param  string  $from  The start's entry id.
     * @param  string  $to  The destination's entry id.
     * @param  bool  $stepFree  Whether the route avoids steps.
     * @return ?string The address, or null when the building has no floor plans page.
     */
    public static function url(string $building, string $from, string $to, bool $stepFree): ?string
    {
        // Link only a building that has floors to draw on
        $entry = Entries::find(PlaceDirectory::onThisSite($building));
        $slug = $entry instanceof Entry ? $entry->slug() : null;
        $url = is_string($slug) ? FloorPlanPage::url($slug) : null;

        return $url === null ? null : $url.'?'.self::query($from, $to, $stepFree);
    }

    /**
     * The query that names a route, for a floor plan page's address.
     *
     * @param  string  $from  The start's entry id.
     * @param  string  $to  The destination's entry id.
     * @param  bool  $stepFree  Whether the route avoids steps.
     */
    public static function query(string $from, string $to, bool $stepFree): string
    {
        return http_build_query(['route_from' => $from, 'route_to' => $to] + ($stepFree ? ['route_step_free' => '1'] : []));
    }

    /**
     * The route the page's address asks for, planned once a request.
     *
     * @return Route|RouteFailure|null The route, why there is none, or null when the address asks for no route.
     */
    public function requested(): Route|RouteFailure|null
    {
        $from = request()->query('route_from');
        $to = request()->query('route_to');
        if (! is_string($from) || ! is_string($to) || trim($from) === '' || trim($to) === '') {
            return null;
        }
        $stepFree = filter_var(request()->query('route_step_free'), FILTER_VALIDATE_BOOLEAN);

        $route = Blink::once('aether-campus-wayfinding:route-on-floors:'.self::query($from, $to, $stepFree), function () use ($from, $to, $stepFree): Route|RouteFailure {
            $perMinute = config('aether-campus-wayfinding.routing.rate_limit');
            $key = ServiceProvider::ROUTE_LIMITER.':page:'.request()->ip();
            if (RateLimiter::tooManyAttempts($key, is_numeric($perMinute) && (int) $perMinute > 0 ? (int) $perMinute : 30)) {
                return new RouteFailure('rate_limited', 'Too many route requests. Wait a minute, then try again.');
            }
            RateLimiter::hit($key);

            return $this->planner->plan(trim($from), trim($to), $stepFree);
        });

        return $route instanceof Route || $route instanceof RouteFailure ? $route : null;
    }

    /**
     * The route's lines on one floor, in the drawing's units.
     *
     * @param  Route  $route  The route.
     * @param  FloorPlan  $floor  The floor.
     * @return list<string> The `points` of each line, none when the route does not cross the floor or it has no drawing.
     */
    public static function lines(Route $route, FloorPlan $floor): array
    {
        $drawing = $floor->drawing;
        if (! $drawing instanceof PlanDrawing) {
            return [];
        }

        $lines = [];
        foreach ($route->floorLegs as $leg) {
            // A leg on this level in another building lies off this plan
            if ($leg['level'] !== $floor->order || ! array_any($leg['points'], static fn (array $point): bool => $drawing->locate($point['lat'], $point['lng']) !== null)) {
                continue;
            }
            $lines[] = implode(' ', array_map(static function (array $point) use ($drawing): string {
                $at = $drawing->point($point['lat'], $point['lng']);

                return round($at['x'], 1).','.round($at['y'], 1);
            }, $leg['points']));
        }

        return $lines;
    }

    /**
     * The first floor of a building the route crosses, in the order it is
     * walked.
     *
     * @param  Route  $route  The route.
     * @param  BuildingFloors  $building  The building's floors.
     * @return ?int The floor's index, or null when the route crosses none.
     */
    public static function firstFloor(Route $route, BuildingFloors $building): ?int
    {
        $origin = PlaceDirectory::originId($building->id) ?? $building->id;
        // Without a drawing, only an end inside this building says which floor is crossed
        $levels = [];
        foreach ([$route->from, $route->to] as $end) {
            if ($end->building === $origin) {
                $levels[] = $end->level;
            }
        }
        foreach ($route->floorLegs as $leg) {
            foreach ($building->floors as $index => $floor) {
                if ($leg['level'] !== $floor->order) {
                    continue;
                }
                $drawing = $floor->drawing;
                if ($drawing instanceof PlanDrawing
                    ? array_any($leg['points'], static fn (array $point): bool => $drawing->locate($point['lat'], $point['lng']) !== null)
                    : in_array($floor->order, $levels, true)) {
                    return $index;
                }
            }
        }

        return null;
    }
}
