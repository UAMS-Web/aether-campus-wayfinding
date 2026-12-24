<?php

declare(strict_types=1);

use UAMSWeb\Aether\CampusWayfinding\ServiceProvider;

/**
 * `composer.json` registers the add-on's service provider for Laravel package
 * discovery, which is how a host application boots it.
 *
 * @command  vendor/bin/pest tests/Unit/PackageTest.php
 */
it('lists its service provider in composer.json so the host discovers it', function (): void {
    // Read composer.json and confirm it was readable
    $contents = file_get_contents(__DIR__.'/../../composer.json');
    expect($contents)->toBeString();

    // Decode the manifest
    /** @var array{extra: array{laravel: array{providers: list<string>}}} $manifest */
    $manifest = json_decode((string) $contents, true, flags: JSON_THROW_ON_ERROR);

    // Expect the provider among the discovered providers
    expect($manifest['extra']['laravel']['providers'])->toContain(ServiceProvider::class);
});

it('carries its own package name, namespace and display name rather than the template placeholders', function (): void {
    // Decode the manifest
    /** @var array{name: string, autoload: array{'psr-4': array<string, string>}, extra: array{statamic: array{name: string}}} $manifest */
    $manifest = json_decode((string) file_get_contents(__DIR__.'/../../composer.json'), true, flags: JSON_THROW_ON_ERROR);

    // Expect the add-on's own name, its one namespace prefix mapped to src/, and its own display name
    expect($manifest['name'])->toBe('uams-web/aether-campus-wayfinding')
        ->and($manifest['autoload']['psr-4'])->toBe(['UAMSWeb\\Aether\\CampusWayfinding\\' => 'src/'])
        ->and($manifest['extra']['statamic']['name'])->toBe('Aether Campus Wayfinding')
        // Expect the provider class to live under that prefix
        ->and(ServiceProvider::class)->toStartWith('UAMSWeb\\Aether\\CampusWayfinding\\');
});

it('requires the page builder and the campus add-on, below 1.0', function (): void {
    // Decode the manifest
    /** @var array{require: array<string, string>} $manifest */
    $manifest = json_decode((string) file_get_contents(__DIR__.'/../../composer.json'), true, flags: JSON_THROW_ON_ERROR);

    // Expect both add-ons required at their floors, below their first major
    expect($manifest['require'])->toMatchArray([
        'uams-web/aether-page-builder' => '>=0.9.1 <1.0',
        'uams-web/aether-campus' => '>=0.4 <1.0',
    ]);
});
