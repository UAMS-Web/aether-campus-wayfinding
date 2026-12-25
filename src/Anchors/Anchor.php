<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Anchors;

use UAMSWeb\Aether\CampusWayfinding\Places\Place;

/**
 * A QR code start point in use: its code and the place it is posted at.
 */
final readonly class Anchor
{
    /**
     * @param  string  $code  The code in its address.
     * @param  Place  $place  The place it is posted at, as the directory lists it.
     * @param  ?string  $floorUrl  The address of the floor plan page showing the place, if there is one.
     */
    public function __construct(
        public string $code,
        public Place $place,
        public ?string $floorUrl,
    ) {}
}
