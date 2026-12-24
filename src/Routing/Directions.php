<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

/**
 * Turns a route's walkways into steps a person can follow without the map:
 * where to start, each stretch with its direction in words and its compass
 * heading, what the stretch is like underfoot, a place of interest passed on
 * the way, and where to arrive.
 *
 * A stretch is a run of walkway with one name, one kind (steps or not), one
 * surface and one slope. A new stretch also begins at a junction where the
 * way turns by at least {@see self::JUNCTION_TURN} degrees, so a turn there
 * is never left unsaid.
 *
 * @phpstan-type Point array{lat: float, lng: float}
 * @phpstan-type Leg array{from: Point, to: Point, meters: float, name: ?string, steps: bool, surface: ?string, slope: ?string, junction: bool}
 * @phpstan-type Landmark array{title: string, lat: float, lng: float}
 * @phpstan-type Stretch array{name: ?string, steps: bool, surface: ?string, slope: ?string, meters: float, legs: list<Leg>}
 */
final class Directions
{
    /**
     * How far from the way, in meters, a place of interest may be and still be named as passed.
     */
    public const float LANDMARK_DISTANCE = 30.0;

    /**
     * The smallest turn, in degrees, at a junction that begins a new step on the same walkway.
     */
    public const float JUNCTION_TURN = 45.0;

