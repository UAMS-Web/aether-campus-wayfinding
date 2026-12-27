<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\FloorPlans;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Statamic\Assets\Asset;
use Statamic\Entries\Entry;
use Statamic\Exceptions\AssetContainerNotFoundException;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\Site;
use Statamic\Fields\Blueprint;
use Statamic\Fields\Value;
use Statamic\Fieldtypes\Assets\UndefinedContainerException;
use Statamic\Sites\Site as SiteObject;
use UAMSWeb\Aether\CampusWayfinding\Places\Place;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;

/**
 * Reads a building's floor plans from the add-on's `floor_plans` collection,
 * and the places on each floor from the place directory.
 *
 * The places on a floor are the points of interest whose `building` is the
 * floor's building and whose `floor_label` is the floor's label, compared
 * without regard to case or repeated spaces. A building's points of interest
 * on no floor with a plan are listed apart, so no place in the building is
 * left out. Resolve it from the container, as `PlaceDirectory` needs.
 */
final readonly class FloorPlanDirectory
{
    /**
     * The collection that holds the floor plans.
     */
    public const string COLLECTION = 'floor_plans';

    /**
     * The blueprint of a building in the campus collection.
     */
    public const string BUILDING = 'building';

    /**
     * @param  PlaceDirectory  $places  The place directory.
     */
    public function __construct(private PlaceDirectory $places) {}

    /**
     * A building's floors, with one chosen.
     *
     * @param  string  $building  The building's slug or entry id.
     * @param  ?string  $floor  The floor's slug; null, or one the building does not have, chooses the first floor.
     * @return ?BuildingFloors The building's floors, or null when no listed building matches.
     */
    public function building(string $building, ?string $floor = null): ?BuildingFloors
    {
        // Read each building and floor once a request: the page's title and its view both ask
        $floors = Blink::once('aether-campus-wayfinding:floors:'.$building.'|'.($floor ?? ''), fn (): ?BuildingFloors => $this->read($building, $floor));

        return $floors instanceof BuildingFloors ? $floors : null;
    }

    /**
     * A building's floors, with one chosen, read from the content.
     *
     * @param  string  $building  The building's slug or entry id.
     * @param  ?string  $floor  The floor's slug.
     */
    private function read(string $building, ?string $floor): ?BuildingFloors
    {
        // Find the building, as the place directory would list it
        $entry = $this->findBuilding($building);
        if (! $entry instanceof Entry) {
            return null;
        }
        $id = self::id($entry);
        $origin = PlaceDirectory::originId($id) ?? $id;

        // Read the building's points of interest and its floors
        $places = array_values(array_filter(
            $this->places->places([], [PlaceDirectory::BLUEPRINT]),
            static fn (Place $place): bool => $place->building === $origin,
        ));
        $floors = $this->floors($origin);

        // Give each floor the places whose floor label matches its own, and keep the rest apart
        $placed = [];
        foreach ($floors as $index => $plan) {
            $on = array_values(array_filter($places, static fn (Place $place): bool => self::sameFloor($place->floor, $plan->label)));
            $floors[$index] = $plan->withPlaces($on);
            foreach ($on as $place) {
                $placed[$place->id] = true;
            }
        }
        $elsewhere = array_values(array_filter($places, static fn (Place $place): bool => ! isset($placed[$place->id])));

        // Choose the floor asked for, or the first when there is no such floor
        $current = 0;
        foreach ($floors as $index => $plan) {
            if ($floor !== null && $plan->slug === $floor) {
                $current = $index;
            }
        }
        $fellBack = $floor !== null && $floors !== [] && $floors[$current]->slug !== $floor;

        return new BuildingFloors(
            id: $id,
            title: $this->places->find($id)['place']->title ?? self::text($entry->value('title')) ?? $id,
            slug: self::text($entry->slug()) ?? $id,
            floors: $floors,
            current: $current,
            fellBack: $fellBack,
            elsewhere: $elsewhere,
        );
    }

    /**
     * The building a slug or id names: a published building of this site in the
     * campus collection.
     *
     * @param  string  $key  The building's slug or entry id.
     */
    private function findBuilding(string $key): ?Entry
    {
        // Nothing is found without a key or the campus collection
        if (trim($key) === '' || Collection::find(PlaceDirectory::COLLECTION) === null) {
            return null;
        }

        // Look the key up as an id, then as a slug in the campus collection
        $candidates = [Entries::find(PlaceDirectory::onThisSite($key))];
        foreach (Entries::whereCollection(PlaceDirectory::COLLECTION) as $entry) {
            if ($entry instanceof Entry && $entry->slug() === $key) {
                $candidates[] = $entry;
            }
        }
        foreach ($candidates as $entry) {
            if ($entry instanceof Entry && $entry->collectionHandle() === PlaceDirectory::COLLECTION && self::live($entry) && self::blueprint($entry) === self::BUILDING) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * A building's floors from the floor plans collection, in switcher order:
     * by `order`, then by label, then by id.
     *
     * @param  string  $building  The building's origin entry id.
     * @return list<FloorPlan> The floors, without their places.
     */
    private function floors(string $building): array
    {
        // A site without the floor plans collection has no floors
        if (Collection::find(self::COLLECTION) === null) {
            return [];
        }

        // Keep this site's live floor plans of the building
        $entries = [];
        foreach (Entries::whereCollection(self::COLLECTION) as $entry) {
            if ($entry instanceof Entry && self::live($entry) && PlaceDirectory::originId(PlaceDirectory::reference($entry->value('building'))) === $building) {
                $entries[] = $entry;
            }
        }

        // Sort by order, then by label as a person reads it, then by id so the order is stable
        usort($entries, static fn (Entry $a, Entry $b): int => self::order($a) <=> self::order($b)
            ?: strnatcasecmp(self::text($a->value('title')) ?? '', self::text($b->value('title')) ?? '')
            ?: strcmp(self::id($a), self::id($b)));

        // Build each floor, giving each its own slug
        $floors = [];
        $slugs = [];
        foreach ($entries as $entry) {
            $id = self::id($entry);
            $label = self::text($entry->value('title')) ?? $id;
            $base = Str::slug($label) !== '' ? Str::slug($label) : Str::slug($id);
            $slug = $base;
            for ($n = 2; isset($slugs[$slug]); $n++) {
                $slug = $base.'-'.$n;
            }
            $slugs[$slug] = true;
            [$drawing, $failed] = $this->drawing($entry);
            $floors[] = new FloorPlan($id, $label, $slug, $this->description($entry), $drawing, $failed, self::order($entry));
        }

        return $floors;
    }

    /**
     * Draw a floor's plan file, if it names one.
     *
     * A plan that cannot be drawn is logged, and the floor is shown as its
     * description and places, with a note that the plan is not available.
     *
     * @param  Entry  $entry  The floor plan entry.
     * @return array{0: ?PlanDrawing, 1: bool} The drawing, and whether a named plan could not be drawn.
     */
    private function drawing(Entry $entry): array
    {
        // A floor without a plan file is shown as text
        $stored = $entry->value('plan');
        if (in_array($stored, [null, '', []], true)) {
            return [null, false];
        }

        // Read the asset the field holds, and draw it
        try {
            try {
                $augmented = $entry->augmentedValue('plan');
                $value = $augmented instanceof Value ? $augmented->value() : null;
            } catch (AssetContainerNotFoundException|UndefinedContainerException $containerException) {
                throw new InvalidPlanData("The plan's asset container cannot be found: set aether-campus-wayfinding.floor_plans.container to an existing container. ".$containerException->getMessage(), 0, $containerException);
            }
            $asset = $value instanceof Asset ? $value : (is_object($value) && method_exists($value, 'first') ? $value->first() : null);
            if (! $asset instanceof Asset) {
                throw new InvalidPlanData('The plan file cannot be found.');
            }

            return [self::cachedDrawing($asset), false];
        } catch (InvalidPlanData $invalidPlanData) {
            Log::warning('Campus wayfinding: a floor plan cannot be drawn, so its floor is shown as text.', [
                'floor_plan' => $entry->id(),
                'reason' => $invalidPlanData->getMessage(),
            ]);

            return [null, true];
        }
    }

    /**
     * A plan file's drawing, from the cache while the file keeps its
     * modification time and size, so a page view does not parse it again.
     *
     * @param  Asset  $asset  The plan file.
     *
     * @throws InvalidPlanData When the file cannot be read or drawn.
     */
    private static function cachedDrawing(Asset $asset): PlanDrawing
    {
        // Name the file's current version; one that cannot be measured is drawn each time
        $modified = $asset->lastModified()->getTimestamp();
        $size = $asset->meta('size');
        $id = $asset->id();
        if ($modified <= 0 || ! is_int($size) || ! is_string($id)) {
            return PlanDrawing::fromGeoJson(GeoJsonPlan::contents($asset));
        }
        $key = 'aether-campus-wayfinding:floor-plan:v'.PlanDrawing::FORMAT.':'.sha1($id.'|'.$modified.'|'.$size);

        // Draw the file unless the cache holds this version
        $drawing = PlanDrawing::fromCache(Cache::get($key));
        if (! $drawing instanceof PlanDrawing) {
            $drawing = PlanDrawing::fromGeoJson(GeoJsonPlan::contents($asset));
            Cache::put($key, $drawing->toCache(), now()->addDays(30));
        }

        return $drawing;
    }

    /**
     * A floor's text description, logging a published floor that has none:
     * the blueprint requires one, so it was saved some other way.
     *
     * @param  Entry  $entry  The floor plan entry.
     */
    private function description(Entry $entry): string
    {
        $description = self::text($entry->value('description'));
        if ($description === null) {
            Log::warning('Campus wayfinding: a floor plan has no text description, so its floor is shown without one.', ['floor_plan' => $entry->id()]);
        }

        return $description ?? '';
    }

    /**
     * Whether a place's floor label names a floor, without regard to case or repeated spaces.
     *
     * @param  ?string  $place  The place's floor label.
     * @param  string  $floor  The floor's label.
     */
    private static function sameFloor(?string $place, string $floor): bool
    {
        $normal = static fn (string $label): string => mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($label)));

        return $place !== null && $normal($place) === $normal($floor);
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
     * An entry's blueprint handle.
     *
     * @param  Entry  $entry  The entry.
     */
    private static function blueprint(Entry $entry): ?string
    {
        $blueprint = $entry->blueprint();

        return $blueprint instanceof Blueprint ? self::text($blueprint->handle()) : null;
    }

    /**
     * A floor plan's order, 0 when it has none.
     *
     * @param  Entry  $entry  The floor plan entry.
     */
    private static function order(Entry $entry): int
    {
        $order = $entry->value('order');

        return is_numeric($order) ? (int) $order : 0;
    }

    /**
     * An entry's id as text.
     *
     * @param  Entry  $entry  The entry.
     */
    private static function id(Entry $entry): string
    {
        $id = $entry->id();

        return is_string($id) || is_int($id) ? (string) $id : '';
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
