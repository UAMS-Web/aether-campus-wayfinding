<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\FloorPlans;

use UAMSWeb\Aether\CampusWayfinding\Places\Place;

/**
 * A building's floors, one of them chosen, as the floor plan page shows them.
 */
final readonly class BuildingFloors
{
    /**
     * @param  string  $id  The building's entry id.
     * @param  string  $title  The building's name.
     * @param  string  $slug  The building's part of the deep link.
     * @param  list<FloorPlan>  $floors  The floors, in switcher order, each with its places.
     * @param  int  $current  The index of the floor shown, 0 when the building has no floors.
     * @param  bool  $fellBack  Whether a floor was asked for that the building does not have, so the first is shown.
     * @param  list<Place>  $elsewhere  The building's points of interest on no floor that has a plan, by title.
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $slug,
        public array $floors,
        public int $current,
        public bool $fellBack,
        public array $elsewhere,
    ) {}

    /**
     * The same building showing another floor.
     *
     * @param  ?int  $index  The floor's index, or null to keep the floor shown.
     */
    public function showing(?int $index): self
    {
        return $index === null ? $this : new self($this->id, $this->title, $this->slug, $this->floors, $index, false, $this->elsewhere);
    }

    /**
     * The floor shown, or null when the building has no floor plans.
     */
    public function currentFloor(): ?FloorPlan
    {
        return $this->floors[$this->current] ?? null;
    }
}
