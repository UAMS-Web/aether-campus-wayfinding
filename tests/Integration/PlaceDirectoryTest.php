<?php

declare(strict_types=1);

use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityAddress;
use UAMSWeb\Aether\Campus\Contracts\ResolvesFacilityParking;
use UAMSWeb\Aether\CampusWayfinding\Places\Place;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * The place directory lists every place `uams-web/aether-campus` keeps in its
 * `points_of_interest` collection, facilities and points of interest alike, in one list
 * and one shape. It reads them where they are, and reads a facility's address
 * and parking through the resolvers that add-on binds.
 *
 * @command  vendor/bin/pest tests/Integration/PlaceDirectoryTest.php
 */

/**
 * Seed the campus, and one facility of each other blueprint.
 */
function seedFacilities(): void
{
    seedCampus();
    saveFacility('garage', 'parking_facility', [
        'title' => 'Visitor Garage',
        'map' => ['lat' => 10.0011, 'lng' => 20.0011],
        'address' => ['street_address' => '100 Example Ave.', 'city' => 'Springfield', 'state_province_region' => 'ZZ', 'postal_code' => '00001'],
    ]);
    saveFacility('lot-a', 'parking_division', ['title' => 'Lot A']);
    saveFacility('campus-complex', 'building_complex', ['title' => 'Medical Campus']);
    saveFacility('east-wing', 'building_division', ['title' => 'East Wing']);
    saveFacility('building-3', 'building', [
        'title' => 'Outpatient Center',
        'map' => ['lat' => 10.0022, 'lng' => 20.0022],
        'address' => ['street_address' => '200 Sample Rd.', 'city' => 'Springfield', 'state_province_region' => 'ZZ', 'postal_code' => '00001'],
        'parking_query' => true,
        'parking_facility' => ['garage'],
    ]);
}

/**
 * Every entry in the Stache, as "collection/id", sorted.
 *
 * @return list<string> The entries.
 */
function storedEntries(): array
{
    $keys = [];
    foreach (Entry::all() as $entry) {
        $collection = $entry instanceof StatamicEntry ? $entry->collectionHandle() : null;
        $id = $entry instanceof StatamicEntry ? $entry->id() : null;
        if (is_string($collection) && is_string($id)) {
            $keys[] = $collection.'/'.$id;
        }
    }
    sort($keys);

    return $keys;
}

/**
 * The titles and kinds of a list of places.
 *
 * @param  list<Place>  $places  The places.
 * @return list<string> Each as "title (kind)".
 */
function describePlaces(array $places): array
{
    return array_map(fn (Place $place): string => "{$place->title} ({$place->kind})", $places);
}

it('lists the facilities of every blueprint and the points of interest in one list, by title', function (): void {
    seedFacilities();

    expect(describePlaces(app(PlaceDirectory::class)->places()))->toBe([
        'Cafe 2 (point_of_interest)',
        'Cafe 10 (point_of_interest)',
        'Central Building (building)',
        'East Wing (building_division)',
        'Lot A (parking_division)',
        'Medical Campus (building_complex)',
        'Old Building (building)',
        'Outpatient Center (building)',
        'Pharmacy (point_of_interest)',
        'Visitor Garage (parking_facility)',
    ]);
});

it('gives a facility its blueprint as its category, and a point of interest its term', function (): void {
    seedFacilities();

    $places = collect(app(PlaceDirectory::class)->places())->keyBy('id');

    expect([$places['garage']->categorySlug, $places['garage']->category])->toBe(['parking_facility', 'Parking Facility'])
        ->and([$places['lot-a']->categorySlug, $places['lot-a']->category])->toBe(['parking_division', 'Parking Area'])
        ->and([$places['poi-cafe']->categorySlug, $places['poi-cafe']->category])->toBe(['food', 'Food']);
});

