<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Places;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\Site;
use Statamic\Facades\Term;
use Statamic\Fields\Blueprint;
use Statamic\Sites\Site as SiteObject;
use Statamic\Taxonomies\LocalizedTerm;

/**
 * Reads the points of interest that `uams-web/aether-campus` keeps in its
 * `facilities` collection, in the one order the block's list and map share.
 *
 * The coordinate is the `resolved_coordinate` computed value that add-on gives
 * each point of interest: its own map point, otherwise its building's main
 * entrance. A place with neither is still listed, and has no marker.
 */
final class PlaceDirectory
{
    /**
     * The collection that holds the points of interest.
     */
    public const string COLLECTION = 'facilities';

    /**
     * The blueprint of a point of interest in that collection.
     */
    public const string BLUEPRINT = 'point_of_interest';

    /**
     * The taxonomy a point of interest is filed under.
     */
    public const string TAXONOMY = 'point_of_interest_categories';

    /**
     * The published points of interest, sorted by title.
     *
     * @param  list<string>  $categories  Category slugs to keep; empty keeps every place.
     * @return list<Place> The places, in list order.
     */
    public function places(array $categories = []): array
    {
        // A site without the facilities collection has no places
        if (Collection::find(self::COLLECTION) === null) {
            return [];
        }

        // Read the current site's live points of interest from the facilities collection
        $current = Site::current();
        $site = $current instanceof SiteObject ? $current->handle() : null;
        $places = [];
        foreach (Entries::whereCollection(self::COLLECTION) as $entry) {
            // Skip anything that is not this site's entry, live now: a dated entry can be published yet scheduled or expired
            if (! $entry instanceof Entry || $entry->locale() !== $site || $entry->status() !== 'published') {
                continue;
            }
            $blueprint = $entry->blueprint();
            if (! $blueprint instanceof Blueprint || $blueprint->handle() !== self::BLUEPRINT) {
                continue;
            }

            // Skip a place outside the chosen categories
            $term = $this->category($entry);
            if ($categories !== [] && ($term === null || ! in_array($term['slug'], $categories, true))) {
                continue;
            }

            $places[] = $this->place($entry, $term);
        }

        // Sort by title as a person reads it, then by id so equal titles keep one order
        usort($places, fn (Place $a, Place $b): int => strnatcasecmp($a->title, $b->title) ?: strcmp($a->id, $b->id));

        return $places;
    }

    /**
     * The coordinate of a building's main entrance, for where the map opens.
     *
     * @param  ?string  $id  The building's entry id.
     * @return array{lat: float, lng: float}|null The point, or null when there is no building or it has no point.
     */
    public function buildingPoint(?string $id): ?array
    {
        // Load the building, if one is named
        $building = $id === null || $id === '' ? null : Entries::find($id);
        if (! $building instanceof Entry) {
            return null;
        }

        return self::point($building->get('map'));
    }

    /**
     * Build a place from its entry.
     *
     * @param  Entry  $entry  The point of interest.
     * @param  array{slug: string, title: ?string}|null  $term  Its category, if any.
     */
    private function place(Entry $entry, ?array $term): Place
    {
        // Read the coordinate the campus add-on resolves
        $point = self::point($entry->getComputed('resolved_coordinate'));

        // Read the id, which keys the list item and the marker, and is the title of last resort
        $id = self::text($entry->id()) ?? '';

        return new Place(
            id: $id,
            title: self::text($entry->get('title')) ?? $id,
            description: self::text($entry->get('short_description')),
            category: $term['title'] ?? null,
            floor: self::text($entry->get('floor_label')),
            lat: $point['lat'] ?? null,
            lng: $point['lng'] ?? null,
        );
    }

    /**
     * The slug and title of the category a point of interest is filed under.
     *
     * @param  Entry  $entry  The point of interest.
     * @return array{slug: string, title: ?string}|null The category, or null when none is stored or it cannot be loaded.
     */
    private function category(Entry $entry): ?array
    {
        // Read the stored slug: the field holds one term, stored as a string or a one-item list
        $stored = $entry->get('category');
        $slug = is_array($stored) ? ($stored[0] ?? null) : $stored;
        if (! is_string($slug) || $slug === '') {
            return null;
        }

        // Load the term from the category taxonomy
        $term = Term::find(self::TAXONOMY.'::'.$slug);
        if (! $term instanceof LocalizedTerm) {
            return null;
        }

        return ['slug' => $slug, 'title' => self::text($term->title())];
    }

    /**
     * Narrow a stored or computed value to a point with numeric `lat` and `lng`.
     *
     * A building's `map` field can still hold the older `"lat, lng"` text form,
     * which aether-fieldtypes' GPS field reads as well.
     *
     * @param  mixed  $value  The value to read.
     * @return array{lat: float, lng: float}|null The point, or null when the value is not one.
     */
    private static function point(mixed $value): ?array
    {
        // Read the text form as its two numbers
        if (is_string($value) && preg_match('/^\s*(-?[0-9]+(?:\.[0-9]+)?)\s*,\s*(-?[0-9]+(?:\.[0-9]+)?)\s*$/', $value, $parts) === 1) {
            $value = ['lat' => $parts[1], 'lng' => $parts[2]];
        }

        // Refuse anything without a numeric latitude and longitude
        if (! is_array($value) || ! is_numeric($value['lat'] ?? null) || ! is_numeric($value['lng'] ?? null)) {
            return null;
        }

        return ['lat' => (float) $value['lat'], 'lng' => (float) $value['lng']];
    }

    /**
     * Narrow a value to text that is not blank.
     *
     * @param  mixed  $value  The value to read.
     */
    private static function text(mixed $value): ?string
    {
        // Keep a string with something in it, trimmed
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
