<?php

declare(strict_types=1);

use Illuminate\Testing\PendingCommand;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\Tests\TestCase;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * The `aether-campus-wayfinding:check-walkways` command: what it prints and
 * its exit code. What the check finds is `tests/Unit/Routing/WalkwaysCheckTest.php`'s.
 *
 * @command  vendor/bin/pest tests/Integration/CheckWalkwaysCommandTest.php
 */
/**
 * Run the command.
 *
 * @param  TestCase  $test  The test.
 * @param  array<string, string|bool>  $parameters  Its arguments and options.
 */
function checkWalkways(TestCase $test, array $parameters = []): PendingCommand
{
    $command = $test->artisan('aether-campus-wayfinding:check-walkways', $parameters);
    if (! $command instanceof PendingCommand) {
        throw new LogicException('The command ran without being mocked.');
    }

    return $command;
}

it('prints each problem and fails', function (): void {
    $path = writePathFile([
        walkway([[10.05, -20.02], [10.0502, -20.02]], ['level' => 1]),
        walkway([[10.06, -20.03], [10.0601, -20.03]], ['level' => 1]),
        connector([10.05, -20.02], ['kind' => 'stairs', 'levels' => [1, 2]]),
    ]);

    checkWalkways($this, ['path' => $path])
        ->expectsOutput('- Feature 0 on level 1, and the 1 feature joined to it, reach no entrance, so no route goes in. Join them to the walkways outside with a Point of kind "entrance".')
        ->expectsOutput('- Feature 1 on level 1 shares no point with another corridor or connector on that level, so no route reaches it.')
        ->expectsOutput('- Feature 2 serves level 2, which has no corridors.')
        ->expectsOutput("3 problems in {$path}.")
        ->assertExitCode(1);
});

it('says so and succeeds when the file has no problem', function (): void {
    $path = writePathFile([
        walkway([[10.05, -20.02], [10.0502, -20.02]], ['level' => 1]),
        walkway([[10.0499, -20.02], [10.05, -20.02]]),
        connector([10.05, -20.02], ['kind' => 'entrance', 'level' => 1]),
    ]);

    checkWalkways($this, ['path' => $path])
        ->expectsOutput("No problems in {$path}.")
        ->assertExitCode(0);
});

it('checks the configured file, relative to the application, when given none', function (): void {
    $path = writePathFile('not json');
    config()->set('aether-campus-wayfinding.routing.paths', $path);

    checkWalkways($this)
        ->expectsOutputToContain("The path file {$path} is not valid JSON")
        ->expectsOutput("1 problem in {$path}.")
        ->assertExitCode(1);

    config()->set('aether-campus-wayfinding.routing.paths', 'missing-walkways.geojson');

    checkWalkways($this)
        ->expectsOutput('- The path file '.base_path('missing-walkways.geojson').' cannot be read.')
        ->assertExitCode(1);
});

it('fails, saying what to do, with no file named or configured', function (): void {
    config()->set('aether-campus-wayfinding.routing.paths');

    checkWalkways($this)
        ->expectsOutput('Name a walkways file, or set routing.paths (AETHER_CAMPUS_WAYFINDING_ROUTING_PATHS).')
        ->assertExitCode(1);
});

it("checks entrance points against the buildings' entrances only when asked, skipping one with no map point", function (): void {
    $path = writePathFile([
        walkway([[10.05, -20.02], [10.0502, -20.02]], ['level' => 1]),
        walkway([[10.0499, -20.02], [10.05, -20.02], [10.0502, -20.02]]),
        connector([10.05, -20.02], ['kind' => 'entrance', 'level' => 1, 'name' => 'Front door']),
        connector([10.0502, -20.02], ['kind' => 'entrance', 'level' => 1, 'name' => 'Back door']),
    ]);
    // The Front door is on record, the Back door's record has no map point, and the nearest point on record is the Front door's
    seedCampus();
    saveFacility('building-1', 'building', [
        'title' => 'Central Building',
        'map' => ['lat' => 10.05, 'lng' => -20.02],
        'entrances' => [
            ['id' => 'front', 'label' => 'Front entrance', 'is_main' => true, 'step_free' => 'yes', 'map' => ['lat' => 10.05, 'lng' => -20.02]],
            ['id' => 'back', 'label' => 'Back entrance', 'is_main' => false, 'step_free' => 'yes'],
        ],
    ]);

    checkWalkways($this, ['path' => $path])
        ->expectsOutput("No problems in {$path}.")
        ->assertExitCode(0);
    checkWalkways($this, ['path' => $path, '--entrances' => true])
        ->expectsOutput('- Feature 3 ("Back door") is 22.24 m from the nearest building entrance on record, Front entrance of Central Building, so routing counts it as no building\'s door. Move it within 2.00 m of that entrance, or correct the map point the building records.')
        ->expectsOutput("1 problem in {$path}.")
        ->assertExitCode(1);
});
