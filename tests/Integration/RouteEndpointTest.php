<?php

declare(strict_types=1);

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;

/*
 * The route endpoint over the seeded campus: Central Building (building-1),
 * the pharmacy and Cafe 10, joined by walkways where the short way from the
 * pharmacy to the cafe has steps and a longer ramp avoids them. Central
 * Building has a main door with steps and a step-free east door.
 */

/**
 * The walkways of the seeded campus.
 *
 * @return list<array<string, mixed>> The features.
 */
function campusWalkways(): array
{
    return [
        walkway([[10.0501, -20.0201], [10.051, -20.021]], ['name' => 'Main Walk']),
        walkway([[10.05, -20.02], [10.0501, -20.0201]], ['name' => 'East Path']),
        walkway([[10.051, -20.021], [10.052, -20.022]], ['name' => 'Stair Walk', 'steps' => true]),
        walkway([[10.051, -20.021], [10.0505, -20.0225], [10.052, -20.022]], ['name' => 'Ramp']),
        walkway([[10.052, -20.022], [10.053, -20.023]], ['name' => 'Tower Stairs', 'steps' => true]),
    ];
}

/**
 * Seed the campus and its walkways, and point the add-on at them.
 */
function seedRoutes(): void
{
    seedCampus();
    saveFacility('building-1', 'building', [
        'title' => 'Central Building',
        'map' => ['lat' => 10.0501, 'lng' => -20.0201],
        'entrances' => [
            ['id' => 'main-door', 'label' => 'Main door', 'is_main' => true, 'step_free' => 'no', 'map' => ['lat' => 10.0501, 'lng' => -20.0201]],
            ['id' => 'east-door', 'label' => 'East door', 'is_main' => false, 'step_free' => 'yes', 'map' => ['lat' => 10.05, 'lng' => -20.02], 'arrival_description' => 'The east door opens by itself.'],
        ],
    ]);
    saveFacility('building-5', 'building', [
        'title' => 'Annex',
        'entrances' => [['id' => 'annex-main', 'label' => 'Front door', 'is_main' => true, 'step_free' => 'no', 'map' => ['lat' => 10.0511, 'lng' => -20.0211]]],
    ]);
    saveFacility('poi-tower', 'point_of_interest', ['title' => 'Bell Tower', 'map' => ['lat' => 10.053, 'lng' => -20.023]]);
    config()->set('aether-campus-wayfinding.routing.paths', writePathFile(campusWalkways()));
}

/**
 * Ask the endpoint for a route.
 *
 * @param  array<array-key, mixed>  $query  The query string.
 * @return TestResponse<JsonResponse> The response.
 */
function requestRoute(array $query): TestResponse
{
    return test()->getJson('/!/aether-campus-wayfinding/route?'.http_build_query($query));
}

/**
 * The instructions of a route's steps, in order.
 *
 * @param  TestResponse<JsonResponse>  $response  The endpoint's response.
 * @return list<string> The instructions.
 */
function instructions(TestResponse $response): array
{
    $steps = $response->json('route.steps');

    return is_array($steps) ? array_values(array_filter(array_column($steps, 'instruction'), is_string(...))) : [];
}

