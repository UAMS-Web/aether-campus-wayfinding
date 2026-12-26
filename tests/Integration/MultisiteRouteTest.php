<?php

declare(strict_types=1);

use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Sites\Site as SiteObject;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

// cspell:words Pharmacie pharmacie
uses(PreventsSavingStacheItemsToDisk::class);

/**
 * The route endpoint on a multisite host whose sites differ by a path prefix.
 * The endpoint's address carries no prefix, so the campus map block names its
 * site, and the endpoint looks places up in that site.
 *
 * @command  vendor/bin/pest tests/Integration/MultisiteRouteTest.php
 */
beforeEach(function (): void {
    Site::setSites([
        'default' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => '/fr/', 'locale' => 'fr_FR'],
    ]);
    seedRoutes();
    /** @var StatamicCollection $facilities */
    $facilities = Collection::findByHandle('points_of_interest');
    $facilities->sites(['default', 'fr']);
    $facilities->save();

    // Two places of the French site alone, on the walkways the default site's places use
    foreach (['poi-fr-cafe' => ['Café', 10.0501, -20.0201], 'poi-fr-pharmacie' => ['Pharmacie', 10.052, -20.022]] as $id => [$title, $lat, $lng]) {
        /** @var StatamicEntry $entry */
        $entry = Entry::make();
        $entry->collection('points_of_interest');
        $entry->blueprint('point_of_interest');
        $entry->locale('fr');
        $entry->id($id);
        $entry->slug($id);
        $entry->data(['title' => $title, 'map' => ['lat' => $lat, 'lng' => $lng]]);
        $entry->save();
    }
});

it("takes the default site for a request that names none, so it finds no other site's places", function (): void {
    requestRoute($this, ['from' => 'poi-fr-cafe', 'to' => 'poi-fr-pharmacie'])
        ->assertStatus(422)->assertJsonPath('reason', 'unknown_place');

    requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk();
});

it('finds the places of the site the request names', function (): void {
    requestRoute($this, ['from' => 'poi-fr-cafe', 'to' => 'poi-fr-pharmacie', 'site' => 'fr'])
        ->assertOk()->assertJsonPath('route.to.title', 'Pharmacie');

    requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy', 'site' => 'default'])->assertOk();

    // Each site's places are its own
    requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy', 'site' => 'fr'])
        ->assertStatus(422)->assertJsonPath('reason', 'unknown_place');

    // The named site lasts for that request alone
    $current = Site::current();
    expect($current instanceof SiteObject ? $current->handle() : null)->toBe('default');
});

it('refuses a site that is not configured', function (mixed $site): void {
    requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy', 'site' => $site])
        ->assertStatus(422)
        ->assertJsonPath('reason', 'invalid_request')
        ->assertJsonPath('message', "This page's site is not one the route service knows.");
})->with([
    'an unknown handle' => ['de'],
    'a list' => [['fr']],
]);

it("has a non-default site's block ask the route endpoint for that site", function (): void {
    Site::setCurrent('fr');

    expect(renderCampusMap())->toContain('action="/!/aether-campus-wayfinding/route?site=fr"')->toContain('value="poi-fr-cafe"');
});

it("leaves a single site's route address as it was", function (): void {
    Site::setSites(['default' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US']]);

    expect(renderCampusMap())->toContain('action="/!/aether-campus-wayfinding/route"');
});

it("lists the named site's places from the places endpoint", function (): void {
    $french = $this->getJson('/!/aether-campus-wayfinding/places?site=fr')->assertOk();
    $default = $this->getJson('/!/aether-campus-wayfinding/places')->assertOk();

    expect($french->json('places.*.id'))->toBe(['poi-fr-cafe', 'poi-fr-pharmacie'])
        ->and($default->json('places.*.id'))->toContain('building-1')->not->toContain('poi-fr-cafe')
        ->and(Site::current())->toBe(Site::get('default'));
});

it('refuses a site the places endpoint does not know', function (string $query): void {
    $this->getJson('/!/aether-campus-wayfinding/places?'.$query)
        ->assertStatus(422)
        ->assertJson(['status' => 'failed', 'reason' => 'invalid_request', 'message' => "This page's site is not one the places list knows."]);
})->with(['an unknown handle' => ['site=de'], 'a list' => ['site[]=fr']]);
