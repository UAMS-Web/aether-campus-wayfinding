<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

/**
 * Turns a route's walkways into steps a person can follow without the map:
 * where to start, the walk to the first walkway, each stretch with its
 * direction in words and its compass heading, what the stretch is like
 * underfoot, a place of interest passed on the way, the walk from the last
 * walkway, and where to arrive.
 *
 * A stretch is a run of walkway with one name, one kind (steps or not), one
 * surface and one slope. A new stretch also begins at a junction where the
 * way turns by {@see self::TURN} degrees or more, or where another way leaves
 * within {@see self::FORK} degrees of straight ahead, so every choice a
 * person must make is said. A walkway that bends {@see self::BEND} degrees or
 * more from the heading its stretch set off on also begins a new step, which
 * says the new heading; a gentle curve drawn with many short legs bends less
 * than that and stays one step.
 *
 * Each step says where it begins as `coordinate`, an index into the route's
 * line drawn point by point: 0 is the start, 1 + n is the start of leg n (the
 * last walkway point is 1 + the number of legs), and the destination follows
 * it. The planner maps it onto the line it returns, which drops a point
 * repeated straight after itself.
 *
 * Indoors, where a compass means little, a step gives turns and no heading,
 * and names only a place on its own floor. A change of floor is one step,
 * naming the connector and the floor it arrives on.
 *
 * @phpstan-type Point array{lat: float, lng: float}
 * @phpstan-type Leg array{from: Point, to: Point, meters: float, name: ?string, steps: bool, surface: ?string, slope: ?string, branches: list<float>, kind?: ?string, level?: ?int, floor?: ?string}
 * @phpstan-type Landmark array{title: string, lat: float, lng: float, level?: ?int}
 * @phpstan-type Stretch array{name: ?string, steps: bool, surface: ?string, slope: ?string, meters: float, bend: bool, kind: ?string, level: ?int, floor: ?string, legs: non-empty-list<Leg>}
 * @phpstan-type Step array{instruction: string, meters: int, coordinate: int}
 */
final class Directions
{
    /**
     * How far from the way, in meters, a place of interest may be and still be named as passed.
     */
    public const float LANDMARK_DISTANCE = 30.0;

    /**
     * The same indoors, where a farther place is likely behind a wall.
     */
    public const float INDOOR_LANDMARK_DISTANCE = 10.0;

    /**
     * The smallest turn, in degrees, at a junction that begins a new step on the same walkway.
     */
    public const float TURN = 20.0;

    /**
     * How near straight ahead, in degrees, another way out of a junction makes it a fork that begins a new step.
     */
    public const float FORK = 45.0;

    /**
     * The smallest change, in degrees, from the heading a stretch set off on that is a bend to say, junction or not.
     */
    public const float BEND = 60.0;

    /**
     * How close to the way, in meters, a place is on it, with no side to name.
     */
    public const float ON_THE_WAY = 3.0;

    /**
     * The shortest walk, in meters, to or from the walkways that is a step of its own; a shorter one counts in the next or last stretch.
     */
    public const float CONNECTOR = 5.0;

    /**
     * The eight compass points, clockwise from north.
     */
    private const array COMPASS = ['north', 'north-east', 'east', 'south-east', 'south', 'south-west', 'west', 'north-west'];

