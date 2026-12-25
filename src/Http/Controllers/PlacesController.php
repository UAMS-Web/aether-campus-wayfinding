<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Http\Controllers;

use Illuminate\Http\JsonResponse;
use UAMSWeb\Aether\CampusWayfinding\Places\Place;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;

/**
 * The places endpoint: `GET /!/aether-campus-wayfinding/places`.
 *
 * It lists every place the directory lists, in the directory's order, with the
 * id the route endpoint takes as `from` and `to`. It reads no parameters and
 * writes nothing; a client that offers a start and a destination reads it
 * instead of the rendered Campus Map block. It carries the same contract
 * `version` as the route endpoint, which raises it for a change to either.
 */
final class PlacesController
{
    /**
     * List the places.
     *
     * @param  PlaceDirectory  $places  The directory.
     */
    public function __invoke(PlaceDirectory $places): JsonResponse
    {
        return new JsonResponse([
            'version' => RouteController::VERSION,
            'status' => 'ok',
            'places' => array_map(self::place(...), $places->places()),
        ]);
    }

    /**
     * One place as the endpoint returns it.
     *
     * @param  Place  $place  The place.
     * @return array{id: string, title: string, kind: string, category: array{slug: ?string, title: ?string}|null, floor: ?string, lat: ?float, lng: ?float} The place.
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
        ];
    }
}
