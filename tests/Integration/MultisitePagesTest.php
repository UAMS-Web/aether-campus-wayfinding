<?php

declare(strict_types=1);

use Illuminate\Support\Facades\URL;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Facades\Collection;
use Statamic\Facades\Site;
use Statamic\Sites\Site as SiteObject;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorDirectory;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorPage;
use UAMSWeb\Aether\CampusWayfinding\Directory\DirectoryPage;
use UAMSWeb\Aether\CampusWayfinding\Tests\TestCase;

/**
 * The add-on's pages on a second site that differs from the first only by a
 * path prefix.
 *
 * @command  vendor/bin/pest tests/Integration/MultisitePagesTest.php
 */

// cspell:words Clinique Dont

// Have the two sites in place before the add-on registers its routes, for this file's tests alone
beforeAll(function (): void {
    TestCase::$bootSites = [
        'default' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => '/fr/', 'locale' => 'fr_FR'],
    ];
});

afterAll(function (): void {
    TestCase::$bootSites = null;
});

uses(PreventsSavingStacheItemsToDisk::class);

beforeEach(function (): void {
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
});

it("serves each page under the second site's prefix with its content", function (string $path): void {
    $this->get($path)->assertOk()->assertSee('Clinique');
})->with([
    'the directory' => ['/fr/campus/directory'],
    'a place' => ['/fr/campus/directory/poi-clinic-fr'],
    "a building's floors" => ['/fr/campus/buildings/building-1'],
    'one floor' => ['/fr/campus/buildings/building-1/floors/level-1'],
    'a QR code' => ['/fr/campus/at/k7m2p9qx'],
]);

it("keeps the links on a second site's page on that site", function (string $path): void {
    $html = $this->get($path)->assertOk()->getContent();
    preg_match_all('/href="(\/[^"]*campus\/(?:directory|buildings)[^"]*)"/', is_string($html) ? $html : '', $links);

    expect($links[1])->not->toBeEmpty()->each->toStartWith('/fr/campus/');
})->with([
    'the directory' => ['/fr/campus/directory'],
    'a place' => ['/fr/campus/directory/poi-clinic-fr'],
    "a building's floors" => ['/fr/campus/buildings/building-1'],
    'a QR code' => ['/fr/campus/at/k7m2p9qx'],
]);

it("keeps the default site's addresses", function (): void {
    $this->get('/campus/directory')->assertOk()->assertSee('Admissions desk')->assertDontSee('Clinique');

    expect(DirectoryPage::url())->toBe('/campus/directory')
        ->and(AnchorPage::url('k7m2p9qx'))->toBe('http://localhost/campus/at/k7m2p9qx');
});

it("gives a second site's anchor that site's address", function (): void {
    /** @var SiteObject $french */
    $french = Site::get('fr');

    expect(AnchorPage::url('k7m2p9qx', $french))->toBe('http://localhost/fr/campus/at/k7m2p9qx');
});

it("gives an anchor of a site with its own domain that domain's address, whichever site it is asked from", function (): void {
    Site::setSites([
        'default' => ['name' => 'English', 'url' => 'http://localhost/', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => 'https://fr.localhost:8443/', 'locale' => 'fr_FR'],
    ]);
    /** @var SiteObject $french */
    $french = Site::get('fr');
    /** @var SiteObject $english */
    $english = Site::get('default');

    expect(AnchorPage::url('k7m2p9qx', $french))->toBe('https://fr.localhost:8443/campus/at/k7m2p9qx')
        ->and(AnchorPage::url('k7m2p9qx', $english))->toBe('http://localhost/campus/at/k7m2p9qx');

    // From the French site's own address, the English anchor keeps the English domain
    URL::useOrigin('https://fr.localhost:8443');
    expect(AnchorPage::url('k7m2p9qx', $english))->toBe('http://localhost/campus/at/k7m2p9qx');
});

it("serves nothing under a prefix the request's site does not have", function (): void {
    Site::setSites([
        'default' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => 'http://fr.localhost/', 'locale' => 'fr_FR'],
    ]);

    $this->get('/fr/campus/directory')->assertNotFound();
});