    /**
     * The route's steps.
     *
     * @param  RouteEnd  $start  Where the route starts.
     * @param  RouteEnd  $destination  Where it ends.
     * @param  list<Leg>  $legs  The walkway edges, in order.
     * @param  float  $toPath  The meters from the start to the walkways.
     * @param  float  $fromPath  The meters from the walkways to the destination.
     * @param  list<Landmark>  $landmarks  The places of interest that may be named as passed.
     * @param  ?Point  $via  The walkway point a route with no leg goes by, when it goes by one.
     * @return list<Step> The steps.
     */
    public static function steps(RouteEnd $start, RouteEnd $destination, array $legs, float $toPath, float $fromPath, array $landmarks, ?array $via = null): array
    {
        // Say each walk in words, as text and the meters it covers
        $walks = [];
        $first = $legs[0] ?? null;
        $last = $legs === [] ? null : $legs[array_key_last($legs)];
        if (($first === null || $last === null) && $via !== null && $toPath >= self::CONNECTOR && $fromPath >= self::CONNECTOR) {
            // By one walkway point, walk to it and then on to the destination, as the line is drawn
            $indoors = $start->level !== null || $destination->level !== null;
            $onto = $indoors ? 'the corridor' : 'the path';
            $label = $destination->label();
            $there = $indoors ? '' : self::compass(Geo::bearing($start->lat, $start->lng, $via['lat'], $via['lng'])).' ';
            $on = $indoors ? '' : self::compass(Geo::bearing($via['lat'], $via['lng'], $destination->lat, $destination->lng)).' ';
            $walks[] = [static fn (int $meters): string => "Walk {$meters} m {$there}to {$onto}.", $toPath, 0];
            $walks[] = [static fn (int $meters): string => "Walk {$meters} m {$on}to {$label}.", $fromPath, 1];
        } elseif ($first === null || $last === null) {
            // With no walkway to follow, walk straight to the destination, unless the walk rounds to nothing
            $heading = $start->level !== null || $destination->level !== null ? null : self::bearingBetween($start->lat, $start->lng, $destination->lat, $destination->lng);
            if (round($toPath + $fromPath) > 0) {
                $walks[] = [static fn (int $meters): string => $heading === null ? "Walk {$meters} m." : "Walk {$meters} m ".self::compass($heading).'.', $toPath + $fromPath, 0];
            }
        } else {
            $stretches = self::stretches($legs);
            $lastIndex = count($stretches) - 1;

            // Walk to the walkways as a step of its own, or as part of the first stretch when it is short
            $leadIn = $toPath >= self::CONNECTOR;
            if ($leadIn) {
                $onto = $stretches[0]['name'] ?? match (true) {
                    $stretches[0]['kind'] !== null => "the {$stretches[0]['kind']}",
                    $start->level !== null => 'the corridor',
                    default => 'the path',
                };
                $heading = $start->level !== null ? '' : self::compass(Geo::bearing($start->lat, $start->lng, $first['from']['lat'], $first['from']['lng'])).' ';
                $walks[] = [static fn (int $meters): string => "Walk {$meters} m {$heading}to {$onto}.", $toPath, 0];
            }
            $leadOut = $fromPath >= self::CONNECTOR;

            // Name each landmark on the stretch it is nearest
            $passed = self::passed($stretches, $landmarks);

            // Each stretch begins at its first leg's start, or at the start of the route when it takes in the walk to the walkways
            $leg = 0;
            foreach ($stretches as $index => $stretch) {
                $meters = $stretch['meters'] + ($index === 0 && ! $leadIn ? $toPath : 0.0) + ($index === $lastIndex && ! $leadOut ? $fromPath : 0.0);
                $previous = $index > 0 ? $stretches[$index - 1] : null;
                $walks[] = [static fn (int $said): string => self::describe($stretch, $previous, $said, $passed[$index] ?? null), $meters, $index === 0 && ! $leadIn ? 0 : 1 + $leg];
                $leg += count($stretch['legs']);
            }

            // Walk from the walkways to the destination
            if ($leadOut) {
                $heading = $destination->level !== null ? '' : self::compass(Geo::bearing($last['to']['lat'], $last['to']['lng'], $destination->lat, $destination->lng)).' ';
                $label = $destination->label();
                $walks[] = [static fn (int $meters): string => "Walk {$meters} m {$heading}to {$label}.", $fromPath, count($legs) + 1];
            }
        }

        // Round the distance walked so far, so the steps add up to the route's distance
        $steps = [['instruction' => "Start at {$start->label()}.", 'meters' => 0, 'coordinate' => 0]];
        $walked = 0.0;
        $said = 0;
        foreach ($walks as [$text, $meters, $coordinate]) {
            $walked += $meters;
            $step = (int) round($walked) - $said;
            $said += $step;
            $steps[] = ['instruction' => $text($step), 'meters' => $step, 'coordinate' => $coordinate];
        }

        // Arrive, with what the entrance is like when it is described
        $arrive = "Arrive at {$destination->label()}.";
        $steps[] = ['instruction' => $destination->arrival === null ? $arrive : "{$arrive} {$destination->arrival}", 'meters' => 0, 'coordinate' => count($legs) + 2];

        return $steps;
    }

