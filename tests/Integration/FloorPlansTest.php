<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blink;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlan;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlanDirectory;
use UAMSWeb\Aether\CampusWayfinding\Places\Place;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * A building's floors read from the `floor_plans` collection: their order and
 * slugs, the places on each, the numbered markers, the drawn plan and what
 * happens when a plan cannot be drawn. Seeded by `seedFloors()`
 * (tests/Support/floors.php).
 *
 * @command  vendor/bin/pest tests/Integration/FloorPlansTest.php
 */
it("orders a building's floors by their order, leaving out drafts and other buildings' floors", function (): void {
    seedFloors();

    $floors = app(FloorPlanDirectory::class)->building('building-1');

    expect($floors)->not->toBeNull()
        ->and(array_map(fn (FloorPlan $floor): string => $floor->label.' '.$floor->slug, $floors->floors ?? []))->toBe(['Basement basement', 'Level 1 level-1', 'Level 2 level-2'])
        ->and($floors?->current)->toBe(0)
        ->and($floors?->fellBack)->toBeFalse();
});

it('orders floors with the same order by label, as a person reads it', function (): void {
    seedFloors();
    saveFloorPlan('floor-central-10', ['title' => 'Level 10', 'building' => ['building-1'], 'order' => 1, 'description' => 'Tenth.']);
    saveFloorPlan('floor-central-1a', ['title' => 'Level 1a', 'building' => ['building-1'], 'order' => 1, 'description' => 'Mezzanine.']);

    expect(switcherFloors(renderFloorPlans(['building' => 'building-1'])))->toBe(['Basement', 'Level 1', 'Level 1a', 'Level 10', 'Level 2']);
});

it("lists on each floor the building's places whose floor label matches, and the rest apart", function (): void {
    seedFloors();

    $floors = app(FloorPlanDirectory::class)->building('building-1');
    $titles = fn (array $places): array => array_map(fn (mixed $place): string => $place instanceof Place ? $place->title : '', $places);

    expect($floors)->not->toBeNull()
        ->and($titles($floors->floors[0]->places ?? ['missing']))->toBe([])
        ->and($titles($floors->floors[1]->places ?? []))->toBe(['Admissions desk', 'Clinic'])
        ->and($titles($floors->floors[2]->places ?? []))->toBe(['Blood draw lab', 'Far kiosk'])
        ->and($titles($floors->elsewhere ?? []))->toBe(['Roof garden']);
});

it('numbers on the plan only the places whose own point lies on it', function (): void {
    seedFloors();

    $floors = app(FloorPlanDirectory::class)->building('building-1');

    // The desk uses the building's entrance, and the kiosk lies off the plan
    expect(array_map(fn (array $marker): int => $marker['number'], $floors?->floors[1]->markers() ?? []))->toBe(['poi-clinic' => 1])
        ->and(array_map(fn (array $marker): int => $marker['number'], $floors?->floors[2]->markers() ?? []))->toBe(['poi-lab' => 1])
        ->and($floors?->floors[0]->markers())->toBe([]);
});

it("draws a floor's plan with its rooms, corridors and numbered places", function (): void {
    seedFloors();

    $html = renderFloorPlans(['building' => 'building-1', 'floor' => 'level-1']);

    expect($html)->toContain('role="img" aria-label="Plan of Level 1, Central Building.')
        ->toContain('<path class="floor-plans__area" d="M0 1015.6 L1000 1015.6 L1000 0 L0 0 L0 1015.6 Z"><title>Waiting room</title></path>')
        ->toContain('<path class="floor-plans__line" d="M0 507.8 L1000 507.8"></path>')
        ->toContain('<g class="floor-plans__marker" transform="translate(500 507.8)">')
        ->toMatch('/<span class="floor-plans__place-number">1<span class="floor-plans__visually-hidden"> on the plan:<\/span><\/span>\s*Clinic/')
        ->toContain('Labs to the north.<br />'."\n".'The elevator is beside the stairs.')
        ->toContain('/vendor/aether-campus-wayfinding/frontend/floor-plans.js?v=');
});

it('shows a floor as text, and logs why, when its plan file cannot be drawn', function (): void {
    $directory = seedFloors();
    File::put($directory.'/central-1.geojson', '{"type":"FeatureCollection","features":[{"type":"Feature","geometry":{"type":"Circle","coordinates":[]}}]}');
    $log = Log::spy();

    $html = renderFloorPlans(['building' => 'building-1', 'floor' => 'level-1']);

    expect($html)->toContain('The plan of this floor cannot be shown.')
        ->and(floorSection($html, 'level-1'))->not->toContain('<svg')
        ->and(floorSection($html, 'level-2'))->toContain('<svg')
        ->and(floorPlaces($html, 'level-1'))->toBe(['Admissions desk', 'Clinic']);
    $log->shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context['floor_plan'] === 'floor-central-1'
        && is_string($context['reason']) && str_contains($context['reason'], 'Feature 0 of the plan file is a Circle'));
});

it("shows a floor as text, and logs why, when the plan's container does not exist", function (): void {
    seedFloors();
    AssetContainer::find('floor_plan_files')?->delete();
    $log = Log::spy();

    $html = $this->get('/campus/buildings/building-1/floors/level-1')->assertOk()->getContent();

    expect(floorSection(is_string($html) ? $html : '', 'level-1'))->toContain('The plan of this floor cannot be shown.')->not->toContain('<svg');
    $log->shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => $context['floor_plan'] === 'floor-central-1'
        && is_string($context['reason']) && str_contains($context['reason'], 'asset container cannot be found'));
});

it('gives floors with the same label slugs of their own', function (): void {
    seedFloors();
    saveFloorPlan('floor-central-x1', ['title' => 'Annex', 'building' => ['building-1'], 'order' => 5, 'description' => 'First annex.']);
    saveFloorPlan('floor-central-x2', ['title' => 'Annex 2', 'building' => ['building-1'], 'order' => 6, 'description' => 'Second annex.']);
    saveFloorPlan('floor-central-x3', ['title' => 'Annex', 'building' => ['building-1'], 'order' => 7, 'description' => 'Third annex.']);

    $floors = app(FloorPlanDirectory::class)->building('building-1', 'annex-3');

    expect(array_map(fn (FloorPlan $floor): string => $floor->slug, $floors->floors ?? []))->toBe(['basement', 'level-1', 'level-2', 'annex', 'annex-2', 'annex-3'])
        ->and($floors?->currentFloor()?->description)->toBe('Third annex.');
});

it('reads a plan file once while it is unchanged', function (): void {
    $directory = seedFloors();
    renderFloorPlans(['building' => 'building-1', 'floor' => 'level-1']);

    // Replace the file's contents with ones of the same size that cannot be drawn, leaving its metadata
    $file = $directory.'/central-1.geojson';
    File::put($file, str_repeat(' ', (int) filesize($file)));
    Blink::flush();

    expect(floorSection(renderFloorPlans(['building' => 'building-1', 'floor' => 'level-1']), 'level-1'))->toContain('<svg');
});

it('logs a published floor that has no text description', function (): void {
    seedFloors();
    saveFloorPlan('floor-central-3', ['title' => 'Level 3', 'building' => ['building-1'], 'order' => 3]);
    $log = Log::spy();

    $floors = app(FloorPlanDirectory::class)->building('building-1', 'level-3');

    expect($floors?->currentFloor()?->description)->toBe('');
    $log->shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context['floor_plan'] === 'floor-central-3'
        && str_contains($message, 'no text description'));
});
