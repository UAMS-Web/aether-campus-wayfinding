<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Tags;

use Statamic\Tags\Tags;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlanDirectory;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlanPage;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\RouteOnFloors;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;
use UAMSWeb\Aether\CampusWayfinding\Routing\Route;
use UAMSWeb\Aether\CampusWayfinding\Routing\RouteFailure;

/**
 * The `{{ campus_floor_plans }}` tag: a building's floor plans, one floor at a
 * time, with a floor switcher, each floor's text description, and the places
 * on it as a list.
 *
 * The add-on's floor plan pages render it, and a template can render it too.
 * The text is the content and is always rendered; the plan is drawn as an
 * inline SVG when the floor has one. Without JavaScript the switcher's links
 * open each floor's page; with it they switch floors in place and announce
 * the change.
 *
 * Parameters: `building` (a building entry, its id or its slug), `floor` (a
 * floor's slug; the first floor when it is missing or unknown) and
 * `heading_level` (1 to 4, default 2; floors and places take the two levels below it). An unknown building renders nothing.
 */
final class CampusFloorPlans extends Tags
{
    /**
     * The handle templates call the tag by.
     *
     * @var string
     */
    protected static $handle = 'campus_floor_plans';

    /**
     * How many floor plan views this request has rendered, so each gets its own ids.
     */
    private static int $rendered = 0;

    /**
     * Render the building's floor plans.
     *
     * @return string The HTML, or an empty string for an unknown building.
     */
    public function index(): string
    {
        // Find the building and the floor asked for
        $building = CampusMap::id($this->params->get('building'));
        $floor = CampusMap::id($this->params->get('floor'));
        $floors = $building === null ? null : app(FloorPlanDirectory::class)->building($building, $floor);
        if ($floors === null) {
            return '';
        }

        // Draw the route the address asks for, opening on its first floor unless a floor was asked for
        $result = app(RouteOnFloors::class)->requested();
        $route = $result instanceof Route ? $result : null;
        if ($route instanceof Route && $floor === null) {
            $floors = $floors->showing(RouteOnFloors::firstFloor($route, $floors));
        }
        $query = $route instanceof Route ? '?'.RouteOnFloors::query($route->from->id, $route->to->id, $route->stepFree) : '';

        // Link each floor to its page, keeping the route, or to its section when the pages are turned off
        $id = 'floor-plans-'.(++self::$rendered);
        $links = [];
        $lines = [];
        foreach ($floors->floors as $plan) {
            $url = FloorPlanPage::url($floors->slug, $plan->slug);
            $links[$plan->slug] = $url === null ? '#'.$id.'-floor-'.$plan->slug : $url.$query;
            $lines[$plan->slug] = $route instanceof Route ? RouteOnFloors::lines($route, $plan) : [];
        }

        // A route into another building carries on over that building's plans
        $onward = null;
        if ($route instanceof Route && $route->to->level !== null && $route->to->building !== null && $route->to->building !== (PlaceDirectory::originId($floors->id) ?? $floors->id)) {
            $onward = RouteOnFloors::url($route->to->building, $route->from->id, $route->to->id, $route->stepFree);
        }

        // Read the heading level, keeping room for the floors' headings below it
        $level = $this->params->get('heading_level');
        $level = is_numeric($level) ? max(1, min(4, (int) $level)) : 2;

        return view()->file(__DIR__.'/../../resources/views/floor-plans.blade.php', [
            'id' => $id,
            'building' => $floors,
            'links' => $links,
            'separatePages' => FloorPlanPage::url($floors->slug) !== null,
            'level' => $level,
            'route' => $route,
            'routeFailure' => $result instanceof RouteFailure ? $result->message : null,
            'lines' => $lines,
            'onward' => $onward,
            'script' => CampusMap::asset('floor-plans.js'),
            'stylesheet' => CampusMap::asset('floor-plans.css'),
        ])->render();
    }
}
