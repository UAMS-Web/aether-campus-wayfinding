<?php

declare(strict_types=1);

use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Facades\Collection;
use Statamic\Facades\Site;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorDirectory;

/**
 * QR code start points localized to a second site: one printed code serves
 * both, and a localization takes its code, place and retired setting from the
 * origin.
 *
 * @command  vendor/bin/pest tests/Integration/MultisiteAnchorsTest.php
 */

// cspell:words Clinique
uses(PreventsSavingStacheItemsToDisk::class);

beforeEach(function (): void {
    Site::setSites([
        'default' => ['name' => 'English', 'url' => 'http://localhost/', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => 'http://fr.localhost/', 'locale' => 'fr_FR'],
    ]);
    seedAnchors();
    foreach (['points_of_interest', 'floor_plans', AnchorDirectory::COLLECTION] as $handle) {
        /** @var StatamicCollection $collection */
        $collection = Collection::findByHandle($handle);
        $collection->sites(['default', 'fr']);
        $collection->save();
    }

    localizeFr('building-1');
    localizeFr('floor-central-1');
    localizeFr('poi-clinic', ['title' => 'Clinique']);
    localizeFr('anchor-clinic');
    localizeFr('anchor-retired');
});

it('gives a localization no code of its own', function (): void {
    expect(anchorEntry('anchor-clinic-fr')->get('code'))->toBeNull()
        ->and(anchorEntry('anchor-clinic-fr')->value('code'))->toBe('k7m2p9qx');
});

it("names the place in the second site's language from the origin's code", function (): void {
    Site::setCurrent('fr');

    $anchor = app(AnchorDirectory::class)->find('k7m2p9qx');

    expect([$anchor?->place->id, $anchor?->place->title])->toBe(['poi-clinic-fr', 'Clinique']);
});

it("serves the code's page on the second site", function (): void {
    $this->get('http://fr.localhost/campus/at/k7m2p9qx')->assertOk()->assertSee('Clinique');
});

it("leaves the default site's anchor as it was", function (): void {
    $anchor = app(AnchorDirectory::class)->find('k7m2p9qx');

    expect([$anchor?->place->id, $anchor?->place->title])->toBe(['poi-clinic', 'Clinic']);
});

it('keeps a retired anchor, and one with no localization, out of use on the second site', function (string $code): void {
    Site::setCurrent('fr');

    expect(app(AnchorDirectory::class)->find($code))->toBeNull();
})->with(['retired at the origin' => ['r5n6v7cd'], 'not localized' => ['h4t8w3za']]);

it('resolves a localization that was saved with a code of its own', function (): void {
    $entry = anchorEntry('anchor-clinic-fr');
    $entry->set('code', 'b3c4d5fg');
    $entry->save();
    Site::setCurrent('fr');

    expect(app(AnchorDirectory::class)->find('k7m2p9qx')?->place->id)->toBe('poi-clinic-fr')
        ->and(app(AnchorDirectory::class)->find('b3c4d5fg')?->place->id)->toBe('poi-clinic-fr');
});
