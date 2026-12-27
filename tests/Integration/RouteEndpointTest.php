<?php

declare(strict_types=1);

use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

uses(PreventsSavingStacheItemsToDisk::class);

/*
 * Routes through the endpoint over the campus `seedRoutes()` seeds
 * (tests/Support/routing.php): their line, steps and notes. Failures, the
 * path file and the rate limit are in RouteEndpointFailuresTest, so neither
 * class holds up a parallel run.
 */

it('returns the shortest route between two places, with its line, distance, time and steps', function (): void {
    seedRoutes();

    $response = requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk();

    expect($response->json('version'))->toBe(1)
        ->and($response->json('status'))->toBe('ok')
        ->and(array_keys((array) $response->json()))->toBe(['version', 'status', 'route'])
        ->and($response->json('route.from'))->toMatchArray(['id' => 'poi-cafe', 'title' => 'Cafe 10'])
        ->and($response->json('route.geometry'))->toBe(['type' => 'LineString', 'coordinates' => [[-20.022, 10.052], [-20.021, 10.051]]])
        ->and($response->json('route.distance'))->toBe(156)
        ->and($response->json('route.duration'))->toBe(131)
        ->and($response->json('route.summary'))->toBe('156 m, about 3 minutes on foot')
        ->and(instructions($response))->toBe([
            'Start at Cafe 10.',
            'Head south-east along Stair Walk for 156 m. This part has steps.',
            'Arrive at Pharmacy.',
        ])
        ->and(stepField($response, 'coordinate'))->toBe([0, 0, 1])
        ->and($response->json('route.notes'))->toBe(['This route has steps; the steps below say where.']);
});

it('says where on the line each step begins, from the walk to the walkways to the arrival', function (): void {
    seedRoutes();

    $response = requestRoute($this, ['from' => 'building-5', 'to' => 'poi-tower'])->assertOk();
    $line = $response->json('route.geometry.coordinates');

    expect($line)->toBe([[-20.0211, 10.0511], [-20.021, 10.051], [-20.022, 10.052], [-20.023, 10.053]])
        ->and(instructions($response))->toBe([
            'Start at Annex, Front door.',
            'Walk 16 m south-east to Stair Walk.',
            'Head north-west along Stair Walk for 156 m. This part has steps. Pass Cafe 10.',
            'Continue straight onto Tower Stairs, heading north-west, for 156 m. This part has steps.',
            'Arrive at Bell Tower.',
        ])
        ->and(stepField($response, 'coordinate'))->toBe([0, 0, 1, 2, 3])
        ->and(stepField($response, 'meters'))->toBe([0, 16, 156, 156, 0]);
});

it('avoids every walkway with steps when the route must be step-free', function (): void {
    seedRoutes();

    $response = requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy', 'step_free' => '1'])->assertOk();

    expect($response->json('route.step_free'))->toBeTrue()
        ->and($response->json('route.summary'))->toEndWith(', step-free')
        ->and($response->json('route.distance'))->toBeGreaterThan(300)
        ->and(instructions($response))->toBe(['Start at Cafe 10.', 'Head south along Ramp for 176 m.', 'Follow Ramp as it bends left, heading east, for 173 m.', 'Arrive at Pharmacy.']);
});

it('ends at the step-free entrance of a building on a step-free route, and at the main one otherwise', function (string $stepFree, string $entrance, array $last, ?string $arrival): void {
    seedRoutes();

    $response = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'building-1', 'step_free' => $stepFree])->assertOk();

    $coordinates = $response->json('route.geometry.coordinates');
    $steps = instructions($response);
    expect($response->json('route.to'))->toMatchArray(['id' => 'building-1', 'entrance' => $entrance, 'arrival' => $arrival])
        ->and(is_array($coordinates) ? end($coordinates) : null)->toBe($last)
        ->and(end($steps))->toBe(rtrim("Arrive at Central Building, {$entrance}. {$arrival}"))
        ->and($response->json('route.notes'))->toBe([]);
})->with([
    'step-free' => ['1', 'East door', [-20.02, 10.05], 'The east door opens by itself.'],
    'any' => ['0', 'Main door', [-20.0201, 10.0501], null],
]);

