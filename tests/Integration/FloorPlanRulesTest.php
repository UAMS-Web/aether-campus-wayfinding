<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Facades\Entry;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\ServiceProvider;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * The rules a floor plan is saved under: the required text description, the
 * `.geojson` plan file, and the asset container its field points at. Seeded by
 * `seedFloors()` (tests/Support/floors.php).
 *
 * @command  vendor/bin/pest tests/Integration/FloorPlanRulesTest.php
 */

it('refuses a floor plan without its text description', function (): void {
    seedFloors();

    expect(floorPlanErrors(['title' => 'Level 3', 'building' => ['building-1'], 'description' => '']))->toHaveKey('description')
        ->and(floorPlanErrors(['title' => 'Level 3', 'building' => ['building-1']]))->toHaveKey('description')
        ->and(floorPlanErrors(['title' => 'Level 3', 'building' => ['building-1'], 'description' => 'Offices.']))->toBe([]);
});

it('accepts only a .geojson plan file that can be drawn', function (string $file, string $contents, ?string $error): void {
    $directory = seedFloors();
    File::put($directory.'/'.$file, $contents);

    $errors = floorPlanErrors(['title' => 'Level 3', 'building' => ['building-1'], 'description' => 'Offices.', 'plan' => ['floor_plan_files::'.$file]]);

    expect($error === null ? $errors : ($errors['plan'][0] ?? null))->toBe($error ?? []);
})->with([
    'a plan' => ['level-3.geojson', (string) json_encode(floorPlanGeoJson()), null],
    'an upper-case extension' => ['level-3.GEOJSON', (string) json_encode(floorPlanGeoJson()), null],
    'plain JSON' => ['level-3.json', (string) json_encode(floorPlanGeoJson()), 'The floor plan must be a .geojson file.'],
    'not JSON' => ['level-3.geojson', 'rooms', 'The floor plan cannot be drawn. The plan file is not valid JSON: Syntax error.'],
    'nothing to draw' => ['level-3.geojson', '{"type":"FeatureCollection","features":[]}', 'The floor plan cannot be drawn. The plan file has no Polygon or LineString feature to draw.'],
]);

it('refuses a plan file that is not there', function (): void {
    seedFloors();

    expect(floorPlanErrors(['title' => 'Level 3', 'building' => ['building-1'], 'description' => 'Offices.', 'plan' => ['floor_plan_files::missing.geojson']])['plan'][0] ?? null)
        ->toBe('The floor plan file cannot be found.');
});

it('points the plan field at the container the host names, and no other blueprint\'s', function (): void {
    seedFloors();

    // Another collection's blueprint with a field of the same handle
    $other = planFieldBlueprint('page', 'collections.pages');
    ServiceProvider::useFloorPlanContainer(new EntryBlueprintFound($other));

    $entry = Entry::find('floor-central-1');

    expect(planFieldContainer($entry instanceof StatamicEntry ? $entry->blueprint() : null))->toBe('floor_plan_files')
        ->and(planFieldContainer($other))->toBeNull();
});

it('leaves the plan field\'s container to Statamic when the host names none', function (): void {
    // Two blueprints of their own handles, since Statamic keeps one set of fields per handle in a request
    $named = planFieldBlueprint('floor_plan_named', 'collections.floor_plans');
    $unnamed = planFieldBlueprint('floor_plan_unnamed', 'collections.floor_plans');

    config()->set('aether-campus-wayfinding.floor_plans.container', 'floor_plan_files');
    ServiceProvider::useFloorPlanContainer(new EntryBlueprintFound($named));
    config()->set('aether-campus-wayfinding.floor_plans.container', ' ');
    ServiceProvider::useFloorPlanContainer(new EntryBlueprintFound($unnamed));

    expect(planFieldContainer($named))->toBe('floor_plan_files')
        ->and(planFieldContainer($unnamed))->toBeNull();
});
