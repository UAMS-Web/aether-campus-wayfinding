<?php

declare(strict_types=1);

use UAMSWeb\Aether\CampusWayfinding\Routing\Geo;

/**
 * The geometry of routes that no route shows on its own.
 *
 * @command  vendor/bin/pest tests/Unit/Routing/GeoTest.php
 */
it('tells whether a straight way crosses a stretch', function (float $aLat, float $aLng, float $bLat, float $bLng, bool $crosses): void {
    [$a, $b] = [['lat' => $aLat, 'lng' => $aLng], ['lat' => $bLat, 'lng' => $bLng]];
    [$west, $east] = [['lat' => 0.0, 'lng' => 0.0], ['lat' => 0.0, 'lng' => 0.0002]];

    // A way about 22 m long, due east, asked in both directions
    foreach ([[$west, $east], [$east, $west]] as [$from, $to]) {
        expect(Geo::crosses($from, $to, $a, $b))->toBe($crosses)
            ->and(Geo::crosses($from, $to, $b, $a))->toBe($crosses);
    }
})->with([
    'across it' => [-0.0001, 0.0001, 0.0001, 0.0001, true],
    'past its end' => [-0.0001, 0.0003, 0.0001, 0.0003, false],
    'before its start' => [-0.0001, -0.0001, 0.0001, -0.0001, false],
    'beside it' => [0.0001, 0.0, 0.0001, 0.0002, false],
    'meeting its end' => [0.0, 0.0002, 0.0001, 0.0002, false],
    'meeting its start from the other side' => [0.0, 0.0, -0.0001, 0.0, false],
    'along it' => [0.0, 0.00005, 0.0, 0.0001, false],
]);

it('counts stairs that bend on the way once, as crossed', function (): void {
    [$from, $to, $bend] = [['lat' => 0.0, 'lng' => 0.0], ['lat' => 0.0, 'lng' => 0.0002], ['lat' => 0.0, 'lng' => 0.0001]];
    $crossed = array_filter([['lat' => -0.0001, 'lng' => 0.0001], ['lat' => 0.0001, 'lng' => 0.0001]], static fn (array $end): bool => Geo::crosses($from, $to, $end, $bend));

    expect($crossed)->toHaveCount(1);
});
