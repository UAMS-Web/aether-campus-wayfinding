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
 * The `{{ campus_map }}` block beyond its list: its labels and ids, the page
 * builder's field values, dated places, escaping, and the route form it
 * offers when the site has walkways.
 *
 * @command  vendor/bin/pest tests/Integration/CampusMapBlockTest.php
 */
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
    config(['aether-campus-wayfinding.map.style_url' => 'https://tiles.example.test/style.json']);

    // Render the block's page builder partial with its fields in scope
    $block = ['block_heading' => 'Where to eat', 'categories' => ['food'], 'start_building' => 'building-1', 'default_view' => 'list'];
    $html = (string) Antlers::parse('{{ partial:page_builder/uamsweb_block_campus_map }}', ['block' => $block] + $block, true);

    // Expect the heading, the two food places, and the map closed and centered on the building
    expect($html)->toContain('>Where to eat</h2>', 'data-default-view="list"', 'data-center-lat="10.0501"')
        ->and(listedTitles($html))->toBe(['Cafe 2', 'Cafe 10']);
});

it('reads the categories and starting building a page builder set passes as augmented field values', function (bool $toQuery): void {
    seedCampus();
    config(['aether-campus-wayfinding.map.style_url' => 'https://tiles.example.test/style.json']);
    config(['statamic.system.always_augment_to_query' => $toQuery]);

    // Build the values as the block's fieldset makes them, so the tag receives what Antlers hands it
    $categories = new Field('categories', ['type' => 'terms', 'taxonomies' => ['point_of_interest_categories']]);
    $building = new Field('start_building', ['type' => 'entries', 'collections' => ['points_of_interest'], 'max_items' => 1]);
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

it('lists nothing, without failing, on a site that has no points of interest collection', function (): void {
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
