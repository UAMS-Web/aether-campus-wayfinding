<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\Beacons\BeaconTable;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * The beacons endpoint over `seedBeacons()` (tests/Support/beacons.php): the
 * whole table, the same for every caller, and the beacon blueprint's rules.
 *
 * @command  vendor/bin/pest tests/Integration/BeaconsEndpointTest.php
 */
it('returns every beacon in use, in identifier order, with the id the places endpoint gives its place', function (): void {
    seedBeacons();
    // Saved last, and first by its identifier
    saveBeacon('beacon-cafe', ['title' => 'Cafe door', 'identifier' => '00000000-0000-4000-8000-000000000009-1-1', 'place' => ['poi-cafe']]);

    $response = $this->getJson('/!/aether-campus-wayfinding/beacons')->assertOk();
    $places = array_column((array) $this->getJson('/!/aether-campus-wayfinding/places')->json('places'), 'id');

    expect($response->json())->toBe([
        'version' => 1,
        'status' => 'ok',
        'beacons' => [
            ['beacon' => '00000000-0000-4000-8000-000000000009-1-1', 'place' => 'poi-cafe'],
            ['beacon' => '0f0e0d0c-0b0a-4908-8706-050403020100-1-2', 'place' => 'poi-pharmacy'],
            ['beacon' => 'a1b2c3d4-0000-4000-8000-000000000001-1-1', 'place' => 'building-1'],
        ],
    ])->and($places)->toContain('building-1', 'poi-pharmacy', 'poi-cafe');
});

it('returns the same body whatever a request carries, a beacon identifier included', function (array $query): void {
    seedBeacons();
    $plain = $this->get('/!/aether-campus-wayfinding/beacons')->assertOk()->getContent();

    $carrying = $this->get('/!/aether-campus-wayfinding/beacons?'.http_build_query($query), ['X-Beacon' => '0f0e0d0c-0b0a-4908-8706-050403020100-1-2'])
        ->assertOk()->getContent();

    expect($carrying)->toBe($plain)->and($plain)->toContain('a1b2c3d4');
})->with([
    'the identifier of a beacon in use' => [['beacon' => '0f0e0d0c-0b0a-4908-8706-050403020100-1-2']],
    'an identifier and a place' => [['id' => 'a1b2c3d4-0000-4000-8000-000000000001-1-1', 'place' => 'building-1']],
    'filters a client might try' => [['identifier' => '0f0e0d0c', 'q' => 'pharmacy', 'limit' => '1', 'beacons' => ['0f0e0d0c']]],
]);

it('gives no caller a cookie or a session that records the request', function (): void {
    seedBeacons();

    $response = $this->get('/!/aether-campus-wayfinding/beacons?beacon=0f0e0d0c-0b0a-4908-8706-050403020100-1-2')->assertOk();

    expect($response->headers->all('set-cookie'))->toBe([])
        ->and(session()->all())->not->toHaveKey('_previous');

    // The places endpoint, which keeps the host's session, as the control
    expect($this->get('/!/aether-campus-wayfinding/places')->headers->all('set-cookie'))->not->toBe([]);
});

it('logs nothing about a request', function (): void {
    seedBeacons();
    $log = Log::spy();

    $this->getJson('/!/aether-campus-wayfinding/beacons?beacon=0f0e0d0c-0b0a-4908-8706-050403020100-1-2')->assertOk();

    foreach (['log', 'emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'] as $method) {
        $log->shouldNotHaveReceived($method);
    }
});

it('returns an empty table, without failing, on a host that has no beacons collection', function (): void {
    seedCampus();

    $this->getJson('/!/aether-campus-wayfinding/beacons')->assertOk()->assertExactJson(['version' => 1, 'status' => 'ok', 'beacons' => []]);
});

it('returns the table of the site the request names, and refuses a site the host does not have', function (): void {
    Site::setSites([
        'default' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => '/fr/', 'locale' => 'fr_FR'],
    ]);
    seedBeacons();
    foreach (['points_of_interest', BeaconTable::COLLECTION] as $handle) {
        /** @var StatamicCollection $collection */
        $collection = Collection::findByHandle($handle);
        $collection->sites(['default', 'fr']);
        $collection->save();
    }

    // A place of the French site alone, and a beacon there
    /** @var StatamicEntry $place */
    $place = Entry::make();
    $place->collection('points_of_interest');
    $place->blueprint('point_of_interest');
    $place->locale('fr');
    $place->id('poi-fr-hall');
    $place->slug('poi-fr-hall');
    $place->data(['title' => 'Hall']);
    $place->save();
    saveBeacon('beacon-fr', ['title' => 'Porte', 'identifier' => 'e0000000-0000-4000-8000-000000000005-2-1', 'place' => ['poi-fr-hall']], site: 'fr');

    expect(array_column((array) $this->getJson('/!/aether-campus-wayfinding/beacons?site=fr')->assertOk()->json('beacons'), 'beacon'))
        ->toBe(['e0000000-0000-4000-8000-000000000005-2-1'])
        ->and(array_column((array) $this->getJson('/!/aether-campus-wayfinding/beacons')->assertOk()->json('beacons'), 'beacon'))
        ->not->toContain('e0000000-0000-4000-8000-000000000005-2-1')->toHaveCount(2);

    $this->getJson('/!/aether-campus-wayfinding/beacons?site=xx')->assertStatus(422)->assertJsonPath('reason', 'invalid_request');
});

