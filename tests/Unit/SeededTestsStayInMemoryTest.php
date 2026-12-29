<?php

declare(strict_types=1);

/*
 * A test class that seeds entries without `PreventsSavingStacheItemsToDisk`
 * writes them to `tests/__fixtures__/content`, which git ignores, and a later
 * run reads what it left.
 */

it('keeps every class that seeds entries from writing them to the fixtures', function (): void {
    $seeding = [];
    $writing = [];

    foreach (glob(__DIR__.'/../Integration/*Test.php') ?: [] as $path) {
        $source = (string) file_get_contents($path);

        // A helper of tests/Support that saves entries, or an entry made in the test itself
        if (preg_match('/\b(?:(?:seed[A-Z]\w*|localizeFr|save(?:Anchor|Beacon|Facility|FloorPlan))\(|Entry::make\()/', $source) !== 1) {
            continue;
        }

        $seeding[] = basename($path);

        if (preg_match('/^uses\([^)]*\bPreventsSavingStacheItemsToDisk::class/m', $source) !== 1) {
            $writing[] = basename($path);
        }
    }

    expect($seeding)->toContain('RouteEndpointTest.php')
        ->and($writing)->toBe([]);
});
