<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use UAMSWeb\Aether\CampusWayfinding\Routing\Route;
use UAMSWeb\Aether\CampusWayfinding\Routing\RouteFailure;
use UAMSWeb\Aether\CampusWayfinding\Routing\RoutePlanner;

/**
 * The route endpoint: `GET /!/aether-campus-wayfinding/route?from=<id>&to=<id>&step_free=1`.
 *
 * `from` and `to` are entry ids of places the directory lists, and `step_free`
 * turns on step-free routing; nothing else is read, so the endpoint never
 * routes to a free coordinate. A route answers
 * `200` with `status: ok`; a failure answers with `status: failed`, a reason,
 * a message a person can read and the directory link, if one is configured.
 */
final class RouteController
{
    /**
     * The HTTP status for each failure.
     *
     * @var array<string, int>
     */
    private const array STATUS = [
        RouteFailure::INVALID_REQUEST => 422,
        RouteFailure::UNKNOWN_PLACE => 422,
        RouteFailure::SAME_PLACE => 422,
        RouteFailure::SAME_POINT => 422,
        RouteFailure::NO_COORDINATE => 422,
        RouteFailure::NO_ROUTE => 404,
        RouteFailure::NO_STEP_FREE_ROUTE => 404,
        RouteFailure::UNAVAILABLE => 503,
    ];

    /**
     * Plan the requested route.
     *
     * @param  Request  $request  The request.
     * @param  RoutePlanner  $planner  The planner.
     */
    public function __invoke(Request $request, RoutePlanner $planner): JsonResponse
    {
        // Read the two places, which must both be named
        $from = $request->query('from');
        $to = $request->query('to');
        $result = is_string($from) && trim($from) !== '' && is_string($to) && trim($to) !== ''
            ? $planner->plan(trim($from), trim($to), filter_var($request->query('step_free'), FILTER_VALIDATE_BOOLEAN))
            : new RouteFailure(RouteFailure::INVALID_REQUEST, 'Choose a start and a destination from the list of places.');

        return $result instanceof Route
            ? new JsonResponse(['status' => 'ok', 'route' => $result->toArray()])
            : self::failed($result);
    }

    /**
     * A failure as the endpoint returns it.
     *
     * @param  RouteFailure  $failure  The failure.
     * @param  ?int  $status  The HTTP status, when it is not the failure's own.
     */
    public static function failed(RouteFailure $failure, ?int $status = null): JsonResponse
    {
        $directory = config('aether-campus-wayfinding.routing.directory_url');

        return new JsonResponse([
            'status' => 'failed',
            'reason' => $failure->reason,
            'message' => $failure->message,
            'directory_url' => is_string($directory) && trim($directory) !== '' ? trim($directory) : null,
        ], $status ?? self::STATUS[$failure->reason] ?? 422);
    }
}
