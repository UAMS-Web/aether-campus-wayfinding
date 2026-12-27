<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Tags;

use Statamic\Entries\Entry;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Campus\Services\BuildingEntranceService;
use UAMSWeb\Aether\CampusWayfinding\Directory\DirectoryPage;
use UAMSWeb\Aether\CampusWayfinding\Directory\DirectorySearch;
use UAMSWeb\Aether\CampusWayfinding\Places\Place;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;

/**
 * The `{{ campus_directory }}` tag: the searchable place directory, A to Z,
 * with a text search over each place's name, other names and search keywords,
 * which lists matches on the name first, and a category filter, as a plain GET
 * form that works without JavaScript. It reads the search from the page's `q`
 * and `category` query parameters.
 *
 * `{{ campus_directory:place :id="place" }}` renders one place: its
 * description, building, floor, accessibility notes and the arrival
 * description of each step-free entrance.
 *
 * Parameters: `categories` limits the list to those category slugs (a list,
 * or `|`-separated), `heading` sets the list's heading, and `heading_level`
 * (1 to 4, default 2) sets the level of the heading the tag starts with.
 */
final class CampusDirectory extends Tags
{
    /**
     * The tag's handle in templates.
     *
     * @var string
     */
    protected static $handle = 'campus_directory';

    /**
     * How many directories this request has rendered, so each has its own ids.
     */
    private static int $rendered = 0;

    /**
     * Render the searchable list.
     */
    public function index(): string
    {
        // Read the places, limited to the categories the template names
        $directory = app(PlaceDirectory::class);
        $places = $directory->places(CampusMap::slugs($this->params->get('categories')));

        // Read the search from the page's query, and keep the places it finds
        $request = request();
        $search = DirectorySearch::fromQuery($request->query('q'), $request->query('category'));
        $results = $search->filter($places);

        // Link each place to its page, when the pages are on, or to the web page it names
        $links = [];
        foreach ($results as $place) {
            $links[$place->id] = DirectoryPage::url($place->id) ?? $place->url;
        }

        return view()->file(__DIR__.'/../../resources/views/directory.blade.php', [
            'id' => 'campus-directory-'.(++self::$rendered),
            'heading' => self::text($this->params->get('heading')) ?? DirectoryPage::TITLE,
            'level' => $this->level(),
            'action' => $request->url(),
            'search' => $search,
            'categories' => DirectorySearch::categories($places),
            'results' => $results,
            'links' => $links,
            'status' => self::status(count($results), $search),
            'script' => CampusMap::asset('campus-directory.js'),
            'stylesheet' => CampusMap::asset('campus-directory.css'),
        ])->render();
    }

    /**
     * Render one place's details.
     */
    public function place(): string
    {
        // Find the place; one the directory does not list renders nothing
        $directory = app(PlaceDirectory::class);
        $id = CampusMap::id($this->params->get('id'));
        $found = $id === null ? null : $directory->find($id);
        if ($found === null) {
            return '';
        }
        ['place' => $place, 'entry' => $entry] = $found;

        // Find the building a point of interest is in, as the directory lists it
        $buildingId = $place->kind === PlaceDirectory::BLUEPRINT ? CampusMap::id($entry?->value('building')) : null;
        $building = $buildingId === null ? null : $directory->find(PlaceDirectory::onThisSite($buildingId));

        return view()->file(__DIR__.'/../../resources/views/directory-place.blade.php', [
            'place' => $place,
            'level' => $this->level(),
            'building' => $building === null ? null : ['title' => $building['place']->title, 'url' => DirectoryPage::url($building['place']->id)],
            'accessibility' => self::text($entry?->value('accessibility_notes')),
            'entrances' => $this->stepFreeEntrances($place, $entry, $building['entry'] ?? null),
            'directoryUrl' => DirectoryPage::url(),
            'stylesheet' => CampusMap::asset('campus-directory.css'),
        ])->render();
    }

    /**
     * The step-free entrances of a building, or of the building a point of
     * interest is in, with how each is reached.
     *
     * @param  Place  $place  The place.
     * @param  ?Entry  $entry  Its entry: for a supplied place the building it is, if any.
     * @param  ?Entry  $building  The building a point of interest is in, if any.
     * @return list<array{label: string, arrival: ?string}> The entrances.
     */
    private function stepFreeEntrances(Place $place, ?Entry $entry, ?Entry $building): array
    {
        // A building's own entrances, or those of the building a point of interest is in
        $source = in_array($place->kind, ['building', PlaceDirectory::SUPPLIED], true) ? $entry : $building;
        if (! $source instanceof Entry) {
            return [];
        }

        // Keep the entrances recorded as step-free
        $entrances = [];
        foreach (app(BuildingEntranceService::class)->resolveEntrances(PlaceDirectory::entrancesSource($source)) ?? [] as $entrance) {
            if ($entrance['step_free'] === BuildingEntranceService::YES) {
                $entrances[] = ['label' => trim($entrance['label']) === '' ? 'Step-free entrance' : trim($entrance['label']), 'arrival' => self::text($entrance['arrival_description'])];
            }
        }

        return $entrances;
    }

    /**
     * The heading level the tag starts with, from 1 to 4.
     */
    private function level(): int
    {
        $level = $this->params->get('heading_level');

        return is_numeric($level) ? max(1, min(4, (int) $level)) : 2;
    }

    /**
     * The sentence that says how many places the list shows.
     *
     * @param  int  $count  The places shown.
     * @param  DirectorySearch  $search  The search.
     */
    private static function status(int $count, DirectorySearch $search): string
    {
        $places = $count === 1 ? '1 place' : "{$count} places";

        return match (true) {
            $count === 0 => 'No places found.',
            $search->active() => "{$places} found.",
            default => "{$places}, A to Z.",
        };
    }

    /**
     * Narrow a value to text that is not blank.
     *
     * @param  mixed  $value  The value to read.
     */
    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
