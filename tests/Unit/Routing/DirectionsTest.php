<?php

declare(strict_types=1);

use UAMSWeb\Aether\CampusWayfinding\Routing\Directions;
use UAMSWeb\Aether\CampusWayfinding\Routing\Geo;
use UAMSWeb\Aether\CampusWayfinding\Routing\RouteEnd;

/*
 * Turning a route's walkways into steps: headings and turns in words, the
 * place of interest passed on each stretch, and what each stretch is like.
 * Near latitude 10, 0.001 of a degree is about 111 m north and 110 m east.
 */

/**
 * One walkway edge between two points.
 *
 * @param  array{0: float, 1: float}  $from  The start, as [lat, lng].
 * @param  array{0: float, 1: float}  $to  The end, as [lat, lng].
 * @param  array{name?: ?string, steps?: bool, surface?: ?string, slope?: ?string, branches?: list<float>}  $properties  The walkway's properties.
 * @return array{from: array{lat: float, lng: float}, to: array{lat: float, lng: float}, meters: float, name: ?string, steps: bool, surface: ?string, slope: ?string, branches: list<float>} The leg.
 */
function leg(array $from, array $to, array $properties = []): array
{
    return [
        'from' => ['lat' => $from[0], 'lng' => $from[1]],
        'to' => ['lat' => $to[0], 'lng' => $to[1]],
        'meters' => Geo::meters($from[0], $from[1], $to[0], $to[1]),
        'name' => $properties['name'] ?? null,
        'steps' => $properties['steps'] ?? false,
        'surface' => $properties['surface'] ?? null,
        'slope' => $properties['slope'] ?? null,
        'branches' => $properties['branches'] ?? [],
    ];
}

/**
 * The instructions for a route between two fixed ends.
 *
 * @param  list<array{from: array{lat: float, lng: float}, to: array{lat: float, lng: float}, meters: float, name: ?string, steps: bool, surface: ?string, slope: ?string, branches: list<float>}>  $legs  The legs.
 * @param  list<array{title: string, lat: float, lng: float}>  $landmarks  The places that may be named.
 * @param  ?string  $arrival  The destination's arrival description.
 * @return list<string> The instructions.
 */
function directions(array $legs, array $landmarks = [], ?string $arrival = null): array
{
    $steps = Directions::steps(
        new RouteEnd('a', 'Library', 10.0, 20.0),
        new RouteEnd('b', 'Clinic', 10.002, 20.001, 'West door', null, $arrival),
        $legs,
        0.0,
        0.0,
        $landmarks,
    );

    return array_column($steps, 'instruction');
}

it('names a bearing by the nearest of the eight compass points', function (float $bearing, string $compass): void {
    expect(Directions::compass($bearing))->toBe($compass);
})->with([
    'north' => [0.0, 'north'],
    'just short of north-east' => [22.4, 'north'],
    'just past it' => [22.6, 'north-east'],
    'halfway, rounding up' => [22.5, 'north-east'],
    'halfway back to north' => [337.5, 'north'],
    'east' => [90.0, 'east'],
    'south-east' => [135.0, 'south-east'],
    'south' => [180.0, 'south'],
    'south-west' => [225.0, 'south-west'],
    'north-west' => [315.0, 'north-west'],
    'west' => [270.0, 'west'],
    'nearly north again' => [359.0, 'north'],
    'a negative bearing' => [-90.0, 'west'],
]);

it('says a change of heading as a turn', function (float $from, float $to, string $turn): void {
    expect(Directions::turn($from, $to))->toBe($turn);
})->with([
    'straight on' => [0.0, 10.0, 'Continue straight'],
    'just under a slight turn' => [0.0, 19.9, 'Continue straight'],
    'a slight turn' => [0.0, 20.0, 'Turn slightly right'],
    'straight across north' => [350.0, 5.0, 'Continue straight'],
    'slightly right' => [0.0, 30.0, 'Turn slightly right'],
    'slightly left' => [0.0, 330.0, 'Turn slightly left'],
    'right' => [0.0, 90.0, 'Turn right'],
    'left' => [90.0, 0.0, 'Turn left'],
    'right, at the edge of sharply' => [0.0, 134.0, 'Turn right'],
    'sharply right' => [0.0, 150.0, 'Turn sharply right'],
    'sharply left, across south' => [10.0, 200.0, 'Turn sharply left'],
]);

it('measures a bearing clockwise from north', function (float $lat, float $lng, float $bearing): void {
    expect(Geo::bearing(10.0, 20.0, $lat, $lng))->toEqualWithDelta($bearing, 0.1);
})->with([
    'north' => [10.001, 20.0, 0.0],
    'east' => [10.0, 20.001, 90.0],
    'south' => [9.999, 20.0, 180.0],
    'west' => [10.0, 19.999, 270.0],
]);

