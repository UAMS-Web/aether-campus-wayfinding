<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use UAMSWeb\Aether\CampusWayfinding\Tiles\InvalidCampusData;
use UAMSWeb\Aether\CampusWayfinding\Tiles\TileBuilder;

/**
 * `php artisan aether-campus-wayfinding:build-tiles <inputs...> --output=<file>`:
 * builds a PMTiles file from a site's campus data. Statamic registers it from
 * this folder.
 */
#[Description('Build a PMTiles map file from GeoJSON campus data')]
#[Signature('aether-campus-wayfinding:build-tiles
        {input* : GeoJSON files, one layer each, named for the file, or given as layer=path}
        {--output= : The .pmtiles file to write}
        {--min-zoom=10 : The lowest zoom built}
        {--max-zoom=16 : The highest zoom built}')]
final class BuildTiles extends Command
{
    /**
     * Build the file, or say why it cannot be built.
     *
     * @return int The exit code: 0 when the file was written, 1 otherwise.
     */
    public function handle(TileBuilder $builder): int
    {
        try {
            $output = $this->option('output');
            if (! is_string($output) || trim($output) === '') {
                throw new InvalidCampusData('Name the file to write with --output.');
            }
            $count = $builder->build($this->inputs(), trim($output), $this->zoom('min-zoom'), $this->zoom('max-zoom'));
        } catch (InvalidCampusData $invalidCampusData) {
            $this->error($invalidCampusData->getMessage());

            return self::FAILURE;
        }
        $this->info("Wrote {$count} tiles to ".trim($output).'.');

        return self::SUCCESS;
    }

    /**
     * Each input's file, by its layer's name.
     *
     * @return array<string, string> The files.
     *
     * @throws InvalidCampusData When two inputs name one layer.
     */
    private function inputs(): array
    {
        $inputs = [];
        foreach (array_filter((array) $this->argument('input'), is_string(...)) as $argument) {
            [$name, $path] = preg_match('/^([A-Za-z0-9_-]+)=(.+)$/', $argument, $matches) === 1
                ? [$matches[1], $matches[2]]
                : [pathinfo($argument, PATHINFO_FILENAME), $argument];
            if (isset($inputs[$name])) {
                throw new InvalidCampusData("Two inputs make a layer named {$name}. Name one of them as layer=path.");
            }
            $inputs[$name] = $path;
        }

        return $inputs;
    }

    /**
     * A zoom option as a whole number.
     *
     * @throws InvalidCampusData When it is not one.
     */
    private function zoom(string $option): int
    {
        $value = $this->option($option);
        if (! is_string($value) || ! ctype_digit($value)) {
            throw new InvalidCampusData("--{$option} is a whole number.");
        }

        return (int) $value;
    }
}
