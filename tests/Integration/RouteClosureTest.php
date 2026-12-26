<?php

declare(strict_types=1);

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

uses(PreventsSavingStacheItemsToDisk::class);

/*
 * The note a route carries when it goes around a closure, over the campus
 * `seedRoutes()` seeds (tests/Support/routing.php). Closed connectors and
 * entrances are in IndoorRouteTest, beside the building they are in.
 */

/**
 * Point the add-on at the campus walkways with one of them changed, or one added.
 *
 * @param  ?string  $close  The name of the walkway to close.
 * @param  list<array<string, mixed>>  $more  Features to add.
 */
function walkwaysWithClosures(?string $close = null, array $more = []): void
{
    $features = array_map(static function (array $feature) use ($close): array {
        $properties = $feature['properties'];

        return is_array($properties) && ($properties['name'] ?? null) === $close
            ? [...$feature, 'properties' => [...$properties, 'closed' => true]]
            : $feature;
    }, campusWalkways());
    config()->set('aether-campus-wayfinding.routing.paths', writePathFile([...$features, ...$more]));
}

it('names the closed walkway a route detours around, and does not use it', function (): void {
    seedRoutes();
    walkwaysWithClosures('Stair Walk');

    // Twice, so the cached graph is shown to keep the closure too
    foreach (['read from the file', 'from the cache'] as $graph) {
        $response = requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk();

        expect($response->json('route.notes'))->toBe(['This route goes around a closure: Stair Walk.'], $graph)
            ->and($response->json('route.closures'))->toBe([['name' => 'Stair Walk', 'geometry' => ['type' => 'LineString', 'coordinates' => [[-20.021, 10.051], [-20.022, 10.052]]]]], $graph)
            ->and($response->json('version'))->toBe(1)
            ->and(instructions($response))->toBe(['Start at Cafe 10.', 'Head south along Ramp for 176 m.', 'Follow Ramp as it bends left, heading east, for 173 m.', 'Arrive at Pharmacy.']);
    }
});

it('leaves a route no closure affects as it was', function (): void {
    seedRoutes();
    $before = requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk()->json('route');

    // A closed walkway elsewhere, and a longer closed way between the same two places
    walkwaysWithClosures('Tower Stairs', [walkway([[10.052, -20.022], [10.06, -20.03], [10.051, -20.021]], ['name' => 'Far Loop', 'closed' => true])]);

    expect(requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk()->json('route'))->toBe($before)
        ->and($before)->toHaveKey('closures', []);
});

it('names on a step-free route only a closure usable without steps', function (): void {
    seedRoutes();
    walkwaysWithClosures('Stair Walk');

    expect(requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy', 'step_free' => '1'])->assertOk()->json('route.notes'))->toBe([]);

    walkwaysWithClosures('Stair Walk', [walkway([[10.052, -20.022], [10.051, -20.021]], ['name' => 'Level Cut', 'closed' => true])]);

    expect(requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy', 'step_free' => '1'])->assertOk()->json('route.notes'))
        ->toBe(['This route goes around a closure: Level Cut.']);
});

it('describes a closed walkway with no name without one', function (): void {
    seedRoutes();
    walkwaysWithClosures('Stair Walk', [walkway([[10.052, -20.022], [10.051, -20.021]], ['closed' => true])]);

    expect(requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy', 'step_free' => '1'])->assertOk()->json('route.notes'))
        ->toBe(['This route goes around a closed walkway.']);
});

it('still plans a route when a closed walkway cannot be read, and logs why', function (): void {
    seedRoutes();
    walkwaysWithClosures(more: [walkway([[10.052, -20.022]], ['name' => 'Broken', 'closed' => true])]);
    $warnings = [];
    Log::listen(function (MessageLogged $logged) use (&$warnings): void {
        $warnings[] = $logged->level;
    });

    expect(requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk()->json('route.notes'))
        ->toBe(['This route has steps; the steps below say where.']);
    expect($warnings)->toBe(['warning']);
});

it('gives a closed walkway drawn in several lines as they are drawn', function (): void {
    seedRoutes();
    walkwaysWithClosures('Stair Walk', [[
        'type' => 'Feature',
        'properties' => ['closed' => true],
        'geometry' => ['type' => 'MultiLineString', 'coordinates' => [[[-20.022, 10.052], [-20.0215, 10.0515]], [[-20.0215, 10.0515], [-20.021, 10.051]]]],
    ]]);

    expect(requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy', 'step_free' => '1'])->assertOk()->json('route.closures'))
        ->toBe([['name' => null, 'geometry' => ['type' => 'MultiLineString', 'coordinates' => [[[-20.022, 10.052], [-20.0215, 10.0515]], [[-20.0215, 10.0515], [-20.021, 10.051]]]]]]);
});

it('still calls a step-free route step-free when it goes around a closure', function (): void {
    seedRoutes();
    walkwaysWithClosures(more: [walkway([[10.052, -20.022], [10.051, -20.021]], ['closed' => true])]);

    $response = requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy', 'step_free' => '1'])->assertOk();

    expect($response->json('route.closures'))->toHaveCount(1)
        ->and($response->json('route.summary'))->toEndWith(' on foot, step-free');
});
