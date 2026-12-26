<?php

declare(strict_types=1);

use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;

/*
 * `uams-web/aether-campus` renamed its collection from `facilities` to
 * `points_of_interest` and serves the old handle for one release only, so no
 * source file may name it as a handle: in quotes or backticks, as an item of a
 * blueprint's or fieldset's list, after `collections.` or `collection=`, or
 * before the word "collection". "facilities" as a word for buildings is fine.
 */

/**
 * The lines of a text that name the old handle.
 *
 * @param  string  $contents  The text.
 * @return list<string> The lines.
 */
function oldHandleLines(string $contents): array
{
    $pattern = '/'.implode('|', [
        // In quotes or backticks
        '([\'"`])facilities\1',
        // An item of a YAML list, with or without a comment
        '^\s*-\s*facilities\s*(#.*)?$',
        // The value of `collection(s)`, alone or in a list, or a path under it
        'collection(?:s|-blueprints)?(?:\.|\/|\s*[:=]\s*["\'\[]?(?:[\w-]+["\']?\s*[,|]\s*["\']?)*)facilities\b',
        // One of several collections of a tag
        '\|facilities\b|\bfacilities\|',
        '\bfacilities collection\b',
    ]).'/';

    return array_values(array_filter(explode("\n", str_replace("\r", '', $contents)), static fn (string $line): bool => preg_match($pattern, $line) === 1));
}

it('names the old collection handle in no source file', function (): void {
    $root = dirname(__DIR__, 2);
    $named = [];
    $read = 0;
    foreach (['src', 'resources', 'config', 'routes'] as $directory) {
        if (! is_dir("{$root}/{$directory}")) {
            continue;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$directory}", FilesystemIterator::SKIP_DOTS)) as $file) {
            // The built assets are compiled from resources/js, which is read
            if (! $file instanceof SplFileInfo || str_contains(str_replace('\\', '/', $file->getPathname()), '/resources/dist/')) {
                continue;
            }
            $read++;
            foreach (oldHandleLines((string) file_get_contents($file->getPathname())) as $line) {
                $named[] = "{$file->getFilename()}: ".trim($line);
            }
        }
    }

    expect($read)->toBeGreaterThan(20)
        ->and($named)->toBe([])
        ->and(PlaceDirectory::COLLECTION)->toBe('points_of_interest');
});

it('sees the old handle however a source file would name it', function (string $line): void {
    expect(oldHandleLines($line))->toBe([$line]);
})->with([
    "public const string COLLECTION = 'facilities';",
    '        - facilities',
    "config('statamic.api.collections.facilities')",
    '{{ collection:facilities }}',
    '{{ collection from="facilities" }}',
    '// Read the facilities collection',
    '        collections: [facilities]',
    '        collections: [pages, facilities]',
    'collection: facilities',
    '        - facilities # places',
    '{{ collection from="pages|facilities" }}',
    '{{ collection:count in="facilities|pages" }}',
    'resources/collection-blueprints/facilities/building.yaml',
]);

it('allows the word where it does not name the collection', function (string $line): void {
    expect(oldHandleLines($line))->toBe([]);
})->with([
    'parking facilities and areas',
    'the collection: parking facilities and areas',
    '- facilities and areas',
]);
