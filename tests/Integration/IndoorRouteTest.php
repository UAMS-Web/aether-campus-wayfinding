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
        ->and($said)->toContain('Go through North door.', 'Take the stairs to Level 2.')
        ->and(array_search('Go through North door.', $said, true))->toBeLessThan((int) array_search('Take the stairs to Level 2.', $said, true))
        ->and($response->json('route.geometry.coordinates'))->toContain([-20.021, 10.0505], [-20.02, 10.0508])
        ->and($response->json('route.notes'))->toBe(['This route has steps; the steps below say where.']);
});

it('takes the elevator when step-free, and counts its wait in the time', function (): void {
    seedIndoorRoutes();

    $response = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab', 'step_free' => '1'])->assertOk();
    $distance = $response->json('route.distance');

    expect(instructions($response))->toContain('Go through North door.', 'Take the elevator to Level 2.')
        ->not->toContain('Take the stairs to Level 2.')
        ->and($response->json('route.duration'))->toBeGreaterThan(is_int($distance) ? (int) ceil(($distance + 41) / 1.2) : PHP_INT_MAX)
        ->and($response->json('route.notes'))->toBe([]);
});

it('leaves a building from a room, by the same door', function (): void {
    seedIndoorRoutes();

    $said = instructions(requestRoute($this, ['from' => 'poi-lab', 'to' => 'poi-pharmacy'])->assertOk());

    expect($said)->toContain('Take the stairs to Level 1.', 'Go through North door.')
        ->and(array_search('Take the stairs to Level 1.', $said, true))->toBeLessThan((int) array_search('Go through North door.', $said, true));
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
    expect($said)->toContain('Take the stairs to Level 1.')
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

    expect(instructions(requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab'])->assertOk()))->toContain('Take the stairs to Level 2.');
});

it('says when the floor of a room is not mapped, though the building is drawn', function (): void {
    // The outdoor walkway, the entrance and the Level 1 corridor only
    seedIndoorRoutes(walkways: [...array_slice(indoorWalkways(), 0, 3), walkway([[10.051, -20.021], [10.051, -20.02]], ['name' => 'East Walk'])]);
    $response = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab'])->assertOk();

    expect($response->json('route.notes'))->toBe(['The floor Blood draw lab is on is not mapped yet, so the route does not go to that floor.']);
});

/**
 * @param  list<list<array{0: float, 1: float}>>  $others  The other corridors of Level 1.
 * @param  string  $turn  The step at the corner, as a pattern.
 */
it('gives turns and no compass heading indoors, and a heading outdoors', function (array $others, string $turn): void {
    // A corridor with a right angle, and what else meets it there
    seedIndoorRoutes(walkways: [
        ...array_slice(indoorWalkways(), 0, 2),
        walkway([[10.0505, -20.021], [10.0505, -20.02], [10.0508, -20.02]], ['level' => 1]),
        ...array_map(static fn (array $points): array => walkway($points, ['level' => 1]), $others),
        ...array_slice(indoorWalkways(), 3, 2),
    ]);

    $said = instructions(requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab'])->assertOk());
    $door = (int) array_search('Go through North door.', $said, true);
    $compass = '/\b(north|south|east|west)(-east|-west)?\b/';

    expect(preg_grep($compass, array_slice($said, 0, $door)))->not->toBe([])
        ->and(preg_grep($compass, array_slice($said, $door + 1, -1)))->toBe([])
        ->and(preg_grep($turn, $said))->toHaveCount(1);
})->with([
    'a turn at a junction' => [[[[10.0505, -20.02], [10.0505, -20.019]]], '/^Turn left for \d+ m\./'],
    'a bend' => [[], '/^Follow the corridor as it bends left for \d+ m\./'],
]);

it('names a place passed on the same floor, and none from another', function (): void {
    seedIndoorRoutes();
    // The Clinic stands 4 m off the Level 1 corridor, and a Level 2 room right above it
    saveFacility('poi-clinic', 'point_of_interest', ['title' => 'Clinic', 'building' => ['building-1'], 'floor_label' => 'Level 1', 'map' => ['lat' => 10.05054, 'lng' => -20.02075]]);
    saveFacility('poi-library', 'point_of_interest', ['title' => 'Library', 'building' => ['building-1'], 'floor_label' => 'Level 2', 'map' => ['lat' => 10.0505, 'lng' => -20.02075]]);

    $said = instructions(requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab'])->assertOk());
    $inside = implode(' ', array_slice($said, (int) array_search('Go through North door.', $said, true)));

    expect($inside)->toContain('Pass Clinic')
        ->not->toContain('Library');
});

it("says one step for a change of floor drawn as two flights, by the floor's label", function (): void {
    seedIndoorRoutes(walkways: [
        ...array_slice(indoorWalkways(), 0, 3),
        walkway([[10.0508, -20.02], [10.051, -20.02]], ['level' => 3]),
        connector([10.0508, -20.02], ['kind' => 'stairs', 'levels' => [1, 2]]),
        connector([10.0508, -20.02], ['kind' => 'stairs', 'levels' => [2, 3]]),
    ]);
    saveFloorPlan('floor-central-3', ['title' => 'Bridge level', 'building' => ['building-1'], 'order' => 3, 'description' => 'The bridge.']);
    saveFacility('poi-bridge', 'point_of_interest', ['title' => 'Bridge desk', 'building' => ['building-1'], 'floor_label' => 'Bridge level', 'map' => ['lat' => 10.051, 'lng' => -20.02]]);

    $said = instructions(requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-bridge'])->assertOk());

    expect(array_values(preg_grep('/^Take /', $said) ?: []))->toBe(['Take the stairs to Bridge level.']);
});

it('names a floor by its level where no floor plan says which floor it is', function (): void {
    seedIndoorRoutes(walkways: [
        ...array_slice(indoorWalkways(), 0, 2),
        walkway([[10.0505, -20.021], [10.0508, -20.02]], ['level' => 1]),
        connector([10.0508, -20.02], ['kind' => 'elevator', 'levels' => [1, 7]]),
        walkway([[10.0508, -20.02], [10.0508, -20.0199]], ['level' => 7]),
        connector([10.0508, -20.0199], ['kind' => 'elevator', 'levels' => [7, 2]]),
        walkway([[10.0508, -20.0199], [10.051, -20.02]], ['level' => 2]),
    ]);

    $said = instructions(requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab'])->assertOk());

    expect(array_values(preg_grep('/^Take /', $said) ?: []))->toBe(['Take the elevator to Level 7.', 'Take the elevator to Level 2.']);
});

it('names a floor by its level when the way crosses into another building indoors', function (): void {
    // In from Central Building's door, up its stairs and over a bridge into Old Building
    seedIndoorRoutes(walkways: [
        ...indoorWalkways(),
        walkway([[10.051, -20.02], [10.0512, -20.02]], ['level' => 2]),
    ]);
    saveFloorPlan('floor-old-2', ['title' => 'Old mezzanine', 'building' => ['building-2'], 'order' => 2, 'description' => 'Across the bridge.']);
    saveFacility('poi-annex', 'point_of_interest', ['title' => 'Records office', 'building' => ['building-2'], 'floor_label' => 'Old mezzanine', 'map' => ['lat' => 10.0512, 'lng' => -20.02]]);

    $said = instructions(requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-annex'])->assertOk());

    expect(array_values(preg_grep('/^Take /', $said) ?: []))->toBe(['Take the stairs to Level 2.']);
});

/**
 * The lines a floor's plan draws for the route on the page.
 *
 * @param  string  $html  The page.
 * @param  string  $floor  The floor's slug.
 */
function routeLines(string $html, string $floor): int
{
    return substr_count(floorSection($html, $floor), 'class="floor-plans__route-line"');
}

it('draws each floor of a route on its own plan, and opens on the first', function (): void {
    seedIndoorRoutes();

    $url = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab'])->assertOk()->json('route.floor_plans_url');
    expect($url)->toBe('/campus/buildings/building-1?route_from=poi-pharmacy&route_to=poi-lab');

    $html = (string) $this->get(is_string($url) ? $url : '')->assertOk()->getContent();

    expect(routeLines($html, 'level-1'))->toBe(1)
        ->and(routeLines($html, 'level-2'))->toBe(1)
        ->and(routeLines($html, 'basement'))->toBe(0)
        ->and(floorSection($html, 'level-1'))->not->toMatch('/data-floor="level-1"\s*hidden/')
        ->and(floorSection($html, 'level-2'))->toMatch('/data-floor="level-2"\s*hidden/')
        ->and($html)->toContain('<title>Level 1, Central Building floor plans</title>')
        ->toContain('Your route from Pharmacy to Blood draw lab', 'Take the stairs to Level 2.')
        // The switcher's links keep the route
        ->toContain('href="/campus/buildings/building-1/floors/level-2?route_from=poi-pharmacy&amp;route_to=poi-lab"')
        ->not->toContain('floor plans of Blood draw lab');
});

it('opens on the floor a route starts from, and keeps a floor asked for', function (): void {
    seedIndoorRoutes();
    $query = '?route_from=poi-lab&route_to=poi-pharmacy&route_step_free=1';

    $first = (string) $this->get('/campus/buildings/building-1'.$query)->assertOk()->getContent();
    $asked = (string) $this->get('/campus/buildings/building-1/floors/basement'.$query)->assertOk()->getContent();

    expect($first)->toContain('<title>Level 2, Central Building floor plans</title>', 'Take the elevator to Level 1.')
        ->toContain('route_to=poi-pharmacy&amp;route_step_free=1"')
        ->and($asked)->toContain('<title>Basement, Central Building floor plans</title>')
        ->and(floorSection($asked, 'basement'))->not->toBe('')->not->toMatch('/data-floor="basement"\s*hidden/')
        ->and(floorSection($asked, 'level-2'))->toMatch('/data-floor="level-2"\s*hidden/');
});

it('says on the floor plans why there is no route, and draws none', function (): void {
    seedIndoorRoutes('no');

    $html = (string) $this->get('/campus/buildings/building-1?route_from=poi-pharmacy&route_to=poi-lab&route_step_free=1')->assertOk()->getContent();

    expect($html)->toContain('data-floor-plans-route-failure', 'There is no step-free route')
        ->not->toContain('floor-plans__route-line');
});

it('limits the routes one address can have the floor plans plan', function (): void {
    seedIndoorRoutes();
    config()->set('aether-campus-wayfinding.routing.rate_limit', 1);

    $this->get('/campus/buildings/building-1?route_from=poi-pharmacy&route_to=poi-lab')->assertOk()->assertSee('floor-plans__route-line', false);
    $refused = (string) $this->get('/campus/buildings/building-1?route_from=poi-lab&route_to=poi-pharmacy')->assertOk()->getContent();

    expect($refused)->toContain('Too many route requests.')
        ->not->toContain('floor-plans__route-line');

    // Another address has a limit of its own
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.7']);
    $this->get('/campus/buildings/building-1?route_from=poi-lab&route_to=poi-pharmacy')->assertOk()->assertSee('floor-plans__route-line', false);
});

it('gives no floor plans address to a route that stays outside', function (): void {
    seedIndoorRoutes();

    // The desk is in the building and has no point of its own, so its route ends at the building's
    expect(requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-desk'])->assertOk()->json('route.floor_plans_url'))->toBeNull();
});

it('links to the destination building from the plans of the one a route starts in', function (): void {
    seedIndoorRoutes(walkways: [
        ...indoorWalkways(),
        walkway([[10.051, -20.02], [10.0512, -20.02]], ['level' => 2]),
    ]);
    saveFloorPlan('floor-old-2', ['title' => 'Old mezzanine', 'building' => ['building-2'], 'order' => 2, 'description' => 'Across the bridge.']);
    saveFacility('poi-annex', 'point_of_interest', ['title' => 'Records office', 'building' => ['building-2'], 'floor_label' => 'Old mezzanine', 'map' => ['lat' => 10.0512, 'lng' => -20.02]]);

    $html = (string) $this->get('/campus/buildings/building-1?route_from=poi-lab&route_to=poi-annex')->assertOk()->getContent();

    expect($html)->toContain('href="/campus/buildings/building-2?route_from=poi-lab&amp;route_to=poi-annex"');
});

it('keeps a page with a route on it out of the static cache', function (): void {
    seedIndoorRoutes();

    $this->get('/campus/buildings/building-1?route_from=poi-pharmacy&route_to=poi-lab')->assertOk()->assertHeader('X-Statamic-Uncacheable');
    $this->get('/campus/buildings/building-1/floors/level-1?route_from=poi-pharmacy&route_to=poi-lab')->assertOk()->assertHeader('X-Statamic-Uncacheable');
    $this->get('/campus/buildings/building-1')->assertOk()->assertHeaderMissing('X-Statamic-Uncacheable');
});

it('opens a building without drawings on the floor of its own end of the route', function (): void {
    seedIndoorRoutes(walkways: [
        ...indoorWalkways(),
        walkway([[10.051, -20.02], [10.0512, -20.02]], ['level' => 2]),
        connector([10.0512, -20.02], ['kind' => 'stairs', 'levels' => [1, 2]]),
        walkway([[10.0512, -20.02], [10.0513, -20.02]], ['level' => 1]),
    ]);
    // Old Building, whose floors have no plan drawing, reached from Central's Level 2; its first floor is not the route's
    saveFloorPlan('floor-old-b', ['title' => 'Basement', 'building' => ['building-2'], 'order' => -1, 'description' => 'Storage.']);
    saveFloorPlan('floor-old-2', ['title' => 'Level 2', 'building' => ['building-2'], 'order' => 2, 'description' => 'Upstairs.']);
    saveFacility('poi-annex', 'point_of_interest', ['title' => 'Records office', 'building' => ['building-2'], 'floor_label' => 'Level 1', 'map' => ['lat' => 10.0513, 'lng' => -20.02]]);

    $html = (string) $this->get('/campus/buildings/building-2?route_from=poi-lab&route_to=poi-annex')->assertOk()->getContent();

    expect($html)->toContain('<title>Level 1, ', 'Your route from Blood draw lab to Records office');
});

it('names the floor of each end and of each step, by its level and label, and each change of floor', function (): void {
    seedIndoorRoutes(walkways: [
        ...array_slice(indoorWalkways(), 0, 3),
        walkway([[10.0508, -20.02], [10.051, -20.02]], ['level' => 3]),
        connector([10.0508, -20.02], ['kind' => 'stairs', 'levels' => [1, 3]]),
    ]);
    // Level 1 by a label of its own, so a label read from the floor plans differs from one made from the level
    saveFloorPlan('floor-central-1', ['title' => 'Ground floor', 'building' => ['building-1'], 'order' => 1, 'description' => 'The main entrance opens into the waiting room.']);
    saveFloorPlan('floor-central-3', ['title' => 'Bridge level', 'building' => ['building-1'], 'order' => 3, 'description' => 'The bridge.']);
    saveFacility('poi-bridge', 'point_of_interest', ['title' => 'Bridge desk', 'building' => ['building-1'], 'floor_label' => 'Bridge level', 'map' => ['lat' => 10.051, 'lng' => -20.02]]);

    $response = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-bridge'])->assertOk();
    $back = requestRoute($this, ['from' => 'poi-bridge', 'to' => 'poi-pharmacy'])->assertOk();
    $ground = ['level' => 1, 'label' => 'Ground floor'];
    $bridge = ['level' => 3, 'label' => 'Bridge level'];
    $floors = array_combine(instructions($response), stepField($response, 'floor'));

    expect($response->json('route.from.floor'))->toBeNull()
        ->and($response->json('route.to.floor'))->toBe($bridge)
        ->and($floors['Start at Pharmacy.'])->toBeNull()
        ->and($floors['Go through North door.'])->toBeNull()
        ->and($floors['Take the stairs to Bridge level.'])->toBe($ground)
        ->and($floors['Arrive at Bridge desk.'])->toBe($bridge)
        ->and($response->json('route.floors'))->toBe([null, $ground, $bridge])
        ->and($back->json('route.from.floor'))->toBe($bridge)
        ->and(array_combine(instructions($back), stepField($back, 'floor'))['Go through North door.'])->toBe($ground)
        ->and($back->json('route.floors'))->toBe([$bridge, $ground, null]);
});

it('names the floor just inside a door by its label, at either end of the route', function (): void {
    seedIndoorRoutes();
    // A lobby 11 m inside the North door, on Level 1 by a label of its own
    saveFloorPlan('floor-central-1', ['title' => 'Ground floor', 'building' => ['building-1'], 'order' => 1, 'description' => 'The main entrance opens into the waiting room.']);
    saveFacility('poi-lobby', 'point_of_interest', ['title' => 'Lobby', 'building' => ['building-1'], 'floor_label' => 'Ground floor', 'map' => ['lat' => 10.0505, 'lng' => -20.0209]]);
    $ground = ['level' => 1, 'label' => 'Ground floor'];

    $in = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lobby'])->assertOk();
    $out = requestRoute($this, ['from' => 'poi-lobby', 'to' => 'poi-pharmacy'])->assertOk();

    expect($in->json('route.floors'))->toBe([null, $ground])
        ->and(array_combine(instructions($in), stepField($in, 'floor'))['Walk 11 m to Lobby.'] ?? 'no such step')->toBe($ground)
        ->and($out->json('route.floors'))->toBe([$ground, null])
        ->and(array_combine(instructions($out), stepField($out, 'floor'))['Go through North door.'] ?? 'no such step')->toBe($ground);
});

it('says a route goes around closed stairs, or names a closed connector', function (?string $name, string $note): void {
    $walkways = indoorWalkways();
    $walkways[4] = connector([10.0508, -20.02], ['kind' => 'stairs', 'levels' => [1, 2], 'closed' => true, 'name' => $name]);
    seedIndoorRoutes(walkways: $walkways);

    $response = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab'])->assertOk();

    expect(instructions($response))->toContain('Take the elevator to Level 2.')
        ->and($response->json('route.notes'))->toBe([$note])
        ->and($response->json('route.closures'))->toBe([['name' => $name, 'geometry' => ['type' => 'Point', 'coordinates' => [-20.02, 10.0508]]]]);
})->with([
    'unnamed' => [null, 'This route goes around closed stairs.'],
    'named' => ['the west stairs', 'This route goes around a closure: the west stairs.'],
]);

it('says a route goes around a closed entrance', function (): void {
    seedIndoorRoutes(walkways: [
        ...indoorWalkways(),
        walkway([[10.051, -20.021], [10.0505, -20.0205]], ['level' => 1]),
        connector([10.051, -20.021], ['kind' => 'entrance', 'level' => 1, 'closed' => true]),
    ]);

    $response = requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab'])->assertOk();

    expect(instructions($response))->toContain('Go through North door.')
        ->and($response->json('route.notes'))->toBe(['This route has steps; the steps below say where.', 'This route goes around a closed entrance.'])
        ->and($response->json('route.closures'))->toBe([['name' => null, 'geometry' => ['type' => 'Point', 'coordinates' => [-20.021, 10.051]]]]);
});

it('names only what the route goes around when a closed corridor is nearer to the room', function (float $elevator, float $wing): void {
    // The stairs are closed, and a closed wing ends nearer to the lab than any open corridor
    seedIndoorRoutes(walkways: [
        ...array_slice(indoorWalkways(), 0, 2),
        walkway([[10.0505, -20.021], [10.0505, -20.0205], [10.0508, -20.02], [10.0508, $elevator]], ['level' => 1]),
        walkway([[10.0508, $elevator], [10.0508, -20.02]], ['level' => 2]),
        walkway([[10.0508, -20.02], [10.0508, $wing], [10.051, -20.02]], ['name' => 'Wing', 'level' => 2, 'closed' => true]),
        connector([10.0508, -20.02], ['kind' => 'stairs', 'levels' => [1, 2], 'closed' => true]),
        connector([10.0508, $elevator], ['kind' => 'elevator', 'levels' => [1, 2]]),
    ]);

    expect(requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab'])->assertOk()->json('route.notes'))
        ->toBe(['This route goes around closed stairs.']);
})->with([
    'a long wing, so the way through it is no shorter' => [-20.0199, -20.01],
    'a short wing, with a long way round to the elevator' => [-20.018, -20.0195],
]);

it('names an outdoor closure when the floor of the destination is closed too', function (): void {
    // Nothing on Level 2 is open
    seedIndoorRoutes(walkways: [
        ...array_slice(indoorWalkways(), 0, 3),
        walkway([[10.0508, -20.0199], [10.0508, -20.02], [10.051, -20.02]], ['level' => 2, 'closed' => true]),
        connector([10.0508, -20.02], ['kind' => 'stairs', 'levels' => [1, 2], 'closed' => true]),
        walkway([[10.051, -20.021], [10.0513, -20.0205], [10.051, -20.02]], ['name' => 'Long Way']),
        walkway([[10.051, -20.021], [10.051, -20.02]], ['name' => 'Short Cut', 'closed' => true]),
    ]);

    expect(requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'poi-lab'])->assertOk()->json('route.notes'))
        ->toBe(['The floor Blood draw lab is on is not mapped yet, so the route does not go to that floor.', 'This route goes around a closure: Short Cut.']);
});