it('says when a building has no step-free entrance and uses its main one', function (): void {
    seedRoutes();

    $response = requestRoute($this, ['from' => 'poi-cafe', 'to' => 'building-5', 'step_free' => 'true'])->assertOk();

    expect($response->json('route.to.entrance'))->toBe('Front door')
        ->and($response->json('route.summary'))->toEndWith(', on step-free walkways')
        ->and($response->json('route.notes'))->toBe(['No step-free entrance is recorded for Annex, so the route ends at its main entrance.']);
});

it('reaches a place with no point of its own by a step-free entrance of its building on a step-free route', function (string $stepFree, array $last, array $notes, string $arrive): void {
    seedRoutes();
    saveFacility('poi-desk', 'point_of_interest', ['title' => 'Lobby Desk', 'building' => ['building-1']]);

    $response = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-desk', 'step_free' => $stepFree])->assertOk();
    $coordinates = $response->json('route.geometry.coordinates');
    $steps = instructions($response);

    expect(is_array($coordinates) ? end($coordinates) : null)->toBe($last)
        ->and($response->json('route.notes'))->toBe($notes)
        ->and(end($steps))->toBe($arrive);
})->with([
    'step-free' => ['1', [-20.02, 10.05], [], 'Arrive at Lobby Desk, East door. The east door opens by itself.'],
    'any' => ['0', [-20.0201, 10.0501], [], 'Arrive at Lobby Desk.'],
]);

it('says when the building of a place with no point of its own has no step-free entrance', function (): void {
    seedRoutes();
    saveFacility('poi-desk', 'point_of_interest', ['title' => 'Annex Desk', 'building' => ['building-5']]);

    $response = requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-desk', 'step_free' => '1'])->assertOk();

    expect($response->json('route.summary'))->toEndWith(', on step-free walkways')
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

    expect(requestRoute($this, ['from' => 'building-5', 'to' => 'poi-cafe', 'step_free' => '1'])->assertOk()->json('route.notes'))
        ->toBe(['The step-free entrance of Annex has no location on the map yet, so the route starts at its main entrance.']);
});

it('uses the own point of a building, with a note, when it has no entrances on a step-free route', function (): void {
    seedRoutes();
    saveFacility('building-6', 'building', ['title' => 'Lodge', 'map' => ['lat' => 10.0512, 'lng' => -20.0212]]);

    $response = requestRoute($this, ['from' => 'poi-cafe', 'to' => 'building-6', 'step_free' => '1'])->assertOk();

    expect($response->json('route.to'))->toMatchArray(['entrance' => null, 'lat' => 10.0512, 'lng' => -20.0212])
        ->and($response->json('route.notes'))->toBe(['No step-free entrance is recorded for Lodge, so the route ends at its main entrance.']);
});

it('joins the walkways past the nearest point when no way leads on from it', function (string $stepFree, string $reason): void {
    seedRoutes();
    saveFacility('poi-gate', 'point_of_interest', ['title' => 'Gate', 'map' => ['lat' => 10.0, 'lng' => 19.9999]]);
    saveFacility('poi-court', 'point_of_interest', ['title' => 'Court', 'map' => ['lat' => 10.0, 'lng' => 20.002]]);
    config()->set('aether-campus-wayfinding.routing.paths', writePathFile([
        walkway([[10.0, 20.0], [10.0, 20.001]], ['name' => 'Stub']),
        walkway([[10.0, 20.001], [10.0, 20.002]], ['name' => 'Stairs', 'steps' => true]),
        walkway([[10.0003, 20.0], [10.0, 20.002]], ['name' => 'Ramp']),
    ]));

    $response = requestRoute($this, ['from' => 'poi-gate', 'to' => 'poi-court', 'step_free' => $stepFree])->assertOk();

    expect(instructions($response))->toContain($reason);
})->with([
    'step-free, past the dead-end stub' => ['1', 'Head east along Ramp for 222 m.'],
    'any, over the stairs' => ['0', 'Head east along Stub for 109 m.'],
]);

