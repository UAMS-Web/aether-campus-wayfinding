<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Field;
use Statamic\Fields\Value;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * The `{{ campus_map }}` tag renders the block's list of places, always, and the
 * map's controls and script over it only when a map style is configured.
 *
 * The points of interest are seeded by `tests/Support/campus.php` as
 * `uams-web/aether-campus` stores them, against its own blueprints and its
 * `resolved_coordinate` computed value.
 *
 * @command  vendor/bin/pest tests/Integration/CampusMapTagTest.php
 */

/**
 * The titles of the places the list shows, in order.
 *
 * @param  string  $html  The rendered block.
 * @return list<string> The titles.
 */
function listedTitles(string $html): array
{
    preg_match_all('/data-title="([^"]*)"/', $html, $matches);

    return array_map(html_entity_decode(...), $matches[1]);
}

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

it('labels the block with its heading, or a default', function (): void {
    seedCampus();

    // Expect the given heading, escaped, and the default without one
    expect(renderCampusMap(['heading' => 'Food & drink']))->toContain('>Food &amp; drink</h2>')
        ->and(renderCampusMap())->toContain('>Campus map</h2>');
});

it('gives each block on a page its own ids', function (): void {
    seedCampus();

    // Read the ids of two blocks rendered on one page
    preg_match_all('/<section class="campus-map" id="([^"]+)"/', renderCampusMap().renderCampusMap(), $ids);

    // Expect two blocks with different ids
    expect($ids[1])->toHaveCount(2)
        ->and(array_unique($ids[1]))->toHaveCount(2);
});

it('renders through the page builder view with the block fields', function (): void {
    seedCampus();

    // Render the block's page builder partial with its fields in scope
    $block = ['block_heading' => 'Where to eat', 'categories' => ['food'], 'start_building' => null, 'default_view' => 'list'];
    $html = (string) Antlers::parse('{{ partial:page_builder/uamsweb_block_campus_map }}', ['block' => $block] + $block, true);

    // Expect the heading and the two food places
    expect($html)->toContain('>Where to eat</h2>')
        ->and(listedTitles($html))->toBe(['Cafe 2', 'Cafe 10']);
});

it('reads the categories and starting building a page builder set passes as augmented field values', function (bool $toQuery): void {
    seedCampus();
    config(['aether-campus-wayfinding.map.style_url' => 'https://tiles.example.test/style.json']);
    config(['statamic.system.always_augment_to_query' => $toQuery]);

    // Build the values as the block's fieldset makes them, so the tag receives what Antlers hands it
    $categories = new Field('categories', ['type' => 'terms', 'taxonomies' => ['point_of_interest_categories']]);
    $building = new Field('start_building', ['type' => 'entries', 'collections' => ['facilities'], 'max_items' => 1]);
    $html = renderCampusMap([
        'categories' => new Value(['food'], 'categories', $categories->fieldtype()),
        'start_building' => new Value(['building-1'], 'start_building', $building->fieldtype()),
    ]);

    // Expect only the food places, and the map opening on the building
    expect(listedTitles($html))->toBe(['Cafe 2', 'Cafe 10'])
        ->and($html)->toContain('data-center-lat="10.0501" data-center-lng="-20.0201"');
})->with([
    'augmented to values' => [false],
    'augmented to queries' => [true],
]);

it('lists nothing, without failing, on a site that has no facilities collection', function (): void {
    // Render with no collection at all
    expect(renderCampusMap())->toContain('No places to show.');
});

it('leaves out a dated place that is scheduled or expired', function (string $future, string $past, string $hidden, string $shown): void {
    // Seed a dated collection, and a place on either side of now
    seedCampus($future, $past);
    saveFacility('poi-later', 'point_of_interest', ['title' => 'Later place'], date: now()->addDay());
    saveFacility('poi-earlier', 'point_of_interest', ['title' => 'Earlier place'], date: now()->subDay());

    // Expect the place on the private side left out and the other listed
    expect(listedTitles(renderCampusMap()))->not->toContain($hidden)->toContain($shown);
})->with([
    'scheduled' => ['private', 'public', 'Later place', 'Earlier place'],
    'expired' => ['public', 'private', 'Earlier place', 'Later place'],
]);

it('escapes a title inside the attributes the script reads', function (): void {
    seedCampus();
    config(['aether-campus-wayfinding.map.style_url' => 'https://tiles.example.test/style.json']);
    saveFacility('poi-quote', 'point_of_interest', ['title' => 'Say "hi" <b>', 'map' => ['lat' => 10.05, 'lng' => -20.02]]);

    $html = renderCampusMap();

    // Expect the quote and the markup escaped in the data attribute and the button text
    expect($html)->toContain('data-title="Say &quot;hi&quot; &lt;b&gt;"')
        ->toContain('Show Say &quot;hi&quot; &lt;b&gt; on the map')
        ->not->toContain('<b>');
});

it('offers no route form when the site has no walkways', function (): void {
    seedCampus();

    expect(renderCampusMap())->not->toContain('data-campus-map-route');
});

it('offers a hidden route form over every place in the directory when the site has walkways, with its script', function (): void {
    seedCampus();
    config()->set('aether-campus-wayfinding.routing.paths', 'walkways.geojson');
    config()->set('aether-campus-wayfinding.routing.directory_url', ' /places ');

    $html = renderCampusMap();

    // Expect the form to ask the endpoint, start hidden, and come before the list
    expect($html)->toMatch('#<form class="campus-map__route" action="/!/aether-campus-wayfinding/route" method="get"[^>]*data-campus-map-route\s+data-directory-url="/places"\s+hidden novalidate>#')
        ->and(strpos($html, 'data-campus-map-route'))->toBeLessThan((int) strpos($html, 'data-campus-map-list'))
        ->and($html)->toMatch('#data-campus-map-route-result hidden>#')
        ->and($html)->toContain('campus-map.js')
        ->and($html)->not->toContain('data-style-url');

    // Expect both choices to offer every listed place, buildings included, with a point when it has one
    preg_match('#<select id="campus-map-\d+-route-to"[^>]*>(.*?)</select>#s', $html, $match);
    preg_match_all('#<option value="([^"]*)"#', $match[1] ?? '', $values);
    expect($values[1])->toBe(['', 'poi-cafe-2', 'poi-cafe', 'building-1', 'building-2', 'poi-pharmacy'])
        ->and($match[1] ?? '')->toContain('<option value="building-1"  data-lat="10.0501" data-lng="-20.0201" >Central Building</option>')
        ->and($match[1] ?? '')->toContain('<option value="poi-cafe-2" >Cafe 2</option>')
        ->and(substr_count($html, 'data-campus-map-route-from'))->toBe(1);
});

it('leaves the directory link off the route form when none is configured', function (): void {
    seedCampus();
    config()->set('aether-campus-wayfinding.routing.paths', 'walkways.geojson');

    expect(renderCampusMap())->toContain('data-campus-map-route')->not->toContain('data-directory-url');
});
