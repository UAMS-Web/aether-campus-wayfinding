<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use UAMSWeb\Aether\CampusWayfinding\Routing\WalkwaysCheck;

/**
 * `php artisan aether-campus-wayfinding:check-walkways [path]`: checks a
 * walkways file before it is uploaded. Statamic registers it from this folder.
 */
#[Description('Check a walkways file for corridors no route reaches and connectors that join nothing')]
#[Signature('aether-campus-wayfinding:check-walkways
        {path? : The walkways file to check. Left out, the file routing.paths names.}')]
final class CheckWalkways extends Command
{
    /**
     * Check the file, print each problem, and fail when there is one.
     *
     * @param  WalkwaysCheck  $check  The check.
     * @return int The exit code: 0 when the file has no problem, 1 otherwise.
     */
    public function handle(WalkwaysCheck $check): int
    {
        // The file named, or the one routing reads
        $path = $this->path();
        if ($path === null) {
            $this->error('Name a walkways file, or set routing.paths (AETHER_CAMPUS_WAYFINDING_ROUTING_PATHS).');

            return self::FAILURE;
        }

        // Print each problem, then a summary
        $problems = $check->problems($path);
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
