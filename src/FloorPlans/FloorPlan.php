<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\FloorPlans;

use UAMSWeb\Aether\CampusWayfinding\Places\Place;

/**
 * One floor of a building, as the floor plan page shows it.
 */
final readonly class FloorPlan
{
    /**
     * @param  string  $id  The floor plan entry's id.
     * @param  string  $label  The floor label, such as "Level 2".
     * @param  string  $slug  The floor's part of the deep link, such as `level-2`.
     * @param  string  $description  The text description of the floor.
     * @param  ?PlanDrawing  $drawing  The plan, or null when the floor has none or it cannot be drawn.
     * @param  bool  $planFailed  Whether the floor names a plan file that could not be drawn.
     * @param  int  $order  Where the floor comes in the building, lowest first; routes read it as the floor's level.
     * @param  list<Place>  $places  The points of interest on this floor, by title.
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $slug,
        public string $description,
        public ?PlanDrawing $drawing,
        public bool $planFailed,
        public int $order,
        public array $places = [],
    ) {}

    /**
     * The same floor with its places.
     *
     * @param  list<Place>  $places  The points of interest on this floor.
     */
    public function withPlaces(array $places): self
    {
        return new self($this->id, $this->label, $this->slug, $this->description, $this->drawing, $this->planFailed, $this->order, $places);
    }

    /**
     * Where each place with its own point falls on the plan, numbered in list
     * order: the number a marker shows, and its point.
     *
     * @return array<string, array{number: int, x: float, y: float}> The markers, by place id.
     */
    public function markers(): array
    {
        // A floor without a drawing has no markers
        if (! $this->drawing instanceof PlanDrawing) {
            return [];
        }

        // Number each place whose own point lies on the plan
        $markers = [];
        foreach ($this->places as $place) {
            $point = $place->ownCoordinate && $place->lat !== null && $place->lng !== null
                ? $this->drawing->locate($place->lat, $place->lng)
                : null;
            if ($point !== null) {
                $markers[$place->id] = ['number' => count($markers) + 1] + $point;
            }
        }

        return $markers;
    }
}