    /**
     * A bearing as one of the eight compass points.
     *
     * @param  float  $bearing  Degrees clockwise from north.
     */
    public static function compass(float $bearing): string
    {
        return self::COMPASS[(int) round(fmod(fmod($bearing, 360.0) + 360.0, 360.0) / 45.0) % 8];
    }

    /**
     * The turn from one heading to the next, in words.
     *
     * @param  float  $from  The heading walked so far, in degrees.
     * @param  float  $to  The heading to walk next, in degrees.
     */
    public static function turn(float $from, float $to): string
    {
        // The signed change of heading, from -180 to 180, positive to the right
        $change = self::change($from, $to);
        $side = $change > 0 ? 'right' : 'left';

        return match (true) {
            abs($change) < self::TURN => 'Continue straight',
            abs($change) < 60.0 => "Turn slightly {$side}",
            abs($change) < 135.0 => "Turn {$side}",
            default => "Turn sharply {$side}",
        };
    }

    /**
     * Group the legs into stretches.
     *
     * @param  non-empty-list<Leg>  $legs  The walkway edges, in order.
     * @return non-empty-list<Stretch> The stretches.
     */
    private static function stretches(array $legs): array
    {
        $stretches = [];
        $current = null;
        foreach ($legs as $leg) {
            // Carry on in the same stretch while the walkway and its kind are unchanged, no junction asks for a choice and the way has not bent
            $kind = $leg['kind'] ?? null;
            $break = match (true) {
                $current === null => 'start',
                // One change of floor is one step, though it is drawn as several flights
                $kind !== null && $kind !== PathGraphReader::ENTRANCE && $current['kind'] === $kind && $current['name'] === $leg['name'] => null,
                $kind !== null || $current['kind'] !== null => 'step',
                default => self::breaks($current, $leg),
            };
            if ($current !== null && $break === null) {
                $current['meters'] += $leg['meters'];
                $current['legs'][] = $leg;
                $current['floor'] = $leg['floor'] ?? null;

                continue;
            }
            if ($current !== null) {
                $stretches[] = $current;
            }
            $current = ['name' => $leg['name'], 'steps' => $leg['steps'], 'surface' => $leg['surface'], 'slope' => $leg['slope'], 'meters' => $leg['meters'], 'bend' => $break === 'bend', 'kind' => $kind, 'level' => $leg['level'] ?? null, 'floor' => $leg['floor'] ?? null, 'legs' => [$leg]];
        }
        $stretches[] = $current;

        return $stretches;
    }

    /**
     * Why a leg begins a new stretch: "step" for a change of walkway or a
     * choice at a junction, "bend" for a bend to say, or null when it
     * continues the stretch.
     *
     * @param  Stretch  $stretch  The stretch so far.
     * @param  Leg  $leg  The next leg.
     * @return 'step'|'bend'|null Why the leg begins a new stretch, if it does.
     */
    private static function breaks(array $stretch, array $leg): ?string
    {
        if ($stretch['name'] !== $leg['name'] || $stretch['steps'] !== $leg['steps'] || $stretch['surface'] !== $leg['surface'] || $stretch['slope'] !== $leg['slope']) {
            return 'step';
        }

        // At a junction, a turn, or another way close to straight ahead, is a choice to say
        $heading = self::heading($leg);
        $before = self::heading($stretch['legs'][array_key_last($stretch['legs'])]);
        if (abs(self::change($before, $heading)) >= self::TURN && $leg['branches'] !== []) {
            return 'step';
        }
        foreach ($leg['branches'] as $branch) {
            if (abs(self::change($before, $branch)) < self::FORK) {
                return 'step';
            }
        }

        // A way that has bent far from the heading the stretch set off on is a new heading to say
        return abs(self::change(self::heading($stretch['legs'][0]), $heading)) >= self::BEND ? 'bend' : null;
    }