/**
 * A flight of stairs 20 m long, from a gate up to a path that leads to a
 * court, with a ramp of 100 m between the same two points.
 *
 * @param  bool  $ramp  Whether the ramp is there.
 * @param  list<array<string, mixed>>  $more  Features to add.
 */
function seedStairs(bool $ramp = true, array $more = []): void
{
    seedRoutes();
    saveFacility('poi-gate', 'point_of_interest', ['title' => 'Gate', 'map' => ['lat' => 10.0, 'lng' => 20.0]]);
    saveFacility('poi-court', 'point_of_interest', ['title' => 'Court', 'map' => ['lat' => 10.00108, 'lng' => 20.0]]);
    config()->set('aether-campus-wayfinding.routing.paths', writePathFile([
        walkway([[10.0, 20.0], [10.00018, 20.0]], ['name' => 'Stairs', 'steps' => true]),
        ...($ramp ? [walkway([[10.0, 20.0], [10.00009, 20.000447], [10.00018, 20.0]], ['name' => 'Ramp'])] : []),
        walkway([[10.00018, 20.0], [10.00108, 20.0]], ['name' => 'Upper Path']),
        ...$more,
    ]));
}

it('never crosses stairs near an end of a step-free route, and says so when a route uses them', function (): void {
    seedStairs();

    $stepFree = requestRoute($this, ['from' => 'poi-gate', 'to' => 'poi-court', 'step_free' => '1'])->assertOk();
    $back = requestRoute($this, ['from' => 'poi-court', 'to' => 'poi-gate', 'step_free' => '1'])->assertOk();
    $any = requestRoute($this, ['from' => 'poi-gate', 'to' => 'poi-court'])->assertOk();

    expect($stepFree->json('route.geometry.coordinates'))->toEqual([[20.0, 10.0], [20.000447, 10.00009], [20.0, 10.00018], [20.0, 10.00108]])
        ->and($stepFree->json('route.distance'))->toBeBetween(198, 202)
        ->and($stepFree->json('route.summary'))->toEndWith(', step-free')
        ->and($back->json('route.distance'))->toBe($stepFree->json('route.distance'))
        ->and($any->json('route.geometry.coordinates'))->toEqual([[20.0, 10.0], [20.0, 10.00018], [20.0, 10.00108]])
        ->and(implode(' ', instructions($any)))->toContain('along Stairs for 20 m. This part has steps.');
});

it('says so too when only a building the route does not go through joins the two levels', function (): void {
    seedStairs(ramp: false, more: [
        walkway([[10.0, 20.0], [10.0, 20.0005]], ['name' => 'Lower Path']),
        connector([10.0, 20.0005], ['kind' => 'entrance', 'level' => 1]),
        walkway([[10.0, 20.0005], [10.0001, 20.0005]], ['level' => 1]),
        connector([10.0001, 20.0005], ['kind' => 'elevator', 'levels' => [1, 2]]),
        walkway([[10.0001, 20.0005], [10.0005, 20.0005]], ['level' => 2]),
        connector([10.0005, 20.0005], ['kind' => 'entrance', 'level' => 2]),
        walkway([[10.0005, 20.0005], [10.00108, 20.0]], ['name' => 'Hill Path']),
    ]);

    $response = requestRoute($this, ['from' => 'poi-gate', 'to' => 'poi-court', 'step_free' => '1'])->assertOk();

    expect($response->json('route.notes'))->toBe(['The way between Gate and the walkways may have steps.'])
        ->and($response->json('route.summary'))->toEndWith(', on step-free walkways');
});

