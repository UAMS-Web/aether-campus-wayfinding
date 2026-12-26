<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Tiles;

use RuntimeException;

/**
 * Campus data, or a request to build from it, that no tile file can be made from.
 */
final class InvalidCampusData extends RuntimeException {}
