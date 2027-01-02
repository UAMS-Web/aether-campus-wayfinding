<?php

declare(strict_types=1);

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Site;
use Statamic\Sites\Site as SiteObject;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\Places\Place;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceSources;
use UAMSWeb\Aether\CampusWayfinding\Places\SuppliedPlace;
use UAMSWeb\Aether\CampusWayfinding\Routing\EntranceRecords;
use UAMSWeb\Aether\CampusWayfinding\Tags\CampusDirectory;

uses(PreventsSavingStacheItemsToDisk::class);

/*
 * Places other packages add through `PlaceSources`, over the campus
 * `seedCampus()` and `seedRoutes()` seed (tests/Support).
 */

/**
 * Register a source that gives some places.
 *
 * @param  list<SuppliedPlace>  $places  The places.
 * @param  string  $name  The source's name.
 */
function supply(array $places, string $name = 'clinics'): void
{
    app(PlaceSources::class)->register($name, static fn (): array => $places);
    Blink::flush();
}

/**
 * The places endpoint's rows by id.
 *
 * @return array<string, array<string, mixed>> The rows.
 */
function placeRows(): array
{
    /** @var list<array<string, mixed>> $rows */
    $rows = test()->getJson('/!/aether-campus-wayfinding/places')->assertOk()->json('places');

    $byId = [];
    foreach ($rows as $row) {
        $byId[is_string($row['id']) ? $row['id'] : ''] = $row;
    }

    return $byId;
}

/**
 * Render `{{ campus_directory }}` or `{{ campus_directory:place }}`.
 *
 * @param  array<string, mixed>  $parameters  The tag's parameters.
 */
function renderDirectoryTag(string $method = 'index', array $parameters = []): string
{
    $tag = new CampusDirectory;
    $tag->setContext([]);
    $tag->setParameters($parameters);

    return $method === 'place' ? $tag->place() : $tag->index();
}

it('lists a supplied place by name among the campus places, with its web address and its point', function (): void {
    seedCampus();
    supply([new SuppliedPlace('clinic-1', ' Heart Clinic ', 'https://example.org/heart', 10.05, -20.02)]);

    $rows = placeRows();

    expect(array_keys($rows))->toBe(['poi-cafe-2', 'poi-cafe', 'building-1', 'clinic-1', 'building-2', 'poi-pharmacy'])
        ->and($rows['clinic-1'])->toBe([
            'id' => 'clinic-1',
            'title' => 'Heart Clinic',
            'kind' => 'supplied',
            'category' => null,
            'floor' => null,
            'lat' => 10.05,
            'lng' => -20.02,
            'keywords' => [],
            'url' => 'https://example.org/heart',
        ])
        ->and($rows['poi-pharmacy'])->not->toHaveKey('url');
});

it('lists supplied places on a site with no campus collection', function (): void {
    supply([new SuppliedPlace('clinic-1', 'Heart Clinic')]);

    expect(array_keys(placeRows()))->toBe(['clinic-1']);
});

it('finds a supplied place by name in the directory, with links to its page and its web page', function (): void {
    seedCampus();
    supply([new SuppliedPlace('clinic-1', 'Heart Clinic', '/clinics/heart')]);
    request()->query->set('q', 'clinic heart');

    $list = renderDirectoryTag();

    expect(listedTitles($list))->toBe(['Heart Clinic'])
        ->and($list)->toContain('href="/campus/directory/clinic-1"')
        ->toContain('<a href="/clinics/heart">Web page of Heart Clinic</a>')
        ->and(renderDirectoryTag('place', ['id' => 'clinic-1']))->toContain('Heart Clinic')
        ->toContain('<a href="/clinics/heart">Heart Clinic</a>')
        ->toContain('Not yet on the campus map.');
});

it('shows supplied places on the campus map block, with a marker only for one with a point', function (): void {
    seedCampus();
    supply([
        new SuppliedPlace('clinic-1', 'Heart Clinic', lat: 10.05, lng: -20.02),
        new SuppliedPlace('clinic-2', 'Lung Clinic'),
        new SuppliedPlace('clinic-3', 'Emergency', coterminousBuilding: 'building-1'),
    ]);

    $html = renderCampusMap();

    expect(listedTitles($html))->toBe(['Cafe 2', 'Cafe 10', 'Emergency', 'Heart Clinic', 'Lung Clinic', 'Pharmacy'])
        ->and(preg_match('/data-place-id="clinic-1"[^>]*data-lat="10.05"/', $html))->toBe(1)
        ->and(preg_match('/data-place-id="clinic-2"[^>]*data-lat/', $html))->toBe(0)
        ->and(listedTitles(renderCampusMap(['categories' => 'food'])))->toBe(['Cafe 2', 'Cafe 10']);
});

