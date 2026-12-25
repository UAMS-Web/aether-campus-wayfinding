<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Listeners;

use Statamic\Events\EntrySaving;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorDirectory;

/**
 * Give a QR code start point its code when it is first saved.
 */
final class AssignAnchorCode
{
    /**
     * Handle an entry being saved.
     *
     * @param  EntrySaving  $event  The entry being saved.
     */
    public function handle(EntrySaving $event): void
    {
        AnchorDirectory::assignCode($event);
    }
}
