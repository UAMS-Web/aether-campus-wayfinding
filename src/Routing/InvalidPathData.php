<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

use RuntimeException;

/**
 * The path file cannot be read as a graph: it is missing, is not GeoJSON, or
 * holds a feature that is not a walkway. The message names the file and, where
 * there is one, the feature, so the person who drew it can find the fault.
 */
final class InvalidPathData extends RuntimeException {}
