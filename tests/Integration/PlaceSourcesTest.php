<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Statamic\Facades\Blink;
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
        new SuppliedPlace('clinic-3', 'Emergency', building: 'building-1'),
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
    requestRoute($this, ['from' => 'clinic-1', 'to' => 'poi-cafe', 'step_free' => '1'])->assertOk()->assertJson(['route' => ['notes' => []]]);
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
            'url' => 'https://example.org/ed',
        ])
        ->and(array_column(app(EntranceRecords::class)->all(), 'label'))->toContain('Main door', 'East door');

    // The name people already use for the building still finds it
    request()->query->set('q', 'central building');
    expect(listedTitles(renderDirectoryTag()))->toBe(['Emergency Department']);
});

it("finds the building by its own id and by the supplied one, at the building's entrances", function (string $id): void {
    seedRoutes();
    supply([new SuppliedPlace('clinic-1', 'Emergency Department', building: 'building-1')]);

    requestRoute($this, ['from' => 'poi-pharmacy', 'to' => $id, 'step_free' => '1'])->assertOk()
        ->assertJson(['route' => ['to' => ['id' => 'building-1', 'title' => 'Emergency Department', 'entrance' => 'East door']]]);
    expect(renderDirectoryTag('place', ['id' => $id]))->toContain('Emergency Department')->toContain('East door');
})->with(['building-1', 'clinic-1']);

it('refuses a route between a building and itself under its supplied id', function (): void {
    seedRoutes();
    supply([new SuppliedPlace('clinic-1', 'Emergency Department', building: 'building-1')]);

    requestRoute($this, ['from' => 'building-1', 'to' => 'clinic-1'])->assertStatus(422)->assertJson(['reason' => 'same_place']);
});

it('keeps a QR code posted at the building working', function (): void {
    seedAnchors();
    $before = $this->getJson('/!/aether-campus-wayfinding/anchors')->assertOk()->json('anchors');
    supply([new SuppliedPlace('clinic-1', 'Emergency Department', building: 'building-1')]);

    expect($before)->not->toBe([])
        ->and($this->getJson('/!/aether-campus-wayfinding/anchors')->assertOk()->json('anchors'))->toBe($before);
});

it('uses the supplied point for a building that has none', function (): void {
    seedCampus();
    saveFacility('building-3', 'building', ['title' => 'New Building']);
    supply([new SuppliedPlace('clinic-1', 'Eye Clinic', lat: 10.05, lng: -20.02, building: 'building-3')]);

    expect(placeRows()['building-3'])->toMatchArray(['title' => 'Eye Clinic', 'lat' => 10.05, 'lng' => -20.02]);
});

it('lists a supplied place on its own when the building it names is taken or is not one', function (): void {
    seedCampus();
    saveFacility('building-9', 'building', ['title' => 'Draft Building'], published: false);
    supply([
        new SuppliedPlace('first', 'First', building: 'building-1'),
        new SuppliedPlace('second', 'Second', building: 'building-1'),
        new SuppliedPlace('draft', 'In a draft', building: 'building-9'),
        new SuppliedPlace('cafe', 'Not a building', building: 'poi-cafe'),
        new SuppliedPlace('gone', 'Gone', building: 'no-such-entry'),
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
    'no identifier' => [new SuppliedPlace('', 'Lung Clinic'), 'identifier is empty'],
    'an identifier with a slash' => [new SuppliedPlace('a/b', 'Lung Clinic'), 'identifier is empty or holds'],
    'an identifier another has' => [new SuppliedPlace('clinic-1', 'Lung Clinic'), 'another place'],
    'an identifier a campus place has' => [new SuppliedPlace('poi-cafe', 'Lung Clinic'), 'a campus place'],
]);

it('lists a place without a web address no link may open, or a point off the globe', function (SuppliedPlace $place): void {
    supply([$place]);

    expect(placeRows()['clinic-1'])->not->toHaveKey('url')->toMatchArray(['lat' => null, 'lng' => null]);
})->with([
    'a script' => [new SuppliedPlace('clinic-1', 'Heart Clinic', 'javascript:alert(1)', 91.0, 0.0)],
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
    supply([new SuppliedPlace('clinic-1', 'Emergency', building: 'building-1'), new SuppliedPlace('clinic-2', 'Lung Clinic')]);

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
