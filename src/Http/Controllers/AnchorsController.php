<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorDirectory;
use UAMSWeb\Aether\CampusWayfinding\Http\RequestedSite;
use UAMSWeb\Aether\CampusWayfinding\Routing\RouteFailure;

/**
 * The anchors endpoint: `GET /!/aether-campus-wayfinding/anchors?site=<handle>`.
 *
 * It returns every QR code in use with the place it marks, so an app that
 * scans a code matches it on the phone and never sends which code it scanned.
 * Like the beacons endpoint, it reads only `site`, takes no parameter that
 * names a code, logs nothing, and runs without the session and cookies
 * (`routes/actions.php`), so every caller of one site gets the same body and no
 * session records the request. It carries the route endpoint's contract
 * `version`.
 */
final class AnchorsController
{
    /**
     * Return the codes in use.
     *
     * @param  Request  $request  The request.
     * @param  AnchorDirectory  $anchors  The QR code start points.
     */
    public function __invoke(Request $request, AnchorDirectory $anchors): JsonResponse
    {
        // Refuse a site this installation does not have
        $site = $request->query('site');
        if (! RequestedSite::accepts($site)) {
            return RouteController::failed(new RouteFailure(RouteFailure::INVALID_REQUEST, "This page's site is not one the QR code list knows."));
        }

        return new JsonResponse([
            'version' => RouteController::VERSION,
            'status' => 'ok',
            'anchors' => RequestedSite::within($site, $anchors->rows(...)),
        ]);
    }
}
