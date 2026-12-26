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
     * @param  ?int  $level  The level of the floor the point is on, or null outdoors.
     * @param  ?string  $building  The id of the building a point of interest is in, if any.
     */
    public function __construct(
        public string $id,
        public string $title,
        public float $lat,
        public float $lng,
        public ?string $entrance = null,
        public ?string $note = null,
        public ?string $arrival = null,
        public ?int $level = null,
        public ?string $building = null,
    ) {}

    /**
     * The same end, outdoors.
     *
     * @param  ?string  $note  What to say about that, when the end had no note of its own.
     */
    public function outdoors(?string $note = null): self
    {
        return new self($this->id, $this->title, $this->lat, $this->lng, $this->entrance, $this->note ?? $note, $this->arrival, null, $this->building);
    }

    /**
     * The place, and the entrance when there is one, as a step names it.
     */
    public function label(): string
    {
        return $this->entrance === null ? $this->title : "{$this->title}, {$this->entrance}";
    }
}