it('measures a diagonal bearing where a degree east is shorter than a degree north', function (): void {
    // At 60 degrees north, 0.002 degrees east is as long as 0.001 degrees north
    expect(Geo::bearing(60.0, 20.0, 60.001, 20.002))->toEqualWithDelta(45.0, 0.1);
});

it('heads off, then turns at each change of walkway with a heading, and arrives with the entrance description', function (): void {
    $legs = [
        leg([10.0, 20.0], [10.001, 20.0], ['name' => 'North Walk']),
        leg([10.001, 20.0], [10.002, 20.0], ['name' => 'North Walk']),
        leg([10.002, 20.0], [10.002, 20.001], ['name' => 'Garden Path']),
    ];

    expect(directions($legs, [], 'The west door opens by itself.'))->toBe([
        'Start at Library.',
        'Head north along North Walk for 222 m.',
        'Turn right onto Garden Path, heading east, for 110 m.',
        'Arrive at Clinic, West door. The west door opens by itself.',
    ]);
});

it('starts a new step where a junction asks for a choice, even on the same walkway', function (float $lat, float $lng, ?string $step, float ...$branches): void {
    $legs = [
        leg([10.0, 20.0], [10.001, 20.0], ['name' => 'Trail']),
        leg([10.001, 20.0], [$lat, $lng], ['name' => 'Trail', 'branches' => array_values($branches)]),
    ];

    $steps = directions($legs);

    expect($steps)->toHaveCount($step === null ? 3 : 4)
        ->and($step === null ? null : $steps[2])->toBe($step);
})->with([
    'a turn at a junction' => [10.001, 20.001, 'Turn right along Trail, heading east, for 110 m.', 0.0],
    'a turn where the other way goes the opposite way' => [10.001, 20.001, 'Turn right along Trail, heading east, for 110 m.', 270.0],
    'a turn with no other way, a bend' => [10.001, 20.001, 'Follow Trail as it bends right, heading east, for 110 m.'],
    'straight on past a side way' => [10.002, 20.0001, null, 270.0],
    'straight on at a fork' => [10.002, 20.00005, 'Continue straight along Trail, heading north, for 112 m.', 335.0],
    'the right branch of a fork' => [10.0018, 20.0005, 'Turn slightly right along Trail, heading north-east, for 105 m.', 330.0],
]);

/**
 * Legs walked from a point, each a given length and heading.
 *
 * @param  list<float>  $headings  Each leg's heading, in degrees clockwise from north.
 * @param  float  $meters  Each leg's length.
 * @param  array{name?: ?string}  $properties  The walkway's properties.
 * @return list<array{from: array{lat: float, lng: float}, to: array{lat: float, lng: float}, meters: float, name: ?string, steps: bool, surface: ?string, slope: ?string, branches: list<float>}> The legs.
 */
function walk(array $headings, float $meters, array $properties = []): array
{
    $legs = [];
    $at = [10.0, 20.0];
    foreach ($headings as $heading) {
        $to = [$at[0] + $meters * cos(deg2rad($heading)) / 110_574.0, $at[1] + $meters * sin(deg2rad($heading)) / (111_320.0 * cos(deg2rad($at[0])))];
        $legs[] = leg($at, $to, $properties);
        $at = $to;
    }

    return $legs;
}

it('says the new heading where a walkway bends far from the way it set off, junction or not', function (array $headings, array $properties, array $said): void {
    // The dataset's legs and walkway, as the rows below give them
    /** @var list<float> $headings */
    /** @var array{name?: ?string} $properties */
    $steps = directions(walk($headings, 20.0, $properties));

    expect(array_slice($steps, 1, -1))->toBe($said);
})->with([
    'a right-angle bend to the right' => [[0.0, 0.0, 90.0, 90.0], ['name' => 'Riverside Path'], ['Head north along Riverside Path for 40 m.', 'Follow Riverside Path as it bends right, heading east, for 40 m.']],
    'a bend to the left on an unnamed path' => [[0.0, 0.0, 290.0, 290.0], [], ['Head north for 40 m.', 'Follow the path as it bends left, heading west, for 40 m.']],
    'a hairpin' => [[0.0, 0.0, 170.0, 170.0], [], ['Head north for 40 m.', 'Follow the path as it bends sharply right, heading south, for 40 m.']],
    'a bend just short of the threshold' => [[0.0, 0.0, 55.0, 55.0], ['name' => 'Riverside Path'], ['Head north along Riverside Path for 80 m.']],
]);