it('routes to and from a supplied place, and says so when it has no point', function (): void {
    seedRoutes();
    supply([new SuppliedPlace('clinic-1', 'Heart Clinic', lat: 10.051, lng: -20.021), new SuppliedPlace('clinic-2', 'Lung Clinic')]);

    requestRoute($this, ['from' => 'poi-cafe', 'to' => 'clinic-1'])->assertOk()->assertJson(['route' => ['to' => ['id' => 'clinic-1', 'title' => 'Heart Clinic'], 'distance' => 156]]);
    expect(requestRoute($this, ['from' => 'clinic-1', 'to' => 'poi-cafe', 'step_free' => '1'])->assertOk()->json('route.notes'))->toBe([]);
    requestRoute($this, ['from' => 'poi-cafe', 'to' => 'clinic-2'])->assertStatus(422)->assertJson(['reason' => 'no_coordinate']);
});

it("lists a supplied place that is a campus building once, under the building's id", function (): void {
    seedRoutes();
    supply([new SuppliedPlace('clinic-1', 'Emergency Department', 'https://example.org/ed', 1.0, 2.0, 'building-1')]);

    $rows = placeRows();

    expect($rows)->not->toHaveKey('clinic-1')
        ->and($rows['building-1'])->toBe([
            'id' => 'building-1',
            'title' => 'Emergency Department',
            'kind' => 'building',
            'category' => ['slug' => 'building', 'title' => 'Building'],
            'floor' => null,
            'lat' => 10.0501,
            'lng' => -20.0201,
            'keywords' => ['Central Building'],
            'url' => 'https://example.org/ed',
        ])
        ->and(array_column(app(EntranceRecords::class)->all(), 'label'))->toContain('Main door', 'East door');

    // The name people already use for the building still finds it
    request()->query->set('q', 'central building');
    expect(listedTitles(renderDirectoryTag()))->toBe(['Emergency Department']);
});

it("keeps a building's campus name and alternate names as keywords under a supplied name, without repeating that name", function (): void {
    seedCampus();
    saveFacility('building-1', 'building', ['title' => 'Central Building', 'alternate_name' => [
        ['id' => 'a', 'type' => 'new_set', 'enabled' => true, 'text' => 'Emergency Department'],
        ['id' => 'b', 'type' => 'new_set', 'enabled' => true, 'text' => 'The Tower'],
    ]]);
    supply([new SuppliedPlace('clinic-1', 'Emergency Department', coterminousBuilding: 'building-1')]);

    expect(placeRows()['building-1'])->toMatchArray(['title' => 'Emergency Department', 'keywords' => ['Central Building', 'The Tower']]);
});

it("finds the building by its own id and by the supplied one, at the building's entrances", function (string $id): void {
    seedRoutes();
    supply([new SuppliedPlace('clinic-1', 'Emergency Department', coterminousBuilding: 'building-1')]);

    requestRoute($this, ['from' => 'poi-pharmacy', 'to' => $id, 'step_free' => '1'])->assertOk()
        ->assertJson(['route' => ['to' => ['id' => 'building-1', 'title' => 'Emergency Department', 'entrance' => 'East door']]]);
    expect(renderDirectoryTag('place', ['id' => $id]))->toContain('Emergency Department')->toContain('East door');
})->with(['building-1', 'clinic-1']);

it('refuses a route between a building and itself under its supplied id', function (): void {
    seedRoutes();
    supply([new SuppliedPlace('clinic-1', 'Emergency Department', coterminousBuilding: 'building-1')]);

    requestRoute($this, ['from' => 'building-1', 'to' => 'clinic-1'])->assertStatus(422)->assertJson(['reason' => 'same_place']);
});

it('keeps a QR code posted at the building working', function (): void {
    seedAnchors();
    $before = $this->getJson('/!/aether-campus-wayfinding/anchors')->assertOk()->json('anchors');
    supply([new SuppliedPlace('clinic-1', 'Emergency Department', coterminousBuilding: 'building-1')]);

    expect($before)->not->toBe([])
        ->and($this->getJson('/!/aether-campus-wayfinding/anchors')->assertOk()->json('anchors'))->toBe($before);
});

it('uses the supplied point for a building that has none', function (): void {
    seedCampus();
    saveFacility('building-3', 'building', ['title' => 'New Building']);
    supply([new SuppliedPlace('clinic-1', 'Eye Clinic', lat: 10.05, lng: -20.02, coterminousBuilding: 'building-3')]);

    expect(placeRows()['building-3'])->toMatchArray(['title' => 'Eye Clinic', 'lat' => 10.05, 'lng' => -20.02]);
});

