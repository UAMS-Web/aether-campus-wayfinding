<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Places;

use Illuminate\Support\Facades\Log;
use Statamic\Entries\Entry;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\Site;
use Statamic\Facades\Term;
use Statamic\Fields\Blueprint;
use Statamic\Sites\Site as SiteObject;
use Statamic\Taxonomies\LocalizedTerm;
use UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityAddress;
use UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityParking;

/**
 * Reads the places `uams-web/aether-campus` keeps in its `points_of_interest`
 * collection, in one list and one shape, without copying any of them: every
 * facility (buildings, building complexes and divisions, parking facilities and
 * areas) and every point of interest.
 *
 * A point of interest's coordinate is the `resolved_coordinate` computed value
 * that add-on gives it: its own map point, otherwise its building's main
 * entrance. A facility's is its own `map` point, its main entrance, or the point
 * of the entrance a building records as its main one. A place with
 * neither is still listed, and has no marker. A facility's address and parking
 * come from the resolvers that add-on binds, which fill in what an entry
 * inherits from the facility it sits in. Resolve the directory from the
 * container, which needs that add-on's provider booted, as it is wherever the
 * add-on is installed.
 *
 * Other packages add places through `PlaceSources`. A supplied place that names
 * a campus building is that building: it is listed once, under the building's
 * id, with the supplied name and web page and the building's everything else,
 * and either id finds it.
 */
