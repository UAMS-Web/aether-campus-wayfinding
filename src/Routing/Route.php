<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

/**
 * A walking route between two places: its line, length, time and steps.
 *
 * Each end and each step names its floor as a level and that floor's label,
 * or null outdoors; a step's floor is where it begins. `floors` lists the
 * floors the route passes through in order, outdoors as null, so a route that
 * changes floors has two or more floors that are not null.
 *
 * `closures` holds the name and geometry of each closed feature the route
 * goes around, which `notes` also names.
 *
 * @phpstan-type Floor array{level: int, label: string}
 *
 * @phpstan-import-type ClosedFeature from PathGraph
 */
final readonly class Route
{
    /**
     * @param  RouteEnd  $from  Where it starts.
     * @param  RouteEnd  $to  Where it ends.
     * @param  bool  $stepFree  Whether it was planned to avoid steps.
     * @param  list<array{0: float, 1: float}>  $coordinates  The line, as GeoJSON positions (longitude, latitude).
     * @param  int  $meters  The distance, in whole meters.
     * @param  int  $seconds  The estimated walking time, in seconds.
     * @param  list<array{instruction: string, meters: int, coordinate: int, floor: ?Floor}>  $steps  What to do, in order, each with the index of the point of the line where it begins and the floor it begins on.
     * @param  list<string>  $notes  What a person should know before setting out.
     * @param  list<array{level: int, points: list<array{lat: float, lng: float}>}>  $floorLegs  The parts walked on a floor, in order.
     * @param  ?string  $floorPlansUrl  The address of the floor plans with the route drawn, when it goes inside.
     * @param  ?Floor  $fromFloor  The floor the start is on, or null outdoors.
     * @param  ?Floor  $toFloor  The floor the destination is on, or null outdoors.
     * @param  list<ClosedFeature>  $closures  The closed features the route goes around.
     * @param  list<string>  $closureNotes  Those of `$notes` that name them.
     */
    public function __construct(
        public RouteEnd $from,
        public RouteEnd $to,
        public bool $stepFree,
        public array $coordinates,
        public int $meters,
        public int $seconds,
        public array $steps,
        public array $notes,
        public array $floorLegs = [],
        public ?string $floorPlansUrl = null,
        public ?array $fromFloor = null,
        public ?array $toFloor = null,
        public array $closures = [],
        public array $closureNotes = [],
    ) {}

    /**
     * The walking time in whole minutes, never under one.
     */
    public function minutes(): int
    {
        return max(1, (int) ceil($this->seconds / 60));
    }

    /**
     * The distance and time as one line, such as "350 m, about 5 minutes on foot".
     * A step-free route says "step-free" only when both ends are step-free too;
     * when an end is a building's main entrance instead, or the way from an end to
     * the walkways may have steps, it says the walkways are.
     */
    public function summary(): string
    {
        $minutes = $this->minutes();
        $unit = $minutes === 1 ? 'minute' : 'minutes';

        $access = match (true) {
            ! $this->stepFree => '',
            // A closure gone around says nothing about steps at either end
            array_diff($this->notes, $this->closureNotes) === [] => ', step-free',
            default => ', on step-free walkways',
        };

        return "{$this->meters} m, about {$minutes} {$unit} on foot{$access}";
    }

    /**
     * The route as the endpoint returns it.
     *
     * @return array<string, mixed> The route.
     */
    public function toArray(): array
    {
        return [
            'from' => self::end($this->from, $this->fromFloor),
            'to' => self::end($this->to, $this->toFloor),
            'step_free' => $this->stepFree,
            'distance' => $this->meters,
            'duration' => $this->seconds,
            'summary' => $this->summary(),
            'geometry' => ['type' => 'LineString', 'coordinates' => $this->coordinates],
            'steps' => $this->steps,
            'floors' => $this->floors(),
            'notes' => $this->notes,
            'floor_plans_url' => $this->floorPlansUrl,
            'closures' => $this->closures,
        ];
    }

    /**
     * The floors the route passes through, in order, outdoors as null, each
     * once for every time the route comes to it.
     *
     * @return list<?Floor> The floors.
     */
    public function floors(): array
    {
        $floors = [];
        foreach ([$this->fromFloor, ...array_column($this->steps, 'floor'), $this->toFloor] as $floor) {
            if ($floors === [] || $floors[array_key_last($floors)] !== $floor) {
                $floors[] = $floor;
            }
        }

        return $floors;
    }

    /**
     * One end of the route as the endpoint returns it.
     *
     * @param  RouteEnd  $end  The end.
     * @param  ?Floor  $floor  The floor it is on, or null outdoors.
     * @return array{id: string, title: string, entrance: ?string, arrival: ?string, lat: float, lng: float, floor: ?Floor} The end.
     */
    private static function end(RouteEnd $end, ?array $floor): array
    {
        return ['id' => $end->id, 'title' => $end->title, 'entrance' => $end->entrance, 'arrival' => $end->arrival, 'lat' => $end->lat, 'lng' => $end->lng, 'floor' => $floor];
    }
}
