<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use UAMSWeb\Aether\CampusWayfinding\Routing\EntranceRecords;
use UAMSWeb\Aether\CampusWayfinding\Routing\WalkwaysCheck;

/**
 * `php artisan aether-campus-wayfinding:check-walkways [path] [--entrances]`:
 * checks a walkways file before it is uploaded, and with `--entrances` checks
 * its entrance points against the entrances the site's buildings record.
 * Statamic registers it from this folder.
 */
#[Description('Check a walkways file for corridors no route reaches and connectors that join nothing')]
#[Signature('aether-campus-wayfinding:check-walkways
        {path? : The walkways file to check. Left out, the file routing.paths names.}
        {--entrances : Also report entrance points within 2 m of no entrance a building records, from the site\'s content.}')]
final class CheckWalkways extends Command
{
    /**
     * Check the file, print each problem, and fail when there is one.
     *
     * @param  WalkwaysCheck  $check  The check.
     * @param  EntranceRecords  $records  The buildings' recorded entrances, read only with `--entrances`.
     * @return int The exit code: 0 when the file has no problem, 1 otherwise.
     */
    public function handle(WalkwaysCheck $check, EntranceRecords $records): int
    {
        // The file named, or the one routing reads
        $path = $this->path();
        if ($path === null) {
            $this->error('Name a walkways file, or set routing.paths (AETHER_CAMPUS_WAYFINDING_ROUTING_PATHS).');

            return self::FAILURE;
        }

        // The file's own problems, then its entrances against the site's buildings when asked
        $problems = $check->problems($path);
        if ($this->option('entrances') === true) {
            $problems = [...$problems, ...$check->entranceProblems($path, $records->all())];
        }

        // Print each problem, then a summary
        foreach ($problems as $problem) {
            $this->line("- {$problem}");
        }
        if ($problems !== []) {
            $this->error(count($problems) === 1 ? "1 problem in {$path}." : count($problems)." problems in {$path}.");

            return self::FAILURE;
        }
        $this->info("No problems in {$path}.");

        return self::SUCCESS;
    }

    /**
     * The file to check: the argument as typed, or `routing.paths` read as
     * routing reads it, relative to the application when not absolute.
     */
    private function path(): ?string
    {
        $argument = $this->argument('path');
        if (is_string($argument) && trim($argument) !== '') {
            return trim($argument);
        }

        $configured = config('aether-campus-wayfinding.routing.paths');
        if (! is_string($configured) || trim($configured) === '') {
            return null;
        }
        $configured = trim($configured);

        return preg_match('#^([A-Za-z]:)?[\\\\/]#', $configured) === 1 ? $configured : base_path($configured);
    }
}
