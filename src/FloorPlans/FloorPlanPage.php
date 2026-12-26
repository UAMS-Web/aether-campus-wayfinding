<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\FloorPlans;

use Illuminate\Support\Facades\Route;
use UAMSWeb\Aether\CampusWayfinding\Http\SitePath;
use UAMSWeb\Aether\CampusWayfinding\Routing\Route as PlannedRoute;

/**
 * The add-on's floor plan pages: one per building, at
 * `/<prefix>/{building}`, and one per floor, at
 * `/<prefix>/{building}/floors/{floor}`, where the prefix is
 * `aether-campus-wayfinding.floor_plans.url`.
 *
 * `routes/web.php` registers them with `Route::statamic()`, so they render in
 * the site's layout. Each renders `{{ campus_floor_plans }}` for the building
 * and floor in its address. An unknown building is a 404; an unknown floor
 * shows the building's first floor and says so.
 */
final class FloorPlanPage
{
    /**
     * The template the pages render, under the add-on's view namespace.
     */
    public const string VIEW = 'aether-campus-wayfinding::floor-plan-page';

    /**
     * The route name of a building's page, which opens on its first floor.
     */
    public const string BUILDING_ROUTE = 'aether-campus-wayfinding.floor-plans.building';

    /**
     * The route name of one floor's page.
     */
    public const string FLOOR_ROUTE = 'aether-campus-wayfinding.floor-plans.floor';

    /**
     * The path the pages are served under, without slashes at either end, or
     * null when the host has turned them off by setting it empty.
     */
    public static function prefix(): ?string
    {
        $prefix = config('aether-campus-wayfinding.floor_plans.url');
        $prefix = is_string($prefix) ? trim($prefix, " \t\n\r\0\x0B/") : '';

        return $prefix === '' ? null : $prefix;
    }

    /**
     * The data a floor plan page renders with: the building and floor its
     * template passes to the tag, and the page's title.
     *
     * @param  string  $building  The building's slug or entry id, from the address.
     * @param  ?string  $floor  The floor's slug, from the address, or null for the building's page.
     * @return array{building: string, floor: ?string, title: string} The data.
     */
    public static function data(string $building, ?string $floor): array
    {
        // Answer an unknown building as a page that is not there
        $floors = app(FloorPlanDirectory::class)->building($building, $floor);
        abort_if($floors === null, 404);

        // A route asked for without a floor opens on its first floor
        $route = $floor === null ? app(RouteOnFloors::class)->requested() : null;
        if ($route instanceof PlannedRoute) {
            $floors = $floors->showing(RouteOnFloors::firstFloor($route, $floors));
        }

        // Title the page with the floor shown, when the building has floors
        $shown = $floors->currentFloor();
        $title = $shown === null ? "{$floors->title} floor plans" : "{$shown->label}, {$floors->title} floor plans";

        return ['building' => $building, 'floor' => $floor, 'title' => $title];
    }

    /**
     * The deep link to a building's floor plans, or to one floor, relative to
     * the site; null when the pages are turned off.
     *
     * @param  string  $building  The building's slug.
     * @param  ?string  $floor  The floor's slug, or null for the building's first floor.
     */
    public static function url(string $building, ?string $floor = null): ?string
    {
        // Name the route for a floor, or for the building alone
        $name = $floor === null ? self::BUILDING_ROUTE : self::FLOOR_ROUTE;
        if (! Route::has($name)) {
            return null;
        }

        return SitePath::prefixed(route($name, $floor === null ? ['building' => $building] : ['building' => $building, 'floor' => $floor], false));
    }
}