it('filters facilities and points of interest by the same categories', function (array $categories, array $expected): void {
    seedFacilities();
    $categories = array_values(array_filter($categories, is_string(...)));

    expect(describePlaces(app(PlaceDirectory::class)->places($categories)))->toBe($expected);
})->with([
    'a term and a facility kind' => [['food', 'parking_facility'], ['Cafe 2 (point_of_interest)', 'Cafe 10 (point_of_interest)', 'Visitor Garage (parking_facility)']],
    'buildings only' => [['building'], ['Central Building (building)', 'Old Building (building)', 'Outpatient Center (building)']],
    'a category nothing is filed under' => [['transit'], []],
]);

it('keeps only the blueprints asked for', function (): void {
    seedFacilities();

    expect(describePlaces(app(PlaceDirectory::class)->places(kinds: ['point_of_interest'])))
        ->toBe(['Cafe 2 (point_of_interest)', 'Cafe 10 (point_of_interest)', 'Pharmacy (point_of_interest)']);
});

it('reads each facility where aether-campus keeps it, and copies none of them', function (): void {
    seedFacilities();
    $collections = Collection::handles()->sort()->values()->all();
    $entries = storedEntries();

    $places = app(PlaceDirectory::class)->places();
    expect($places)->toHaveCount(10);

    // Expect every place to be a facilities entry, by id and title, and nothing saved anywhere
    foreach ($places as $place) {
        $entry = Entry::find($place->id);
        expect($entry)->toBeInstanceOf(StatamicEntry::class);
        if ($entry instanceof StatamicEntry) {
            expect($entry->collectionHandle())->toBe('points_of_interest')
                ->and($entry->get('title'))->toBe($place->title);
        }
    }
    expect(Collection::handles()->sort()->values()->all())->toBe($collections)->toBe(['points_of_interest'])
        ->and(storedEntries())->toBe($entries);
});

it('gives a facility its main entrance point, address and parking from aether-campus', function (): void {
    seedFacilities();

    $places = collect(app(PlaceDirectory::class)->places())->keyBy('id');

    expect($places['building-3'])
        ->lat->toBe(10.0022)
        ->lng->toBe(20.0022)
        ->address->toBe('200 Sample Rd., Springfield, ZZ 00001')
        ->parking->toBe('Visitor Garage')
        ->and($places['garage'])->address->toBe('100 Example Ave., Springfield, ZZ 00001')->parking->toBe('Visitor Garage')
        ->and($places['building-1']->parking)->toBeNull()
        ->and($places['lot-a'])->address->toBeNull()->lat->toBeNull()
        ->and($places['poi-pharmacy'])->address->toBeNull()->parking->toBeNull();
});

it('reads the address and parking through the resolvers aether-campus binds, not the stored fields', function (): void {
    seedFacilities();
    app()->instance(ResolvesFacilityAddress::class, new readonly class implements ResolvesFacilityAddress
    {
        public function resolveStreetAddress(StatamicEntry $entry): string
        {
            return 'Resolved street';
        }

        public function resolveCity(StatamicEntry $entry): string
        {
            return 'Resolved city';
        }

        public function resolveState(StatamicEntry $entry): ?string
        {
            return null;
        }

        public function resolvePostalCode(StatamicEntry $entry): string
        {
            return '00000';
        }
    });
    app()->instance(ResolvesFacilityParking::class, new readonly class implements ResolvesFacilityParking
    {
        public function resolveParkingFacility(StatamicEntry $entry): ?StatamicEntry
        {
            return null;
        }

        public function resolveParkingFacilityName(StatamicEntry $entry): string
        {
            return 'Resolved parking';
        }

        public function resolveParkingInstructions(StatamicEntry $entry): mixed
        {
            return null;
        }

        public function resolveDirectionsFromParking(StatamicEntry $entry): mixed
        {
            return null;
        }

        public function resolveParkingFree(StatamicEntry $entry): ?bool
        {
            return null;
        }

        public function resolveParkingValidated(StatamicEntry $entry): ?bool
        {
            return null;
        }
    });

    $places = collect(app(PlaceDirectory::class)->places())->keyBy('id');

    expect($places['building-3'])
        ->address->toBe('Resolved street, Resolved city, 00000')
        ->parking->toBe('Resolved parking');
});
