<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use UAMSWeb\Aether\CampusWayfinding\Http\RequestedSite;
use UAMSWeb\Aether\CampusWayfinding\Places\Place;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;
use UAMSWeb\Aether\CampusWayfinding\Routing\RouteFailure;

/**
 * The places endpoint: `GET /!/aether-campus-wayfinding/places?site=<handle>`.
 *
 * It lists every place the directory lists, in the directory's order, with the
 * id the route endpoint takes as `from` and `to`. It reads `site`, as the route
 * endpoint does, and writes nothing; a client that offers a start and a
 * destination reads it instead of the rendered Campus Map block. It carries the
 * same contract `version` as the route endpoint, which raises it for a change
 * to either.
 */
final class PlacesController
{
    /**
     * List the places.
     *
     * @param  Request  $request  The request.
     * @param  PlaceDirectory  $places  The directory.
     */
    public function __invoke(Request $request, PlaceDirectory $places): JsonResponse
    {
        // Refuse a site this installation does not have
        $site = $request->query('site');
        if (! RequestedSite::accepts($site)) {
            return RouteController::failed(new RouteFailure(RouteFailure::INVALID_REQUEST, "This page's site is not one the places list knows."));
        }

        return new JsonResponse([
            'version' => RouteController::VERSION,
            'status' => 'ok',
            'places' => array_map(self::place(...), RequestedSite::within($site, static fn (): array => $places->places())),
        ]);
    }

    /**
     * One place as the endpoint returns it.
     *
     * @param  Place  $place  The place.
     * @return array{id: string, title: string, kind: string, category: array{slug: ?string, title: ?string}|null, floor: ?string, lat: ?float, lng: ?float, keywords: list<string>, url?: string} The place, with `url` only when it has a web page.
     */
    private static function place(Place $place): array
    {
        return [
            'id' => $place->id,
            'title' => $place->title,
            'kind' => $place->kind,
            'category' => $place->categorySlug === null && $place->category === null ? null : ['slug' => $place->categorySlug, 'title' => $place->category],
            'floor' => $place->floor,
            'lat' => $place->lat,
            'lng' => $place->lng,
            'keywords' => [...$place->keywords, ...$place->suppliedKeywords],
        ] + ($place->url === null ? [] : ['url' => $place->url]);
    }
}