    /**
     * How close to the way, in meters, a place is on it, with no side to name.
     */
    public const float ON_THE_WAY = 3.0;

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
     * @param  float  $toPath  The meters from the start to the walkways, counted in the first step.
     * @param  float  $fromPath  The meters from the walkways to the destination, counted in the last step.
     * @param  list<Landmark>  $landmarks  The places of interest that may be named as passed.
     * @return list<array{instruction: string, meters: int}> The steps.
     */
    public static function steps(RouteEnd $start, RouteEnd $destination, array $legs, float $toPath, float $fromPath, array $landmarks): array
    {
        $stretches = self::stretches($legs);

        // Say each stretch in words between the start and the arrival, rounding the distance
        // walked so far so the steps add up to the route's distance
        $steps = [['instruction' => "Start at {$start->label()}.", 'meters' => 0]];
        $last = count($stretches) - 1;
        $walked = 0.0;
        $said = 0;
        $named = [];
        foreach ($stretches as $index => $stretch) {
            $walked += $stretch['meters'] + ($index === 0 ? $toPath : 0.0) + ($index === $last ? $fromPath : 0.0);
            $meters = (int) round($walked) - $said;
            $said += $meters;

            // The way to go: a heading to start, then a turn with a heading at each change
            $previous = $index > 0 ? $stretches[$index - 1] : null;
            $sentences = [self::direction($stretch, $previous, $meters)];

            // What the stretch is like, and a place passed on it
            if ($stretch['steps']) {
                $sentences[] = 'This part has steps.';
            }
            if ($stretch['surface'] !== null) {
                $sentences[] = "Surface: {$stretch['surface']}.";
            }
            if ($stretch['slope'] !== null) {
                $sentences[] = "Slope: {$stretch['slope']}.";
            }
            $landmark = self::landmark($stretch['legs'], $landmarks, $named);
            if ($landmark !== null) {
                $named[] = $landmark['title'];
                $sentences[] = $landmark['side'] === null ? "Pass {$landmark['title']}." : "Pass {$landmark['title']} on your {$landmark['side']}.";
            }

            $steps[] = ['instruction' => implode(' ', $sentences), 'meters' => $meters];
        }

        // Arrive, with what the entrance is like when it is described
        $arrive = "Arrive at {$destination->label()}.";
        $steps[] = ['instruction' => $destination->arrival === null ? $arrive : "{$arrive} {$destination->arrival}", 'meters' => 0];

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
            abs($change) < 20.0 => 'Continue straight',
            abs($change) < 60.0 => "Turn slightly {$side}",
            abs($change) < 135.0 => "Turn {$side}",
            default => "Turn sharply {$side}",
        };
    }

    /**
     * Group the legs into stretches.
     *
     * @param  list<Leg>  $legs  The walkway edges, in order.
     * @return non-empty-list<Stretch> The stretches; one with no legs when the route has none.
     */
    private static function stretches(array $legs): array
    {
        $stretches = [];
        $current = null;
        foreach ($legs as $leg) {
            // Carry on in the same stretch while the walkway and its kind are unchanged and no junction turns the way
            if ($current !== null && self::same($current, $leg)) {
                $current['meters'] += $leg['meters'];
                $current['legs'][] = $leg;

                continue;
            }
            if ($current !== null) {
                $stretches[] = $current;
            }
            $current = ['name' => $leg['name'], 'steps' => $leg['steps'], 'surface' => $leg['surface'], 'slope' => $leg['slope'], 'meters' => $leg['meters'], 'legs' => [$leg]];
        }
        $stretches[] = $current ?? ['name' => null, 'steps' => false, 'surface' => null, 'slope' => null, 'meters' => 0.0, 'legs' => []];

        return $stretches;
    }

    /**
     * Whether a leg continues a stretch.
     *
     * @param  Stretch  $stretch  The stretch so far.
     * @param  Leg  $leg  The next leg.
     */
    private static function same(array $stretch, array $leg): bool
    {
        if ($stretch['name'] !== $leg['name'] || $stretch['steps'] !== $leg['steps'] || $stretch['surface'] !== $leg['surface'] || $stretch['slope'] !== $leg['slope']) {
            return false;
        }

        // A turn at a junction starts a new step, even on the same walkway
        $before = $stretch['legs'][array_key_last($stretch['legs'])] ?? null;

        return ! $leg['junction'] || $before === null || abs(self::change(self::heading($before), self::heading($leg))) < self::JUNCTION_TURN;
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
        $first = $stretch['legs'][0] ?? null;
        $name = $stretch['name'];

        // With no walkway to follow, say only how far to walk
        if ($first === null) {
            return "Walk {$meters} m.";
        }
        $heading = self::heading($first);
        $compass = self::compass($heading);

        // Head off on the first stretch
        $before = $previous === null ? null : ($previous['legs'][array_key_last($previous['legs'])] ?? null);
        if ($before === null) {
            return $name === null ? "Head {$compass} for {$meters} m." : "Head {$compass} along {$name} for {$meters} m.";
        }

        // Turn onto a new walkway, or keep to the same one
        $turn = self::turn(self::heading($before), $heading);
        $onto = match (true) {
            $name === null => '',
            $name === $previous['name'] => " along {$name}",
            default => " onto {$name}",
        };

        return "{$turn}{$onto}, heading {$compass}, for {$meters} m.";
    }

    /**
     * The nearest place of interest within reach of a stretch, and the side it is on.
     *
     * @param  list<Leg>  $legs  The stretch's legs.
     * @param  list<Landmark>  $landmarks  The places that may be named.
     * @param  list<string>  $named  The places already named, which are not named again.
     * @return ?array{title: string, side: ?string} The place and its side, with no side for one on the way; null when none is near.
     */
    private static function landmark(array $legs, array $landmarks, array $named): ?array
    {
        $best = null;
        foreach ($landmarks as $landmark) {
            if (in_array($landmark['title'], $named, true)) {
                continue;
            }
            foreach ($legs as $leg) {
                [$distance, $side] = self::offset($leg, $landmark);
                if ($distance <= self::LANDMARK_DISTANCE && ($best === null || $distance < $best['distance'])) {
                    $best = ['title' => $landmark['title'], 'side' => $side, 'distance' => $distance];
                }
            }
        }

        return $best === null ? null : ['title' => $best['title'], 'side' => $best['distance'] < self::ON_THE_WAY ? null : $best['side']];
    }

    /**
     * How far a point is from a leg, and on which side of it.
     *
     * The leg is flattened onto a local plane in meters, which is exact enough
     * over the length of a campus walkway.
     *
     * @param  Leg  $leg  The leg.
     * @param  Landmark  $point  The point.
     * @return array{0: float, 1: string} The distance in meters, and "left" or "right" as the leg is walked.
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
        $t = $length > 0.0 ? max(0.0, min(1.0, ($px * $dx + $py * $dy) / $length)) : 0.0;
        $distance = hypot($px - $t * $dx, $py - $t * $dy);

        return [$distance, $dx * $py - $dy * $px > 0.0 ? 'left' : 'right'];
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