it('lists a supplied place on its own when the building it names is taken or is not one', function (): void {
    seedCampus();
    saveFacility('building-9', 'building', ['title' => 'Draft Building'], published: false);
    supply([
        new SuppliedPlace('first', 'First', coterminousBuilding: 'building-1'),
        new SuppliedPlace('second', 'Second', coterminousBuilding: 'building-1'),
        new SuppliedPlace('draft', 'In a draft', coterminousBuilding: 'building-9'),
        new SuppliedPlace('cafe', 'Not a building', coterminousBuilding: 'poi-cafe'),
        new SuppliedPlace('gone', 'Gone', coterminousBuilding: 'no-such-entry'),
    ]);

    $rows = placeRows();

    expect($rows['building-1']['title'])->toBe('First')
        ->and($rows['second'])->toMatchArray(['kind' => 'supplied', 'lat' => 10.0501, 'lng' => -20.0201])
        ->and($rows['draft'])->toMatchArray(['kind' => 'supplied', 'lat' => null])
        ->and($rows['cafe'])->toMatchArray(['kind' => 'supplied', 'lat' => null])
        ->and($rows['gone'])->toMatchArray(['kind' => 'supplied', 'lat' => null])
        ->and($rows['poi-cafe']['title'])->toBe('Cafe 10')
        ->and($rows)->not->toHaveKeys(['first', 'building-9']);
});

it('keeps every other place when a source fails, and logs the source by name', function (Closure $source): void {
    seedCampus();
    $before = placeRows();
    app(PlaceSources::class)->register('broken', $source);
    supply([new SuppliedPlace('clinic-1', 'Heart Clinic')], 'working');
    $log = Log::spy();

    $rows = placeRows();

    expect(array_diff_key($rows, ['clinic-1' => true]))->toBe($before)->and($rows)->toHaveKey('clinic-1');
    $log->shouldHaveReceived('error')->once()->withArgs(static fn (string $message, array $context): bool => $context['source'] === 'broken' && $context['exception'] instanceof Throwable);
})->with([
    'when it is called' => [static fn (): array => throw new RuntimeException('No connection.')],
    'partway through' => [static function (): Generator {
        yield new SuppliedPlace('half', 'Half');
        throw new RuntimeException('Lost.');
    }],
    'by giving something that is no place' => [static fn (): array => [new SuppliedPlace('half', 'Half'), ['id' => 'x']]],
    'by giving no list' => [static fn (): ?array => null],
]);

it('leaves out a supplied place that cannot be listed, and logs why', function (SuppliedPlace $place, string $reason): void {
    seedCampus();
    $before = placeRows();
    supply([new SuppliedPlace('clinic-1', 'Heart Clinic'), $place]);
    $log = Log::spy();

    expect(array_diff_key(placeRows(), ['clinic-1' => true]))->toBe($before);
    $log->shouldHaveReceived('warning')->once()->withArgs(static fn (string $message, array $context): bool => is_string($context['reason']) && str_contains($context['reason'], $reason));
})->with([
    'no name' => [new SuppliedPlace('clinic-2', ' '), 'no name'],
    'a name that is not valid text' => [new SuppliedPlace('clinic-2', "Caf\xE9"), 'not valid UTF-8'],
    'an identifier of dots' => [new SuppliedPlace('..', 'Lung Clinic'), 'identifier cannot'],
    'no identifier' => [new SuppliedPlace('', 'Lung Clinic'), 'identifier cannot'],
    'an identifier with a slash' => [new SuppliedPlace('a/b', 'Lung Clinic'), 'identifier cannot'],
    'an identifier another has' => [new SuppliedPlace('clinic-1', 'Lung Clinic'), 'another place'],
    'an identifier a campus place has' => [new SuppliedPlace('poi-cafe', 'Lung Clinic'), 'a campus place'],
]);

it('lists a place without a web address no link may open, or a point off the globe', function (SuppliedPlace $place): void {
    supply([$place]);

    expect(placeRows()['clinic-1'])->not->toHaveKey('url')->toMatchArray(['lat' => null, 'lng' => null]);
})->with([
    'a script' => [new SuppliedPlace('clinic-1', 'Heart Clinic', 'javascript:alert(1)', 91.0, 0.0)],
    'another host' => [new SuppliedPlace('clinic-1', 'Heart Clinic', '//example.org/x')],
    'another host, by a backslash' => [new SuppliedPlace('clinic-1', 'Heart Clinic', '/\\example.org')],
    'no host' => [new SuppliedPlace('clinic-1', 'Heart Clinic', 'https://')],
    'a relative path' => [new SuppliedPlace('clinic-1', 'Heart Clinic', 'clinics/heart', 0.0, -181.0)],
    'not a number' => [new SuppliedPlace('clinic-1', 'Heart Clinic', '', NAN, 0.0)],
    'half a point' => [new SuppliedPlace('clinic-1', 'Heart Clinic', null, 10.0)],
]);

