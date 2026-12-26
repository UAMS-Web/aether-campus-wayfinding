<?php

declare(strict_types=1);

use Statamic\Entries\Collection;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorDirectory;

uses(PreventsSavingStacheItemsToDisk::class);

/*
 * Routes into a building, over the floors `seedFloors()` seeds: Central
 * Building's Level 1 (order 1) holds the Clinic, and Level 2 (order 2) the
 * Blood draw lab. Its North door is where an outdoor walkway from the
 * Pharmacy meets the Level 1 corridor, and a stair and an elevator stand at
 * the far end of that corridor.
 */

/**
 * The walkways into and inside Central Building.
 *
 * @return list<array<string, mixed>> The features.
 */
function indoorWalkways(): array
{
    return [
        walkway([[10.051, -20.021], [10.0505, -20.021]], ['name' => 'Main Walk']),
        connector([10.0505, -20.021], ['kind' => 'entrance', 'level' => 1]),
        walkway([[10.0505, -20.021], [10.0505, -20.0205], [10.0508, -20.02], [10.0508, -20.0199]], ['level' => 1]),
        walkway([[10.0508, -20.0199], [10.0508, -20.02], [10.051, -20.02]], ['level' => 2]),
        connector([10.0508, -20.02], ['kind' => 'stairs', 'levels' => [1, 2]]),
        connector([10.0508, -20.0199], ['kind' => 'elevator', 'levels' => [1, 2]]),
    ];
}

/**
 * Seed the floors, the building's North door and the walkways.
 *
 * @param  string  $stepFree  What the building records about the door being step-free.
 * @param  ?list<array<string, mixed>>  $walkways  The path file's features, when not the usual ones.
 */
function seedIndoorRoutes(string $stepFree = 'yes', ?array $walkways = null): void
{
    seedFloors();
    saveFacility('building-1', 'building', [
        'title' => 'Central Building',
        'map' => ['lat' => 10.0505, 'lng' => -20.021],
        'entrances' => [['id' => 'north', 'label' => 'North door', 'is_main' => true, 'step_free' => $stepFree, 'map' => ['lat' => 10.0505, 'lng' => -20.021]]],
    ]);
    config()->set('aether-campus-wayfinding.routing.paths', writePathFile($walkways ?? indoorWalkways()));
}

it('enters a building by its entrance and climbs by a connector to a room on Level 2', function (): void {
    seedIndoorRoutes();

    $response = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab'])->assertOk();
    $said = instructions($response);

    expect($said[0])->toBe('Start at Pharmacy.')
        ->and($said)->toContain('Go through North door.', 'Take the stairs.')
        ->and(array_search('Go through North door.', $said, true))->toBeLessThan((int) array_search('Take the stairs.', $said, true))
        ->and($response->json('route.geometry.coordinates'))->toContain([-20.021, 10.0505], [-20.02, 10.0508])
        ->and($response->json('route.notes'))->toBe(['This route has steps; the steps below say where.']);
});

it('takes the elevator when step-free, and counts its wait in the time', function (): void {
    seedIndoorRoutes();

    $response = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab', 'step_free' => '1'])->assertOk();
    $distance = $response->json('route.distance');

    expect(instructions($response))->toContain('Go through North door.', 'Take the elevator.')
        ->not->toContain('Take the stairs.')
        ->and($response->json('route.duration'))->toBeGreaterThan(is_int($distance) ? (int) ceil(($distance + 41) / 1.2) : PHP_INT_MAX)
        ->and($response->json('route.notes'))->toBe([]);
});

it('leaves a building from a room, by the same door', function (): void {
    seedIndoorRoutes();

    $said = instructions(requestRoute($this, ['from' => 'poi-lab', 'to' => 'poi-pharmacy'])->assertOk());

    expect(array_search('Take the stairs.', $said, true))->toBeLessThan((int) array_search('Go through North door.', $said, true));
});

it('starts a route from a QR anchor on the floor of its place', function (): void {
    seedIndoorRoutes();
    $collection = new Collection;
    $collection->handle(AnchorDirectory::COLLECTION);
    $collection->save();
    saveAnchor('anchor-lab', ['title' => 'Lab door', 'place' => ['poi-lab'], 'code' => 'k7m2p9qx']);

    $place = app(AnchorDirectory::class)->find('k7m2p9qx')?->place->id;
    $said = instructions(requestRoute($this, ['from' => $place, 'to' => 'poi-clinic'])->assertOk());

    // Down from Level 2 to the Clinic on Level 1, without going outside
    expect($said)->toContain('Take the stairs.')
        ->not->toContain('Go through North door.');
});

