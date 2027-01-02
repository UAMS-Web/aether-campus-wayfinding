<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Directory;

use Illuminate\Support\Str;
use UAMSWeb\Aether\CampusWayfinding\Places\Place;

/**
 * What a person asked the place directory for: words to find in a place's
 * name, its other names and search keywords, or the words another package
 * supplies for it, and a category. Every word must be found, in any order,
 * ignoring case and accents, so "pharm main" finds "Main Pharmacy".
 */
final readonly class DirectorySearch
{
    /**
     * The longest search text kept, in characters; the rest is ignored.
     */
    public const int MAX_LENGTH = 200;

    /**
     * @param  string  $text  The words to find, as typed.
     * @param  string  $category  The category slug to keep, or empty for every category.
     */
    public function __construct(
        public string $text = '',
        public string $category = '',
    ) {}

    /**
     * The search a request's `q` and `category` query parameters ask for.
     *
     * @param  mixed  $text  The `q` parameter.
     * @param  mixed  $category  The `category` parameter.
     */
    public static function fromQuery(mixed $text, mixed $category): self
    {
        // Keep text alone, trimmed and cut to length; a list or nothing asks for nothing
        $text = is_string($text) ? mb_substr(trim($text), 0, self::MAX_LENGTH) : '';
        $category = is_string($category) ? trim($category) : '';

        return new self($text, $category);
    }

    /**
     * Whether the search narrows the list at all.
     */
    public function active(): bool
    {
        return $this->text !== '' || $this->category !== '';
    }

    /**
     * The places the search finds: those whose name alone holds every word,
     * then those that need another name or a keyword, then those that need a
     * supplied word, such as a service, each in the order given.
     *
     * @param  list<Place>  $places  The places to search.
     * @return list<Place> The places found.
     */
    public function filter(array $places): array
    {
        // Split the text into the words every match must hold
        $words = preg_split('/\s+/u', self::normal($this->text), -1, PREG_SPLIT_NO_EMPTY);
        $words = is_array($words) ? $words : [];

        $named = [];
        $others = [];
        $supplied = [];
        foreach ($places as $place) {
            // Keep the chosen category only
            if ($this->category !== '' && $place->categorySlug !== $this->category) {
                continue;
            }

            // Keep a place whose name holds every word, or does with its keywords, or with its supplied words too
            $own = $place->title.' '.implode(' ', $place->keywords);
            if (self::holds($place->title, $words)) {
                $named[] = $place;
            } elseif (self::holds($own, $words)) {
                $others[] = $place;
            } elseif (self::holds($own.' '.implode(' ', $place->suppliedKeywords), $words)) {
                $supplied[] = $place;
            }
        }

        return [...$named, ...$others, ...$supplied];
    }

    /**
     * Whether text holds every word.
     *
     * @param  string  $text  The text.
     * @param  array<string>  $words  The words, in the form searching compares.
     */
    private static function holds(string $text, array $words): bool
    {
        $text = self::normal($text);

        return array_all($words, static fn (string $word): bool => str_contains($text, $word));
    }

    /**
     * The categories the places fall in, for the filter: slug to title, by
     * title.
     *
     * @param  list<Place>  $places  The places.
     * @return array<string, string> The categories.
     */
    public static function categories(array $places): array
    {
        // Collect each category once, under its title, or its slug when it has none
        $categories = [];
        foreach ($places as $place) {
            if ($place->categorySlug !== null) {
                $categories[$place->categorySlug] = $place->category ?? $place->categorySlug;
            }
        }

        // Order them by title as a person reads it
        uasort($categories, strnatcasecmp(...));

        return $categories;
    }

    /**
     * Text in the one form searching compares: lower case, without accents.
     *
     * @param  string  $text  The text.
     */
    private static function normal(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }
}