it('calls a source once for a request, however often the directory is read', function (): void {
    seedRoutes();
    $calls = 0;
    app(PlaceSources::class)->register('clinics', static function () use (&$calls): array {
        $calls++;

        return [new SuppliedPlace('clinic-1', 'Heart Clinic')];
    });

    app(PlaceDirectory::class)->places();
    app(PlaceDirectory::class)->find('clinic-1');
    app(PlaceDirectory::class)->find('building-1');

    expect($calls)->toBe(1);
});

it('marks only supplied places, and buildings listed under one, as supplied', function (): void {
    seedCampus();
    supply([new SuppliedPlace('clinic-1', 'Emergency', coterminousBuilding: 'building-1'), new SuppliedPlace('clinic-2', 'Lung Clinic')]);

    $supplied = array_filter(app(PlaceDirectory::class)->places(), static fn (Place $place): bool => $place->supplied);

    expect(array_values(array_map(static fn (Place $place): string => $place->id, $supplied)))->toBe(['building-1', 'clinic-2']);
});

it('takes a source a service provider registers once the registry is first used', function (): void {
    $provider = new class(app()) extends ServiceProvider
    {
        #[Override]
        public function register(): void
        {
            $this->callAfterResolving(PlaceSources::class, static function (PlaceSources $sources): void {
                $sources->register('clinics', static fn (): array => [new SuppliedPlace('clinic-1', 'Heart Clinic')]);
            });
        }
    };
    app()->register($provider);

    expect(array_keys(placeRows()))->toBe(['clinic-1']);
});

it('lists only the first of two places that name one building as it, and logs the other', function (): void {
    seedRoutes();
    supply([
        new SuppliedPlace('first', 'First', coterminousBuilding: 'building-1'),
        new SuppliedPlace('second', 'Second', coterminousBuilding: 'building-1'),
    ]);
    $log = Log::spy();

    // The second still leads to the building's own doors
    requestRoute($this, ['from' => 'poi-pharmacy', 'to' => 'second', 'step_free' => '1'])->assertOk()
        ->assertJson(['route' => ['to' => ['id' => 'second', 'title' => 'Second', 'entrance' => 'East door']]]);

    $log->shouldHaveReceived('warning')->once()->withArgs(static fn (string $message, array $context): bool => $context === ['building' => 'building-1', 'listed' => 'first', 'place' => 'second']);
    expect(renderDirectoryTag('place', ['id' => 'second']))->toContain('Second')->toContain('East door');
});

it('serves the campus places when a supplied web address is not valid text', function (): void {
    supply([new SuppliedPlace('clinic-1', 'Heart Clinic', "/caf\xE9")]);

    expect(placeRows()['clinic-1'])->not->toHaveKey('url');
});

it('stops a source that reads the directory, and keeps the campus places', function (): void {
    seedCampus();
    $before = placeRows();
    app(PlaceSources::class)->register('loop', static function (): array {
        app(PlaceDirectory::class)->places();

        return [];
    });
    Blink::flush();
    $log = Log::spy();

    expect(placeRows())->toBe($before);
    $log->shouldHaveReceived('error')->once()->withArgs(static fn (string $message, array $context): bool => $context['source'] === 'loop' && $context['exception'] instanceof LogicException);
});

it("opens the map block at a building's supplied point, with the start chosen by either id", function (): void {
    seedRoutes();
    saveFacility('building-3', 'building', ['title' => 'New Building']);
    supply([new SuppliedPlace('clinic-1', 'Eye Clinic', lat: 10.05, lng: -20.02, coterminousBuilding: 'building-3')]);
    config()->set('aether-campus-wayfinding.map.style_url', 'https://example.org/style.json');

    $html = renderCampusMap(['from' => 'clinic-1', 'start_building' => 'building-3']);

    expect($html)->toContain('data-center-lat="10.05"')
        ->and(preg_match('/<option value="building-3" selected/', $html))->toBe(1);
});