    /**
     * The step for a stretch: which way to go, how far, what it is like, and the place passed.
     *
     * @param  Stretch  $stretch  The stretch.
     * @param  ?Stretch  $previous  The stretch before it, if any.
     * @param  int  $meters  The meters to walk.
     * @param  ?array{title: string, side: ?string}  $passed  The place passed on it, if any.
     */
    private static function describe(array $stretch, ?array $previous, int $meters, ?array $passed): string
    {
        // A connector or an entrance has no heading or length to say; a way starts afresh after one
        $sentences = [match (true) {
            $stretch['kind'] === null => self::direction($stretch, $previous === null || $previous['kind'] !== null ? null : $previous, $meters),
            $stretch['kind'] === PathGraphReader::ENTRANCE => 'Go through '.($stretch['name'] ?? 'the entrance').'.',
            default => "Take the {$stretch['kind']}".($stretch['floor'] === null ? '' : " to {$stretch['floor']}").'.',
        }];
        if ($stretch['steps'] && ($stretch['kind'] === null || $stretch['kind'] === PathGraphReader::ENTRANCE)) {
            $sentences[] = 'This part has steps.';
        }
        if ($stretch['surface'] !== null) {
            $sentences[] = "Surface: {$stretch['surface']}.";
        }
        if ($stretch['slope'] !== null) {
            $sentences[] = "Slope: {$stretch['slope']}.";
        }
        if ($passed !== null) {
            $sentences[] = $passed['side'] === null ? "Pass {$passed['title']}." : "Pass {$passed['title']} on your {$passed['side']}.";
        }

        return implode(' ', $sentences);
    }

    /**
     * The sentence that says which way to go for a stretch.
     *
     * @param  Stretch  $stretch  The stretch.
     * @param  ?Stretch  $previous  The stretch before it, if any.
     * @param  int  $meters  The meters to walk.
     */
    private static function direction(array $stretch, ?array $previous, int $meters): string
    {
        $heading = self::heading($stretch['legs'][0]);
        $compass = self::compass($heading);
        $name = $stretch['name'];
        $indoors = $stretch['level'] !== null;

        // Head off on the first stretch
        if ($previous === null) {
            if ($indoors) {
                return $name === null ? "Walk {$meters} m." : "Walk {$meters} m along {$name}.";
            }

            return $name === null ? "Head {$compass} for {$meters} m." : "Head {$compass} along {$name} for {$meters} m.";
        }

        // Follow a bend, saying which way it goes and the heading it leaves
        if ($stretch['bend']) {
            $change = self::change(self::heading($previous['legs'][0]), $heading);
            $side = $change > 0 ? 'right' : 'left';
            $bends = abs($change) >= 135.0 ? "bends sharply {$side}" : "bends {$side}";

            return 'Follow '.($name ?? ($indoors ? 'the corridor' : 'the path'))." as it {$bends}".($indoors ? '' : ", heading {$compass},")." for {$meters} m.";
        }

        // Turn onto a new walkway, or keep to the same one
        $turn = self::turn(self::heading($previous['legs'][array_key_last($previous['legs'])]), $heading);
        $onto = match (true) {
            $name === null => '',
            $name === $previous['name'] => " along {$name}",
            default => " onto {$name}",
        };

        return $indoors ? "{$turn}{$onto} for {$meters} m." : "{$turn}{$onto}, heading {$compass}, for {$meters} m.";
    }

