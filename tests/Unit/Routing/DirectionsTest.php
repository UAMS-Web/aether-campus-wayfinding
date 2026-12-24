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
 * @param  array{name?: ?string, steps?: bool, surface?: ?string, slope?: ?string, junction?: bool}  $properties  The walkway's properties.
 * @return array{from: array{lat: float, lng: float}, to: array{lat: float, lng: float}, meters: float, name: ?string, steps: bool, surface: ?string, slope: ?string, junction: bool} The leg.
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
        'junction' => $properties['junction'] ?? false,
    ];
}

/**
 * The instructions for a route between two fixed ends.
 *
 * @param  list<array{from: array{lat: float, lng: float}, to: array{lat: float, lng: float}, meters: float, name: ?string, steps: bool, surface: ?string, slope: ?string, junction: bool}>  $legs  The legs.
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
    'east' => [90.0, 'east'],
    'south-east' => [135.0, 'south-east'],
    'south' => [180.0, 'south'],
    'west' => [270.0, 'west'],
    'nearly north again' => [359.0, 'north'],
    'a negative bearing' => [-90.0, 'west'],
]);

it('says a change of heading as a turn', function (float $from, float $to, string $turn): void {
    expect(Directions::turn($from, $to))->toBe($turn);
})->with([
    'straight on' => [0.0, 10.0, 'Continue straight'],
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

it('heads off, then turns at each change of walkway with a heading, and arrives with the entrance description', function (): void {
    $legs = [
        leg([10.0, 20.0], [10.001, 20.0], ['name' => 'North Walk']),
        leg([10.001, 20.0], [10.002, 20.0], ['name' => 'North Walk']),
        leg([10.002, 20.0], [10.002, 20.001], ['name' => 'Garden Path', 'junction' => true]),
    ];

    expect(directions($legs, [], 'The west door opens by itself.'))->toBe([
        'Start at Library.',
        'Head north along North Walk for 222 m.',
        'Turn right onto Garden Path, heading east, for 110 m.',
        'Arrive at Clinic, West door. The west door opens by itself.',
    ]);
});

it('starts a new step at a junction that turns the way, even on the same walkway, and not at a bend', function (bool $junction, int $count): void {
    $legs = [
        leg([10.0, 20.0], [10.001, 20.0], ['name' => 'Loop']),
        leg([10.001, 20.0], [10.001, 20.001], ['name' => 'Loop', 'junction' => $junction]),
    ];

    $steps = directions($legs);

    expect($steps)->toHaveCount($count);
    if ($junction) {
        expect($steps[2])->toBe('Turn right along Loop, heading east, for 110 m.');
    }
})->with([
    'a junction' => [true, 4],
    'a bend' => [false, 3],
]);

it('does not start a new step at a junction where the way runs on nearly straight', function (): void {
    $legs = [
        leg([10.0, 20.0], [10.001, 20.0], ['name' => 'North Walk']),
        leg([10.001, 20.0], [10.002, 20.0002], ['name' => 'North Walk', 'junction' => true]),
    ];

    expect(directions($legs))->toHaveCount(3);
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
    $landmarks = [
        ['title' => 'Far Kiosk', 'lat' => 10.001, 'lng' => 20.0009],
        ['title' => 'Fountain', 'lat' => 10.001, 'lng' => $lng],
    ];

    expect(directions($legs, $landmarks)[1])->toBe('Head north along North Walk for 222 m. '.$sentence);
})->with([
    'on the right' => [20.0001, 'Pass Fountain on your right.'],
    'on the left' => [19.9998, 'Pass Fountain on your left.'],
    'on the way' => [20.0, 'Pass Fountain.'],
]);

it('names no place beyond reach, and none twice', function (): void {
    $legs = [
        leg([10.0, 20.0], [10.001, 20.0], ['name' => 'North Walk']),
        leg([10.001, 20.0], [10.001, 20.001], ['name' => 'Garden Path', 'junction' => true]),
    ];
    $landmarks = [
        ['title' => 'Beyond Reach', 'lat' => 10.0005, 'lng' => 20.0003],
        ['title' => 'Corner Cafe', 'lat' => 10.0011, 'lng' => 20.00005],
    ];

    expect(directions($legs, $landmarks))->toBe([
        'Start at Library.',
        'Head north along North Walk for 111 m. Pass Corner Cafe on your right.',
        'Turn right onto Garden Path, heading east, for 110 m.',
        'Arrive at Clinic, West door.',
    ]);
});

it('gives a route with no places of interest nearby, or none at all, no landmark', function (): void {
    $legs = [leg([10.0, 20.0], [10.001, 20.0])];

    expect(directions($legs, [['title' => 'Far Away', 'lat' => 11.0, 'lng' => 21.0]]))->toBe(directions($legs))
        ->and(directions($legs))->toBe(['Start at Library.', 'Head north for 111 m.', 'Arrive at Clinic, West door.']);
});

it('says only how far to walk when the route follows no walkway', function (): void {
    $steps = Directions::steps(new RouteEnd('a', 'Library', 10.0, 20.0), new RouteEnd('b', 'Clinic', 10.0001, 20.0), [], 6.2, 4.9, []);

    expect($steps)->toBe([
        ['instruction' => 'Start at Library.', 'meters' => 0],
        ['instruction' => 'Walk 11 m.', 'meters' => 11],
        ['instruction' => 'Arrive at Clinic.', 'meters' => 0],
    ]);
});
