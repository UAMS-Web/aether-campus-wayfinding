<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Command;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Statamic\Assets\AssetContainer;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Facades\Blueprint;
use Statamic\Fields\Blueprint as BlueprintObject;
use Statamic\Providers\AddonServiceProvider;
use Statamic\Statamic;
use UAMSWeb\Aether\CampusWayfinding\Beacons\BeaconTable;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlanContainer;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlanDirectory;
use UAMSWeb\Aether\CampusWayfinding\Http\Controllers\RouteController;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceSources;
use UAMSWeb\Aether\CampusWayfinding\Routing\RouteFailure;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Statamic finds the `Tags`, `Actions` and `Listeners` classes
 * under this namespace by itself, serves `resources/fieldsets/` as
 * `aether-campus-wayfinding::<handle>` and `resources/views/` under the same
 * namespace, and `routes/actions.php` under `/!/aether-campus-wayfinding/`, and
 * `routes/web.php` from the site's root. `register()` adds the floor plans
 * disk and the registry of place sources, and `bootAddon()` serves the block's page builder view and the QR code
 * start points and beacons collections' blueprints, limits route, place,
 * beacon and QR code requests, serves the floor plans collection's blueprint, creates the
 * floor plans container after `statamic:install`, and registers the Campus Map
 * block, unless the host's config turns it off.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The block this add-on adds to the page builder replicator.
     */
    public const string BLOCK = 'uamsweb_block_campus_map';

    /**
     * The rate limiter the route endpoint uses.
     */
    public const string ROUTE_LIMITER = 'aether-campus-wayfinding-routes';

    /**
     * The rate limiter the places endpoint uses, counted apart from the route endpoint's.
     */
    public const string PLACES_LIMITER = 'aether-campus-wayfinding-places';

    /**
     * The rate limiter the beacons endpoint uses, counted apart from the others.
     */
    public const string BEACONS_LIMITER = 'aether-campus-wayfinding-beacons';

    /**
     * The rate limiter the anchors endpoint uses, counted apart from the others.
     */
    public const string ANCHORS_LIMITER = 'aether-campus-wayfinding-anchors';

    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // A property default holds no executable line, so coverage reports each item as uncovered
    // although tests/Unit/ViteBuildTest.php pins the whole array against vite.config.js.
    // The one marker below removes all four item mutants, for that one reason.
    // check-mutate-ignore-breadth reports a marker that removes more than one, so it is recorded
    // in tests/mutate-ignore-breadth.baseline.json; remove that entry when the marker goes.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * Add the floor plans disk to the host's filesystems, unless the host defines
     * one of that name, and hold the one registry other packages add places to.
     */
    #[\Override]
    public function register(): void
    {
        parent::register();

        FloorPlanContainer::registerDisk();
        $this->app->singleton(PlaceSources::class);
    }

    /**
     * Boot the add-on once Statamic has booted.
     */
    public function bootAddon(): void
    {
        // Serve the block's page builder view under the name the page builder calls, after the host's views
        View::addLocation(__DIR__.'/../resources/views');

        // Serve the QR code start point blueprint as the campus_anchors collection's own
        Blueprint::addNamespace('collections.campus_anchors', __DIR__.'/../resources/collection-blueprints/campus_anchors');

        // Serve the beacon blueprint as the campus_beacons collection's own
        Blueprint::addNamespace('collections.'.BeaconTable::COLLECTION, __DIR__.'/../resources/collection-blueprints/'.BeaconTable::COLLECTION);

        // Limit route, place, beacon and QR code requests from one address to the configured number a minute, each counted apart
        foreach ([self::ROUTE_LIMITER => 'route', self::PLACES_LIMITER => 'place', self::BEACONS_LIMITER => 'beacon', self::ANCHORS_LIMITER => 'QR code'] as $limiter => $noun) {
            RateLimiter::for($limiter, static function (Request $request) use ($noun): Limit {
                $perMinute = config('aether-campus-wayfinding.routing.rate_limit');

                return Limit::perMinute(is_numeric($perMinute) && (int) $perMinute > 0 ? (int) $perMinute : 30)
                    ->by((string) $request->ip())
                    ->response(static fn (Request $request, array $headers): JsonResponse => RouteController::failed(
                        new RouteFailure('rate_limited', "Too many {$noun} requests. Wait a minute, then try again."),
                        429,
                    )->withHeaders($headers));
            });
        }

        // Serve the floor plan blueprint as the floor plans collection's own, and point its plan field at the host's container
        Blueprint::addNamespace('collections.'.FloorPlanDirectory::COLLECTION, self::floorPlanBlueprintPath());
        Event::listen(EntryBlueprintFound::class, self::useFloorPlanContainer(...));

        // Let the Control Panel upload the plan files the field asks for
        FloorPlanContainer::allowUploads();

        // Create the add-on's floor plans container after every statamic:install, which does nothing once it exists
        Statamic::afterInstalled(static function (mixed $command): void {
            if (FloorPlanContainer::ensure() instanceof AssetContainer && $command instanceof Command) {
                $command->info('Created the '.FloorPlanContainer::HANDLE.' asset container for floor plans.');
            }
        });

        // Offer the block in the page builder, unless the host turned it off
        if (filter_var(config('aether-campus-wayfinding.map.block'), FILTER_VALIDATE_BOOLEAN)) {
            self::registerWithPageBuilder($this->app->make(BlockRegistry::class));
        }
    }

    /**
     * The directory holding the floor plans collection's blueprint, read in
     * place of the host's `resources/blueprints/collections/floor_plans/`.
     */
    public static function floorPlanBlueprintPath(): string
    {
        return __DIR__.'/../resources/collection-blueprints/'.FloorPlanDirectory::COLLECTION;
    }

    /**
     * Point a floor plan's `plan` field at the asset container the host names
     * in `aether-campus-wayfinding.floor_plans.container`, when it names one.
     *
     * @param  EntryBlueprintFound  $event  The blueprint an entry has found.
     */
    public static function useFloorPlanContainer(EntryBlueprintFound $event): void
    {
        // Leave every other blueprint, and a host that names no container, as they are
        $blueprint = $event->blueprint;
        $container = config('aether-campus-wayfinding.floor_plans.container');
        if (! $blueprint instanceof BlueprintObject || $blueprint->namespace() !== 'collections.'.FloorPlanDirectory::COLLECTION || ! is_string($container) || trim($container) === '') {
            return;
        }

        $blueprint->ensureFieldHasConfig('plan', ['container' => trim($container)]);
    }

    /**
     * Publish the campus map's front-end build to
     * `public/vendor/aether-campus-wayfinding/frontend`, alongside the Control
     * Panel build Statamic publishes from `$vite`, under the add-on's publish tag.
     */
    #[\Override]
    protected function bootPublishables(): static
    {
        $this->publishables = [__DIR__.'/../resources/dist/frontend' => 'frontend'];

        parent::bootPublishables();

        return $this;
    }

    /**
     * Register the block on the page builder's registry.
     *
     * @param  BlockRegistry  $registry  The registry the page builder binds.
     */
    public static function registerWithPageBuilder(BlockRegistry $registry): void
    {
        // The Campus Map block, in the page builder's Interactive group (the registry's default group)
        $registry->registerBlock(self::BLOCK, 'aether-campus-wayfinding::'.self::BLOCK, [
            'display' => 'Campus Map',
            'instructions' => 'Places on campus, as a list with a map',
            'icon' => 'pin',
            'order' => 100,
        ]);
    }
}
