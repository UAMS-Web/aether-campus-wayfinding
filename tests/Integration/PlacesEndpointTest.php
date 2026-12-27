<?php

declare(strict_types=1);

use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\Places\Place;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;

uses(PreventsSavingStacheItemsToDisk::class);

/*
 * The places endpoint over the campus `seedCampus()` and `seedRoutes()` seed
 * (tests/Support): what it lists, that the route endpoint takes every id it
 * gives, and its rate limit.
 */

it('lists every place the directory lists, in its order, with the fields a client needs', function (): void {
    seedCampus();

    $response = $this->getJson('/!/aether-campus-wayfinding/places')->assertOk();
    $listed = array_map(static fn (Place $place): string => $place->id, app(PlaceDirectory::class)->places());

    expect($response->json('version'))->toBe(1)
        ->and($response->json('status'))->toBe('ok')
        ->and(array_column((array) $response->json('places'), 'id'))->toBe($listed)
        ->and($listed)->toBe(['poi-cafe-2', 'poi-cafe', 'building-1', 'building-2', 'poi-pharmacy'])
        ->and($response->json('places.4'))->toBe([
            'id' => 'poi-pharmacy',
            'title' => 'Pharmacy',
            'kind' => 'point_of_interest',
            'category' => ['slug' => 'services', 'title' => 'Patient services'],
            'floor' => 'Level 1',
            'lat' => 10.051,
            'lng' => -20.021,
            'keywords' => [],
        ])
        ->and($response->json('places.0'))->toMatchArray(['id' => 'poi-cafe-2', 'lat' => null, 'lng' => null])
        ->and($response->json('places.2'))->toMatchArray(['id' => 'building-1', 'kind' => 'building', 'category' => ['slug' => 'building', 'title' => 'Building']]);
});

it("gives each place's keywords and enabled alternate names, and an empty list to a place with neither", function (): void {
    seedDirectory();
    saveFacility('garage', 'parking_facility', ['title' => 'Parking 3', 'alternate_name' => [
        ['id' => 'a', 'type' => 'new_set', 'enabled' => true, 'text' => ' Parking Deck 3 '],
        ['id' => 'b', 'type' => 'new_set', 'enabled' => false, 'text' => 'Old Deck'],
        ['id' => 'c', 'type' => 'new_set', 'text' => 'Deck Three'],
        ['id' => 'd', 'type' => 'new_set', 'enabled' => true, 'text' => ' '],
        ['id' => 'e', 'type' => 'new_set', 'enabled' => true],
        ['id' => 'f', 'type' => 'new_set', 'enabled' => true, 'text' => 'Parking 3'],
        ['id' => 'g', 'type' => 'new_set', 'enabled' => true, 'text' => 'Parking Deck 3'],
    ]]);
    saveFacility('lot-a', 'parking_division', ['title' => 'Lot A', 'alternate_name' => 'Visitor Lot']);
    saveFacility('lot-b', 'parking_division', ['title' => 'Lot B', 'alternate_name' => ['Staff Lot', '']]);

    $response = $this->getJson('/!/aether-campus-wayfinding/places')->assertOk()->assertJsonPath('version', 1);
    $keywords = array_column((array) $response->json('places'), 'keywords', 'id');

    // Compare the lists as JSON has them: an object in place of a list would be a different contract
    expect($keywords['poi-pharmacy'])->toBe(['drugstore', 'medicine'])
        ->and($keywords['garage'])->toBe(['Parking Deck 3', 'Deck Three'])
        ->and($keywords['lot-a'])->toBe(['Visitor Lot'])
        ->and($keywords['lot-b'])->toBe(['Staff Lot'])
        ->and($keywords['poi-cafe'])->toBe([])
        ->and($keywords['building-1'])->toBe([]);
});

it('leaves out a draft, and a dated place that is scheduled or expired', function (string $future, string $past, string $hidden, string $shown): void {
    seedCampus($future, $past);
    saveFacility('poi-later', 'point_of_interest', ['title' => 'Later place'], date: now()->addDay());
    saveFacility('poi-earlier', 'point_of_interest', ['title' => 'Earlier place'], date: now()->subDay());

    $ids = array_column((array) $this->getJson('/!/aether-campus-wayfinding/places')->assertOk()->json('places'), 'id');

    expect($ids)->not->toContain($hidden)->not->toContain('poi-draft')->toContain($shown);
})->with([
    'scheduled' => ['private', 'public', 'poi-later', 'poi-earlier'],
    'expired' => ['public', 'private', 'poi-earlier', 'poi-later'],
]);

it('lists no places, without failing, on a site that has no points of interest collection', function (): void {
    $this->getJson('/!/aether-campus-wayfinding/places')->assertOk()->assertExactJson(['version' => 1, 'status' => 'ok', 'places' => []]);
});

it('gives a building with no point of its own the point of its main entrance', function (): void {
    seedRoutes();
    $places = array_column((array) $this->getJson('/!/aether-campus-wayfinding/places')->assertOk()->json('places'), null, 'id');

    expect($places['building-5'] ?? null)->toMatchArray(['lat' => 10.0511, 'lng' => -20.0211])
        ->and($places['building-1'] ?? null)->toMatchArray(['lat' => 10.0501, 'lng' => -20.0201]);
});

it('gives a building its own point before the point of its main entrance', function (): void {
    seedRoutes();
    saveFacility('building-6', 'building', [
        'title' => 'Library',
        'map' => ['lat' => 10.0531, 'lng' => -20.0231],
        'entrances' => [['id' => 'library-main', 'label' => 'Front door', 'is_main' => true, 'step_free' => 'no', 'map' => ['lat' => 10.0541, 'lng' => -20.0241]]],
    ]);
    $places = array_column((array) $this->getJson('/!/aether-campus-wayfinding/places')->assertOk()->json('places'), null, 'id');

    expect($places['building-6'] ?? null)->toMatchArray(['lat' => 10.0531, 'lng' => -20.0231]);
});

it('gives only ids the route endpoint takes as a start and a destination', function (): void {
    seedRoutes();
    $ids = array_column((array) $this->getJson('/!/aether-campus-wayfinding/places')->assertOk()->json('places'), 'id');

    expect($ids)->toContain('building-5', 'poi-tower');
    foreach (array_filter($ids, is_string(...)) as $id) {
        $other = $id === 'poi-tower' ? 'poi-cafe' : 'poi-tower';
        foreach ([[$id, $other], [$other, $id]] as [$from, $to]) {
            expect(requestRoute($this, ['from' => $from, 'to' => $to])->json('reason'))->not->toBeIn(['unknown_place', 'invalid_request'], "{$from} to {$to}");
        }
    }
});

it('limits how many times one address may list the places a minute, apart from its routes', function (): void {
    seedRoutes();
    config()->set('aether-campus-wayfinding.routing.rate_limit', 2);

    $this->getJson('/!/aether-campus-wayfinding/places')->assertOk();
    $this->getJson('/!/aether-campus-wayfinding/places')->assertOk();
    $this->getJson('/!/aether-campus-wayfinding/places')
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertExactJson(['version' => 1, 'status' => 'failed', 'reason' => 'rate_limited', 'message' => 'Too many place requests. Wait a minute, then try again.', 'directory_url' => null]);

    // Expect the route endpoint to keep its own count
    requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk();
});