    /**
     * The place of interest each stretch passes: every place within reach is
     * given to the stretch it is nearest, and each stretch names the nearest
     * of its own.
     *
     * @param  non-empty-list<Stretch>  $stretches  The stretches.
     * @param  list<Landmark>  $landmarks  The places that may be named.
     * @return array<int, array{title: string, side: ?string}> The place each stretch passes, by the stretch's index.
     */
    private static function passed(array $stretches, array $landmarks): array
    {
        $nearest = [];
        foreach ($landmarks as $landmark) {
            // Find the stretch this place is nearest, within reach
            $best = null;
            foreach ($stretches as $index => $stretch) {
                // A stretch passes only places on its own floor, or outdoors
                if ($stretch['kind'] !== null || $stretch['level'] !== ($landmark['level'] ?? null)) {
                    continue;
                }
                $reach = $stretch['level'] === null ? self::LANDMARK_DISTANCE : self::INDOOR_LANDMARK_DISTANCE;
                foreach ($stretch['legs'] as $leg) {
                    [$distance, $side] = self::offset($leg, $landmark);
                    if ($distance <= $reach && ($best === null || $distance < $best['distance'])) {
                        $best = ['index' => $index, 'distance' => $distance, 'side' => $side];
                    }
                }
            }

            // Keep it when it is the nearest place to that stretch so far
            if ($best !== null && (! isset($nearest[$best['index']]) || $best['distance'] < $nearest[$best['index']]['distance'])) {
                $nearest[$best['index']] = ['title' => $landmark['title'], 'side' => $best['side'], 'distance' => $best['distance']];
            }
        }

        return array_map(static fn (array $place): array => ['title' => $place['title'], 'side' => $place['side']], $nearest);
    }

    /**
     * How far a point is from a leg, and on which side of it.
     *
     * The leg is flattened onto a local plane in meters, which is exact enough
     * over the length of a campus walkway. A point beside the leg has a side;
     * one on the way, or beyond either end, has none.
     *
     * @param  Leg  $leg  The leg.
     * @param  Landmark  $point  The point.
     * @return array{0: float, 1: ?string} The distance in meters, and "left", "right" or null as the leg is walked.
     */
    private static function offset(array $leg, array $point): array
    {
        // Place the leg's end and the point in meters east and north of the leg's start
        $scale = cos(deg2rad($leg['from']['lat']));
        $east = static fn (array $p): float => ($p['lng'] - $leg['from']['lng']) * 111_320.0 * $scale;
        $north = static fn (array $p): float => ($p['lat'] - $leg['from']['lat']) * 110_574.0;
        $dx = $east($leg['to']);
        $dy = $north($leg['to']);
        $px = $east($point);
        $py = $north($point);

        // Find the nearest point of the leg, and which side of its line the point is on
        $length = $dx * $dx + $dy * $dy;
        $along = $length > 0.0 ? ($px * $dx + $py * $dy) / $length : 0.0;
        $t = max(0.0, min(1.0, $along));
        $distance = hypot($px - $t * $dx, $py - $t * $dy);
        $beside = $along > 0.0 && $along < 1.0 && $distance >= self::ON_THE_WAY;

        return [$distance, $beside ? ($dx * $py - $dy * $px > 0.0 ? 'left' : 'right') : null];
    }

    /**
     * The heading of a leg.
     *
     * @param  Leg  $leg  The leg.
     */
    private static function heading(array $leg): float
    {
        return Geo::bearing($leg['from']['lat'], $leg['from']['lng'], $leg['to']['lat'], $leg['to']['lng']);
    }

    /**
     * The bearing between two points, or null when they are too close to have one.
     *
     * @param  float  $lat1  The first latitude.
     * @param  float  $lng1  The first longitude.
     * @param  float  $lat2  The second latitude.
     * @param  float  $lng2  The second longitude.
     */
    private static function bearingBetween(float $lat1, float $lng1, float $lat2, float $lng2): ?float
    {
        return Geo::meters($lat1, $lng1, $lat2, $lng2) < 1.0 ? null : Geo::bearing($lat1, $lng1, $lat2, $lng2);
    }

    /**
     * The signed change from one heading to another, from -180 up to 180 degrees, positive to the right.
     *
     * @param  float  $from  The first heading.
     * @param  float  $to  The second heading.
     */
    private static function change(float $from, float $to): float
    {
        return fmod($to - $from + 540.0, 360.0) - 180.0;
    }
}