final readonly class PlaceDirectory
{
    /**
     * The collection that holds every place: buildings, parking and points of interest.
     */
    public const string COLLECTION = 'points_of_interest';

    /**
     * The blueprint of a point of interest in that collection.
     */
    public const string BLUEPRINT = 'point_of_interest';

    /**
     * The kind of a supplied place that is no campus building.
     */
    public const string SUPPLIED = 'supplied';

    /**
     * The blueprint of a building, which a supplied place may name as itself.
     */
    private const string BUILDING = 'building';

    /**
     * The taxonomy a point of interest is filed under.
     */
    public const string TAXONOMY = 'point_of_interest_categories';

    /**
     * @param  ResolvesFacilityAddress  $addresses  The resolver `aether-campus` binds for a facility's address.
     * @param  ResolvesFacilityParking  $parking  The resolver `aether-campus` binds for a facility's parking.
     * @param  PlaceSources  $sources  The places other packages supply.
     */
    public function __construct(
        private ResolvesFacilityAddress $addresses,
        private ResolvesFacilityParking $parking,
        private PlaceSources $sources,
    ) {}

    /**
     * The published places, sorted by title.
     *
     * A category is a point of interest's term slug or a facility's blueprint
     * handle, so `['food', 'parking_facility']` keeps the food places and the
     * parking facilities. A supplied place has none unless it is a building. The two share one set of names: a term whose slug is a
     * blueprint handle, such as `building`, matches both.
     *
     * @param  list<string>  $categories  Category slugs to keep; empty keeps every place.
     * @param  list<string>  $kinds  Kinds to keep, each a blueprint handle or `SUPPLIED` for every supplied place, the buildings listed under one included; empty keeps every kind.
     * @return list<Place> The places, in list order.
     */
    public function places(array $categories = [], array $kinds = []): array
    {
        // Read the current site's live places from the campus collection, when the site has it
        $places = [];
        foreach (Collection::find(self::COLLECTION) === null ? [] : Entries::whereCollection(self::COLLECTION) as $entry) {
            // Skip anything that is not a listed place, or not of the kinds asked for
            $listed = self::listed($entry);
            if ($listed === null || ($kinds !== [] && ! in_array($listed[1], $kinds, true) && (! in_array(self::SUPPLIED, $kinds, true) || ! $this->suppliedAs($listed[0], $listed[1]) instanceof SuppliedPlace))) {
                continue;
            }

            // Skip a place outside the chosen categories
            [$entry, $kind, $blueprint] = $listed;
            $term = $this->category($entry, $kind, $blueprint);
            if ($categories !== [] && ($term === null || ! in_array($term['slug'], $categories, true))) {
                continue;
            }

            $places[] = $this->build($entry, $kind, $term);
        }

        // Add the supplied places that are no campus building; they have no category
        if ($categories === [] && ($kinds === [] || in_array(self::SUPPLIED, $kinds, true))) {
            $places = [...$places, ...array_values($this->supplied()['own'])];
        }

        // Sort by title as a person reads it, then by id so equal titles keep one order
        usort($places, fn (Place $a, Place $b): int => strnatcasecmp($a->title, $b->title) ?: strcmp($a->id, $b->id));

        return $places;
    }

    /**
     * One listed place, by its entry id or its supplied identifier.
     *
     * A place is found only when `places()` would list it: an entry of this
     * site in the campus collection, live now, or a supplied place. The
     * identifier of a supplied place that is a building finds the building.
     *
     * @param  string  $id  The place's id.
     * @return array{place: Place, entry: ?Entry}|null The place and its entry, or null when no listed place has that id. A supplied place that is not listed as a building has the entry of the building it names, or none.
     */
    public function find(string $id): ?array
    {
        // Load the entry, and keep it only when it is a listed place
        $listed = self::campus($id);
        if ($listed === null) {
            // Otherwise look for a supplied place, or the building it is
            $supplied = $this->supplied();
            if (isset($supplied['own'][$id])) {
                return ['place' => $supplied['own'][$id], 'entry' => self::campus($supplied['aliases'][$id] ?? '')[0] ?? null];
            }
            $listed = self::campus($supplied['aliases'][$id] ?? '');
        }
        if ($listed === null) {
            return null;
        }

        // Build the place as the list shows it
        [$entry, $kind, $blueprint] = $listed;

        return ['place' => $this->build($entry, $kind, $this->category($entry, $kind, $blueprint)), 'entry' => $entry];
    }

    /**
     * The campus entry with an id, its kind and its blueprint, when the
     * directory lists it.
     *
     * @param  string  $id  The entry id.
     * @return array{0: Entry, 1: string, 2: Blueprint}|null The entry, its kind and its blueprint, or null when no listed place of the campus has that id.
     */
    private static function campus(string $id): ?array
    {
        $listed = $id === '' || Collection::find(self::COLLECTION) === null ? null : self::listed(Entries::find($id));

        return $listed !== null && $listed[0]->collectionHandle() === self::COLLECTION ? $listed : null;
    }

    /**
     * The current site's supplied places, read once a request: those listed as
     * a campus building, by the building's id; the others, as the directory
     * lists them; and the building each place that names a listed one names.
     *
     * @return array{buildings: array<string, SuppliedPlace>, own: array<string, Place>, aliases: array<string, string>} The places.
     */
    private function supplied(): array
    {
        $current = Site::current();
        $site = $current instanceof SiteObject ? self::text($current->handle()) : null;

        /** @var array{buildings: array<string, SuppliedPlace>, own: array<string, Place>, aliases: array<string, string>} $supplied */
        $supplied = Blink::once('aether-campus-wayfinding:supplied-places:'.($site ?? ''), function (): array {
            $buildings = [];
            $own = [];
            $aliases = [];
            foreach ($this->sources->read(static fn (string $id): bool => self::campus($id) !== null) as $id => $place) {
                // Find the listed building the place says it is; an identifier of digits alone is a number as a key
                $id = (string) $id;
                $building = self::campus($place->coterminousBuilding === null ? '' : self::onThisSite($place->coterminousBuilding));
                $key = $building !== null && $building[1] === self::BUILDING ? self::text($building[0]->id()) : null;
                if ($key !== null) {
                    $aliases[$id] = $key;
                }

                // The first place that names a building is that building
                if ($key !== null && ! isset($buildings[$key])) {
                    $buildings[$key] = $place;

                    continue;
                }
                if ($key !== null) {
                    Log::warning('Campus wayfinding: two supplied places name one building, so only the first is listed as it.', ['building' => $key, 'listed' => $buildings[$key]->id, 'place' => $id]);
                }

                // Any other is a place of its own, at its own point or that of the building it names
                $point = self::suppliedPoint($place) ?? ($key === null ? null : $this->buildingPoint($key, $buildings[$key]));
                $own[$id] = new Place(
                    id: $id,
                    title: trim($place->title),
                    description: null,
                    category: null,
                    floor: null,
                    lat: $point['lat'] ?? null,
                    lng: $point['lng'] ?? null,
                    kind: self::SUPPLIED,
                    url: self::webAddress($place->url),
                    supplied: true,
                    suppliedKeywords: self::suppliedWords($place, [trim($place->title)]),
                );
            }

            return ['buildings' => $buildings, 'own' => $own, 'aliases' => $aliases];
        });

        return $supplied;
    }

    /**
     * A facility's own point, or that of the entrance a building records as its
     * main one when it stores none, as a route to it uses.
     *
     * @param  Entry  $facility  The facility.
     * @return array{lat: float, lng: float}|null The point.
     */
    private static function facilityPoint(Entry $facility): ?array
    {
        return self::point($facility->value('map'))
            ?? self::point(self::entrancesSource($facility)->getComputed('resolved_main_entrance_coordinate'));
    }

    /**
     * A supplied place's point, when it is one on the globe.
     *
     * @param  SuppliedPlace  $place  The place.
     * @return array{lat: float, lng: float}|null The point.
     */
    private static function suppliedPoint(SuppliedPlace $place): ?array
    {
        return $place->lat !== null && $place->lng !== null && abs($place->lat) <= 90 && abs($place->lng) <= 180
            ? ['lat' => $place->lat, 'lng' => $place->lng]
            : null;
    }

    /**
     * A supplied web address, when a link may open it: an `http` or `https`
     * address, or a path on this site, which `//` and `/\\` do not start.
     *
     * @param  ?string  $url  The address.
     */
    private static function webAddress(?string $url): ?string
    {
        $url = trim((string) $url);

        return mb_check_encoding($url, 'UTF-8') && preg_match('#^(?:https?://[^/\\\\\s]|/(?![/\\\\]))#i', $url) === 1 ? $url : null;
    }

    /**
     * The coordinate of a building's main entrance, for where the map opens, or
     * the point another package supplies for a building that has none.
     *
     * @param  ?string  $id  The building's entry id.
     * @param  ?SuppliedPlace  $as  The supplied place the building is listed under, when the caller has it.
     * @return array{lat: float, lng: float}|null The point, or null when there is no building or it has no point.
     */
    public function buildingPoint(?string $id, ?SuppliedPlace $as = null): ?array
    {
        // Load the building, if one is named
        $building = $id === null || $id === '' ? null : Entries::find(self::onThisSite($id));
        if (! $building instanceof Entry) {
            return null;
        }
        $point = self::facilityPoint($building);
        if ($point !== null) {
            return $point;
        }
        $as ??= $this->supplied()['buildings'][self::text($building->id()) ?? ''] ?? null;

        return $as instanceof SuppliedPlace ? self::suppliedPoint($as) : null;
    }

    /**
     * The supplied place a campus entry is listed under, if any.
     *
     * @param  Entry  $entry  The entry.
     * @param  string  $kind  Its blueprint handle.
     */
    private function suppliedAs(Entry $entry, string $kind): ?SuppliedPlace
    {
        return $kind === self::BUILDING ? ($this->supplied()['buildings'][self::text($entry->id()) ?? ''] ?? null) : null;
    }

    /**
     * The id of the entry every localization of an entry comes from, which is
     * how a building is named across sites.
     *
     * @param  ?string  $id  Any localization's id.
     * @return ?string The origin's id, or the id given when it names no entry.
     */
    public static function originId(?string $id): ?string
    {
        $entry = $id === null ? null : Entries::find($id);
        $root = $entry instanceof Entry ? $entry->root() : null;
        $origin = $root instanceof Entry ? $root->id() : null;

        return is_string($origin) || is_int($origin) ? (string) $origin : $id;
    }

    /**
     * The id of the current site's localization of an entry.
     *
     * @param  string  $id  Any localization's id.
     * @return string The current site's id, or the id given when the entry is not on this site.
     */
    public static function onThisSite(string $id): string
    {
        $entry = Entries::find($id);
        $current = Site::current();
        $root = $entry instanceof Entry ? $entry->root() : null;
        $here = $root instanceof Entry && $current instanceof SiteObject ? $root->in($current->handle()) : null;
        $found = $here instanceof Entry ? $here->id() : null;

        return is_string($found) || is_int($found) ? (string) $found : $id;
    }

    /**
     * The entry to read a building's entrances from: a localization that holds
     * none of its own takes its origin's, which the campus add-on does not do.
     *
     * @param  Entry  $building  The building.
     */
    public static function entrancesSource(Entry $building): Entry
    {
        $origin = $building->has('entrances') || ! $building->hasOrigin() ? $building : $building->root();

        return $origin instanceof Entry ? $origin : $building;
    }

    /**
     * An entry, its blueprint handle and its blueprint, when it is a place the
     * directory lists: this site's entry, live now. A dated entry can be
     * published yet scheduled or expired.
     *
     * @param  mixed  $entry  The candidate entry.
     * @return array{0: Entry, 1: string, 2: Blueprint}|null The entry, its kind and its blueprint, or null when it is not listed.
     */
    private static function listed(mixed $entry): ?array
    {
        // Keep only this site's live entries
        $current = Site::current();
        $site = $current instanceof SiteObject ? $current->handle() : null;
        if (! $entry instanceof Entry || $entry->locale() !== $site || $entry->status() !== 'published') {
            return null;
        }

        // Keep only entries with a blueprint, whose handle is the place's kind
        $blueprint = $entry->blueprint();
        $kind = $blueprint instanceof Blueprint ? self::text($blueprint->handle()) : null;

        return $blueprint instanceof Blueprint && $kind !== null ? [$entry, $kind, $blueprint] : null;
    }

    /**
     * Build the place for a listed entry.
     *
     * @param  Entry  $entry  The entry.
     * @param  string  $kind  Its blueprint handle.
     * @param  array{slug: string, title: ?string}|null  $term  Its category, if any.
     */
    private function build(Entry $entry, string $kind, ?array $term): Place
    {
        return $kind === self::BLUEPRINT
            ? $this->pointOfInterest($entry, $term)
            : $this->facility($entry, $kind, $term);
    }

    /**
     * Build a place from a point of interest.
     *
     * @param  Entry  $entry  The point of interest.
     * @param  array{slug: string, title: ?string}|null  $term  Its category, if any.
     */
    private function pointOfInterest(Entry $entry, ?array $term): Place
    {
        // Read the coordinate the campus add-on resolves, and whether it is the place's own
        // A localization holds only what differs, so the campus add-on may find no point on it
        $root = $entry->hasOrigin() ? $entry->root() : null;
        $point = self::point($entry->getComputed('resolved_coordinate'))
            ?? ($root instanceof Entry ? self::point($root->getComputed('resolved_coordinate')) : null);
        $own = $point !== null && self::point($entry->value('map')) === $point;

        // Read the id, which keys the list item and the marker, and is the title of last resort
        $id = self::text($entry->id()) ?? '';

        return new Place(
            id: $id,
            title: self::text($entry->value('title')) ?? $id,
            description: self::text($entry->value('short_description')),
            category: $term['title'] ?? null,
            floor: self::text($entry->value('floor_label')),
            lat: $point['lat'] ?? null,
            lng: $point['lng'] ?? null,
            kind: self::BLUEPRINT,
            categorySlug: $term['slug'] ?? null,
            building: self::originId(self::reference($entry->value('building'))),
            ownCoordinate: $own,
            keywords: self::words($entry->value('search_keywords')),
        );
    }

    /**
     * Build a place from a facility, reading its address and parking through the
     * campus add-on's resolvers.
     *
     * @param  Entry  $entry  The facility.
     * @param  string  $kind  Its blueprint handle.
     * @param  array{slug: string, title: ?string}|null  $category  The category its blueprint gives it.
     */
    private function facility(Entry $entry, string $kind, ?array $category): Place
    {
        // Read the id, which keys the list item and the marker, and is the title of last resort
        $id = self::text($entry->id()) ?? '';
        $title = self::text($entry->value('title')) ?? $id;

        // A building another package supplies too goes by the supplied name, and is still found by its own
        $supplied = $this->suppliedAs($entry, $kind);
        $name = $supplied instanceof SuppliedPlace ? trim($supplied->title) : $title;

        // Find it by its campus name and alternate names, apart from the name it is listed under
        $keywords = array_values(array_diff(array_unique([$title, ...self::alternateNames($entry->value('alternate_name'))]), [$name]));

        // Read the main entrance point the facility records, or the supplied one when it records none
        $point = self::facilityPoint($entry) ?? ($supplied instanceof SuppliedPlace ? self::suppliedPoint($supplied) : null);

        return new Place(
            id: $id,
            title: $name,
            description: null,
            category: $category['title'] ?? null,
            floor: null,
            lat: $point['lat'] ?? null,
            lng: $point['lng'] ?? null,
            kind: $kind,
            categorySlug: $category['slug'] ?? null,
            address: $this->address($entry),
            parking: self::text($this->parking->resolveParkingFacilityName($entry)),
            keywords: $keywords,
            url: self::webAddress($supplied?->url),
            supplied: $supplied instanceof SuppliedPlace,
            suppliedKeywords: $supplied instanceof SuppliedPlace ? self::suppliedWords($supplied, [$name, ...$keywords]) : [],
        );
    }

    /**
     * A facility's address on one line, as the campus add-on resolves its parts.
     *
     * @param  Entry  $entry  The facility.
     * @return ?string The address, such as "100 Example Ave., Springfield, ZZ 00001", or null when no part resolves.
     */
    private function address(Entry $entry): ?string
    {
        // Join the state and postal code as one part, then every part that resolves
        $region = implode(' ', array_filter([
            self::text($this->addresses->resolveState($entry)),
            self::text($this->addresses->resolvePostalCode($entry)),
        ]));
        $parts = array_filter([
            self::text($this->addresses->resolveStreetAddress($entry)),
            self::text($this->addresses->resolveCity($entry)),
            self::text($region),
        ]);

        return $parts === [] ? null : implode(', ', $parts);
    }

    /**
     * The slug and title of a place's category: the term a point of interest is
     * filed under, or the blueprint of a facility.
     *
     * @param  Entry  $entry  The place.
     * @param  string  $kind  Its blueprint handle.
     * @param  Blueprint  $blueprint  Its blueprint.
     * @return array{slug: string, title: ?string}|null The category, or null when a point of interest has none or it cannot be loaded.
     */
    private function category(Entry $entry, string $kind, Blueprint $blueprint): ?array
    {
        // A facility's category is its kind
        if ($kind !== self::BLUEPRINT) {
            return ['slug' => $kind, 'title' => self::text($blueprint->title())];
        }

        // Read the stored slug: the field holds one term, stored as a string or a one-item list
        $stored = $entry->value('category');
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
     * The entry id an `entries` field with one item holds, stored as an id or a
     * one-item list.
     *
     * @param  mixed  $value  The stored value.
     */
    public static function reference(mixed $value): ?string
    {
        return self::text(is_array($value) ? ($value[0] ?? null) : $value);
    }

    /**
     * The other names a facility's alternate name field holds.
     *
     * The host owns the field. On UAMS sites it is a replicator, whose rows an
     * editor can turn off; a plain text or list field is read as well.
     *
     * @param  mixed  $value  The stored value.
     * @return list<string> The names, without blanks and without the rows turned off.
     */
    private static function alternateNames(mixed $value): array
    {
        // Read a row's text, unless the row is turned off; keep anything else as it is
        $names = [];
        foreach (is_array($value) ? $value : [$value] as $row) {
            if (! is_array($row)) {
                $names[] = $row;
            } elseif (($row['enabled'] ?? true) !== false) {
                $names[] = $row['text'] ?? null;
            }
        }

        return self::words($names);
    }

    /**
     * The words a supplied place is found by, without blanks, repeats, values
     * that are not text, or text that is not valid UTF-8, any one of which
     * would stop the places answer being written as JSON.
     *
     * @param  SuppliedPlace  $place  The place.
     * @param  list<string>  $taken  The words the place is already found by.
     * @return list<string> The words.
     */
    private static function suppliedWords(SuppliedPlace $place, array $taken): array
    {
        $words = array_filter(self::words($place->keywords), static fn (string $word): bool => mb_check_encoding($word, 'UTF-8'));

        return array_values(array_diff(array_unique($words), $taken));
    }

    /**
     * Narrow a list field's value to its words, without blanks.
     *
     * @param  mixed  $value  A list of strings, or one string.
     * @return list<string> The words.
     */
    private static function words(mixed $value): array
    {
        // Keep each item that is text with something in it
        $words = [];
        foreach (is_array($value) ? $value : [$value] as $word) {
            $word = self::text($word);
            if ($word !== null) {
                $words[] = $word;
            }
        }

        return $words;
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
