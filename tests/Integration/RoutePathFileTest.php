<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

uses(PreventsSavingStacheItemsToDisk::class);

/*
 * The path file the route endpoint reads, caches and reports on, and the
 * endpoint's rate limit, over the campus `seedRoutes()` seeds
 * (tests/Support/routing.php).
 */

it('reads the path file again once it changes', function (): void {
    seedRoutes();
    $path = config('aether-campus-wayfinding.routing.paths');
    $path = is_string($path) ? $path : '';

    requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk();

    // Rewrite the file without the stairs, so its size changes
    $walkways = campusWalkways();
    unset($walkways[2], $walkways[4]);
    file_put_contents($path, json_encode(['type' => 'FeatureCollection', 'features' => array_values($walkways)], JSON_THROW_ON_ERROR));

    expect(requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk()->json('route.distance'))->toBe(349);
});

it('says routes are not available when the site has no walkways', function (): void {
    seedRoutes();
    config()->set('aether-campus-wayfinding.routing.paths');

    requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])
        ->assertStatus(503)
        ->assertJson(['reason' => 'unavailable', 'message' => 'Routes are not available on this site yet.']);
});

it('logs a path file it cannot read and says routes are not available', function (): void {
    seedRoutes();
    $path = writePathFile('{"type":"FeatureCollection","features":[{"type":"Feature","properties":{"steps":"yes"},"geometry":{"type":"LineString","coordinates":[[1,1],[1,2]]}}]}');
    config()->set('aether-campus-wayfinding.routing.paths', $path);
    $log = Log::spy();

    requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])
        ->assertStatus(503)
        ->assertJson(['reason' => 'unavailable', 'message' => 'Routes are not available right now.']);
    $log->shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => $context['path'] === $path
        && is_string($context['error'])
        && str_contains($context['error'], 'has a "steps" property that is not true or false'));
});

it('reads a relative path file from the application directory', function (): void {
    seedRoutes();
    $absolute = config('aether-campus-wayfinding.routing.paths');
    expect($absolute)->toBeString();
    $absolute = is_string($absolute) ? $absolute : '';
    $relative = 'routing-'.uniqid('', true).'.geojson';
    copy($absolute, base_path($relative));

    try {
        config()->set('aether-campus-wayfinding.routing.paths', $relative);
        requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk();
    } finally {
        unlink(base_path($relative));
    }
});

it('limits how many routes one address may ask for a minute', function (): void {
    seedRoutes();
    config()->set('aether-campus-wayfinding.routing.rate_limit', 2);

    requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk();
    requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk();
    requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertExactJson(['version' => 1, 'status' => 'failed', 'reason' => 'rate_limited', 'message' => 'Too many route requests. Wait a minute, then try again.', 'directory_url' => null]);

    // Expect another address to keep its own limit
    test()->withServerVariables(['REMOTE_ADDR' => '192.0.2.7']);
    requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk();
});

it('reads the path file again rather than use a graph cached in an earlier shape', function (): void {
    seedRoutes();
    $path = config('aether-campus-wayfinding.routing.paths');
    $path = is_string($path) ? $path : '';
    clearstatcache(true, $path);

    // A graph cached under the key an earlier version used, whose edges have no slope
    Cache::forever('aether-campus-wayfinding:paths:'.sha1($path.'|'.filemtime($path).'|'.filesize($path)), ['nodes' => ['x' => ['lat' => 10.0, 'lng' => 20.0]], 'edges' => ['x' => [['to' => 'x', 'meters' => 1.0, 'steps' => false, 'name' => null, 'surface' => null]]]]);

    expect(requestRoute($this, ['from' => 'poi-cafe', 'to' => 'poi-pharmacy'])->assertOk()->json('route.distance'))->toBe(156);
});
