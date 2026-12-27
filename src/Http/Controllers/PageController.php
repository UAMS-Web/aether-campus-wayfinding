<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Statamic\Http\Controllers\FrontendController;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorPage;
use UAMSWeb\Aether\CampusWayfinding\Directory\DirectoryPage;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlanPage;

/**
 * The add-on's pages whose content depends on their address: a place, a
 * building's floor plans, one floor of them, and a QR code start point.
 *
 * Each works out its data while the request is handled and hands it to
 * Statamic's own front-end controller, which renders the route's view in the
 * site's layout. `Route::statamic()` takes a closure for such data, but keeps
 * it among the route's defaults, where `php artisan route:cache` writes it as
 * a call that does not exist, and every later request fails.
 */
final class PageController extends FrontendController
{
    /**
     * The page of one place in the directory.
     *
     * @param  Request  $request  The request.
     * @param  Route  $route  The route being served.
     * @param  string  $place  The place's entry id, from the address.
     */
    public function place(Request $request, Route $route, string $place): mixed
    {
        return $this->render($request, $route, DirectoryPage::place($place));
    }

    /**
     * A building's floor plans, opened on its first floor.
     *
     * @param  Request  $request  The request.
     * @param  Route  $route  The route being served.
     * @param  string  $building  The building's slug or entry id, from the address.
     */
    public function building(Request $request, Route $route, string $building): mixed
    {
        return $this->render($request, $route, FloorPlanPage::data($building, null));
    }

    /**
     * One floor of a building's floor plans.
     *
     * @param  Request  $request  The request.
     * @param  Route  $route  The route being served.
     * @param  string  $building  The building's slug or entry id, from the address.
     * @param  string  $floor  The floor's slug, from the address.
     */
    public function floor(Request $request, Route $route, string $building, string $floor): mixed
    {
        return $this->render($request, $route, FloorPlanPage::data($building, $floor));
    }

    /**
     * The page a QR code start point opens.
     *
     * @param  Request  $request  The request.
     * @param  Route  $route  The route being served.
     * @param  string  $code  The code, from the address.
     */
    public function anchor(Request $request, Route $route, string $code): mixed
    {
        return $this->render($request, $route, AnchorPage::data($code));
    }

    /**
     * Render the route's view with the page's data, as `Route::statamic()` does.
     *
     * @param  Request  $request  The request.
     * @param  Route  $route  The route being served.
     * @param  array<string, ?string>  $data  The page's data.
     */
    private function render(Request $request, Route $route, array $data): mixed
    {
        // Put the data where Statamic's controller reads it
        $route->parameters = [...$route->parameters(), 'data' => $data];

        return $this->route($request);
    }
}
