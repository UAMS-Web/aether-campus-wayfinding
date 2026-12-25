<?php

declare(strict_types=1);

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Fields\Blueprint as BlueprintObject;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlanDirectory;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlanPage;
use UAMSWeb\Aether\CampusWayfinding\Places\Place;
use UAMSWeb\Aether\CampusWayfinding\Tags\CampusFloorPlans;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * A building's floor plans: the floors from the `floor_plans` collection in
 * switcher order, the places on each from the place directory, the pages that
 * deep-link each floor, and the rules a floor plan is saved under. Seeded by
 * `seedFloors()` (tests/Support/floors.php).
 *
 * @command  vendor/bin/pest tests/Integration/FloorPlansTest.php
 */

/**
 * Render the tag with parameters.
 *
 * @param  array<string, mixed>  $parameters  The tag's parameters.
 * @return string The rendered HTML.
 */
function renderFloorPlans(array $parameters): string
{
    $tag = new CampusFloorPlans;
    $tag->setContext([]);
    $tag->setParameters($parameters);

    return $tag->index();
}

/**
 * Validate a floor plan's values against the blueprint the add-on serves.
 *
 * @param  array<string, mixed>  $values  The values, as the Control Panel submits them.
 * @return array<string, list<string>> The errors, by field; empty when the values pass.
 */
function floorPlanErrors(array $values): array
{
    $blueprint = Collection::find('floor_plans')?->entryBlueprint('floor_plan');
    expect($blueprint)->toBeInstanceOf(BlueprintObject::class);
    if (! $blueprint instanceof BlueprintObject) {
        return [];
    }

    try {
        $blueprint->fields()->addValues($values)->validator()->validate();
    } catch (ValidationException $validationException) {
        /** @var array<string, list<string>> $errors */
        $errors = $validationException->errors();

        return $errors;
    }

    return [];
}

it('orders a building\'s floors by their order, leaving out drafts and other buildings\' floors', function (): void {
    seedFloors();

    $floors = app(FloorPlanDirectory::class)->building('building-1');

    expect($floors)->not->toBeNull()
        ->and(array_map(fn ($floor): string => $floor->label.' '.$floor->slug, $floors->floors ?? []))->toBe(['Basement basement', 'Level 1 level-1', 'Level 2 level-2'])
        ->and($floors?->current)->toBe(0)
        ->and($floors?->fellBack)->toBeFalse();
});

it('orders floors with the same order by label, as a person reads it', function (): void {
    seedFloors();
    saveFloorPlan('floor-central-10', ['title' => 'Level 10', 'building' => ['building-1'], 'order' => 1, 'description' => 'Tenth.']);
    saveFloorPlan('floor-central-1a', ['title' => 'Level 1a', 'building' => ['building-1'], 'order' => 1, 'description' => 'Mezzanine.']);

    expect(switcherFloors(renderFloorPlans(['building' => 'building-1'])))->toBe(['Basement', 'Level 1', 'Level 1a', 'Level 10', 'Level 2']);
});

it('lists on each floor the building\'s places whose floor label matches, and the rest apart', function (): void {
    seedFloors();

    $floors = app(FloorPlanDirectory::class)->building('building-1');
    $titles = fn (array $places): array => array_map(fn (Place $place): string => $place->title, $places);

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

it('opens the floor a deep link names, in the site\'s layout', function (): void {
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

it('opens a building\'s page on its first floor', function (): void {
    seedFloors();

    $this->get('/campus/buildings/building-1')
        ->assertOk()
        ->assertSee('<title>Basement, Central Building floor plans</title>', false)
        ->assertSee('Loading dock and storage.')
        ->assertDontSee('data-floor-plans-fallback', false);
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

it('draws a floor\'s plan with its rooms, corridors and numbered places', function (): void {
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
        && str_contains($context['reason'], 'Feature 0 of the plan file is a Circle'));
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

it('points the plan field at the container the host names', function (): void {
    seedFloors();

    $entry = Entry::find('floor-central-1');
    $field = $entry?->blueprint()?->field('plan');

    expect($field?->get('container'))->toBe('floor_plan_files')
        ->and(Blueprint::find('collections.facilities::building')?->field('plan'))->toBeNull();
});
