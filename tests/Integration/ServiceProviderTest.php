<?php

declare(strict_types=1);

use Statamic\Facades\Addon;
use Statamic\Facades\Fieldset;
use UAMSWeb\Aether\CampusWayfinding\ServiceProvider;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * The add-on boots inside a minimal Statamic.
 *
 * @command  vendor/bin/pest tests/Integration/ServiceProviderTest.php
 */
it('is discovered by Statamic as an add-on', function (): void {
    // Expect the add-on among those Statamic booted
    expect(Addon::all()->map->package()->all())->toContain('uams-web/aether-campus-wayfinding');
});

it('publishes its config file under the tag the README names', function (): void {
    // Read the paths published under the config tag
    $paths = ServiceProvider::pathsToPublish(null, 'aether-campus-wayfinding-config');

    // Expect the package config to publish to the app's config directory
    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../config/aether-campus-wayfinding.php')])
        ->and(array_values($paths))->toBe([config_path('aether-campus-wayfinding.php')]);
});

it('merges its config with the map block on, no map style, floor plan pages under campus/buildings, and the directory pages under campus/directory', function (): void {
    // Expect each group's defaults, and nothing else
    expect(config('aether-campus-wayfinding'))->toBe([
        'map' => [
            'block' => true,
            'style_url' => null,
        ],
        'routing' => [
            'paths' => null,
            'snap_distance' => 75.0,
            'walking_speed' => 1.2,
            'rate_limit' => 30,
            'directory_url' => null,
        ],
        'floor_plans' => [
            'url' => 'campus/buildings',
            'container' => 'floor_plans',
        ],
        'directory' => [
            'url' => 'campus/directory',
        ],
        'anchors' => [
            'url' => 'campus/at',
        ],
    ]);
});

it('offers the campus map block in the page builder', function (): void {
    // Expect the block among the registry's blocks, with the add-on's fieldset
    $registry = app(BlockRegistry::class);

    expect($registry->handles(BlockRegistry::BLOCK))->toContain(ServiceProvider::BLOCK)
        ->and(Fieldset::find('aether-campus-wayfinding::'.ServiceProvider::BLOCK))->not->toBeNull();
});

it('keeps the block out of the page builder when the config turns it off', function (bool $on): void {
    // Boot the add-on again against an empty registry, with the block on or off
    app()->instance(BlockRegistry::class, new BlockRegistry);
    config(['aether-campus-wayfinding.map.block' => $on]);
    new ServiceProvider(app())->bootAddon();

    // Expect the block registered only when it is on
    expect(in_array(ServiceProvider::BLOCK, app(BlockRegistry::class)->handles(BlockRegistry::BLOCK), true))->toBe($on);
})->with([
    'on' => [true],
    'off' => [false],
]);

it('gives the block fieldset the fields the block view reads', function (): void {
    // Read the fieldset's field handles
    $fieldset = Fieldset::find('aether-campus-wayfinding::'.ServiceProvider::BLOCK);

    // Expect the heading, the categories, the starting building and the default view
    $fields = $fieldset?->contents()['fields'] ?? null;

    expect($fields)->toBeArray()
        ->and(array_column(is_array($fields) ? $fields : [], 'handle'))->toBe(['block_heading', 'categories', 'start_building', 'default_view']);
});

it('publishes the campus map front end under the add-on tag', function (): void {
    // Read the paths published under the add-on's tag
    $paths = ServiceProvider::pathsToPublish(ServiceProvider::class, 'aether-campus-wayfinding');
    $frontend = realpath(__DIR__.'/../../resources/dist/frontend');

    // Expect the built front end to publish to the add-on's public vendor directory
    $published = [];
    foreach ($paths as $from => $to) {
        $published[(string) realpath($from)] = $to;
    }

    expect($published)->toHaveKey((string) $frontend)
        ->and($published[(string) $frontend])->toBe(public_path('vendor/aether-campus-wayfinding/frontend'));
});
