<?php

declare(strict_types=1);

use Illuminate\Routing\RouteCollection;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\Directory\DirectoryPage;
use UAMSWeb\Aether\CampusWayfinding\Tags\CampusDirectory;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * The place directory's pages and tag: the list A to Z, the search and
 * category filter as plain GET requests, the empty state, escaping, and each
 * place's page with its building, floor, accessibility notes and step-free
 * entrances. Seeded by `seedDirectory()`
 * (tests/Support/directory.php).
 *
 * @command  vendor/bin/pest tests/Integration/DirectoryPagesTest.php
 */
it('lists every published place A to Z, with no draft, and says how many', function (): void {
    seedDirectory();

    $html = (string) $this->get('/campus/directory')->assertOk()->getContent();

    expect(directoryTitles($html))->toBe(['Cafe 2', 'Cafe 10', 'Central Building', 'Old Building', 'Pharmacy'])
        ->and(directoryStatus($html))->toBe('5 places, A to Z.')
        ->and($html)->toContain('<title>Campus directory</title>')
        ->toContain('<h1 id="campus-directory-1-heading">Campus directory</h1>')
        ->toContain('<a href="/campus/directory/poi-pharmacy">Pharmacy</a>')
        ->toContain('Patient services, Level 1')
        ->not->toContain('Draft place')
        ->not->toContain('data-campus-directory-clear');
});

it('searches by name or keyword, and filters by category, as plain GET requests', function (string $query, array $titles, string $status): void {
    seedDirectory();

    $html = (string) $this->get('/campus/directory?'.$query)->assertOk()->getContent();

    expect(directoryTitles($html))->toBe($titles)
        ->and(directoryStatus($html))->toBe($status)
        ->and($html)->toContain('data-campus-directory-clear');
})->with([
    'a keyword' => ['q=drugstore', ['Pharmacy'], '1 place found.'],
    'part of a name' => ['q=cafe', ['Cafe 2', 'Cafe 10'], '2 places found.'],
    'a category' => ['category=food', ['Cafe 2', 'Cafe 10'], '2 places found.'],
    'a facility kind as a category' => ['category=building', ['Central Building', 'Old Building'], '2 places found.'],
    'words and a category' => ['q=10&category=food', ['Cafe 10'], '1 place found.'],
]);

it('finds a facility by an enabled alternate name, after a place whose own name matches', function (): void {
    seedDirectory();
    saveFacility('garage', 'parking_facility', ['title' => 'Parking 3', 'alternate_name' => [
        ['id' => 'a', 'type' => 'new_set', 'enabled' => true, 'text' => 'Deck 3'],
        ['id' => 'b', 'type' => 'new_set', 'enabled' => false, 'text' => 'Old Ramp'],
    ]]);
    saveFacility('poi-deck', 'point_of_interest', ['title' => 'Sun Deck 3', 'category' => 'services']);

    expect(directoryTitles((string) $this->get('/campus/directory?q=deck+3')->assertOk()->getContent()))->toBe(['Sun Deck 3', 'Parking 3'])
        ->and(directoryTitles((string) $this->get('/campus/directory?q=ramp')->assertOk()->getContent()))->toBe([]);
});

it('keeps the search in the form, and offers each category', function (): void {
    seedDirectory();

    $html = (string) $this->get('/campus/directory?q=cafe&category=food')->getContent();

    expect($html)->toContain('name="q" value="cafe"')
        ->toMatch('/<option value="food"\s+selected>Food<\/option>/')
        ->toMatch('/<option value="services"\s*>Patient services<\/option>/')
        ->toMatch('/<option value="building"\s*>Building<\/option>/')
        ->toContain('<option value="">All categories</option>');
});

it('says when nothing is found, and offers the whole list again', function (): void {
    seedDirectory();

    $html = (string) $this->get('/campus/directory?q=xylophone')->assertOk()->getContent();

    expect(directoryTitles($html))->toBe([])
        ->and(directoryStatus($html))->toBe('No places found.')
        ->and($html)->toContain('No place matches that search.')
        ->toMatch('/<a href="http:\/\/localhost\/campus\/directory" data-campus-directory-clear>Show every place<\/a>/');
});

it('escapes the search where it shows it', function (): void {
    seedDirectory();

    $html = (string) $this->get('/campus/directory?q='.urlencode('"><script>alert(1)</script>'))->assertOk()->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->toContain('value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"');
});

it('shows a place with its building, floor, accessibility notes and step-free entrances', function (): void {
    seedDirectory();

    $html = (string) $this->get('/campus/directory/poi-pharmacy')->assertOk()->getContent();

    expect($html)->toContain('<title>Pharmacy</title>')
        ->toContain('<h1>Pharmacy</h1>')
        ->toContain('Prescriptions &lt;and&gt; refills.')
        ->toMatch('/<dt>Building<\/dt>\s*<dd>\s*<a href="\/campus\/directory\/building-1">Central Building<\/a>/')
        ->toMatch('/<dt>Floor<\/dt>\s*<dd>Level 1<\/dd>/')
        ->toContain('Counter at seated height.<br />')
        ->toContain('<strong>East door</strong>: The east door opens by itself.')
        ->not->toContain('Main door')
        ->not->toContain('Not yet on the campus map.')
        ->toContain('<a href="/campus/directory">Back to the campus directory</a>');
});

it('shows a building with its own step-free entrances, and a place with no coordinate', function (): void {
    seedDirectory();

    expect((string) $this->get('/campus/directory/building-1')->assertOk()->getContent())->toContain('<strong>East door</strong>')
        ->and((string) $this->get('/campus/directory/poi-cafe-2')->assertOk()->getContent())
        ->toContain('<h1>Cafe 2</h1>')
        ->toMatch('/<dt>Location<\/dt>\s*<dd>Not yet on the campus map.<\/dd>/')
        ->not->toContain('Step-free entrances');
});

it('answers a draft or unknown place with a 404', function (string $id): void {
    seedDirectory();

    $this->get('/campus/directory/'.$id)->assertNotFound();
})->with(['poi-draft', 'no-such-place']);

it('reads the page prefix the host sets, and none when it is blank', function (mixed $url, ?string $prefix): void {
    config()->set('aether-campus-wayfinding.directory.url', $url);

    expect(DirectoryPage::prefix())->toBe($prefix);
})->with([
    'the default' => ['campus/directory', 'campus/directory'],
    'slashes at the ends' => ['/places/', 'places'],
    'blank' => ['  ', null],
    'not text' => [null, null],
]);

it('lists places without links when the pages are off, and renders no place for an unknown id', function (): void {
    seedDirectory();
    app('router')->setRoutes(new RouteCollection);

    $list = new CampusDirectory;
    $list->setContext([]);
    $list->setParameters(['categories' => 'food', 'heading' => 'Places to eat', 'heading_level' => 9]);

    $html = $list->index();

    $place = new CampusDirectory;
    $place->setContext([]);
    $place->setParameters(['id' => 'no-such-place']);

    expect(DirectoryPage::url())->toBeNull()
        ->and(directoryTitles($html))->toBe(['Cafe 2', 'Cafe 10'])
        ->and($html)->toContain('<h4 id="campus-directory-')
        ->toContain('Places to eat</h4>')
        ->not->toContain('<a href="/campus/directory/')
        ->and($place->place())->toBe('');
});
