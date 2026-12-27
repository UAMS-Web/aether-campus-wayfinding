<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Places;

use Closure;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;
use UnexpectedValueException;

/**
 * The sources of places other packages register, which the place directory
 * lists beside the campus's own.
 *
 * The container holds one, so a package registers its source from its service
 * provider:
 *
 *     $this->callAfterResolving(PlaceSources::class, function (PlaceSources $sources): void {
 *         $sources->register('clinics', fn (): iterable => $this->app->make(ClinicPlaces::class)->all());
 *     });
 *
 * A source is called when the directory is read, at most once a request for
 * each site, and gives the places of `Site::current()`. A source that reads the
 * place directory itself fails, since that would call it again.
 */
final class PlaceSources
{
    /**
     * @var array<string, Closure(): iterable<mixed>>
     */
    private array $sources = [];

    /**
     * Whether the sources are being read.
     */
    private bool $reading = false;

    /**
     * Register a source of places. A second source of one name replaces the first.
     *
     * @param  string  $name  The source's name, which the log uses when it fails.
     * @param  Closure(): iterable<SuppliedPlace>  $source  Gives the current site's places.
     */
    public function register(string $name, Closure $source): void
    {
        $this->sources[$name] = $source;
    }

    /**
     * The places every source gives, in the order the sources were registered,
     * each identifier once.
     *
     * A source that fails gives none, and a place that cannot be listed is
     * left out; both are logged with the source's name.
     *
     * @param  Closure(string): bool  $taken  Whether a campus place has an identifier.
     * @return array<string, SuppliedPlace> The places by identifier.
     *
     * @throws LogicException When a source reads the places it is asked for.
     */
    public function read(Closure $taken): array
    {
        // Stop a source that reads the directory, which would call it without end
        if ($this->reading) {
            throw new LogicException('A source of places cannot read the place directory.');
        }

        $places = [];
        foreach ($this->sources as $name => $source) {
            // Read the whole source first, so one that fails partway gives nothing
            $this->reading = true;
            try {
                $given = self::all($source());
            } catch (Throwable $throwable) {
                Log::error('Campus wayfinding: a source of places failed, so its places are not listed.', ['source' => $name, 'exception' => $throwable]);

                continue;
            } finally {
                $this->reading = false;
            }

            foreach ($given as $place) {
                // Leave out a place with no readable name, no usable identifier, or one already taken
                $fault = match (true) {
                    preg_match('/^(?=.*[^.])[A-Za-z0-9._:-]+$/D', $place->id) !== 1 => 'its identifier cannot be part of an address',
                    trim($place->title) === '' => 'it has no name',
                    ! mb_check_encoding($place->title, 'UTF-8') => 'its name is not valid UTF-8',
                    $taken($place->id) => 'a campus place has its identifier',
                    isset($places[$place->id]) => 'another place has its identifier',
                    default => null,
                };
                if ($fault !== null) {
                    Log::warning('Campus wayfinding: a supplied place is not listed.', ['source' => $name, 'place' => $place->id, 'reason' => $fault]);

                    continue;
                }

                $places[$place->id] = $place;
            }
        }

        return $places;
    }

    /**
     * Every place of a source.
     *
     * @param  iterable<mixed>  $given  What the source gave.
     * @return list<SuppliedPlace> The places.
     *
     * @throws UnexpectedValueException When it gave something that is not a place.
     */
    private static function all(iterable $given): array
    {
        $places = [];
        foreach ($given as $place) {
            if (! $place instanceof SuppliedPlace) {
                throw new UnexpectedValueException('The source gave '.get_debug_type($place).' instead of '.SuppliedPlace::class.'.');
            }
            $places[] = $place;
        }

        return $places;
    }
}
