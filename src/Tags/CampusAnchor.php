<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Tags;

use Statamic\Fields\Value;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorDirectory;
use UAMSWeb\Aether\CampusWayfinding\Directory\DirectoryPage;

/**
 * The `{{ campus_anchor }}` tag: where a QR code start point says the person
 * is, with links to the floor plan and the directory entry for the place; or,
 * for a code not in use, a plain notice with a link to the directory.
 *
 * Parameters: `code`, the code from the page's address.
 */
final class CampusAnchor extends Tags
{
    /**
     * The handle templates call the tag by.
     *
     * @var string
     */
    protected static $handle = 'campus_anchor';

    /**
     * Render where the code says the person is.
     *
     * @return string The HTML.
     */
    public function index(): string
    {
        // Find the anchor in use with the code, if any
        $code = $this->params->get('code');
        $code = $code instanceof Value ? $code->value() : $code;

        $anchor = is_string($code) ? app(AnchorDirectory::class)->find($code) : null;

        return view()->file(__DIR__.'/../../resources/views/anchor.blade.php', [
            'anchor' => $anchor,
            'placeUrl' => $anchor === null ? null : DirectoryPage::url($anchor->place->id),
            'directoryUrl' => DirectoryPage::url(),
            'stylesheet' => CampusMap::asset('campus-map.css'),
        ])->render();
    }
}
