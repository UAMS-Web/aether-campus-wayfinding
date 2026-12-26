<?php

declare(strict_types=1);

use Carbon\CarbonInterface;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Entry;
use Statamic\Facades\Fieldset;
use Statamic\Facades\Taxonomy;
use Statamic\Taxonomies\Term as StatamicTerm;
use UAMSWeb\Aether\CampusWayfinding\Tags\CampusMap;

/*
 * Campus content for the tests that render the campus map block: the integration
 * tests of its tag, and the pages the browser tests open. Each seeds what
 * `uams-web/aether-campus` stores, in its `points_of_interest` collection and
 * `point_of_interest_categories` taxonomy, against that add-on's own blueprints.
 */

/**
 * Save one entry in the `points_of_interest` collection.
 *
 * @param  string  $id  The entry id.
 * @param  string  $blueprint  The blueprint handle.
 * @param  array<string, mixed>  $data  The entry data.
 * @param  bool  $published  Whether the entry is published.
 * @param  ?CarbonInterface  $date  The entry's date, for a dated collection.
 */
function saveFacility(string $id, string $blueprint, array $data, bool $published = true, ?CarbonInterface $date = null): void
{
    /** @var StatamicEntry $entry */
    $entry = Entry::make();
    $entry->collection('points_of_interest');
    $entry->blueprint($blueprint);
    $entry->id($id);
    $entry->slug($id);
    $entry->published($published);
    $entry->data($data);
    if ($date instanceof CarbonInterface) {
        $entry->date($date);
    }
    $entry->save();
}

/**
 * Seed two categories, a building, and four points of interest: two with a
 * point, one without, and one draft.
 */
function seedCampus(?string $future = null, ?string $past = null): void
{
    // Serve stand-ins for the host fieldsets the aether-campus campus blueprints import from
    Fieldset::setDirectory((string) realpath(__DIR__.'/../Fixtures/fieldsets'));

    // Make the collection and taxonomy findable; aether-campus serves their blueprints and `resolved_coordinate`
    $collection = new StatamicCollection;
    $collection->handle('points_of_interest');
    if ($future !== null && $past !== null) {
        // A `private` side makes an entry dated on it scheduled (future) or expired (past), while it stays published
        $collection->dated(true);
        $collection->futureDateBehavior($future);
        $collection->pastDateBehavior($past);
    }
    $collection->save();
    Taxonomy::save(Taxonomy::make('point_of_interest_categories'));

    // Save the two categories
    foreach (['food' => 'Food', 'services' => 'Patient services'] as $slug => $title) {
        $term = new StatamicTerm;
        $term->taxonomy('point_of_interest_categories');
        $term->slug($slug);
        $term->set('title', $title);
        $term->save();
    }

    // Save a building and the points of interest, out of title order
    saveFacility('building-1', 'building', ['title' => 'Central Building', 'map' => ['lat' => 10.0501, 'lng' => -20.0201]]);
    saveFacility('building-2', 'building', ['title' => 'Old Building', 'map' => ' 10.0601 , -20.0301 ']);
    saveFacility('poi-pharmacy', 'point_of_interest', [
        'title' => 'Pharmacy',
        'category' => 'services',
        'floor_label' => 'Level 1',
        'short_description' => 'Prescriptions <and> refills.',
        'map' => ['lat' => 10.051, 'lng' => -20.021],
    ]);
    saveFacility('poi-cafe', 'point_of_interest', [
        'title' => 'Cafe 10',
        'category' => ['food'],
        'map' => ['lat' => 10.052, 'lng' => -20.022],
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
