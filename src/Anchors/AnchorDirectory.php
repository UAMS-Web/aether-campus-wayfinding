<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Anchors;

use Statamic\Entries\Entry;
use Statamic\Events\EntrySaving;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\Site;
use Statamic\Sites\Site as SiteObject;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\BuildingFloors;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlanDirectory;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlanPage;
use UAMSWeb\Aether\CampusWayfinding\Places\Place;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;

/**
 * The QR code start points in the `campus_anchors` collection the host
 * creates, whose blueprint the add-on serves.
 *
 * An anchor is in use when its entry is this site's and published, it is not
 * retired, and the place it names is one the directory lists. Any other code,
 * including one nobody issued, is answered the same way, so a page never says
 * whether a code ever existed. On a multisite host one code serves every site
 * the anchor is localized to, and a localization takes what it does not hold
 * from its origin.
 */
final readonly class AnchorDirectory
{
    /**
     * The collection the anchors are kept in.
     */
    public const string COLLECTION = 'campus_anchors';

    /**
     * @param  PlaceDirectory  $places  The place directory.
     * @param  FloorPlanDirectory  $floors  The floor plans.
     */
    public function __construct(private PlaceDirectory $places, private FloorPlanDirectory $floors) {}

    /**
     * The anchor in use with a code.
     *
     * @param  string  $code  The code from the address, in any case.
     * @return ?Anchor The anchor, or null when no anchor in use has that code.
     */
    public function find(string $code): ?Anchor
    {
        // Read only what could be a code, from the collection when the host has it
        $code = AnchorCodes::normalize($code);
        if ($code === null || Collection::find(self::COLLECTION) === null) {
            return null;
        }

        $place = $this->placeMarked(self::withCode($code));

        return $place instanceof Place ? new Anchor($code, $place, $this->floorUrl($place)) : null;
    }

    /**
     * Every code in use, in code order, with the id of the place it marks.
     *
     * A code is listed exactly when `find()` finds it; its place id is the one
     * the places endpoint gives for that place.
     *
     * @return list<array{code: string, place: string}> The rows.
     */
    public function rows(): array
    {
        // A host without the collection has no codes
        if (Collection::find(self::COLLECTION) === null) {
            return [];
        }

        // Keep each code in use once, with the listed place it marks; the first entry with a code answers for it, as in find()
        $seen = [];
        $rows = [];
        foreach (Entries::whereCollection(self::COLLECTION) as $entry) {
            $code = $entry instanceof Entry ? self::text($entry->get('code')) : null;
            if ($code === null || isset($seen[$code]) || AnchorCodes::normalize($code) !== $code) {
                continue;
            }
            $seen[$code] = true;
            $place = $this->placeMarked($entry);
            if ($place instanceof Place) {
                $rows[] = ['code' => $code, 'place' => $place->id];
            }
        }

        // The same order on every read; strcmp, since a code can look like a number
        usort($rows, static fn (array $a, array $b): int => strcmp($a['code'], $b['code']));

        return $rows;
    }

    /**
     * Give an anchor its code when it is first saved, and never change it. A
     * localization has its origin's code, so it is given none of its own.
     *
     * @param  EntrySaving  $event  The entry being saved.
     */
    public static function assignCode(EntrySaving $event): void
    {
        // Leave every other entry, and an anchor that has its code
        $entry = $event->entry;
        if (! $entry instanceof Entry || $entry->collectionHandle() !== self::COLLECTION || self::text($entry->value('code')) !== null) {
            return;
        }

        $entry->set('code', AnchorCodes::unused(static fn (string $code): bool => self::withCode($code) instanceof Entry));
    }

    /**
     * The place an anchor marks on this site, when the anchor is in use here.
     *
     * @param  ?Entry  $entry  Any localization of the anchor.
     * @return ?Place The place as the directory lists it, or null when the anchor is not in use.
     */
    private function placeMarked(?Entry $entry): ?Place
    {
        // Find this site's entry for the anchor, and keep it only when it is in use
        $entry = self::onThisSite($entry);
        if (! $entry instanceof Entry || ! self::live($entry) || filter_var($entry->value('retired'), FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        // Find the place it is posted at, as the directory lists it
        $id = PlaceDirectory::reference($entry->value('place'));

        return $id === null ? null : ($this->places->find(PlaceDirectory::onThisSite($id))['place'] ?? null);
    }

    /**
     * The anchor entry with a code, in any site and any status.
     *
     * @param  string  $code  The code, as stored.
     */
    private static function withCode(string $code): ?Entry
    {
        foreach (Entries::whereCollection(self::COLLECTION) as $entry) {
            if ($entry instanceof Entry && self::text($entry->get('code')) === $code) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * The current site's localization of an anchor.
     *
     * @param  ?Entry  $entry  Any localization of it.
     */
    private static function onThisSite(?Entry $entry): ?Entry
    {
        $root = $entry?->root();
        $current = Site::current();
        $here = $root instanceof Entry && $current instanceof SiteObject ? $root->in($current->handle()) : null;

        return $here instanceof Entry ? $here : null;
    }

    /**
     * The address of the floor plan page that shows a place: its floor, or a
     * building's first floor; null when no floor plan shows it.
     *
     * @param  Place  $place  The place.
     */
    private function floorUrl(Place $place): ?string
    {
        // A point of interest is on its building's floors; a facility is the building itself
        $building = $this->floors->building($place->building ?? $place->id);
        if (! $building instanceof BuildingFloors || $building->floors === []) {
            return null;
        }
        if ($place->building === null) {
            return FloorPlanPage::url($building->slug);
        }

        // The floor whose places include this one
        foreach ($building->floors as $floor) {
            foreach ($floor->places as $listed) {
                if ($listed->id === $place->id) {
                    return FloorPlanPage::url($building->slug, $floor->slug);
                }
            }
        }

        return null;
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
