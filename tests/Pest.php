<?php

/**
 * Pest configuration for the add-on.
 *
 * Integration tests boot a minimal Statamic through Orchestra Testbench via
 * `Tests\TestCase`; Unit tests stay on PHPUnit's own base class and boot
 * nothing. Shared helpers and custom expectations go here when the suite
 * grows them.
 */

declare(strict_types=1);

use UAMSWeb\Aether\CampusWayfinding\Tests\TestCase;

require_once __DIR__.'/Support/campus.php';
require_once __DIR__.'/Support/floors.php';
require_once __DIR__.'/Support/routing.php';
require_once __DIR__.'/Support/directory.php';
require_once __DIR__.'/Support/anchors.php';
require_once __DIR__.'/Support/beacons.php';

pest()->extend(TestCase::class)->in('Integration', 'Browser');