it('takes the ramp from its foot when the place stands beside the stairs on their other side', function (): void {
    seedStairs(ramp: false, more: [walkway([[10.0, 20.0], [10.00018, 20.00018], [10.00018, 20.0]], ['name' => 'Ramp'])]);
    saveFacility('poi-gate', 'point_of_interest', ['title' => 'Gate', 'map' => ['lat' => 10.000081, 'lng' => 19.999973]]);

    expect(requestRoute($this, ['from' => 'poi-gate', 'to' => 'poi-court', 'step_free' => '1'])->assertOk()->json('route.geometry.coordinates'))
        ->toEqual([[19.999973, 10.000081], [20.0, 10.0], [20.00018, 10.00018], [20.0, 10.00018], [20.0, 10.00108]]);
});

it('says so when the straight way from a place to the walkways crosses stairs', function (bool $closed): void {
    seedStairs();
    saveFacility('poi-court', 'point_of_interest', ['title' => 'Court', 'map' => ['lat' => 10.0, 'lng' => 20.000913]]);
    config()->set('aether-campus-wayfinding.routing.paths', writePathFile([
        walkway([[9.999892, 20.000046], [10.000108, 20.000046]], ['name' => 'Stairs', 'steps' => true, 'closed' => $closed]),
        walkway([[10.0, 20.000091], [10.000108, 20.000091], [10.000108, 20.000046]], ['name' => 'Terrace']),
        walkway([[10.0, 20.000091], [10.0, 20.000913]], ['name' => 'Long Walk']),
    ]));

    $response = requestRoute($this, ['from' => 'poi-gate', 'to' => 'poi-court', 'step_free' => '1'])->assertOk();

    expect($response->json('route.notes'))->toBe(['The way between Gate and the walkways may have steps.'])
        ->and($response->json('route.summary'))->toEndWith(', on step-free walkways');
})->with([
    'open stairs' => [false],
    'closed stairs' => [true],
]);

it('walks back to the nearer end of a stretch when stairs lie before the other', function (): void {
    seedStairs();
    saveFacility('poi-gate', 'point_of_interest', ['title' => 'Gate', 'map' => ['lat' => 10.000036, 'lng' => 20.000073]]);
    saveFacility('poi-court', 'point_of_interest', ['title' => 'Court', 'map' => ['lat' => 10.0, 'lng' => 20.000913]]);
    config()->set('aether-campus-wayfinding.routing.paths', writePathFile([
        walkway([[10.0, 20.0], [10.0, 20.000182], [10.0, 20.000913]], ['name' => 'Long Walk']),
        walkway([[10.000009, 20.000128], [10.00009, 20.000128]], ['name' => 'Stairs', 'steps' => true]),
    ]));

    $response = requestRoute($this, ['from' => 'poi-gate', 'to' => 'poi-court', 'step_free' => '1'])->assertOk();

    expect($response->json('route.geometry.coordinates'))->toEqual([[20.000073, 10.000036], [20.0, 10.0], [20.000182, 10.0], [20.000913, 10.0]]);
});

it('takes the ramp from the foot of stairs, even beside the walkway at their top', function (): void {
    seedRoutes();
    saveFacility('poi-gate', 'point_of_interest', ['title' => 'Gate', 'map' => ['lat' => 10.0, 'lng' => 20.00015]]);
    saveFacility('poi-court', 'point_of_interest', ['title' => 'Court', 'map' => ['lat' => 10.00005, 'lng' => 20.001]]);
    config()->set('aether-campus-wayfinding.routing.paths', writePathFile([
        walkway([[10.0, 20.0], [10.00005, 20.0]], ['name' => 'Stairs', 'steps' => true]),
        walkway([[10.0, 20.0], [10.000025, 19.9998], [10.00005, 20.0]], ['name' => 'Ramp']),
        walkway([[10.00005, 20.0], [10.00005, 20.0005], [10.00005, 20.001]], ['name' => 'Upper Path']),
    ]));

    expect(requestRoute($this, ['from' => 'poi-gate', 'to' => 'poi-court', 'step_free' => '1'])->assertOk()->json('route.geometry.coordinates'))
        ->toEqual([[20.00015, 10.0], [20.0, 10.0], [19.9998, 10.000025], [20.0, 10.00005], [20.0005, 10.00005], [20.001, 10.00005]]);
});

