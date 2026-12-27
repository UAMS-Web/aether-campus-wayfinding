<?php

declare(strict_types=1);

use UAMSWeb\Aether\CampusWayfinding\Routing\WalkwaysCheck;

/**
 * The walkways check over a two-level building: two corridors on level 1, one
 * on level 2, an elevator where they meet, and a front door from an outdoor walk
 * onto level 1.
 *
 * @return list<array<string, mixed>> The features.
 */
function checkedBuilding(): array
{
    return [
        walkway([[10.05, -20.02], [10.0502, -20.02]], ['level' => 1, 'name' => 'Main corridor']),
        walkway([[10.0502, -20.02], [10.0502, -20.0198]], ['level' => 1]),
        walkway([[10.0502, -20.02], [10.0504, -20.02]], ['level' => 2]),
        connector([10.0502, -20.02], ['kind' => 'elevator', 'levels' => [1, 2], 'name' => 'Elevator A']),
        walkway([[10.0498, -20.02], [10.05, -20.02]], ['name' => 'Front walk']),
        connector([10.05, -20.02], ['kind' => 'entrance', 'level' => 1, 'name' => 'Front door']),
    ];
}

/**
 * The problems the check finds in some features.
 *
 * @param  list<array<string, mixed>>  $features  The features.
 * @return list<string> The problems.
 */
function walkwayProblems(array $features): array
{
    return (new WalkwaysCheck)->problems(writePathFile($features));
}

it('finds no problem in a building whose corridors and connectors all join', function (): void {
    expect(walkwayProblems(checkedBuilding()))->toBe([])
        ->and(walkwayProblems([...checkedBuilding(), walkway([[10.06, -20.03], [10.0601, -20.03]], ['name' => 'Outdoor path'])]))->toBe([]);
});

it('reports a corridor that shares no point with anything on its level, closed or not', function (array $properties): void {
    /** @var array<string, mixed> $properties The lone corridor's properties besides its level */
    $problems = walkwayProblems([...checkedBuilding(), walkway([[10.06, -20.03], [10.0601, -20.03]], ['level' => 1, ...$properties])]);

    expect($problems)->toBe(['Feature 6'.(isset($properties['name']) ? ' ("Annex corridor")' : '').' on level 1 shares no point with another corridor or connector on that level, so no route reaches it.']);
})->with([
    'unnamed' => [[]],
    'named' => [['name' => 'Annex corridor']],
    'closed' => [['closed' => true]],
]);

it('reports a corridor end that stops just short of another, from both sides, with how far', function (): void {
    // Half a meter north of the dead end of feature 1, which is at 10.0502, -20.0198
    $problems = walkwayProblems([...checkedBuilding(), walkway([[10.0502045, -20.0198], [10.0503, -20.0198]], ['level' => 1])]);

    expect($problems)->toBe([
        'Feature 1 on level 1 ends 0.50 m from a point of Feature 6 without sharing it; move the end onto that point.',
        'Feature 6 on level 1 shares no point with another corridor or connector on that level, so no route reaches it.',
        'Feature 6 on level 1 ends 0.50 m from a point of Feature 1 without sharing it; move the end onto that point.',
    ]);
});

it('reports a short end only within a meter, and not an end on a shared point', function (): void {
    // A corridor joined at one end, its other end 1.5 m from feature 0's start, which the entrance shares
    $problems = walkwayProblems([...checkedBuilding(), walkway([[10.0502, -20.0198], [10.0500135, -20.0198], [10.0500135, -20.02]], ['level' => 1])]);
    $close = walkwayProblems([...checkedBuilding(), walkway([[10.0502, -20.0198], [10.0500135, -20.0198], [10.0499911, -20.02]], ['level' => 1])]);

    expect($problems)->toBe([])
        ->and($close)->toBe([
            'Feature 6 on level 1 ends 0.99 m from a point of Feature 0 ("Main corridor") without sharing it; move the end onto that point.',
        ]);
});