it('keeps a gentle curve drawn with many short legs as one step', function (): void {
    // Ten legs of 10 m, each 5 degrees right of the last, curving 45 degrees in all
    $steps = directions(walk(array_map(static fn (int $leg): float => $leg * 5.0, range(0, 9)), 10.0, ['name' => 'Riverside Path']));

    expect(array_slice($steps, 1, -1))->toBe(['Head north along Riverside Path for 100 m.']);
});

it('says a long curve once, at the leg where it has bent far enough', function (): void {
    // Fourteen legs of 10 m, each 7 degrees right of the last: the tenth sets off 63 degrees from north
    $steps = directions(walk(array_map(static fn (int $leg): float => $leg * 7.0, range(0, 13)), 10.0, ['name' => 'Riverside Path']));

    expect(array_slice($steps, 1, -1))->toBe([
        'Head north along Riverside Path for 90 m.',
        'Follow Riverside Path as it bends right, heading north-east, for 50 m.',
    ]);
});

it('gives the walks to and from the walkways their own steps, with a heading, when they are long enough', function (): void {
    $start = new RouteEnd('a', 'Library', 9.9995, 20.0);
    $destination = new RouteEnd('b', 'Clinic', 10.001, 20.0005, 'West door');
    $legs = [leg([10.0, 20.0], [10.001, 20.0], ['name' => 'North Walk'])];
    $toPath = Geo::meters(9.9995, 20.0, 10.0, 20.0);
    $fromPath = Geo::meters(10.001, 20.0, 10.001, 20.0005);

    $steps = Directions::steps($start, $destination, $legs, $toPath, $fromPath, []);

    expect(array_column($steps, 'instruction'))->toBe([
        'Start at Library.',
        'Walk 56 m north to North Walk.',
        'Head north along North Walk for 111 m.',
        'Walk 55 m east to Clinic, West door.',
        'Arrive at Clinic, West door.',
    ])
        ->and(array_sum(array_column($steps, 'meters')))->toBe((int) round($toPath + $legs[0]['meters'] + $fromPath));
});

it('counts a short walk to or from the walkways in the first or last stretch', function (): void {
    $steps = Directions::steps(new RouteEnd('a', 'Library', 10.0, 20.0), new RouteEnd('b', 'Clinic', 10.001, 20.0), [leg([10.0, 20.0], [10.001, 20.0])], 4.9, 4.9, []);

    expect(array_column($steps, 'instruction'))->toBe(['Start at Library.', 'Head north for 121 m.', 'Arrive at Clinic.'])
        ->and(array_column($steps, 'coordinate'))->toBe([0, 0, 3]);
});

it('says where on the line each step begins: the walk to the walkways, a bend, the walk from them and the arrival', function (): void {
    $start = new RouteEnd('a', 'Library', 9.9995, 20.0);
    $destination = new RouteEnd('b', 'Clinic', 10.0015, 20.001);
    $legs = [
        leg([10.0, 20.0], [10.001, 20.0], ['name' => 'North Walk']),
        leg([10.001, 20.0], [10.001, 20.001], ['name' => 'North Walk']),
    ];

    $steps = Directions::steps($start, $destination, $legs, Geo::meters(9.9995, 20.0, 10.0, 20.0), Geo::meters(10.001, 20.001, 10.0015, 20.001), []);

    expect($steps)->toBe([
        ['instruction' => 'Start at Library.', 'meters' => 0, 'coordinate' => 0],
        ['instruction' => 'Walk 56 m north to North Walk.', 'meters' => 56, 'coordinate' => 0],
        ['instruction' => 'Head north along North Walk for 111 m.', 'meters' => 111, 'coordinate' => 1],
        ['instruction' => 'Follow North Walk as it bends right, heading east, for 109 m.', 'meters' => 109, 'coordinate' => 2],
        ['instruction' => 'Walk 56 m north to Clinic.', 'meters' => 56, 'coordinate' => 3],
        ['instruction' => 'Arrive at Clinic.', 'meters' => 0, 'coordinate' => 4],
    ]);
});

it('says which stretches have steps, and their surface and slope', function (): void {
    $legs = [
        leg([10.0, 20.0], [10.001, 20.0], ['name' => 'Stair Walk', 'steps' => true]),
        leg([10.001, 20.0], [10.002, 20.0], ['name' => 'Ramp', 'surface' => 'gravel', 'slope' => 'steep']),
    ];

    expect(directions($legs))->toBe([
        'Start at Library.',
        'Head north along Stair Walk for 111 m. This part has steps.',
        'Continue straight onto Ramp, heading north, for 111 m. Surface: gravel. Slope: steep.',
        'Arrive at Clinic, West door.',
    ]);
});

