<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Facades\Collection;
use Statamic\Facades\Site;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Symfony\Component\HttpFoundation\Response;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorDirectory;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * The anchors endpoint over `seedAnchors()` (tests/Support/anchors.php): every
 * QR code in use, the same for every caller, and nothing about a code that is
 * not in use.
 *
 * @command  vendor/bin/pest tests/Integration/AnchorsEndpointTest.php
 */

/**
 * The codes a response lists.
 *
 * @param  TestResponse<Response>  $response  The response.
 * @return list<mixed> The codes.
 */
function listedCodes(TestResponse $response): array
{
    return array_column((array) $response->assertOk()->json('anchors'), 'code');
}

/**
 * Give the host a second, French site, and the collections on both.
 */
function addFrenchSite(): void
{
    Site::setSites([
        'default' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => '/fr/', 'locale' => 'fr_FR'],
    ]);
    seedAnchors();
    foreach (['points_of_interest', AnchorDirectory::COLLECTION] as $handle) {
        /** @var StatamicCollection $collection */
        $collection = Collection::findByHandle($handle);
        $collection->sites(['default', 'fr']);
        $collection->save();
    }
}

it('returns every code in use, in code order, with the id the places endpoint gives its place', function (): void {
    seedAnchors();

    $response = $this->getJson('/!/aether-campus-wayfinding/anchors')->assertOk();
    $places = array_column((array) $this->getJson('/!/aether-campus-wayfinding/places')->json('places'), 'id');

    expect($response->json())->toBe([
        'version' => 1,
        'status' => 'ok',
        'anchors' => [
            ['code' => 'h4t8w3za', 'place' => 'building-1'],
            ['code' => 'k7m2p9qx', 'place' => 'poi-clinic'],
        ],
    ])->and($places)->toContain('building-1', 'poi-clinic');
});

it('lists codes that look like numbers as text, in character order', function (): void {
    seedAnchors();
    saveAnchor('anchor-digits', ['title' => 'Digits', 'place' => ['poi-clinic'], 'code' => '99999999']);
    saveAnchor('anchor-exponent', ['title' => 'Exponent', 'place' => ['poi-clinic'], 'code' => '2e222222']);
    saveAnchor('anchor-larger', ['title' => 'Larger', 'place' => ['poi-clinic'], 'code' => '23456789']);

    expect(listedCodes($this->getJson('/!/aether-campus-wayfinding/anchors')))
        ->toBe(['23456789', '2e222222', '99999999', 'h4t8w3za', 'k7m2p9qx']);
});

it('leaves out a code that is not in use', function (array $data, bool $published): void {
    seedAnchors();
    /** @var array<string, mixed> $values */
    $values = ['title' => 'Probe', 'code' => 'm3n4p5q6', ...$data];
    saveAnchor('anchor-probe', $values, $published);

    expect(listedCodes($this->getJson('/!/aether-campus-wayfinding/anchors')))->toBe(['h4t8w3za', 'k7m2p9qx']);
})->with([
    'retired' => [['place' => ['poi-clinic'], 'retired' => true], true],
    'a draft' => [['place' => ['poi-clinic']], false],
    'a place the directory does not list' => [['place' => ['poi-draft']], true],
    'a place that no longer exists' => [['place' => ['poi-gone']], true],
    'no place' => [[], true],
    'text that is not a code' => [['place' => ['poi-clinic'], 'code' => 'short'], true],
    'a code its page would not open' => [['place' => ['poi-clinic'], 'code' => 'M3N4P5Q6'], true],
]);

it('leaves out a scheduled code and an expired one', function (string $future, string $past): void {
    // A `private` side makes an entry dated on it scheduled (future) or expired (past), while it stays published
    seedFloors();
    $collection = new StatamicCollection;
    $collection->handle(AnchorDirectory::COLLECTION);
    $collection->dated(true);
    $collection->futureDateBehavior($future);
    $collection->pastDateBehavior($past);
    $collection->save();
    foreach (['f2f2f2f2' => now()->addDay(), 'p2p2p2p2' => now()->subDay()] as $code => $date) {
        $entry = saveAnchor('anchor-'.$code, ['title' => 'Dated', 'place' => ['poi-clinic'], 'code' => $code]);
        $entry->date($date);
        $entry->save();
    }

    expect(listedCodes($this->getJson('/!/aether-campus-wayfinding/anchors')))->toBe($future === 'private' ? ['p2p2p2p2'] : ['f2f2f2f2']);
})->with(['scheduled' => ['private', 'public'], 'expired' => ['public', 'private']]);