it("names a building's floor plans as the directory does, and the walkways check by its campus name", function (): void {
    seedFloors();
    saveFacility('building-1', 'building', ['title' => 'Central Building', 'entrances' => [['id' => 'main', 'label' => 'Main door', 'is_main' => true, 'step_free' => 'no', 'map' => ['lat' => 10.0501, 'lng' => -20.0201]]]]);
    supply([new SuppliedPlace('clinic-1', 'Emergency Department', coterminousBuilding: 'building-1')]);

    expect(renderFloorPlans(['building' => 'building-1']))->toContain('Emergency Department floor plans')
        ->and(app(EntranceRecords::class)->all()[0]['building'])->toBe('Central Building');
});

it('lists a place whose identifier is a number or an entry of another collection', function (): void {
    seedCampus();
    $collection = Collection::make('clinics');
    $collection->save();

    $entry = new Entry;
    $entry->collection('clinics');
    $entry->id('clinic-entry');
    $entry->slug('clinic-entry');
    $entry->data(['title' => 'Entry title']);
    $entry->save();
    supply([new SuppliedPlace('123', 'Numbered'), new SuppliedPlace('clinic-entry', 'Heart Clinic')]);

    expect(placeRows())->toHaveKeys(['123', 'clinic-entry'])
        ->and(app(PlaceDirectory::class)->find('123')['place']->title ?? null)->toBe('Numbered')
        ->and(app(PlaceDirectory::class)->find('clinic-entry')['place']->title ?? null)->toBe('Heart Clinic');
});

it('links a supplied place to its web page alone when the directory pages are off', function (): void {
    supply([new SuppliedPlace('clinic-1', 'Heart Clinic', '/clinics/heart')]);
    app('router')->setRoutes(new RouteCollection);

    expect(substr_count(renderDirectoryTag(), 'href="/clinics/heart"'))->toBe(1);
});

it('gives each site its own supplied places, and finds a building named by its entry in another site', function (): void {
    Site::setSites([
        'default' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => '/fr/', 'locale' => 'fr_FR'],
    ]);
    seedCampus();
    /** @var StatamicCollection $campus */
    $campus = Collection::findByHandle('points_of_interest');
    $campus->sites(['default', 'fr']);
    $campus->save();
    localizeFr('building-1');
    app(PlaceSources::class)->register('clinics', static function (): array {
        $site = Site::current();
        $handle = $site instanceof SiteObject && $site->handle() === 'fr' ? 'fr' : 'default';

        return [new SuppliedPlace('clinic', "Emergency {$handle}", coterminousBuilding: 'building-1'), new SuppliedPlace("only-{$handle}", 'Heart Clinic')];
    });
    Blink::flush();
    $supplied = static fn (): array => array_map(static fn (Place $place): string => "{$place->id}: {$place->title}", array_values(array_filter(app(PlaceDirectory::class)->places(), static fn (Place $place): bool => $place->supplied)));

    // Read both sites in one request, as a queue or a rendered page could
    $default = $supplied();
    Site::setCurrent('fr');

    expect($default)->toBe(['building-1: Emergency default', 'only-default: Heart Clinic'])
        ->and($supplied())->toBe(['building-1-fr: Emergency fr', 'only-fr: Heart Clinic'])
        ->and(app(PlaceDirectory::class)->find('only-fr'))->not->toBeNull()
        ->and(app(PlaceDirectory::class)->find('only-default'))->toBeNull();
});

it('finds a place by a word its source supplies, under its own name, after any match on a name', function (): void {
    seedCampus();
    supply([
        new SuppliedPlace('clinic-1', 'Bone Clinic', keywords: ['Spine Surgery']),
        new SuppliedPlace('clinic-2', 'Spine Institute'),
        new SuppliedPlace('clinic-3', 'Emergency', coterminousBuilding: 'building-1', keywords: ['Spine Surgery']),
    ]);
    request()->query->set('q', 'spine');

    expect(listedTitles(renderDirectoryTag()))->toBe(['Spine Institute', 'Bone Clinic', 'Emergency']);
});

it("gives the supplied words in the places answer, after the place's own other names", function (): void {
    seedCampus();
    $own = placeRows()['building-1'];
    supply([
        new SuppliedPlace('clinic-1', 'Bone Clinic', keywords: [' Spine Surgery ', '', 'Spine Surgery', 7, null, ['Knee'], "Caf\xE9", 'Bone Clinic', 'Joint Care']),
        new SuppliedPlace('clinic-3', 'Emergency', coterminousBuilding: 'building-1', keywords: ['Trauma Care', $own['title'], 'Emergency']),
    ]);

    $rows = placeRows();

    expect($rows['clinic-1']['keywords'])->toBe(['Spine Surgery', 'Joint Care'])
        ->and($rows['building-1']['keywords'])->toBe([$own['title'], ...(array) $own['keywords'], 'Trauma Care']);
});
