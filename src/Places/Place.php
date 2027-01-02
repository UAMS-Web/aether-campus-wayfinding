<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Places;

/**
 * One place on campus, in the one shape the directory gives every place: a
 * facility (a building, building complex, building division, parking facility
 * or parking area) or a point of interest, all kept by `uams-web/aether-campus`,
 * or a place another package supplies through `PlaceSources`.
 */
final readonly class Place
{
    /**
     * @param  string  $id  The `points_of_interest` entry id, or a supplied place's identifier, which keys the list item and its marker.
     * @param  string  $title  The name people look for.
     * @param  ?string  $description  The short description, if any.
     * @param  ?string  $category  The category's title: a point of interest's term, or a facility's blueprint title.
     * @param  ?string  $floor  The floor label, if any.
     * @param  ?float  $lat  The latitude, or null when the place has no coordinate.
     * @param  ?float  $lng  The longitude, or null when the place has no coordinate.
     * @param  string  $kind  The entry's blueprint handle, such as `building` or `point_of_interest`, or `PlaceDirectory::SUPPLIED`.
     * @param  ?string  $categorySlug  The category's slug: a point of interest's term slug, or a facility's blueprint handle.
     * @param  ?string  $address  A facility's address as `aether-campus` resolves it, if any.
     * @param  ?string  $parking  The name of a facility's parking as `aether-campus` resolves it, if any.
     * @param  ?string  $building  A point of interest's building, as its entry id, if any.
     * @param  bool  $ownCoordinate  Whether the coordinate is the place's own map point, not its building's main entrance.
     * @param  list<string>  $keywords  Other words people use for the place: a point of interest's search keywords, or a facility's alternate names and, when it is listed under a supplied name, its campus name.
     * @param  ?string  $url  The web page a supplied place names, if any.
     * @param  bool  $supplied  Whether another package supplies the place, or names the building it is.
     * @param  list<string>  $suppliedKeywords  Words the package that supplies the place gives to find it by, such as the services offered there, none of them among `$keywords`.
     */
    public function __construct(
        public string $id,
        public string $title,
        public ?string $description,
        public ?string $category,
        public ?string $floor,
        public ?float $lat,
        public ?float $lng,
        public string $kind = PlaceDirectory::BLUEPRINT,
        public ?string $categorySlug = null,
        public ?string $address = null,
        public ?string $parking = null,
        public ?string $building = null,
        public bool $ownCoordinate = false,
        public array $keywords = [],
        public ?string $url = null,
        public bool $supplied = false,
        public array $suppliedKeywords = [],
    ) {}

    /**
     * Whether the place can be shown on the map.
     */
    public function hasCoordinate(): bool
    {
        return $this->lat !== null && $this->lng !== null;
    }
}
