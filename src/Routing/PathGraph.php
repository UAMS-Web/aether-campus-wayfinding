<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

/**
 * The walkways a route can follow, as nodes joined by edges.
 *
 * A node is a point where walkways meet or bend, keyed by its coordinate. Each
 * edge is one straight stretch between two nodes, stored in both directions,
 * with its length and what the path file says about it.
 *
 * @phpstan-type Edge array{to: string, meters: float, steps: bool, name: ?string, surface: ?string, slope: ?string}
 */
final readonly class PathGraph
{
    /**
     * @param  array<string, array{lat: float, lng: float}>  $nodes  The nodes, by key.
     * @param  array<string, list<Edge>>  $edges  The edges leaving each node, by the node's key.
     */
    public function __construct(
        public array $nodes,
        public array $edges,
    ) {}

    /**
     * The key a node at a coordinate has, to seven decimal places (about a
     * centimeter), so walkways drawn to the same point share a node.
     *
     * @param  float  $lat  The latitude.
     * @param  float  $lng  The longitude.
     * @return string The node key.
     */
    public static function key(float $lat, float $lng): string
    {
        return sprintf('%.7F,%.7F', $lat, $lng);
    }

    /**
     * The nodes within a distance of a point, each with its distance. A place
     * joins the walkways only at a node, never partway along a stretch, so a
     * walkway needs a point within that distance of every place it serves.
     *
     * @param  float  $lat  The point's latitude.
     * @param  float  $lng  The point's longitude.
     * @param  float  $within  The farthest a node may be, in meters.
     * @param  bool  $stepFree  Whether to consider only nodes a step-free edge leaves.
     * @return array<string, float> The distance in meters to each node close enough, by the node's key.
     */
    public function near(float $lat, float $lng, float $within, bool $stepFree): array
    {
        // Measure every node that a route of this kind could leave
        $near = [];
        foreach ($this->nodes as $key => $node) {
            if ($stepFree && ! $this->hasStepFreeEdge($key)) {
                continue;
            }
            $meters = Geo::meters($lat, $lng, $node['lat'], $node['lng']);
            if ($meters <= $within) {
                $near[$key] = $meters;
            }
        }

        return $near;
    }

    /**
     * Whether a node joins three or more walkway points, where a person must choose a way.
     *
     * @param  string  $key  The node's key.
     */
    public function isJunction(string $key): bool
    {
        return count(array_unique(array_column($this->edges[$key] ?? [], 'to'))) >= 3;
    }

    /**
     * Whether any edge without steps leaves a node.
     *
     * @param  string  $key  The node's key.
     */
    private function hasStepFreeEdge(string $key): bool
    {
        foreach ($this->edges[$key] ?? [] as $edge) {
            if (! $edge['steps']) {
                return true;
            }
        }

        return false;
    }
}
