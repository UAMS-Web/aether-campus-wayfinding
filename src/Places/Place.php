<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Places;

/**
 * One point of interest as the campus map block shows it: in the list always,
 * and on the map when it has a coordinate.
 */
final readonly class Place
{
    /**
     * @param  string  $id  The entry id, which keys the list item and its marker.
     * @param  string  $title  The name people look for.
     * @param  ?string  $description  The short description, if any.
     * @param  ?string  $category  The category's title, if any.
     * @param  ?string  $floor  The floor label, if any.
     * @param  ?float  $lat  The latitude, or null when the place has no coordinate.
     * @param  ?float  $lng  The longitude, or null when the place has no coordinate.
     */
    public function __construct(
        public string $id,
        public string $title,
        public ?string $description,
        public ?string $category,
        public ?string $floor,
        public ?float $lat,
        public ?float $lng,
    ) {}

    /**
     * Whether the place can be shown on the map.
     */
    public function hasCoordinate(): bool
    {
        return $this->lat !== null && $this->lng !== null;
    }
}
