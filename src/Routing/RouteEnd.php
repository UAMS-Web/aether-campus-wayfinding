<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

/**
 * Where a route starts or ends: a place, the point used for it, and the
 * building entrance that point is, when it is one.
 */
final readonly class RouteEnd
{
    /**
     * @param  string  $id  The place's entry id.
     * @param  string  $title  The place's title.
     * @param  float  $lat  The point's latitude.
     * @param  float  $lng  The point's longitude.
     * @param  ?string  $entrance  The entrance's label, when the point is a labeled building entrance.
     * @param  ?string  $note  What a person should know about the choice of point, such as a missing step-free entrance.
     * @param  ?string  $arrival  The entrance's arrival description, when it has one.
     */
    public function __construct(
        public string $id,
        public string $title,
        public float $lat,
        public float $lng,
        public ?string $entrance = null,
        public ?string $note = null,
        public ?string $arrival = null,
    ) {}

    /**
     * The place, and the entrance when there is one, as a step names it.
     */
    public function label(): string
    {
        return $this->entrance === null ? $this->title : "{$this->title}, {$this->entrance}";
    }
}
