<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Statamic\Fields\Value;
use UAMSWeb\Aether\CampusWayfinding\Tags\CampusMap;

/**
 * The campus map tag reads its `categories` and `start_building` parameters
 * from whatever a template passes: a list, a collection, a field value, a term
 * or an entry, or text.
 *
 * @command  vendor/bin/pest tests/Unit/CampusMapParametersTest.php
 */

/**
 * An object with a slug and an id, as a term or an entry has.
 *
 * @param  string  $key  The slug and the id.
 */
function campusMapItem(string $key): object
{
    return new readonly class($key)
    {
        public function __construct(private string $key) {}

        public function slug(): string
        {
            return $this->key;
        }

        public function id(): string
        {
            return $this->key;
        }
    };
}

it('reads category slugs from every shape a template passes', function (mixed $value, array $expected): void {
    // Expect the slugs, trimmed, without blanks or repeats, in the order given
    expect(CampusMap::slugs($value))->toBe($expected);
})->with([
    'null' => [null, []],
    'empty string' => ['', []],
    'one slug' => ['food', ['food']],
    'piped string' => [' food | services |food|', ['food', 'services']],
    'list' => [['food', '', 'services', 'food'], ['food', 'services']],
    'collection' => [new Collection(['food', 'services']), ['food', 'services']],
    'terms' => [[campusMapItem('food'), campusMapItem('services')], ['food', 'services']],
    'single term' => [campusMapItem('food'), ['food']],
    'field value' => [new Value(['food']), ['food']],
    'not text' => [[1, ['food'], true], []],
]);

it('reads a building id from every shape a template passes', function (mixed $value, ?string $expected): void {
    // Expect the id, trimmed, or null when none is given
    expect(CampusMap::id($value))->toBe($expected);
})->with([
    'null' => [null, null],
    'blank' => ['  ', null],
    'id' => [' building-1 ', 'building-1'],
    'list' => [['building-1', 'building-2'], 'building-1'],
    'empty list' => [[], null],
    'collection' => [new Collection([campusMapItem('building-1')]), 'building-1'],
    'empty collection' => [new Collection, null],
    'entry' => [campusMapItem('building-1'), 'building-1'],
    'field value' => [new Value('building-1'), 'building-1'],
    'not text' => [42, null],
]);
