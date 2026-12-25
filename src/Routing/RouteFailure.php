<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

/**
 * Why no route could be given, as a reason a script can act on and a message
 * a person can read.
 */
final readonly class RouteFailure
{
    /**
     * The request did not name a start and a destination.
     */
    public const string INVALID_REQUEST = 'invalid_request';

    /**
     * The start or the destination is not a place the directory lists.
     */
    public const string UNKNOWN_PLACE = 'unknown_place';

    /**
     * The start and the destination are the same place.
     */
    public const string SAME_PLACE = 'same_place';

    /**
     * The start and the destination are different places at the same point on
     * the map, such as a building's entrance and a place inside it that has no
     * point of its own, so there is no way to walk between them.
     */
    public const string SAME_POINT = 'same_point';

    /**
     * The start or the destination has no point on the map.
     */
    public const string NO_COORDINATE = 'no_coordinate';

    /**
     * No walkway connects the two places.
     */
    public const string NO_ROUTE = 'no_route';

    /**
     * Walkways connect the two places, but every way between them has steps.
     */
    public const string NO_STEP_FREE_ROUTE = 'no_step_free_route';

    /**
     * The site has no usable walkways: none are set up, or the file cannot be read.
     */
    public const string UNAVAILABLE = 'unavailable';

    /**
     * @param  string  $reason  One of this class's reasons.
     * @param  string  $message  The explanation for a person.
     */
    public function __construct(
        public string $reason,
        public string $message,
    ) {}
}