it('says when the way from a place to the walkways of a step-free route may have steps', function (): void {
    seedStairs(ramp: false);

    $response = requestRoute($this, ['from' => 'poi-gate', 'to' => 'poi-court', 'step_free' => '1'])->assertOk();

    expect($response->json('route.notes'))->toBe(['The way between Gate and the walkways may have steps.'])
        ->and($response->json('route.summary'))->toEndWith(', on step-free walkways');
});

it('goes on from a place beside a stretch without walking back to its nearer end', function (): void {
    seedRoutes();
    saveFacility('poi-gate', 'point_of_interest', ['title' => 'Gate', 'map' => ['lat' => 10.0004, 'lng' => 20.00002]]);
    saveFacility('poi-court', 'point_of_interest', ['title' => 'Court', 'map' => ['lat' => 10.002, 'lng' => 20.0]]);
    config()->set('aether-campus-wayfinding.routing.paths', writePathFile([walkway([[10.0, 20.0], [10.0009, 20.0], [10.002, 20.0]], ['name' => 'Long Walk'])]));

    expect(requestRoute($this, ['from' => 'poi-gate', 'to' => 'poi-court'])->assertOk()->json('route.geometry.coordinates'))
        ->toEqual([[20.00002, 10.0004], [20.0, 10.0009], [20.0, 10.002]]);
});

it('names a place of interest passed on the way, but never either end of the route', function (): void {
    seedRoutes();

    $passed = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-tower'])->assertOk();
    $ends = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-cafe'])->assertOk();

    expect(instructions($passed))->toBe([
        'Start at Pharmacy.',
        'Head north-west along Stair Walk for 156 m. This part has steps. Pass Cafe 10.',
        'Continue straight onto Tower Stairs, heading north-west, for 156 m. This part has steps.',
        'Arrive at Bell Tower.',
    ])
        ->and(implode(' ', instructions($ends)))->not->toContain('Pass ');
});

it('says the way to take at a fork in one walkway, from the walkways themselves', function (): void {
    seedRoutes();
    saveFacility('poi-gate', 'point_of_interest', ['title' => 'Gate', 'map' => ['lat' => 10.0, 'lng' => 20.0]]);
    saveFacility('poi-court', 'point_of_interest', ['title' => 'Court', 'map' => ['lat' => 10.002, 'lng' => 20.00005]]);
    config()->set('aether-campus-wayfinding.routing.paths', writePathFile([
        walkway([[10.0, 20.0], [10.001, 20.0], [10.002, 20.00005]], ['name' => 'Trail']),
        walkway([[10.001, 20.0], [10.002, 19.9995]], ['name' => 'Trail']),
    ]));

    expect(instructions(requestRoute($this, ['from' => 'poi-gate', 'to' => 'poi-court'])->assertOk()))->toBe([
        'Start at Gate.',
        'Head north along Trail for 111 m.',
        'Continue straight along Trail, heading north, for 112 m.',
        'Arrive at Court.',
    ]);
});

it('names no floor anywhere on a route outdoors, and keeps every other field', function (): void {
    seedRoutes();

    $route = (array) requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk()->json('route');

    expect(array_keys($route))->toBe(['from', 'to', 'step_free', 'distance', 'duration', 'summary', 'geometry', 'steps', 'floors', 'notes', 'floor_plans_url', 'closures'])
        ->and(array_keys((array) $route['from']))->toBe(['id', 'title', 'entrance', 'arrival', 'lat', 'lng', 'floor'])
        ->and(array_map(static fn (mixed $step): array => array_keys((array) $step), (array) $route['steps']))->each->toBe(['instruction', 'meters', 'coordinate', 'floor'])
        ->and([((array) $route['from'])['floor'], ((array) $route['to'])['floor']])->toBe([null, null])
        ->and(array_column((array) $route['steps'], 'floor'))->toBe([null, null, null])
        ->and($route['floors'])->toBe([null]);
});
