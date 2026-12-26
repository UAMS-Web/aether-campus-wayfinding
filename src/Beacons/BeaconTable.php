<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Beacons;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\Site;
use Statamic\Sites\Site as SiteObject;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;

/**
 * The beacons in the `campus_beacons` collection the host creates, whose
 * blueprint the add-on serves: one row per beacon, with the identifier it
 * broadcasts and the id of the place it marks.
 *
 * The table is read whole, never by identifier, so a phone downloads all of it
 * and matches the beacon it hears without saying which one that is.
 */
final readonly class BeaconTable
{
    /**
     * The collection the beacons are kept in.
     */
    public const string COLLECTION = 'campus_beacons';

    /**
     * @param  PlaceDirectory  $places  The place directory.
     */
    public function __construct(private PlaceDirectory $places) {}

    /**
     * Every beacon in use, in identifier order.
     *
     * A beacon is in use when its entry is this site's and published, its
     * identifier is not blank, and the place it marks is one the directory
     * lists; its place id is the one the places endpoint gives for that place.
     *
     * @return list<array{beacon: string, place: string}> The rows.
     */
    public function rows(): array
    {
        // A host without the collection has no beacons
        if (Collection::find(self::COLLECTION) === null) {
            return [];
        }

        // Keep each beacon in use, with the listed place it marks
        $rows = [];
        foreach (Entries::whereCollection(self::COLLECTION) as $entry) {
            $beacon = $entry instanceof Entry && self::live($entry) ? self::text($entry->value('identifier')) : null;
            $place = $beacon === null ? null : PlaceDirectory::reference($entry->value('place'));
            $found = $place === null ? null : $this->places->find(PlaceDirectory::onThisSite($place));
            if ($beacon !== null && $found !== null) {
                $rows[] = ['beacon' => $beacon, 'place' => $found['place']->id];
            }
        }

        // The same order on every read
        usort($rows, static fn (array $a, array $b): int => [$a['beacon'], $a['place']] <=> [$b['beacon'], $b['place']]);

        return $rows;
    }

    /**
     * Whether an entry is this site's, and live now.
     *
     * @param  Entry  $entry  The entry.
     */
    private static function live(Entry $entry): bool
    {
        $current = Site::current();

        return $current instanceof SiteObject && $entry->locale() === $current->handle() && $entry->status() === 'published';
    }

    /**
     * Narrow a value to text that is not blank.
     *
     * @param  mixed  $value  The value to read.
     */
    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
