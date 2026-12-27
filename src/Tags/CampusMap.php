<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Tags;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Statamic\Facades\Site;
use Statamic\Fields\Value;
use Statamic\Query\Builder;
use Statamic\Query\EloquentQueryBuilder;
use Statamic\Query\OrderedQueryBuilder;
use Statamic\Query\StatusQueryBuilder;
use Statamic\Sites\Site as SiteObject;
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
 * `|`-separated string), `start_building` (a building entry or its id),
 * `default_view` (`map` or `list`) and `from` (a place's entry id, chosen as
 * the walking route's start).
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
        // Read the places and the map's starting point: the block lists the points of interest and the places other packages supply; the directory also holds the facilities
        $directory = app(PlaceDirectory::class);
        $places = $directory->places(self::slugs($this->params->get('categories')), [PlaceDirectory::BLUEPRINT, PlaceDirectory::SUPPLIED]);
        $center = $directory->buildingPoint(self::id($this->params->get('start_building')));

        // Read the map style; without one the block is the list alone
        $style = config('aether-campus-wayfinding.map.style_url');
        $style = is_string($style) && trim($style) !== '' ? trim($style) : null;

        // Read the heading and the view the block opens in
        $heading = self::text($this->params->get('heading')) ?? self::DEFAULT_HEADING;
        $view = self::text($this->params->get('default_view')) === 'list' ? 'list' : 'map';

        // Offer routes between every place in the directory when the site has walkways
        $routeUrl = self::routeUrl();
        $loads = $style !== null || $routeUrl !== null;

        // Choose the route's start by the id it is listed under, which a building another package supplies keeps
        $from = self::text($this->params->get('from'));
        $from = $from === null || $routeUrl === null ? $from : ($directory->find($from)['place']->id ?? $from);

        return view()->file(self::view(), [
            'id' => 'campus-map-'.(++self::$rendered),
            'heading' => $heading,
            'places' => $places,
            'styleUrl' => $style,
            'center' => $center,
            'defaultView' => $view,
            'routeUrl' => $routeUrl,
            'routePlaces' => $routeUrl === null ? [] : $directory->places(),
            'from' => $from,
            'directoryUrl' => self::text(config('aether-campus-wayfinding.routing.directory_url')),
            'script' => $loads ? self::asset('campus-map.js') : null,
            'stylesheet' => $loads ? self::asset('campus-map.css') : null,
        ])->render();
    }

    /**
     * The route endpoint's URL, relative to the site, or null when the site has
     * no walkways for it to route over.
     */
    public static function routeUrl(): ?string
    {
        $name = 'statamic.aether-campus-wayfinding.route';
        if (self::text(config('aether-campus-wayfinding.routing.paths')) === null || ! Route::has($name)) {
            return null;
        }

        // On a multisite host, name the page's site: the endpoint's address carries no site prefix
        $current = Site::current();

        return route($name, Site::hasMultiple() && $current instanceof SiteObject ? ['site' => $current->handle()] : [], false);
    }

    /**
     * The published URL of a front-end file, versioned by its built contents so a
     * browser fetches it again after an update.
     *
     * @param  string  $file  The file's name in `resources/dist/frontend`.
     */
    public static function asset(string $file): string
    {
        // Version the URL by the built file, when it is there to read
        $built = __DIR__.'/../../resources/dist/frontend/'.$file;
        $hash = is_file($built) ? hash_file('xxh3', $built) : false;
        $url = asset('vendor/aether-campus-wayfinding/frontend/'.$file);

        return is_string($hash) ? $url.'?v='.substr($hash, 0, 12) : $url;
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
        // Split a string of slugs; otherwise read the terms or slugs the value holds
        $value = $value instanceof Value ? $value->value() : $value;
        $items = is_string($value) ? explode('|', $value) : self::items($value);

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
        // Take the first entry or id the value holds
        $value = self::items($value)[0] ?? null;

        // Read an entry's id, or the id itself
        $id = is_object($value) && method_exists($value, 'id') ? $value->id() : $value;

        return self::text($id);
    }

    /**
     * The items a parameter holds, whatever shape a template passes it in.
     *
     * A page builder set's `terms` and `entries` fields reach the tag augmented:
     * as a query builder (always for several terms, and for entries when
     * `statamic.system.always_augment_to_query` is on), a collection, or a
     * single term or entry.
     *
     * @param  mixed  $value  A field value, query builder, collection, list, or single item.
     * @return list<mixed> The items, in order.
     */
    private static function items(mixed $value): array
    {
        // Unwrap a field value, run a query, and open a collection
        $value = $value instanceof Value ? $value->value() : $value;
        if ($value instanceof Builder || $value instanceof OrderedQueryBuilder || $value instanceof StatusQueryBuilder || $value instanceof EloquentQueryBuilder) {
            $value = $value->get();
        }
        if ($value instanceof Collection) {
            $value = $value->all();
        }

        // Read a list as it is, nothing as no items, and anything else as one item
        if (is_array($value)) {
            return array_values($value);
        }

        return $value === null ? [] : [$value];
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
