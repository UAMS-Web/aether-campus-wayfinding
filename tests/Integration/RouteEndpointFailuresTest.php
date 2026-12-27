<?php

declare(strict_types=1);

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

uses(PreventsSavingStacheItemsToDisk::class);

/*
 * The route endpoint's failures over the campus `seedRoutes()` seeds
 * (tests/Support/routing.php). The path file and the rate limit are in
 * RoutePathFileTest.
 */

it('refuses a published entry of another collection, without naming it', function (): void {
    seedRoutes();
    $pages = Collection::make('pages');
    $pages->save();

    $page = new Entry;
    $page->collection('pages');
    $page->id('page-1');
    $page->slug('page-1');
    $page->data(['title' => 'Secret page']);
    $page->save();

    $response = requestRoute($this, ['from' => 'page-1', 'to' => 'poi-cafe'])->assertStatus(422)->assertJson(['reason' => 'unknown_place']);
    expect((string) $response->getContent())->not->toContain('Secret page');
});

it('says plainly when every way between two places has steps', function (): void {
    seedRoutes();

    expect(requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-tower'])->assertOk()->json('route.distance'))->toBe(156);
    requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-tower', 'step_free' => '1'])
        ->assertNotFound()
        ->assertJson(['status' => 'failed', 'reason' => 'no_step_free_route', 'message' => 'There is no step-free route from Cafe 10 to Bell Tower: every way between them has steps.']);
});

it('refuses two places at one walkway point, and still routes from another entrance', function (): void {
    seedRoutes();
    saveFacility('poi-lobby', 'point_of_interest', ['title' => 'Lobby Desk', 'map' => ['lat' => 10.0501, 'lng' => -20.0201]]);

    requestRoute($this, ['from' => 'building-1', 'to' => 'poi-lobby'])->assertStatus(422)->assertExactJson([
        'version' => 1,
        'status' => 'failed',
        'reason' => 'same_point',
        'message' => 'Central Building, Main door and Lobby Desk are at the same point on the map, so there is no route to walk between them.',
        'directory_url' => null,
    ]);
    requestRoute($this, ['from' => 'poi-lobby', 'to' => 'building-1'])->assertStatus(422)->assertJson(['reason' => 'same_point']);

    $stepFree = requestRoute($this, ['from' => 'building-1', 'to' => 'poi-lobby', 'step_free' => '1'])->assertOk();
    $coordinates = $stepFree->json('route.geometry.coordinates');
    expect($coordinates)->toBeArray()->toHaveCount(2)
        ->and(instructions($stepFree))->not->toContain('Walk 0 m.')
        ->and(array_filter(instructions($stepFree), static fn (string $text): bool => str_contains($text, ' 0 m')))->toBe([]);
});

it('explains each failure with a message and the directory link', function (array $query, int $status, string $reason, string $message): void {
    seedRoutes();
    config()->set('aether-campus-wayfinding.routing.directory_url', ' /places ');

    requestRoute($this, $query)->assertStatus($status)->assertExactJson([
        'version' => 1,
        'status' => 'failed',
        'reason' => $reason,
        'message' => $message,
        'directory_url' => '/places',
    ]);
})->with([
    'no walkway reaches the place' => [['from' => 'poi-cafe', 'to' => 'building-2'], 404, 'no_route', 'No route connects Cafe 10 and Old Building.'],
    'a place with no point' => [['from' => 'poi-cafe', 'to' => 'poi-cafe-2'], 422, 'no_coordinate', 'Cafe 2 has no location on the map yet, so no route can end there.'],
    'a start with no point' => [['from' => 'poi-cafe-2', 'to' => 'poi-cafe'], 422, 'no_coordinate', 'Cafe 2 has no location on the map yet, so no route can start there.'],
    'an id that is no place' => [['from' => 'poi-cafe', 'to' => 'nowhere'], 422, 'unknown_place', 'The destination is not a place in the directory. Choose one from the list.'],
    'a draft' => [['from' => 'poi-draft', 'to' => 'poi-cafe'], 422, 'unknown_place', 'The start is not a place in the directory. Choose one from the list.'],
    'the same place twice' => [['from' => 'poi-cafe', 'to' => 'poi-cafe'], 422, 'same_place', 'The start and the destination are the same place. Choose a different destination.'],
    'no destination' => [['from' => 'poi-cafe'], 422, 'invalid_request', 'Choose a start and a destination from the list of places.'],
    'a list instead of an id' => [['from' => ['poi-cafe'], 'to' => 'poi-pharmacy'], 422, 'invalid_request', 'Choose a start and a destination from the list of places.'],
    'free coordinates' => [['lat' => '10.052', 'lng' => '-20.022', 'to' => 'poi-pharmacy'], 422, 'invalid_request', 'Choose a start and a destination from the list of places.'],
    'coordinates beside an unknown id' => [['from' => 'here', 'lat' => '10.052', 'lng' => '-20.022', 'to' => 'poi-pharmacy'], 422, 'unknown_place', 'The start is not a place in the directory. Choose one from the list.'],
]);

it('gives no directory link when none is configured', function (): void {
    seedRoutes();

    expect(requestRoute($this, ['from' => 'poi-cafe', 'to' => 'nowhere'])->json('directory_url'))->toBeNull();
});
