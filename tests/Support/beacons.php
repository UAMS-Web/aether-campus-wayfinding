<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Fields\Blueprint as BlueprintObject;
use Statamic\Fields\Fields;
use Statamic\Fields\Validator;
use UAMSWeb\Aether\CampusWayfinding\Beacons\BeaconTable;

/*
 * Beacons over the places `seedCampus()` seeds (tests/Support/campus.php).
 */

/**
 * Save one beacon.
 *
 * @param  string  $id  The entry id.
 * @param  array<string, mixed>  $data  The entry data.
 * @param  bool  $published  Whether the entry is published.
 * @param  ?string  $site  The site the entry is in, or null for the default.
 * @return StatamicEntry The saved entry.
 */
function saveBeacon(string $id, array $data, bool $published = true, ?string $site = null): StatamicEntry
{
    /** @var StatamicEntry $entry */
    $entry = Entry::make();
    $entry->collection(BeaconTable::COLLECTION);
    $entry->blueprint('beacon');
    if ($site !== null) {
        $entry->locale($site);
    }
    $entry->id($id);
    $entry->slug($id);
    $entry->published($published);
    $entry->data($data);
    $entry->save();

    return $entry;
}

/**
 * Seed the campus, the beacons collection, and five beacons: two in use, one
 * a draft, one at a draft place, and one at a place that does not exist.
 */
function seedBeacons(): void
{
    seedCampus();

    // The beacons collection, which the host creates and the add-on serves the blueprint of
    $collection = new StatamicCollection;
    $collection->handle(BeaconTable::COLLECTION);
    $collection->save();

    saveBeacon('beacon-pharmacy', ['title' => 'Pharmacy door', 'identifier' => '0f0e0d0c-0b0a-4908-8706-050403020100-1-2', 'place' => ['poi-pharmacy']]);
    saveBeacon('beacon-lobby', ['title' => 'Lobby', 'identifier' => 'a1b2c3d4-0000-4000-8000-000000000001-1-1', 'place' => 'building-1']);
    saveBeacon('beacon-draft', ['title' => 'Not mounted yet', 'identifier' => 'b0000000-0000-4000-8000-000000000002-1-3', 'place' => ['poi-cafe']], published: false);
    saveBeacon('beacon-draft-place', ['title' => 'At a draft place', 'identifier' => 'c0000000-0000-4000-8000-000000000003-1-4', 'place' => ['poi-draft']]);
    saveBeacon('beacon-gone', ['title' => 'At a deleted place', 'identifier' => 'd0000000-0000-4000-8000-000000000004-1-5', 'place' => ['poi-deleted']]);
}

/**
 * The errors the beacon blueprint gives for some values, as the Control Panel
 * would check them for an entry.
 *
 * @param  array<array-key, mixed>  $values  The values, by field.
 * @param  ?string  $id  The id of the entry being edited, or null for a new one.
 * @param  string  $site  The site the entry is in.
 * @return array<string, list<string>> The errors, by field.
 */
function beaconErrors(array $values, ?string $id = null, string $site = 'default'): array
{
    $blueprint = Collection::find(BeaconTable::COLLECTION)?->entryBlueprint('beacon');
    expect($blueprint)->toBeInstanceOf(BlueprintObject::class);
    if (! $blueprint instanceof BlueprintObject) {
        return [];
    }

    try {
        $fields = $blueprint->fields()->addValues($values);
        if (! $fields instanceof Fields) {
            throw new LogicException('Statamic filled the fields as another class.');
        }
        $validator = $fields->validator();
        if (! $validator instanceof Validator) {
            throw new LogicException('Statamic made a validator of another class.');
        }
        // Fill the rules' placeholders as the Control Panel does for an entry
        $validator->withReplacements(['collection' => BeaconTable::COLLECTION, 'id' => $id, 'site' => $site]);
        $validator->validate();
    } catch (ValidationException $validationException) {
        /** @var array<string, list<string>> $errors */
        $errors = $validationException->errors();

        return $errors;
    }

    return [];
}