it('limits how many times one address may read the table a minute, apart from routes and places', function (): void {
    seedBeacons();
    config()->set('aether-campus-wayfinding.routing.rate_limit', 2);

    $this->getJson('/!/aether-campus-wayfinding/places')->assertOk();
    $this->getJson('/!/aether-campus-wayfinding/places')->assertOk();
    $this->getJson('/!/aether-campus-wayfinding/beacons')->assertOk();
    $this->getJson('/!/aether-campus-wayfinding/beacons')->assertOk();
    $this->getJson('/!/aether-campus-wayfinding/beacons')
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertExactJson(['version' => 1, 'status' => 'failed', 'reason' => 'rate_limited', 'message' => 'Too many beacon requests. Wait a minute, then try again.', 'directory_url' => null]);
});

/**
 * @param  array<string, mixed>  $values  The values besides the name.
 * @param  list<string>  $fields  The fields refused.
 */
it('requires an identifier in lower case with no spaces, and a place', function (array $values, array $fields): void {
    seedBeacons();

    expect(array_keys(beaconErrors(['title' => 'New beacon', ...$values])))->toBe($fields);
})->with([
    'a new identifier at a place' => [['identifier' => '01234567-89ab-4cde-8f01-23456789abcd-7-8', 'place' => ['poi-cafe']], []],
    'colons, dots and underscores' => [['identifier' => 'aa:bb.cc_dd', 'place' => ['poi-cafe']], []],
    'no identifier' => [['place' => ['poi-cafe']], ['identifier']],
    'upper case' => [['identifier' => 'ABCDEF', 'place' => ['poi-cafe']], ['identifier']],
    'a space' => [['identifier' => 'abc def', 'place' => ['poi-cafe']], ['identifier']],
    'no place' => [['identifier' => 'abcdef'], ['place']],
]);

it("refuses another beacon's identifier, and lets a beacon keep its own", function (): void {
    seedBeacons();
    $taken = ['title' => 'Copy', 'identifier' => '0f0e0d0c-0b0a-4908-8706-050403020100-1-2', 'place' => ['poi-cafe']];

    expect(array_keys(beaconErrors($taken)))->toBe(['identifier'])
        ->and(array_keys(beaconErrors($taken, 'beacon-lobby')))->toBe(['identifier'])
        ->and(beaconErrors($taken, 'beacon-pharmacy'))->toBe([])
        ->and(beaconErrors($taken, site: 'fr'))->toBe([]);
});

it("gives a localized beacon the id of its place's localization on that site", function (): void {
    Site::setSites([
        'default' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => '/fr/', 'locale' => 'fr_FR'],
    ]);
    seedBeacons();
    foreach (['points_of_interest', BeaconTable::COLLECTION] as $handle) {
        /** @var StatamicCollection $collection */
        $collection = Collection::findByHandle($handle);
        $collection->sites(['default', 'fr']);
        $collection->save();
    }

    // The pharmacy and its beacon localized to the French site, the beacon keeping its origin's place
    foreach (['poi-pharmacy' => 'poi-pharmacy-fr', 'beacon-pharmacy' => 'beacon-pharmacy-fr'] as $origin => $id) {
        /** @var StatamicEntry $entry */
        $entry = Entry::find($origin);
        /** @var StatamicEntry $localization */
        $localization = $entry->makeLocalization('fr');
        $localization->id($id);
        $localization->save();
    }

    expect($this->getJson('/!/aether-campus-wayfinding/beacons?site=fr')->assertOk()->json('beacons'))
        ->toBe([['beacon' => '0f0e0d0c-0b0a-4908-8706-050403020100-1-2', 'place' => 'poi-pharmacy-fr']])
        ->and(array_column((array) $this->getJson('/!/aether-campus-wayfinding/places?site=fr')->json('places'), 'id'))->toContain('poi-pharmacy-fr');
});