it('returns the shortest route between two places, with its line, distance, time and steps', function (): void {
    seedRoutes();

    $response = requestRoute(['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk();

    expect($response->json('status'))->toBe('ok')
        ->and($response->json('route.from'))->toMatchArray(['id' => 'poi-cafe', 'title' => 'Cafe 10'])
        ->and($response->json('route.geometry'))->toBe(['type' => 'LineString', 'coordinates' => [[-20.022, 10.052], [-20.021, 10.051]]])
        ->and($response->json('route.distance'))->toBe(156)
        ->and($response->json('route.duration'))->toBe(131)
        ->and($response->json('route.summary'))->toBe('156 m, about 3 minutes on foot')
        ->and(instructions($response))->toBe([
            'Start at Cafe 10.',
            'Walk 156 m along Stair Walk. This part has steps.',
            'Arrive at Pharmacy.',
        ])
        ->and($response->json('route.notes'))->toBe([]);
});

it('avoids every walkway with steps when the route must be step-free', function (): void {
    seedRoutes();

    $response = requestRoute(['from' => 'poi-cafe', 'to' => 'poi-pharmacy', 'step_free' => '1'])->assertOk();

    expect($response->json('route.step_free'))->toBeTrue()
        ->and($response->json('route.summary'))->toEndWith(', step-free')
        ->and($response->json('route.distance'))->toBeGreaterThan(300)
        ->and(instructions($response))->toBe(['Start at Cafe 10.', 'Walk 349 m along Ramp.', 'Arrive at Pharmacy.']);
});

it('ends at the step-free entrance of a building on a step-free route, and at the main one otherwise', function (string $stepFree, string $entrance, array $last, ?string $arrival): void {
    seedRoutes();

    $response = requestRoute(['from' => 'poi-pharmacy', 'to' => 'building-1', 'step_free' => $stepFree])->assertOk();

    $coordinates = $response->json('route.geometry.coordinates');
    $steps = instructions($response);
    expect($response->json('route.to'))->toMatchArray(['id' => 'building-1', 'entrance' => $entrance, 'arrival' => $arrival])
        ->and(is_array($coordinates) ? end($coordinates) : null)->toBe($last)
        ->and(end($steps))->toBe("Arrive at Central Building, {$entrance}.")
        ->and($response->json('route.notes'))->toBe([]);
})->with([
    'step-free' => ['1', 'East door', [-20.02, 10.05], 'The east door opens by itself.'],
    'any' => ['0', 'Main door', [-20.0201, 10.0501], null],
]);

it('says when a building has no step-free entrance and uses its main one', function (): void {
    seedRoutes();

    $response = requestRoute(['from' => 'poi-cafe', 'to' => 'building-5', 'step_free' => 'true'])->assertOk();

    expect($response->json('route.to.entrance'))->toBe('Front door')
        ->and($response->json('route.summary'))->toEndWith(', on step-free walkways')
        ->and($response->json('route.notes'))->toBe(['No step-free entrance is recorded for Annex, so the route ends at its main entrance.']);
});

it('says when the step-free entrance of a building has no location yet', function (): void {
    seedRoutes();
    saveFacility('building-5', 'building', [
        'title' => 'Annex',
        'entrances' => [
            ['id' => 'annex-main', 'label' => 'Front door', 'is_main' => true, 'step_free' => 'no', 'map' => ['lat' => 10.0511, 'lng' => -20.0211]],
            ['id' => 'annex-side', 'label' => 'Side door', 'is_main' => false, 'step_free' => 'yes'],
        ],
    ]);

    expect(requestRoute(['from' => 'building-5', 'to' => 'poi-cafe', 'step_free' => '1'])->assertOk()->json('route.notes'))
        ->toBe(['The step-free entrance of Annex has no location on the map yet, so the route starts at its main entrance.']);
});

it('uses the own point of a building, with a note, when it has no entrances on a step-free route', function (): void {
    seedRoutes();
    saveFacility('building-6', 'building', ['title' => 'Lodge', 'map' => ['lat' => 10.0512, 'lng' => -20.0212]]);

    $response = requestRoute(['from' => 'poi-cafe', 'to' => 'building-6', 'step_free' => '1'])->assertOk();

    expect($response->json('route.to'))->toMatchArray(['entrance' => null, 'lat' => 10.0512, 'lng' => -20.0212])
        ->and($response->json('route.notes'))->toBe(['No step-free entrance is recorded for Lodge, so the route ends at its main entrance.']);
});

it('joins the walkways wherever the whole way is shortest, not only at the nearest point', function (string $stepFree, string $reason): void {
    seedRoutes();
    saveFacility('poi-gate', 'point_of_interest', ['title' => 'Gate', 'map' => ['lat' => 10.0, 'lng' => 19.9999]]);
    saveFacility('poi-court', 'point_of_interest', ['title' => 'Court', 'map' => ['lat' => 10.0, 'lng' => 20.002]]);
    config()->set('aether-campus-wayfinding.routing.paths', writePathFile([
        walkway([[10.0, 20.0], [10.0, 20.001]], ['name' => 'Stub']),
        walkway([[10.0, 20.001], [10.0, 20.002]], ['name' => 'Stairs', 'steps' => true]),
        walkway([[10.0003, 20.0], [10.0, 20.002]], ['name' => 'Ramp']),
    ]));

    $response = requestRoute(['from' => 'poi-gate', 'to' => 'poi-court', 'step_free' => $stepFree])->assertOk();

    expect(instructions($response))->toContain($reason);
})->with([
    'step-free, past the dead-end stub' => ['1', 'Walk 257 m along Ramp.'],
    'any, over the stairs' => ['0', 'Walk 120 m along Stub.'],
]);

it('reads the path file again once it changes', function (): void {
    seedRoutes();
    $path = config('aether-campus-wayfinding.routing.paths');
    $path = is_string($path) ? $path : '';

    requestRoute(['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk();

    // Rewrite the file without the stairs, so its size changes
    $walkways = campusWalkways();
    unset($walkways[2], $walkways[4]);
    file_put_contents($path, json_encode(['type' => 'FeatureCollection', 'features' => array_values($walkways)], JSON_THROW_ON_ERROR));

    expect(requestRoute(['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk()->json('route.distance'))->toBe(349);
});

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

    $response = requestRoute(['from' => 'page-1', 'to' => 'poi-cafe'])->assertStatus(422)->assertJson(['reason' => 'unknown_place']);
    expect((string) $response->getContent())->not->toContain('Secret page');
});

it('says plainly when every way between two places has steps', function (): void {
    seedRoutes();

    expect(requestRoute(['from' => 'poi-cafe', 'to' => 'poi-tower'])->assertOk()->json('route.distance'))->toBe(156);
    requestRoute(['from' => 'poi-cafe', 'to' => 'poi-tower', 'step_free' => '1'])
        ->assertNotFound()
        ->assertJson(['status' => 'failed', 'reason' => 'no_step_free_route', 'message' => 'There is no step-free route from Cafe 10 to Bell Tower: every way between them has steps.']);
});

it('explains each failure with a message and the directory link', function (array $query, int $status, string $reason, string $message): void {
    seedRoutes();
    config()->set('aether-campus-wayfinding.routing.directory_url', ' /places ');

    requestRoute($query)->assertStatus($status)->assertExactJson([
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

    expect(requestRoute(['from' => 'poi-cafe', 'to' => 'nowhere'])->json('directory_url'))->toBeNull();
});

it('says routes are not available when the site has no walkways', function (): void {
    seedRoutes();
    config()->set('aether-campus-wayfinding.routing.paths');

    requestRoute(['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])
        ->assertStatus(503)
        ->assertJson(['reason' => 'unavailable', 'message' => 'Routes are not available on this site yet.']);
});

it('logs a path file it cannot read and says routes are not available', function (): void {
    seedRoutes();
    $path = writePathFile('{"type":"FeatureCollection","features":[{"type":"Feature","properties":{"steps":"yes"},"geometry":{"type":"LineString","coordinates":[[1,1],[1,2]]}}]}');
    config()->set('aether-campus-wayfinding.routing.paths', $path);
    $log = Log::spy();

    requestRoute(['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])
        ->assertStatus(503)
        ->assertJson(['reason' => 'unavailable', 'message' => 'Routes are not available right now.']);
    $log->shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => $context['path'] === $path
        && is_string($context['error'])
        && str_contains($context['error'], 'has a "steps" property that is not true or false'));
});

it('reads a relative path file from the application directory', function (): void {
    seedRoutes();
    $absolute = config('aether-campus-wayfinding.routing.paths');
    expect($absolute)->toBeString();
    $absolute = is_string($absolute) ? $absolute : '';
    $relative = 'routing-'.uniqid('', true).'.geojson';
    copy($absolute, base_path($relative));

    try {
        config()->set('aether-campus-wayfinding.routing.paths', $relative);
        requestRoute(['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk();
    } finally {
        unlink(base_path($relative));
    }
});

it('limits how many routes one address may ask for a minute', function (): void {
    seedRoutes();
    config()->set('aether-campus-wayfinding.routing.rate_limit', 2);

    requestRoute(['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk();
    requestRoute(['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk();
    requestRoute(['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertJson(['status' => 'failed', 'reason' => 'rate_limited', 'message' => 'Too many route requests. Wait a minute, then try again.']);

    // Expect another address to keep its own limit
    test()->withServerVariables(['REMOTE_ADDR' => '192.0.2.7']);
    requestRoute(['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk();
});
