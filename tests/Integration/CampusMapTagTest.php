<?php

declare(strict_types=1);

use Statamic\Fields\Value;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * The `{{ campus_map }}` tag renders the block's list of places, always, and the
 * map's controls and script over it only when a map style is configured.
 *
 * The points of interest are seeded by `tests/Support/campus.php` as
 * `uams-web/aether-campus` stores them, against its own blueprints and its
 * `resolved_coordinate` computed value. The block's labels and ids, the page
 * builder, dated places, escaping and the route form are in
 * CampusMapBlockTest, so neither class holds up a parallel run.
 *
 * @command  vendor/bin/pest tests/Integration/CampusMapTagTest.php
 */
it('lists every published point of interest in natural title order, and nothing else', function (): void {
    seedCampus();

    // Expect the three published places, Cafe 2 before Cafe 10, and neither the building nor the draft
    expect(listedTitles(renderCampusMap()))->toBe(['Cafe 2', 'Cafe 10', 'Pharmacy']);
});

it('shows each place with its category, floor and description, escaped', function (): void {
    seedCampus();

    $html = renderCampusMap();

    // Expect the text a person reads, with the description's markup escaped
    expect($html)->toContain('<h3 class="campus-map__place-title">Pharmacy</h3>')
        ->toContain('Category: Patient services')
        ->toContain('Floor: Level 1')
        ->toContain('Prescriptions &lt;and&gt; refills.')
        ->not->toContain('<and>');
});

it('narrows the list to the chosen categories, given as a list or a string', function (array|string $categories): void {
    seedCampus();

    // Expect only the two food places
    expect(listedTitles(renderCampusMap(['categories' => $categories])))->toBe(['Cafe 2', 'Cafe 10']);
})->with([
    'list' => [['food']],
    'string' => ['food|'],
]);

it('renders the list alone, with no map, controls or script, when no map style is set', function (): void {
    seedCampus();
    config(['aether-campus-wayfinding.map.style_url' => null]);

    $html = renderCampusMap();

    // Expect the list and none of the map
    expect($html)->toContain('data-campus-map-list')
        ->not->toContain('data-style-url')
        ->not->toContain('data-campus-map-canvas')
        ->not->toContain('data-campus-map-controls')
        ->not->toContain('data-campus-map-show')
        ->not->toContain('<script');
});

it('renders the map hidden behind the list, with its script, when a map style is set', function (): void {
    seedCampus();
    config(['aether-campus-wayfinding.map.style_url' => ' https://tiles.example.test/style.json ']);

    $html = renderCampusMap();

    // Expect the trimmed style, the hidden controls and canvas, and the published script and stylesheet
    expect($html)->toContain('data-style-url="https://tiles.example.test/style.json"')
        ->toMatch('/<div class="campus-map__controls" data-campus-map-controls hidden>/')
        ->toMatch('/data-campus-map-canvas hidden>/')
        ->toMatch('#src="http://localhost/vendor/aether-campus-wayfinding/frontend/campus-map\.js\?v=[0-9a-f]{12}"#')
        ->toMatch('#href="http://localhost/vendor/aether-campus-wayfinding/frontend/campus-map\.css\?v=[0-9a-f]{12}"#');

    // Expect a "show on the map" button for each place with a point, and none for the place without one
    expect(substr_count($html, 'data-campus-map-show'))->toBe(2)
        ->and($html)->toContain('Show Pharmacy on the map')
        ->not->toContain('Show Cafe 2 on the map');
});

it('gives each place with a point its coordinates, and the place without one none', function (): void {
    seedCampus();

    $html = renderCampusMap();

    // Expect the pharmacy's point on its list item, and no point on Cafe 2's
    expect($html)->toMatch('/data-place-id="poi-pharmacy"[^>]*data-lat="10.051" data-lng="-20.021"/')
        ->and(preg_match('/data-place-id="poi-cafe-2"[^>]*>/', $html, $item))->toBe(1)
        ->and($item[0] ?? '')->toContain('data-title="Cafe 2"')->not->toContain('data-lat');
});

it('places a point of interest with no point of its own at its building', function (): void {
    seedCampus();
    saveFacility('poi-desk', 'point_of_interest', ['title' => 'Help Desk', 'category' => 'services', 'building' => ['building-1']]);

    // Expect the building's main entrance point, which aether-campus resolves for the place
    expect(renderCampusMap())->toMatch('/data-place-id="poi-desk"[^>]*data-lat="10.0501" data-lng="-20.0201"/');
});

it('opens the map on the starting building, and fits the places without one', function (mixed $building, ?bool $centered): void {
    seedCampus();
    config(['aether-campus-wayfinding.map.style_url' => 'https://tiles.example.test/style.json']);

    $html = renderCampusMap(['start_building' => $building]);

    // Expect the building's point only when a building with one is named; null marks the building whose point is stored as text
    if ($centered === null) {
        expect($html)->toContain('data-center-lat="10.0601" data-center-lng="-20.0301"');

        return;
    }

    expect(str_contains($html, 'data-center-lat="10.0501" data-center-lng="-20.0201"'))->toBe($centered)
        ->and(str_contains($html, 'data-center-lat'))->toBe($centered);
})->with([
    'by id' => ['building-1', true],
    'stored as text' => ['building-2', null],
    'as a list' => [['building-1'], true],
    'none' => [null, false],
    'missing' => ['no-such-building', false],
    'without a point' => ['poi-cafe-2', false],
]);

it('opens on the map unless the block asks for the list', function (?string $view, string $expected): void {
    seedCampus();
    config(['aether-campus-wayfinding.map.style_url' => 'https://tiles.example.test/style.json']);

    // Expect the view the script reads
    expect(renderCampusMap(['default_view' => $view]))->toContain('data-default-view="'.$expected.'"');
})->with([
    'list' => ['list', 'list'],
    'map' => ['map', 'map'],
    'unset' => [null, 'map'],
    'unknown' => ['satellite', 'map'],
]);

it('says so when no place matches', function (): void {
    seedCampus();

    // Expect the empty message and no list
    expect(renderCampusMap(['categories' => ['parking']]))->toContain('No places to show.')
        ->not->toContain('data-campus-map-list');
});
