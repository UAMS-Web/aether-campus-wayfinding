<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use UAMSWeb\Aether\CampusWayfinding\Directory\DirectorySearch;
use UAMSWeb\Aether\CampusWayfinding\Places\Place;

/*
 * The place directory's search: which places a text search and a category
 * keep, the categories offered, and how a request's query is read.
 */

/**
 * A place with a title, category and keywords.
 *
 * @param  string  $title  The title.
 * @param  ?string  $category  The category slug.
 * @param  list<string>  $keywords  The search keywords.
 */
function searchPlace(string $title, ?string $category = null, array $keywords = []): Place
{
    return new Place(
        id: Str::slug($title),
        title: $title,
        description: null,
        category: $category === null ? null : ucfirst($category),
        floor: null,
        lat: null,
        lng: null,
        categorySlug: $category,
        keywords: $keywords,
    );
}

/**
 * The titles of the places a search keeps.
 *
 * @param  DirectorySearch  $search  The search.
 * @return list<string> The titles.
 */
function searched(DirectorySearch $search): array
{
    $places = [
        searchPlace('Main Pharmacy', 'services', ['drugstore', 'prescriptions']),
        searchPlace('Café Rouge', 'food'),
        searchPlace('Cafe 2', 'food', ['coffee']),
        searchPlace('Central Building', 'building'),
        searchPlace('Chapel'),
    ];

    return array_map(static fn (Place $place): string => $place->title, $search->filter($places));
}

it('finds places whose name or keywords hold every word, in any order and any case', function (string $text, array $titles): void {
    expect(searched(new DirectorySearch($text)))->toBe($titles);
})->with([
    'nothing typed keeps every place' => ['', ['Main Pharmacy', 'Café Rouge', 'Cafe 2', 'Central Building', 'Chapel']],
    'part of a word' => ['pharm', ['Main Pharmacy']],
    'two words, out of order' => ['pharmacy MAIN', ['Main Pharmacy']],
    'a keyword' => ['drugstore', ['Main Pharmacy']],
    'a word in the name and one in the keywords' => ['main prescriptions', ['Main Pharmacy']],
    'one word found and one not' => ['main coffee', []],
    'without the accent' => ['cafe', ['Café Rouge', 'Cafe 2']],
    'with an accent the name lacks' => ['café 2', ['Cafe 2']],
    'extra spaces' => ['   cafe    2  ', ['Cafe 2']],
    'nothing found' => ['xylophone', []],
]);

it('puts a place whose own name matches before one that matches by a keyword', function (): void {
    $places = [
        searchPlace('Annex', keywords: ['Main Tower']),
        searchPlace('Main Lobby', keywords: ['tower']),
        searchPlace('Tower, Main'),
        searchPlace('Zoo', keywords: ['main', 'tower']),
    ];

    expect(array_map(static fn (Place $place): string => $place->title, new DirectorySearch('main tower')->filter($places)))
        ->toBe(['Tower, Main', 'Annex', 'Main Lobby', 'Zoo']);
});

it('keeps only the category chosen, with or without words', function (): void {
    expect(searched(new DirectorySearch('', 'food')))->toBe(['Café Rouge', 'Cafe 2'])
        ->and(searched(new DirectorySearch('coffee', 'food')))->toBe(['Cafe 2'])
        ->and(searched(new DirectorySearch('pharmacy', 'food')))->toBe([])
        ->and(searched(new DirectorySearch('', 'no-such-category')))->toBe([]);
});

it('offers each category once, by title, leaving out places with none', function (): void {
    $places = [
        searchPlace('A', 'services'),
        searchPlace('B', 'food'),
        searchPlace('C', 'food'),
        searchPlace('D'),
        new Place('e', 'E', null, null, null, null, null, categorySlug: 'untitled'),
        // Last by its slug, first by its title
        new Place('f', 'F', null, 'Aardvark house', null, null, null, categorySlug: 'zoo'),
    ];

    expect(DirectorySearch::categories($places))->toBe(['zoo' => 'Aardvark house', 'food' => 'Food', 'services' => 'Services', 'untitled' => 'untitled']);
});

it('reads the search from a request query, trimmed and cut to length', function (mixed $text, mixed $category, string $readText, string $readCategory, bool $active): void {
    $search = DirectorySearch::fromQuery($text, $category);

    expect($search->text)->toBe($readText)
        ->and($search->category)->toBe($readCategory)
        ->and($search->active())->toBe($active);
})->with([
    'nothing asked' => [null, null, '', '', false],
    'blank fields' => ['  ', ' ', '', '', false],
    'text and a category' => [' cafe ', ' food ', 'cafe', 'food', true],
    'a category alone' => [null, 'food', '', 'food', true],
    'a list where text belongs' => [['cafe'], ['food'], '', '', false],
    'text too long' => [str_repeat('é', 250), null, str_repeat('é', 200), '', true],
]);