it('never uses, on a step-free route, an entrance recorded as not step-free', function (): void {
    seedIndoorRoutes('no');

    requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab'])->assertOk();
    $response = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab', 'step_free' => '1']);

    expect($response->json('reason'))->toBe('no_step_free_route');
});

it('says when a step-free route uses an entrance not recorded as step-free', function (): void {
    seedIndoorRoutes('unknown');

    $response = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab', 'step_free' => '1'])->assertOk();

    expect($response->json('route.notes'))->toBe(['North door is not recorded as step-free.']);
});

it('never cuts through a building between two outdoor places', function (): void {
    // Two doors joined by a corridor, much shorter than the walk round outside
    seedIndoorRoutes(walkways: [
        walkway([[10.051, -20.021], [10.06, -20.021], [10.06, -20.022], [10.052, -20.022]], ['name' => 'Long Way']),
        walkway([[10.051, -20.021], [10.052, -20.022]], ['level' => 1]),
        connector([10.051, -20.021], ['kind' => 'entrance', 'level' => 1]),
        connector([10.052, -20.022], ['kind' => 'entrance', 'level' => 1]),
    ]);

    $response = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-cafe'])->assertOk();

    expect($response->json('route.distance'))->toBeGreaterThan(1000)
        ->and(instructions($response))->not->toContain('Go through the entrance.');
});

it('reaches a room outdoors when no line on its floor is near', function (): void {
    seedIndoorRoutes(walkways: [walkway([[10.051, -20.021], [10.051, -20.02]], ['name' => 'Main Walk'])]);

    $said = instructions(requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab'])->assertOk());

    expect($said)->toBe(['Start at Pharmacy.', 'Head east along Main Walk for 109 m.', 'Arrive at Blood draw lab.']);
});

it("never passes, on a step-free route, another building's entrance recorded as not step-free", function (): void {
    seedIndoorRoutes();
    saveFacility('building-2', 'building', [
        'title' => 'Old Building',
        'entrances' => [['id' => 'old', 'label' => 'Old door', 'is_main' => true, 'step_free' => 'no', 'map' => ['lat' => 10.0505, 'lng' => -20.021]]],
    ]);

    expect(requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab', 'step_free' => '1'])->json('message'))
        ->toBe('There is no step-free route from Pharmacy to Blood draw lab: every way between them has steps or an entrance recorded as not step-free.');
});

it("joins a room to its own building's corridor, not a nearer one it cannot enter", function (): void {
    seedIndoorRoutes(walkways: [
        ...array_slice(indoorWalkways(), 0, 3),
        // Its own corridor stops 11 m short of the lab; a stretch nobody can reach lies 1 m from it
        walkway([[10.0508, -20.0199], [10.0508, -20.02], [10.0509, -20.02]], ['level' => 2]),
        ...array_slice(indoorWalkways(), 4),
        walkway([[10.05101, -20.02], [10.05102, -20.02]], ['level' => 2]),
    ]);

    expect(instructions(requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab'])->assertOk()))->toContain('Take the stairs.');
});

it('names no place on an indoor step, where it may be on another floor', function (): void {
    seedIndoorRoutes();

    $said = instructions(requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab'])->assertOk());
    $inside = array_slice($said, (int) array_search('Go through North door.', $said, true));

    expect(implode(' ', $inside))->not->toContain('Pass ');
});

it('says when the floor of a room is not mapped, though the building is drawn', function (): void {
    // The outdoor walkway, the entrance and the Level 1 corridor only
    seedIndoorRoutes(walkways: [...array_slice(indoorWalkways(), 0, 3), walkway([[10.051, -20.021], [10.051, -20.02]], ['name' => 'East Walk'])]);
    $response = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab'])->assertOk();

    expect($response->json('route.notes'))->toBe(['The floor Blood draw lab is on is not mapped yet, so the route does not go to that floor.']);
});
