<?php

declare(strict_types=1);

use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Entry;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorDirectory;

/*
 * QR code start points over the floors `seedFloors()` seeds
 * (tests/Support/floors.php), with the walkways `campusWalkways()` describes
 * (tests/Support/routing.php), so the route form is on the page.
 */

/**
 * Save one QR code start point.
 *
 * @param  string  $id  The entry id.
 * @param  array<string, mixed>  $data  The entry data.
 * @param  bool  $published  Whether the entry is published.
 * @return StatamicEntry The saved entry.
 */
function saveAnchor(string $id, array $data, bool $published = true): StatamicEntry
{
    /** @var StatamicEntry $entry */
    $entry = Entry::make();
    $entry->collection(AnchorDirectory::COLLECTION);
    $entry->blueprint('anchor');
    $entry->id($id);
    $entry->slug($id);
    $entry->published($published);
    $entry->data($data);
    $entry->save();

    return $entry;
}

/**
 * An entry by id, as Statamic's own entry class.
 *
 * @param  string  $id  The entry id.
 */
function anchorEntry(string $id): StatamicEntry
{
    $entry = Entry::find($id);
    if (! $entry instanceof StatamicEntry) {
        throw new LogicException("No entry {$id}.");
    }

    return $entry;
}

/**
 * Seed the floors and walkways, the anchors collection, and four anchors: in
 * use at a point of interest, in use at a building, retired, and a draft.
 */
function seedAnchors(): void
{
    seedFloors();
    config()->set('aether-campus-wayfinding.routing.paths', writePathFile(campusWalkways()));

    // The anchors collection, which the host creates and the add-on serves the blueprint of
    $collection = new StatamicCollection;
    $collection->handle(AnchorDirectory::COLLECTION);
    $collection->save();

    saveAnchor('anchor-clinic', ['title' => 'Clinic door', 'place' => ['poi-clinic'], 'code' => 'k7m2p9qx']);
    saveAnchor('anchor-building', ['title' => 'Central lobby', 'place' => 'building-1', 'code' => 'h4t8w3za']);
    saveAnchor('anchor-retired', ['title' => 'Old sign', 'place' => ['poi-clinic'], 'code' => 'r5n6v7cd', 'retired' => true]);
    saveAnchor('anchor-draft', ['title' => 'Not posted yet', 'place' => ['poi-clinic'], 'code' => 'd2f3g4hj'], published: false);
}
