<?php

declare(strict_types=1);

use Statamic\Actions\DuplicateEntry;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Entry;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorCodes;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * What the Control Panel's Duplicate action copies of a QR code start point
 * and of a beacon. Seeded by `seedAnchors()` (tests/Support/anchors.php) and
 * `seedBeacons()` (tests/Support/beacons.php).
 *
 * @command  vendor/bin/pest tests/Integration/DuplicatedEntriesTest.php
 */

/**
 * Duplicate an entry as the Control Panel does.
 *
 * @param  string  $collection  The collection's handle.
 * @param  string  $id  The entry's id.
 * @return StatamicEntry The copy.
 */
function duplicateOf(string $collection, string $id): StatamicEntry
{
    (new DuplicateEntry)->run(collect([anchorEntry($id)]), []);

    foreach (Entry::whereCollection($collection) as $entry) {
        if ($entry instanceof StatamicEntry && $entry->get('duplicated_from') === $id) {
            return $entry;
        }
    }

    throw new LogicException("No copy of {$id}.");
}

it('gives a duplicated start point a code of its own, and leaves the printed one alone', function (): void {
    seedAnchors();

    $copy = duplicateOf('campus_anchors', 'anchor-clinic');
    $code = $copy->get('code');

    // The rest of the entry is copied, so the copy is the one Statamic made
    expect($copy->get('place'))->toBe(['poi-clinic'])
        ->and($code)->toBeString()->not->toBe('k7m2p9qx')
        ->and(AnchorCodes::normalize(is_string($code) ? $code : ''))->toBe($code)
        ->and(anchorEntry('anchor-clinic')->get('code'))->toBe('k7m2p9qx');
});

it('gives a duplicated beacon no identifier, so publishing it lists nothing twice', function (): void {
    seedBeacons();
    $before = $this->getJson('/!/aether-campus-wayfinding/beacons')->assertOk()->json('beacons');

    $copy = duplicateOf('campus_beacons', 'beacon-pharmacy');
    $copy->published(true);
    $copy->save();

    expect($copy->get('place'))->toBe(['poi-pharmacy'])
        ->and($copy->get('identifier'))->toBeNull()
        ->and($before)->toHaveCount(2)
        ->and($this->getJson('/!/aether-campus-wayfinding/beacons')->assertOk()->json('beacons'))->toBe($before);
});
