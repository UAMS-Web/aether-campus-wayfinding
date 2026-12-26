<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

/**
 * A walking route between two places: its line, length, time and steps.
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
     * @param  list<array{instruction: string, meters: int, coordinate: int}>  $steps  What to do, in order, each with the index of the point of the line where it begins.
     * @param  list<string>  $notes  What a person should know before setting out.
     * @param  list<array{level: int, points: list<array{lat: float, lng: float}>}>  $floorLegs  The parts walked on a floor, in order.
     * @param  ?string  $floorPlansUrl  The address of the floor plans with the route drawn, when it goes inside.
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
     * when an end is a building's main entrance instead, it says the walkways are.
     */
    public function summary(): string
    {
        $minutes = $this->minutes();
        $unit = $minutes === 1 ? 'minute' : 'minutes';

        $access = match (true) {
            ! $this->stepFree => '',
            $this->notes === [] => ', step-free',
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
            'from' => self::end($this->from),
            'to' => self::end($this->to),
            'step_free' => $this->stepFree,
            'distance' => $this->meters,
            'duration' => $this->seconds,
            'summary' => $this->summary(),
            'geometry' => ['type' => 'LineString', 'coordinates' => $this->coordinates],
            'steps' => $this->steps,
            'notes' => $this->notes,
            'floor_plans_url' => $this->floorPlansUrl,
        ];
    }

    /**
     * One end of the route as the endpoint returns it.
     *
     * @param  RouteEnd  $end  The end.
     * @return array{id: string, title: string, entrance: ?string, arrival: ?string, lat: float, lng: float} The end.
     */
    private static function end(RouteEnd $end): array
    {
        return ['id' => $end->id, 'title' => $end->title, 'entrance' => $end->entrance, 'arrival' => $end->arrival, 'lat' => $end->lat, 'lng' => $end->lng];
    }
}