it('reports each piece of a MultiLineString corridor', function (): void {
    $problems = walkwayProblems([...checkedBuilding(), ['type' => 'Feature', 'properties' => ['level' => 2], 'geometry' => ['type' => 'MultiLineString', 'coordinates' => [
        [[-20.02, 10.0504], [-20.02, 10.0506]],
        [[-20.02, 10.0504045], [-20.0199, 10.0504045]],
    ]]]]);

    expect($problems)->toBe(['Feature 6 on level 2 ends 0.50 m from a point of Feature 2 without sharing it; move the end onto that point.']);
});

it('reports a connector serving a level with no corridors', function (): void {
    $problems = walkwayProblems([...checkedBuilding(), connector([10.05, -20.02], ['kind' => 'stairs', 'levels' => [1, 3]])]);

    expect($problems)->toBe(['Feature 6 serves level 3, which has no corridors.']);
});

it('reports a connector not drawn on a point of a corridor on a level it serves, with the nearest', function (): void {
    $problems = walkwayProblems([...checkedBuilding(), connector([10.05, -20.02], ['kind' => 'stairs', 'levels' => [1, 2], 'name' => 'Stair B'])]);

    expect($problems)->toBe(['Feature 6 ("Stair B") is not on a point of any corridor on level 2, so it joins nothing there. The nearest is a point of Feature 2, 22.24 m away.']);
});

it('leaves alone a corridor that is the only feature on its level, but for its way in', function (): void {
    $corridor = walkway([[10.05, -20.02], [10.0501, -20.02]], ['level' => 5]);

    expect(walkwayProblems([$corridor, walkway([[10.0499, -20.02], [10.05, -20.02]]), connector([10.05, -20.02], ['kind' => 'entrance', 'level' => 5])]))->toBe([])
        ->and(walkwayProblems([$corridor]))->toBe(['Feature 0 on level 5 reaches no entrance, so no route goes in. Join them to the walkways outside with a Point of kind "entrance".']);
});

it('reports corridors that reach no entrance once, at the first of them, and not a corridor already reported alone', function (): void {
    // The building without its front door, and a lone corridor that already joins nothing
    $building = array_slice(checkedBuilding(), 0, 5);
    $problems = walkwayProblems([...$building, walkway([[10.06, -20.03], [10.0601, -20.03]], ['level' => 1])]);

    expect($problems)->toBe([
        'Feature 0 ("Main corridor") on level 1, and the 3 features joined to it, reach no entrance, so no route goes in. Join them to the walkways outside with a Point of kind "entrance".',
        'Feature 5 on level 1 shares no point with another corridor or connector on that level, so no route reaches it.',
    ]);
});

it("reports an entrance off its level's corridors, off every outdoor walkway, or onto a level with none", function (): void {
    // A side door 22 m north of the building's corridors and off the front walk, and a door onto level 3
    $problems = walkwayProblems([
        ...checkedBuilding(),
        connector([10.0504, -20.0198], ['kind' => 'entrance', 'level' => 1, 'name' => 'Side door']),
        connector([10.05, -20.02], ['kind' => 'entrance', 'level' => 3]),
    ]);

    expect($problems)->toBe([
        'Feature 6 ("Side door") is not on a point of any corridor on level 1, so it joins nothing there. The nearest is a point of Feature 1, 22.24 m away.',
        'Feature 6 ("Side door") is not on a point of any outdoor walkway, so no route enters through it. The nearest is a point of Feature 4 ("Front walk"), 49.58 m away.',
        'Feature 7 opens onto level 3, which has no corridors.',
    ]);
});

it('reports a file routing cannot read as its one problem', function (): void {
    $problems = walkwayProblems([...checkedBuilding(), walkway([[10.06, -20.03], [10.0601, -20.03]], ['level' => 1.5])]);

    expect($problems)->toHaveCount(1)
        ->and($problems[0])->toStartWith('The feature 6 of the path file ')->toEndWith(' has a "level" property that is not a whole number.');
});

