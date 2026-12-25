<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\FloorPlans;

use RuntimeException;

/**
 * A floor plan file cannot be drawn: it is not GeoJSON, is too large, or holds
 * a feature that is not a room or corridor. The message names the feature,
 * where there is one, so the person who traced it can find the fault.
 */
final class InvalidPlanData extends RuntimeException {}