it('lists a code two entries share once, for the entry its page opens', function (): void {
    seedAnchors();
    saveAnchor('anchor-second', ['title' => 'Copied', 'place' => ['poi-lab'], 'code' => 'k7m2p9qx']);

    $rows = (array) $this->getJson('/!/aether-campus-wayfinding/anchors')->assertOk()->json('anchors');

    expect(array_column($rows, 'code'))->toBe(['h4t8w3za', 'k7m2p9qx'])
        ->and(array_column($rows, 'place', 'code')['k7m2p9qx'])->toBe(app(AnchorDirectory::class)->find('k7m2p9qx')?->place->id);
});

it('returns the same body whatever a request carries, a code included', function (array $query): void {
    seedAnchors();
    $plain = $this->get('/!/aether-campus-wayfinding/anchors')->assertOk()->getContent();

    $carrying = $this->get('/!/aether-campus-wayfinding/anchors?'.http_build_query($query))->assertOk()->getContent();

    expect($carrying)->toBe($plain)->and($plain)->toContain('k7m2p9qx');
})->with([
    'a code in use' => [['code' => 'k7m2p9qx']],
    'a retired code' => [['code' => 'r5n6v7cd']],
    'filters a client might try' => [['anchor' => 'k7m2p9qx', 'place' => 'poi-clinic', 'q' => 'clinic', 'limit' => '1', 'anchors' => ['k7m2p9qx']]],
]);

it('gives no caller a cookie or a session that records the request', function (): void {
    seedAnchors();

    $response = $this->get('/!/aether-campus-wayfinding/anchors?code=k7m2p9qx')->assertOk();

    expect($response->headers->all('set-cookie'))->toBe([])
        ->and(session()->all())->not->toHaveKey('_previous');

    // The places endpoint, which keeps the host's session, as the control
    expect($this->get('/!/aether-campus-wayfinding/places')->headers->all('set-cookie'))->not->toBe([]);
});

it('logs nothing about a request', function (): void {
    seedAnchors();
    $log = Log::spy();

    $this->getJson('/!/aether-campus-wayfinding/anchors?code=k7m2p9qx')->assertOk();

    foreach (['log', 'emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'] as $method) {
        $log->shouldNotHaveReceived($method);
    }
});

it('returns an empty list, without failing, on a host that has no anchors collection', function (): void {
    seedCampus();

    $this->getJson('/!/aether-campus-wayfinding/anchors')->assertOk()->assertExactJson(['version' => 1, 'status' => 'ok', 'anchors' => []]);
});

it("gives each site the codes localized to it, with its own places' ids, and refuses a site the host does not have", function (): void {
    addFrenchSite();
    localizeFr('poi-clinic', ['title' => 'Hall']);
    localizeFr('anchor-clinic');
    localizeFr('anchor-retired');

    expect($this->getJson('/!/aether-campus-wayfinding/anchors?site=fr')->assertOk()->json('anchors'))
        ->toBe([['code' => 'k7m2p9qx', 'place' => 'poi-clinic-fr']])
        ->and(array_column((array) $this->getJson('/!/aether-campus-wayfinding/places?site=fr')->json('places'), 'id'))->toContain('poi-clinic-fr')
        ->and($this->getJson('/!/aether-campus-wayfinding/anchors')->assertOk()->json('anchors'))
        ->toBe([['code' => 'h4t8w3za', 'place' => 'building-1'], ['code' => 'k7m2p9qx', 'place' => 'poi-clinic']]);

    $this->getJson('/!/aether-campus-wayfinding/anchors?site=xx')->assertStatus(422)->assertJsonPath('reason', 'invalid_request');
});

it('limits how many times one address may read the list a minute, apart from the other endpoints', function (): void {
    seedAnchors();
    config()->set('aether-campus-wayfinding.routing.rate_limit', 2);

    foreach (['places', 'beacons', 'anchors'] as $endpoint) {
        $this->getJson('/!/aether-campus-wayfinding/'.$endpoint)->assertOk();
        $this->getJson('/!/aether-campus-wayfinding/'.$endpoint)->assertOk();
    }
    $this->getJson('/!/aether-campus-wayfinding/anchors')
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertExactJson(['version' => 1, 'status' => 'failed', 'reason' => 'rate_limited', 'message' => 'Too many QR code requests. Wait a minute, then try again.', 'directory_url' => null]);
});
