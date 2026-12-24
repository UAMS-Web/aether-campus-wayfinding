<?php

declare(strict_types=1);

use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Taxonomy;
use Statamic\Taxonomies\Term as StatamicTerm;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\Tags\CampusMap;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * The `{{ campus_map }}` tag renders the block's list of places, always, and the
 * map's controls and script over it only when a map style is configured.
 *
 * The points of interest are seeded as `uams-web/aether-campus` stores them: in
 * its `facilities` collection under the `point_of_interest` blueprint, filed
 * under a `point_of_interest_categories` term, with a `resolved_coordinate`
 * computed value. That value is registered here as the place's own `map` point,
 * which is the first of the add-on's fallbacks.
 *
 * @command  vendor/bin/pest tests/Integration/CampusMapTagTest.php
 */

/**
 * Save one entry in the facilities collection.
 *
 * @param  string  $id  The entry id.
 * @param  string  $blueprint  The blueprint handle.
 * @param  array<string, mixed>  $data  The entry data.
 * @param  bool  $published  Whether the entry is published.
 */
function saveFacility(string $id, string $blueprint, array $data, bool $published = true): void
{
    /** @var StatamicEntry $entry */
    $entry = Entry::make();
    $entry->collection('facilities');
    $entry->blueprint($blueprint);
    $entry->id($id);
    $entry->slug($id);
    $entry->published($published);
    $entry->data($data);
    $entry->save();
}

/**
 * Seed two categories, a building, and four points of interest: two with a
 * point, one without, and one draft.
 */
function seedCampus(): void
{
    // Serve stand-ins for the two facilities blueprints the block reads, which the locked aether-campus release predates
    Blueprint::addNamespace('collections.facilities', (string) realpath(__DIR__.'/../Fixtures/blueprints/facilities'));

    // Make the collection and taxonomy findable, and resolve a coordinate the way aether-campus does for a place with its own point
    Collection::make('facilities')->save();
    Taxonomy::save(Taxonomy::make('point_of_interest_categories'));
    Collection::computed('facilities', 'resolved_coordinate', fn (StatamicEntry $entry): mixed => $entry->get('map'));

    // Save the two categories
    foreach (['food' => 'Food', 'services' => 'Patient services'] as $slug => $title) {
        $term = new StatamicTerm;
        $term->taxonomy('point_of_interest_categories');
        $term->slug($slug);
        $term->set('title', $title);
        $term->save();
    }

    // Save a building and the points of interest, out of title order
    saveFacility('building-1', 'building', ['title' => 'Central Building', 'map' => ['lat' => 34.7501, 'lng' => -92.3201]]);
    saveFacility('poi-pharmacy', 'point_of_interest', [
        'title' => 'Pharmacy',
        'category' => 'services',
        'floor_label' => 'Level 1',
        'short_description' => 'Prescriptions <and> refills.',
        'map' => ['lat' => 34.751, 'lng' => -92.321],
    ]);
    saveFacility('poi-cafe', 'point_of_interest', [
        'title' => 'Cafe 10',
        'category' => ['food'],
        'map' => ['lat' => 34.752, 'lng' => -92.322],
    ]);
    saveFacility('poi-cafe-2', 'point_of_interest', ['title' => 'Cafe 2', 'category' => 'food']);
    saveFacility('poi-draft', 'point_of_interest', ['title' => 'Draft place', 'category' => 'food'], published: false);
}

/**
 * Render the tag with parameters.
 *
 * @param  array<string, mixed>  $parameters  The tag's parameters.
 * @return string The rendered HTML.
 */
function renderCampusMap(array $parameters = []): string
{
    $tag = new CampusMap;
    $tag->setContext([]);
    $tag->setParameters($parameters);

    return $tag->index();
}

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
        ->toContain('src="http://localhost/vendor/aether-campus-wayfinding/frontend/campus-map.js"')
        ->toContain('href="http://localhost/vendor/aether-campus-wayfinding/frontend/campus-map.css"');

    // Expect a "show on the map" button for each place with a point, and none for the place without one
    expect(substr_count($html, 'data-campus-map-show'))->toBe(2)
        ->and($html)->toContain('Show Pharmacy on the map')
        ->not->toContain('Show Cafe 2 on the map');
});

it('gives each place with a point its coordinates, and the place without one none', function (): void {
    seedCampus();

    $html = renderCampusMap();

    // Expect the pharmacy's point on its list item, and no point on Cafe 2's
    expect($html)->toMatch('/data-place-id="poi-pharmacy"[^>]*data-lat="34.751" data-lng="-92.321"/')
        ->and(preg_match('/data-place-id="poi-cafe-2"[^>]*>/', $html, $item))->toBe(1)
        ->and($item[0] ?? '')->toContain('data-title="Cafe 2"')->not->toContain('data-lat');
});

it('opens the map on the starting building, and fits the places without one', function (mixed $building, bool $centered): void {
    seedCampus();
    config(['aether-campus-wayfinding.map.style_url' => 'https://tiles.example.test/style.json']);

    $html = renderCampusMap(['start_building' => $building]);

    // Expect the building's point only when a building with one is named
    expect(str_contains($html, 'data-center-lat="34.7501" data-center-lng="-92.3201"'))->toBe($centered)
        ->and(str_contains($html, 'data-center-lat'))->toBe($centered);
})->with([
    'by id' => ['building-1', true],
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