it("reports a closed feature routing would refuse once it opens, under the file's own path", function (array $feature, string $fault): void {
    $path = writePathFile([...checkedBuilding(), $feature]);

    expect((new WalkwaysCheck)->problems($path))->toBe(["The feature 6 of the path file {$path} {$fault}"]);
})->with([
    'a connector whose levels are text' => [
        connector([10.05, -20.02], ['kind' => 'stairs', 'levels' => '[1, 2]', 'closed' => true]),
        'is a connector whose "levels" is not a list of two or more different whole numbers.',
    ],
    'a corridor whose steps are not true or false' => [
        walkway([[10.0502, -20.0198], [10.0503, -20.0198]], ['level' => 1, 'steps' => 'yes', 'closed' => true]),
        'has a "steps" property that is not true or false.',
    ],
]);

it('reports a corridor end that stops just short of a connector', function (): void {
    // A stair to level 3, whose one corridor ends half a meter north of it
    $problems = walkwayProblems([
        ...checkedBuilding(),
        connector([10.05, -20.02], ['kind' => 'stairs', 'levels' => [1, 3], 'name' => 'Stair B']),
        walkway([[10.0501, -20.0199], [10.0500045, -20.02]], ['level' => 3]),
    ]);

    expect($problems)->toBe([
        'Feature 6 ("Stair B") is not on a point of any corridor on level 3, so it joins nothing there. The nearest is a point of Feature 7, 0.50 m away.',
        'Feature 7 on level 3 shares no point with another corridor or connector on that level, so no route reaches it.',
        'Feature 7 on level 3 ends 0.50 m from a point of Feature 6 ("Stair B") without sharing it; move the end onto that point.',
    ]);
});

/**
 * A building entrance on record, at a point.
 *
 * @param  float  $lat  Its latitude.
 * @param  float  $lng  Its longitude.
 * @param  string  $label  Its label.
 * @return array{building: string, label: string, lat: float, lng: float} The record.
 */
function entranceRecord(float $lat, float $lng, string $label = 'North door'): array
{
    return ['building' => 'Central Building', 'label' => $label, 'lat' => $lat, 'lng' => $lng];
}

it('matches an entrance point to a building entrance on record within 2 m, and reports one further', function (): void {
    $path = writePathFile(checkedBuilding());
    $check = new WalkwaysCheck;

    // The Front door is at 10.05, -20.02; a record 1.90 m and then 2.10 m north of it
    expect($check->entranceProblems($path, [entranceRecord(10.05, -20.02)]))->toBe([])
        ->and($check->entranceProblems($path, [entranceRecord(10.0500171, -20.02)]))->toBe([])
        ->and($check->entranceProblems($path, [entranceRecord(10.0500189, -20.02)]))->toBe([
            'Feature 5 ("Front door") is 2.10 m from the nearest building entrance on record, North door of Central Building, so routing counts it as no building\'s door. Move it within 2.00 m of that entrance, or correct the map point the building records.',
        ]);
});

it('names the nearest of several records, an unnamed one by its building, and says when there are none', function (): void {
    $path = writePathFile(checkedBuilding());
    $check = new WalkwaysCheck;

    expect($check->entranceProblems($path, [entranceRecord(10.0502, -20.02, 'Side door'), entranceRecord(10.0501, -20.02, ''), entranceRecord(10.0503, -20.02, 'Back door')]))->toBe([
        'Feature 5 ("Front door") is 11.12 m from the nearest building entrance on record, an entrance of Central Building, so routing counts it as no building\'s door. Move it within 2.00 m of that entrance, or correct the map point the building records.',
    ])
        ->and($check->entranceProblems($path, []))->toBe([
            'Feature 5 ("Front door") matches no building\'s entrance, since no building records an entrance with a map point.',
        ]);
});

it('checks only entrances against the records, and nothing in a file routing cannot read', function (): void {
    expect((new WalkwaysCheck)->entranceProblems(writePathFile(array_slice(checkedBuilding(), 0, 5)), []))->toBe([])
        ->and((new WalkwaysCheck)->entranceProblems(writePathFile('not json'), []))->toBe([]);
});
