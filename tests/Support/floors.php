<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use Statamic\Assets\AssetContainer as AssetContainerObject;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Fields\Blueprint as BlueprintObject;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\Validator;
use UAMSWeb\Aether\CampusWayfinding\Tags\CampusFloorPlans;
use UAMSWeb\Aether\CampusWayfinding\Tests\Support\TemporaryPaths;

/*
 * Floor plans over the campus `seedCampus()` seeds (tests/Support/campus.php):
 * the floors of Central Building (building-1), their plan files in an asset
 * container of their own, and points of interest on its floors.
 */

/**
 * A plan file's GeoJSON: one room around Central Building's entrance and a
 * corridor across it, in neutral coordinates.
 *
 * @return array<string, mixed> The FeatureCollection.
 */
function floorPlanGeoJson(): array
{
    return [
        'type' => 'FeatureCollection',
        'features' => [
            ['type' => 'Feature', 'properties' => ['name' => 'Waiting room'], 'geometry' => ['type' => 'Polygon', 'coordinates' => [[[-20.0215, 10.0495], [-20.0195, 10.0495], [-20.0195, 10.0515], [-20.0215, 10.0515], [-20.0215, 10.0495]]]]],
            ['type' => 'Feature', 'properties' => [], 'geometry' => ['type' => 'LineString', 'coordinates' => [[-20.0215, 10.0505], [-20.0195, 10.0505]]]],
            ['type' => 'Feature', 'properties' => ['name' => 'Information desk'], 'geometry' => ['type' => 'Point', 'coordinates' => [-20.0205, 10.0505]]],
        ],
    ];
}

/**
 * Make an asset container for plan files on a disk of this test's own, and
 * point the floor plans' plan field at it.
 *
 * @return string The disk's directory.
 */
function floorPlanContainer(): string
{
    // A directory per test, so parallel workers never share one
    $directory = TemporaryPaths::make('aether-floor-plans');
    File::ensureDirectoryExists($directory);
    config()->set('filesystems.disks.floor-plans-test', ['driver' => 'local', 'root' => $directory]);

    $container = AssetContainer::make('floor_plan_files');
    if (! $container instanceof AssetContainerObject) {
        throw new LogicException('Statamic made an asset container of another class.');
    }
    $container->disk('floor-plans-test');
    $container->save();

    config()->set('aether-campus-wayfinding.floor_plans.container', 'floor_plan_files');

    return $directory;
}

/**
 * Save one floor plan.
 *
 * @param  string  $id  The entry id.
 * @param  array<string, mixed>  $data  The entry data.
 * @param  bool  $published  Whether the entry is published.
 */
function saveFloorPlan(string $id, array $data, bool $published = true): void
{
    /** @var StatamicEntry $entry */
    $entry = Entry::make();
    $entry->collection('floor_plans');
    $entry->blueprint('floor_plan');
    $entry->id($id);
    $entry->slug($id);
    $entry->published($published);
    $entry->data($data);
    $entry->save();
}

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

/**
 * Seed the campus with Central Building's floors and the places on them.
 *
 * Central Building has, out of order: Level 2 (order 2, with a plan), Level 1
 * (order 1, with a plan), Basement (order -1, no plan) and a draft Level 9.
 * Old Building has one floor. Outpatient Center (building-3) has none.
 *
 * @return string The plan files' directory.
 */
function seedFloors(): string
{
    seedCampus();
    $directory = floorPlanContainer();
    File::put($directory.'/central-1.geojson', json_encode(floorPlanGeoJson(), JSON_THROW_ON_ERROR));
    File::put($directory.'/central-2.geojson', json_encode(floorPlanGeoJson(), JSON_THROW_ON_ERROR));

    // The floor plans collection, which the host creates and the add-on serves the blueprint of
    $collection = new StatamicCollection;
    $collection->handle('floor_plans');
    $collection->save();

    // Central Building's floors, out of order, and one on another building
    saveFloorPlan('floor-central-2', ['title' => 'Level 2', 'building' => ['building-1'], 'order' => 2, 'description' => "Labs to the north.\nThe elevator is beside the stairs.", 'plan' => ['central-2.geojson']]);
    saveFloorPlan('floor-central-1', ['title' => 'Level 1', 'building' => 'building-1', 'order' => 1, 'description' => 'The main entrance opens into the waiting room.', 'plan' => ['central-1.geojson']]);
    saveFloorPlan('floor-central-b', ['title' => 'Basement', 'building' => ['building-1'], 'order' => -1, 'description' => 'Loading dock and storage.']);
    saveFloorPlan('floor-central-9', ['title' => 'Level 9', 'building' => ['building-1'], 'order' => 9, 'description' => 'Not open yet.'], published: false);
    saveFloorPlan('floor-old-1', ['title' => 'Level 1', 'building' => ['building-2'], 'order' => 1, 'description' => 'One floor.']);
    saveFacility('building-3', 'building', ['title' => 'Outpatient Center', 'map' => ['lat' => 10.0701, 'lng' => -20.0401]]);

    // The places: on Level 1 (written another way), on Level 2, on a floor with no plan, and in other buildings
    saveFacility('poi-clinic', 'point_of_interest', ['title' => 'Clinic', 'category' => 'services', 'building' => ['building-1'], 'floor_label' => ' level  1 ', 'short_description' => 'Walk-in visits.', 'map' => ['lat' => 10.0505, 'lng' => -20.0205]]);
    saveFacility('poi-desk', 'point_of_interest', ['title' => 'Admissions desk', 'category' => 'services', 'building' => ['building-1'], 'floor_label' => 'Level 1']);
    saveFacility('poi-lab', 'point_of_interest', ['title' => 'Blood draw lab', 'category' => 'services', 'building' => 'building-1', 'floor_label' => 'Level 2', 'map' => ['lat' => 10.051, 'lng' => -20.02]]);
    saveFacility('poi-far', 'point_of_interest', ['title' => 'Far kiosk', 'category' => 'services', 'building' => ['building-1'], 'floor_label' => 'Level 2', 'map' => ['lat' => 10.09, 'lng' => -20.09]]);
    saveFacility('poi-roof', 'point_of_interest', ['title' => 'Roof garden', 'category' => 'food', 'building' => ['building-1'], 'floor_label' => 'Roof']);
    saveFacility('poi-old', 'point_of_interest', ['title' => 'Old clinic', 'category' => 'services', 'building' => ['building-2'], 'floor_label' => 'Level 1']);
    saveFacility('poi-outpatient', 'point_of_interest', ['title' => 'Outpatient lobby', 'category' => 'services', 'building' => ['building-3'], 'floor_label' => 'Level 1', 'short_description' => 'Check in here.']);

    // A layout for the floor plan pages, as a host's site has
    View::addLocation(__DIR__.'/../Fixtures/views');

    return $directory;
}

