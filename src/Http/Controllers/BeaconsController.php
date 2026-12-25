<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use UAMSWeb\Aether\CampusWayfinding\Beacons\BeaconTable;
use UAMSWeb\Aether\CampusWayfinding\Http\RequestedSite;
use UAMSWeb\Aether\CampusWayfinding\Routing\RouteFailure;

/**
 * The beacons endpoint: `GET /!/aether-campus-wayfinding/beacons?site=<handle>`.
 *
 * It returns the whole beacon table, so a phone that hears a beacon matches it
 * on the phone and never sends which beacon it heard. It reads only `site`, as
 * the places endpoint does, takes no parameter that names a beacon and logs
 * nothing, so every caller of one site gets the same body. Its route runs
 * without the session and cookies (`routes/actions.php`), so no session records
 * the request. It carries the route endpoint's contract `version`.
 */
final class BeaconsController
{
    /**
     * Return the beacon table.
     *
     * @param  Request  $request  The request.
     * @param  BeaconTable  $beacons  The beacon table.
     */
    public function __invoke(Request $request, BeaconTable $beacons): JsonResponse
    {
        // Refuse a site this installation does not have
        $site = $request->query('site');
        if (! RequestedSite::accepts($site)) {
            return RouteController::failed(new RouteFailure(RouteFailure::INVALID_REQUEST, "This page's site is not one the beacon table knows."));
        }

        return new JsonResponse([
            'version' => RouteController::VERSION,
            'status' => 'ok',
            'beacons' => RequestedSite::within($site, $beacons->rows(...)),
        ]);
    }
}
