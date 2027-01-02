<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Places;

/**
 * One place another package adds to the directory through `PlaceSources`.
 */
final readonly class SuppliedPlace
{
    /**
     * @param  string  $id  The place's identifier, the same on every read: letters, digits, `.`, `_`, `:` and `-`, and not dots alone, such as an entry id. It is part of the place's address and what a route is asked for by.
     * @param  string  $title  The name people look for.
     * @param  ?string  $url  The place's own web page: an `http` or `https` address, or a path on this site that starts with one `/`. Anything else is ignored.
     * @param  ?float  $lat  The latitude of the point a route goes to, or null when none is known.
     * @param  ?float  $lng  The longitude of that point.
     * @param  ?string  $coterminousBuilding  The entry id, in any site, of the `points_of_interest` building that is this same place, never one the place is merely inside. The two are then listed once, so only one place names a building.
     * @param  array<mixed>  $keywords  Other words the directory search finds the place by, such as the services offered there. Anything that is not text, is blank, repeats or is not valid UTF-8 is dropped. A match on one ranks below a match on the place's own names.
     */
    public function __construct(
        public string $id,
        public string $title,
        public ?string $url = null,
        public ?float $lat = null,
        public ?float $lng = null,
        public ?string $coterminousBuilding = null,
        public array $keywords = [],
    ) {}
}