it('names the nearest place of interest within reach of a stretch, on the side it is passed', function (float $lng, string $sentence): void {
    $legs = [leg([10.0, 20.0], [10.002, 20.0], ['name' => 'North Walk'])];
    // The kiosk is within reach too, 27 m away, and listed first
    $landmarks = [
        ['title' => 'Far Kiosk', 'lat' => 10.001, 'lng' => 20.00025],
        ['title' => 'Fountain', 'lat' => 10.001, 'lng' => $lng],
    ];

    expect(directions($legs, $landmarks)[1])->toBe('Head north along North Walk for 222 m. '.$sentence);
})->with([
    'on the right' => [20.0001, 'Pass Fountain on your right.'],
    'on the left' => [19.9998, 'Pass Fountain on your left.'],
    'on the way' => [20.0, 'Pass Fountain.'],
]);

it('names no side for a place ahead, past the end of the way', function (): void {
    $legs = [leg([10.0, 20.0], [10.002, 20.0], ['name' => 'North Walk'])];

    expect(directions($legs, [['title' => 'Gatehouse', 'lat' => 10.0021, 'lng' => 19.99995]])[1])
        ->toBe('Head north along North Walk for 222 m. Pass Gatehouse.');
});

it('names no place beyond reach, none twice, and a place past a corner on the stretch it is beside', function (): void {
    $legs = [
        leg([10.0, 20.0], [10.001, 20.0], ['name' => 'North Walk']),
        leg([10.001, 20.0], [10.001, 20.001], ['name' => 'Garden Path']),
    ];
    $landmarks = [
        ['title' => 'Beyond Reach', 'lat' => 10.0005, 'lng' => 20.0003],
        ['title' => 'Corner Cafe', 'lat' => 10.0011, 'lng' => 20.00005],
        ['title' => 'Fountain', 'lat' => 10.0005, 'lng' => 20.0001],
    ];

    expect(directions($legs, $landmarks))->toBe([
        'Start at Library.',
        'Head north along North Walk for 111 m. Pass Fountain on your right.',
        'Turn right onto Garden Path, heading east, for 110 m. Pass Corner Cafe on your left.',
        'Arrive at Clinic, West door.',
    ]);
});

it('gives a route with no places of interest nearby, or none at all, no landmark', function (): void {
    $legs = [leg([10.0, 20.0], [10.001, 20.0])];

    expect(directions($legs, [['title' => 'Far Away', 'lat' => 11.0, 'lng' => 21.0]]))->toBe(directions($legs))
        ->and(directions($legs))->toBe(['Start at Library.', 'Head north for 111 m.', 'Arrive at Clinic, West door.']);
});

it('walks to the one walkway point a route goes by, and on from it, as its line is drawn', function (): void {
    $steps = Directions::steps(new RouteEnd('a', 'Library', 10.0, 20.0), new RouteEnd('b', 'Clinic', 10.0, 20.0001), [], 55.6, 56.7, [], ['lat' => 10.0005, 'lng' => 20.0]);

    expect($steps)->toBe([
        ['instruction' => 'Start at Library.', 'meters' => 0, 'coordinate' => 0],
        ['instruction' => 'Walk 56 m north to the path.', 'meters' => 56, 'coordinate' => 0],
        ['instruction' => 'Walk 56 m south to Clinic.', 'meters' => 56, 'coordinate' => 1],
        ['instruction' => 'Arrive at Clinic.', 'meters' => 0, 'coordinate' => 2],
    ]);
});

it('walks straight to the destination, with its heading, when the route follows no walkway, and says no walk of 0 m', function (): void {
    $steps = Directions::steps(new RouteEnd('a', 'Library', 10.0, 20.0), new RouteEnd('b', 'Clinic', 10.0001, 20.0), [], 6.2, 4.9, []);
    $here = Directions::steps(new RouteEnd('a', 'Library', 10.0, 20.0), new RouteEnd('b', 'Clinic', 10.0, 20.0), [], 0.0, 0.0, []);
    $near = Directions::steps(new RouteEnd('a', 'Library', 10.0, 20.0), new RouteEnd('b', 'Clinic', 10.000002, 20.0), [], 0.1, 0.1, []);

    expect($steps)->toBe([
        ['instruction' => 'Start at Library.', 'meters' => 0, 'coordinate' => 0],
        ['instruction' => 'Walk 11 m north.', 'meters' => 11, 'coordinate' => 0],
        ['instruction' => 'Arrive at Clinic.', 'meters' => 0, 'coordinate' => 2],
    ])
        ->and($here)->toBe([
            ['instruction' => 'Start at Library.', 'meters' => 0, 'coordinate' => 0],
            ['instruction' => 'Arrive at Clinic.', 'meters' => 0, 'coordinate' => 2],
        ])
        ->and(array_column($near, 'instruction'))->toBe(['Start at Library.', 'Arrive at Clinic.']);
});
