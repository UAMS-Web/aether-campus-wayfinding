<?php

declare(strict_types=1);

use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;

// cspell:words Clinique entrée principale donne salle d’attente
uses(PreventsSavingStacheItemsToDisk::class);

/**
 * Floor plans on a second site: a localized building, floor plans and points of
 * interest hold only what differs, so every other field comes from the origin,
 * and each localized building has an id of its own.
 *
 * @command  vendor/bin/pest tests/Integration/MultisiteFloorPlansTest.php
 */

/**
 * Save a localization of an entry on the French site.
 *
 * @param  string  $origin  The origin entry's id.
 * @param  array<string, mixed>  $data  What the localization changes.
 */
function localizeFr(string $origin, array $data = []): void
{
    /** @var StatamicEntry $source */
    $source = Entry::find($origin);
    /** @var StatamicEntry $entry */
    $entry = $source->makeLocalization('fr');
    $entry->id($origin.'-fr');
    $entry->data($data);
    $entry->published(true);
    $entry->save();
}

beforeEach(function (): void {
    Site::setSites([
        'default' => ['name' => 'English', 'url' => 'http://localhost/', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => 'http://fr.localhost/', 'locale' => 'fr_FR'],
    ]);
    seedFloors();
    foreach (['facilities', 'floor_plans'] as $handle) {
        /** @var StatamicCollection $collection */
        $collection = Collection::findByHandle($handle);
        $collection->sites(['default', 'fr']);
        $collection->save();
    }

    // Central Building's own entrances, which its localization does not repeat
    /** @var StatamicEntry $building */
    $building = Entry::find('building-1');
    $building->set('entrances', [['id' => 'east-door', 'label' => 'East door', 'is_main' => true, 'step_free' => 'yes', 'map' => ['lat' => 10.05, 'lng' => -20.02]]]);
    $building->save();

    // The building, two of its floors (one with its description translated) and two places, localized
    localizeFr('building-1');
    localizeFr('floor-central-1', ['description' => 'L’entrée principale donne sur la salle d’attente.']);
    localizeFr('floor-central-2');
    localizeFr('poi-clinic', ['title' => 'Clinique']);
    localizeFr('poi-lab');
    localizeFr('poi-desk');
});

it("lists a building's floors and their places on the second site", function (): void {
    $html = $this->get('http://fr.localhost/campus/buildings/building-1')->assertOk()->getContent();
    $html = is_string($html) ? $html : '';

    expect(switcherFloors($html))->toBe(['Level 1', 'Level 2'])
        ->and(floorSection($html, 'level-1'))->toContain('Clinique')->toContain('Admissions desk')
        ->and(floorSection($html, 'level-2'))->toContain('Blood draw lab')->not->toContain('Far kiosk')
        ->and(floorSection($html, 'level-1'))->toContain('<svg')
        ->toContain('L’entrée principale donne sur la salle d’attente.')
        ->and(floorSection($html, 'level-2'))->toContain('The elevator is beside the stairs.');
});

it("leaves the default site's floor plan page as it was", function (): void {
    $html = $this->get('http://localhost/campus/buildings/building-1')->assertOk()->getContent();
    $html = is_string($html) ? $html : '';

    expect(switcherFloors($html))->toBe(['Basement', 'Level 1', 'Level 2'])
        ->and(floorSection($html, 'level-1'))->toContain('Clinic')->toContain('Admissions desk')
        ->toContain('The main entrance opens into the waiting room.');
});

it("finds the building on the second site by either site's id", function (string $key): void {
    Site::setCurrent('fr');

    $html = renderFloorPlans(['building' => $key]);

    expect(switcherFloors($html))->toBe(['Level 1', 'Level 2']);
})->with(["the localization's" => ['building-1-fr'], "the origin's" => ['building-1']]);

it("gives the second site's places their origin's building, entrances and point", function (): void {
    Site::setCurrent('fr');
    $directory = app(PlaceDirectory::class);

    // A place with no point of its own takes its building's main entrance
    $desk = $directory->find('poi-desk-fr');
    $building = $directory->find('building-1-fr');
    expect($desk['place']->building ?? null)->toBe('building-1')
        ->and([$desk['place']->lat ?? null, $desk['place']->lng ?? null, $desk['place']->ownCoordinate ?? null])->toBe([10.05, -20.02, false])
        ->and([$building['place']->title ?? null, $building['place']->lat ?? null])->toBe(['Central Building', 10.0501])
        ->and($directory->buildingPoint('building-1'))->toBe(['lat' => 10.0501, 'lng' => -20.0201]);
});

it('links a place on the second site to its building and step-free entrance there', function (): void {
    $html = $this->get('http://fr.localhost/campus/directory/poi-clinic-fr')->assertOk()->getContent();

    expect($html)->toContain('/campus/directory/building-1-fr')->toContain('East door');
});

it("routes to a second site's building by its origin's entrance", function (): void {
    config()->set('aether-campus-wayfinding.routing.paths', writePathFile(campusWalkways()));

    $response = $this->getJson('/!/aether-campus-wayfinding/route?site=fr&from=poi-clinic-fr&to=building-1-fr')->assertOk();

    expect($response->getContent())->toContain('East door');
});
