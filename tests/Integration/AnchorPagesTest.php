<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Statamic\Fields\Blueprint;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorCodes;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorPage;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * The QR code start points: each anchor's code, given on first save and kept,
 * and the page a code opens, with the walking route starting at its place.
 * Seeded by `seedAnchors()` (tests/Support/anchors.php).
 *
 * @command  vendor/bin/pest tests/Integration/AnchorPagesTest.php
 */
it("opens a code's page with the route starting at its place", function (): void {
    seedAnchors();

    $html = $this->get('/campus/at/k7m2p9qx')->assertOk()->getContent();
    $html = is_string($html) ? $html : '';

    expect($html)->toContain('<title>You are at Clinic</title>')
        ->toContain('<h1>You are at Clinic</h1>')
        ->toMatch('/<section class="campus-anchor" data-campus-anchor>\s*<link rel="stylesheet" href="[^"]*campus-map\.css\?v=/')
        ->toContain('<p class="campus-anchor__floor">Floor: level  1</p>')
        ->toContain('<a href="/campus/buildings/building-1/floors/level-1">See the floor plan</a>')
        ->toContain('<a href="/campus/directory/poi-clinic">Clinic in the campus directory</a>')
        ->toMatch('/<select id="campus-map-\d+-route-from"[^>]*>.*<option value="poi-clinic"\s+selected\s/s')
        ->toMatch('#<form class="campus-map__route".*The start is set to Clinic\. Choose where you are going\..*</form>#s')
        ->and(preg_match_all('/\sselected\s/', $html))->toBe(1);
});

it('says nothing of a route on a site with no walkways', function (): void {
    seedAnchors();
    config()->set('aether-campus-wayfinding.routing.paths');

    $html = $this->get('/campus/at/k7m2p9qx')->assertOk()->getContent();

    expect($html)->toContain('<h1>You are at Clinic</h1>')
        ->toContain('data-campus-map')
        ->not->toContain('Choose where you are going')
        ->not->toContain('walking route');
});

it("opens a building's code on the building's first floor", function (): void {
    seedAnchors();

    $html = $this->get('/campus/at/H4T8W3ZA')->assertOk()->getContent();

    expect($html)->toContain('<h1>You are at Central Building</h1>')
        ->toContain('<a href="/campus/buildings/building-1">See the floor plan</a>')
        ->toMatch('/<option value="building-1"\s+selected\s/');
});

it('shows a plain page with the way to the directory for a code not in use', function (string $code): void {
    seedAnchors();

    $html = $this->get('/campus/at/'.$code)->assertOk()->getContent();

    expect($html)->toContain('<title>Code not in use</title>')
        ->toContain('<h1>This code is not in use</h1>')
        ->toContain('<a href="/campus/directory">Find a place in the campus directory</a>')
        ->not->toContain('data-campus-map')
        ->not->toContain('Clinic');
})->with([
    'never issued' => ['zzzzzzzz'],
    'retired' => ['r5n6v7cd'],
    'a draft' => ['d2f3g4hj'],
    'not a code at all' => ['short'],
    'a code with a letter people confuse' => ['k7m2p9q0'],
]);

it('shows the plain page for an anchor whose place the directory does not list', function (): void {
    seedAnchors();
    saveAnchor('anchor-draft-place', ['title' => 'Draft place sign', 'place' => ['poi-draft'], 'code' => 'm3n4p5q6']);

    expect($this->get('/campus/at/m3n4p5q6')->assertOk()->getContent())->toContain('<h1>This code is not in use</h1>');
});

it('gives an anchor a random code on its first save, and never changes it', function (): void {
    seedAnchors();

    $first = saveAnchor('anchor-new', ['title' => 'New sign', 'place' => ['poi-lab']]);
    $code = $first->get('code');
    $first->set('title', 'New sign, moved');
    $first->save();

    $second = saveAnchor('anchor-other', ['title' => 'Other sign', 'place' => ['poi-lab']]);

    expect($code)->toBeString()
        ->and(AnchorCodes::normalize(is_string($code) ? $code : ''))->toBe($code)
        ->and($first->get('code'))->toBe($code)
        ->and($second->get('code'))->not->toBe($code);
});

it('leaves the code of an entry in another collection alone', function (): void {
    seedAnchors();

    saveFacility('poi-extra', 'point_of_interest', ['title' => 'Extra']);
    $entry = anchorEntry('poi-extra');

    expect($entry->get('code'))->toBeNull();
});

it('puts nothing but the page address in a code, absolute', function (): void {
    seedAnchors();

    expect(AnchorPage::url('k7m2p9qx'))->toBe(url('/campus/at/k7m2p9qx'))
        ->and(AnchorPage::url('k7m2p9qx'))->not->toContain('?');
});

it('serves no pages when the host turns them off', function (): void {
    config()->set('aether-campus-wayfinding.anchors.url', ' / ');
    app('router')->setRoutes(new RouteCollection);
    require __DIR__.'/../../routes/web.php';
    $served = array_map(static fn (Route $route): string => $route->uri(), app('router')->getRoutes()->getRoutes());

    expect(AnchorPage::prefix())->toBeNull()
        ->and($served)->toContain('campus/directory')
        ->not->toContain('{code}')
        ->not->toContain('campus/at/{code}');
});

it("serves the QR code start point blueprint as the anchors collection's own", function (): void {
    seedAnchors();

    $blueprint = anchorEntry('anchor-clinic')->blueprint();

    expect($blueprint instanceof Blueprint ? $blueprint->title() : null)->toBe('QR Code Start Point')
        ->and($blueprint instanceof Blueprint ? $blueprint->fields()->all()->keys()->all() : null)->toBe(['title', 'place', 'code', 'retired', 'slug']);
});
