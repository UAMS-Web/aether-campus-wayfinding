<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Routing;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use UAMSWeb\Aether\Campus\Services\BuildingEntranceService;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;

/**
 * The entrances the site's buildings record with a map point, as a route
 * matches a walkways file's entrance points to them.
 */
final readonly class EntranceRecords
{
    /**
     * @param  PlaceDirectory  $places  The directory the buildings are read from.
     * @param  BuildingEntranceService  $entrances  The entrances `aether-campus` keeps on each building.
     */
    public function __construct(
        private PlaceDirectory $places,
        private BuildingEntranceService $entrances,
    ) {}

    /**
     * Every building's recorded entrances that have a map point, in the
     * directory's order of buildings.
     *
     * @return list<array{building: string, label: string, lat: float, lng: float}> The entrances.
     */
    public function all(): array
    {
        $records = [];
        foreach ($this->places->places([], [RoutePlanner::BUILDING]) as $building) {
            // Read the building's entrances as routing reads them, from its origin when a localization has none
            $entry = Entries::find(PlaceDirectory::onThisSite($building->id));
            if (! $entry instanceof Entry) {
                continue;
            }
            // Name the campus entry an editor would correct, not a name another package lists it under
            $title = $entry->value('title');
            $title = is_string($title) && trim($title) !== '' ? trim($title) : $building->title;
            foreach ($this->entrances->resolveEntrances(PlaceDirectory::entrancesSource($entry)) ?? [] as $entrance) {
                // An entrance with no map point matches nothing
                if ($entrance['map'] !== null) {
                    $records[] = ['building' => $title, 'label' => $entrance['label'], 'lat' => $entrance['map']['lat'], 'lng' => $entrance['map']['lng']];
                }
            }
        }

        return $records;
    }
}
