<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Tags;

use Statamic\Fields\Value;
use Statamic\Statamic;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\CampusWayfinding\Places\PlaceDirectory;

/**
 * The `{{ campus_map }}` tag: the campus map block's list of places, with the
 * map as an enhancement over it.
 *
 * The list is always rendered, in the order the map's markers follow, so a page
 * without JavaScript, or without a configured map style, still shows every
 * place. The map, its controls and its script are rendered only when the host
 * sets `aether-campus-wayfinding.map.style_url`.
 *
 * Parameters: `heading`, `categories` (category slugs, as a list, terms or a
 * `|`-separated string), `start_building` (a building entry or its id) and
 * `default_view` (`map` or `list`).
 */
final class CampusMap extends Tags
{
    /**
     * The handle templates call the tag by.
     *
     * @var string
     */
    protected static $handle = 'campus_map';

    /**
     * The heading used when the block gives none.
     */
    public const string DEFAULT_HEADING = 'Campus map';

    /**
     * How many maps this request has rendered, so each gets its own ids.
     */
    private static int $rendered = 0;

    /**
     * Render the block.
     *
     * @return string The block's HTML.
     */
    public function index(): string
    {
        // Read the places and the map's starting point
        $directory = new PlaceDirectory;
        $places = $directory->places(self::slugs($this->params->get('categories')));
        $center = $directory->buildingPoint(self::id($this->params->get('start_building')));

        // Read the map style; without one the block is the list alone
        $style = config('aether-campus-wayfinding.map.style_url');
        $style = is_string($style) && trim($style) !== '' ? trim($style) : null;

        // Read the heading and the view the block opens in
        $heading = self::text($this->params->get('heading')) ?? self::DEFAULT_HEADING;
        $view = self::text($this->params->get('default_view')) === 'list' ? 'list' : 'map';

        return view()->file(self::view(), [
            'id' => 'campus-map-'.(++self::$rendered),
            'heading' => $heading,
            'places' => $places,
            'styleUrl' => $style,
            'center' => $center,
            'defaultView' => $view,
            'script' => $style === null ? null : Statamic::vendorPackageAssetUrl('aether-campus-wayfinding', 'campus-map.js', 'frontend'),
            'stylesheet' => $style === null ? null : Statamic::vendorPackageAssetUrl('aether-campus-wayfinding', 'campus-map.css', 'frontend'),
        ])->render();
    }

    /**
     * The path of the Blade view the tag renders.
     */
    public static function view(): string
    {
        return __DIR__.'/../../resources/views/campus-map.blade.php';
    }

    /**
     * Read category slugs from whatever a template passes.
     *
     * @param  mixed  $value  A list or collection of slugs or terms, or a `|`-separated string.
     * @return list<string> The slugs, without blanks or repeats.
     */
    public static function slugs(mixed $value): array
    {
        // Unwrap a field value and turn a collection into its items
        $value = $value instanceof Value ? $value->value() : $value;
        if (is_object($value) && method_exists($value, 'all')) {
            $value = $value->all();
        }

        // Split a string; read a single term or slug as a list of one
        $items = is_string($value) ? explode('|', $value) : (is_array($value) ? $value : [$value]);

        // Keep each item's slug
        $slugs = [];
        foreach ($items as $item) {
            $slug = is_object($item) && method_exists($item, 'slug') ? $item->slug() : $item;
            $slug = self::text($slug);
            if ($slug !== null && ! in_array($slug, $slugs, true)) {
                $slugs[] = $slug;
            }
        }

        return $slugs;
    }

    /**
     * Read an entry id from whatever a template passes.
     *
     * @param  mixed  $value  An entry, its id, or a list or collection holding one.
     * @return ?string The id, or null when none is given.
     */
    public static function id(mixed $value): ?string
    {
        // Unwrap a field value and take the first of a list or collection
        $value = $value instanceof Value ? $value->value() : $value;
        if (is_object($value) && method_exists($value, 'first')) {
            $value = $value->first();
        } elseif (is_array($value)) {
            $value = $value[0] ?? null;
        }

        // Read an entry's id, or the id itself
        $id = is_object($value) && method_exists($value, 'id') ? $value->id() : $value;

        return self::text($id);
    }

    /**
     * Narrow a value to text that is not blank.
     *
     * @param  mixed  $value  The value to read.
     */
    private static function text(mixed $value): ?string
    {
        // Read a field value or anything that prints as text, then keep it if it is not blank
        $value = $value instanceof Value ? $value->value() : $value;
        $value = is_object($value) && method_exists($value, '__toString') ? (string) $value : $value;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
