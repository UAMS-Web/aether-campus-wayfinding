<?php

declare(strict_types=1);

use Illuminate\Routing\RouteCollection;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlanPage;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * The floor plan pages: the deep link to a building and a floor, the fallback
 * to the first floor, the 404 for an unknown building, a building with no
 * plans, and the tag when the pages are turned off. Seeded by `seedFloors()`
 * (tests/Support/floors.php).
 *
 * @command  vendor/bin/pest tests/Integration/FloorPlanPagesTest.php
 */
it("opens the floor a deep link names, in the site's layout", function (): void {
    seedFloors();

    $html = $this->get('/campus/buildings/building-1/floors/level-2')->assertOk()->getContent();
    $html = is_string($html) ? $html : '';

    expect($html)->toContain('<title>Level 2, Central Building floor plans</title>')
        ->toContain('<h1 id="floor-plans-')
        ->toMatch('/<a href="\/campus\/buildings\/building-1\/floors\/level-2"[^>]*aria-current="page"[^>]*>Level 2<\/a>/')
        ->and(floorSection($html, 'level-2'))->toMatch('/data-floor="level-2"\s*>/')
        ->and(floorSection($html, 'level-1'))->toMatch('/data-floor="level-1"\s*hidden\s*>/')
        ->and($html)
        ->not->toContain('data-floor-plans-fallback')
        ->and(floorPlaces($html, 'level-2'))->toBe(['Blood draw lab', 'Far kiosk'])
        ->and(switcherFloors($html))->toBe(['Basement', 'Level 1', 'Level 2']);
});

it("opens a building's page on its first floor", function (): void {
    seedFloors();

    $html = $this->get('/campus/buildings/building-1')->assertOk()->getContent();

    expect($html)->toContain('<title>Basement, Central Building floor plans</title>')
        ->toContain('Loading dock and storage.')
        ->not->toContain('data-floor-plans-fallback');
});

it('falls back to the first floor for a floor the building does not have, and says so', function (): void {
    seedFloors();

    $html = $this->get('/campus/buildings/building-1/floors/level-9')->assertOk()->getContent();

    expect($html)->toContain('<title>Basement, Central Building floor plans</title>')
        ->toContain('That floor was not found, so the first floor is shown.')
        ->toMatch('/<a href="\/campus\/buildings\/building-1\/floors\/basement"[^>]*aria-current="page"\s*>Basement<\/a>/');
});

it('answers an unknown building, or a place that is not a building, as not found', function (string $building): void {
    seedFloors();

    $this->get("/campus/buildings/{$building}")->assertNotFound();
    $this->get("/campus/buildings/{$building}/floors/level-1")->assertNotFound();
})->with(['no-such-building', 'poi-clinic']);

it('says plans are not available for a building with none, and lists its places', function (): void {
    seedFloors();

    $html = $this->get('/campus/buildings/building-3')->assertOk()->getContent();
    $html = is_string($html) ? $html : '';

    expect($html)->toContain('<title>Outpatient Center floor plans</title>')
        ->toContain('Floor plans are not available for this building. Its places are listed below.')
        ->toContain('Check in here.')
        ->not->toContain('data-floor-plans-link')
        ->not->toContain('floor-plans.js');
});

it('does not promise a list of places for a building with no plans and no places', function (): void {
    seedFloors();
    saveFacility('building-9', 'building', ['title' => 'Boiler House', 'map' => ['lat' => 10.08, 'lng' => -20.05]]);

    $html = $this->get('/campus/buildings/building-9')->assertOk()->getContent();

    expect($html)->toContain('Floor plans are not available for this building.</p>')
        ->toContain('No places are listed in this building.')
        ->not->toContain('listed below');
});

it('renders every floor, linked to its own section, when the pages are turned off', function (): void {
    seedFloors();
    app('router')->setRoutes(new RouteCollection);

    $html = renderFloorPlans(['building' => 'building-1', 'floor' => 'level-2']);

    expect(FloorPlanPage::url('building-1'))->toBeNull()
        ->and($html)->toMatch('/<a href="#floor-plans-\d+-floor-basement"/')
        ->not->toMatch('/data-floor-plans-floor data-floor="[a-z0-9-]+"\s*hidden/')
        ->and(floorSection($html, 'level-2'))->toContain('Blood draw lab')
        ->not->toContain('floor-plans.js');
});

it('reads the page prefix from the config, and none when it is empty', function (mixed $configured, ?string $prefix): void {
    config()->set('aether-campus-wayfinding.floor_plans.url', $configured);

    expect(FloorPlanPage::prefix())->toBe($prefix);
})->with([
    'the default' => ['campus/buildings', 'campus/buildings'],
    'slashes' => ['/wayfinding/floors/ ', 'wayfinding/floors'],
    'empty' => ['', null],
    'only a slash' => ['/', null],
    'unset' => [null, null],
]);

it('renders nothing for a building the tag cannot find', function (): void {
    seedFloors();

    expect(renderFloorPlans(['building' => 'no-such-building']))->toBe('')
        ->and(renderFloorPlans([]))->toBe('');
});