/**
 * The floor labels a floor plan view's switcher shows, in order.
 *
 * @param  string  $html  The rendered view.
 * @return list<string> The labels.
 */
function switcherFloors(string $html): array
{
    preg_match_all('/<a [^>]*data-floor-plans-link[^>]*>([^<]*)<\/a>/', $html, $matches);

    return array_map(static fn (string $label): string => trim(html_entity_decode($label)), $matches[1]);
}

/**
 * A floor's section of a floor plan view, from its opening tag to its end.
 *
 * @param  string  $html  The rendered view.
 * @param  string  $floor  The floor's slug.
 * @return string The section, or an empty string when there is none.
 */
function floorSection(string $html, string $floor): string
{
    return preg_match('/<section [^>]*data-floor="'.preg_quote($floor, '/').'"[^>]*>.*?<\/section>/s', $html, $section) === 1 ? $section[0] : '';
}

/**
 * The titles of the places a floor's section lists, in order.
 *
 * @param  string  $html  The rendered view.
 * @param  string  $floor  The floor's slug.
 * @return list<string> The titles.
 */
function floorPlaces(string $html, string $floor): array
{
    preg_match_all('/data-floor-plans-place [^>]*data-title="([^"]*)"/', floorSection($html, $floor), $matches);

    return array_map(html_entity_decode(...), $matches[1]);
}

/**
 * Render the tag with parameters.
 *
 * @param  array<string, mixed>  $parameters  The tag's parameters.
 * @return string The rendered HTML.
 */
function renderFloorPlans(array $parameters): string
{
    $tag = new CampusFloorPlans;
    $tag->setContext([]);
    $tag->setParameters($parameters);

    return $tag->index();
}

/**
 * Validate a floor plan's values against the blueprint the add-on serves.
 *
 * @param  array<string, mixed>  $values  The values, as the Control Panel submits them.
 * @return array<string, list<string>> The errors, by field; empty when the values pass.
 */
function floorPlanErrors(array $values): array
{
    $blueprint = Collection::find('floor_plans')?->entryBlueprint('floor_plan');
    expect($blueprint)->toBeInstanceOf(BlueprintObject::class);
    if (! $blueprint instanceof BlueprintObject) {
        return [];
    }

    try {
        $fields = $blueprint->fields()->addValues($values);
        if (! $fields instanceof Fields) {
            throw new LogicException('Statamic filled the fields as another class.');
        }
        $validator = $fields->validator();
        if (! $validator instanceof Validator) {
            throw new LogicException('Statamic made a validator of another class.');
        }
        $validator->validate();
    } catch (ValidationException $validationException) {
        /** @var array<string, list<string>> $errors */
        $errors = $validationException->errors();

        return $errors;
    }

    return [];
}

/**
 * A blueprint with one assets field, `plan`, for the container listener.
 *
 * @param  string  $handle  The blueprint's handle.
 * @param  string  $namespace  The blueprint's namespace.
 * @return BlueprintObject The blueprint.
 */
function planFieldBlueprint(string $handle, string $namespace): BlueprintObject
{
    $blueprint = new BlueprintObject;
    $blueprint->setHandle($handle);
    $blueprint->setNamespace($namespace);
    $blueprint->setContents(['fields' => [['handle' => 'plan', 'field' => ['type' => 'assets']]]]);

    return $blueprint;
}

/**
 * The container a blueprint's `plan` field names.
 *
 * @param  mixed  $blueprint  The blueprint, or anything else for none.
 * @return mixed The field's `container` setting.
 */
function planFieldContainer(mixed $blueprint): mixed
{
    $field = $blueprint instanceof BlueprintObject ? $blueprint->field('plan') : null;

    return $field instanceof Field ? $field->get('container') : null;
}
