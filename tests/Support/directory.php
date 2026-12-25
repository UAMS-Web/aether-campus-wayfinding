<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;

/*
 * Campus content for the place directory's tests: the integration tests of
 * its pages and tag, and the pages its browser tests open.
 */

/**
 * Seed the campus, with keywords, accessibility notes and a building with a
 * step-free entrance, and serve the fixture layout the pages render in.
 */
function seedDirectory(): void
{
    seedCampus();
    saveFacility('building-1', 'building', [
        'title' => 'Central Building',
        'map' => ['lat' => 10.0501, 'lng' => -20.0201],
        'entrances' => [
            ['id' => 'main-door', 'label' => 'Main door', 'is_main' => true, 'step_free' => 'no', 'map' => ['lat' => 10.0501, 'lng' => -20.0201]],
            ['id' => 'east-door', 'label' => 'East door', 'is_main' => false, 'step_free' => 'yes', 'map' => ['lat' => 10.05, 'lng' => -20.02], 'arrival_description' => 'The east door opens by itself.'],
        ],
    ]);
    saveFacility('poi-pharmacy', 'point_of_interest', [
        'title' => 'Pharmacy',
        'category' => 'services',
        'building' => 'building-1',
        'floor_label' => 'Level 1',
        'short_description' => 'Prescriptions <and> refills.',
        'search_keywords' => ['drugstore', 'medicine'],
        'accessibility_notes' => "Counter at seated height.\nHearing loop at the window.",
        'map' => ['lat' => 10.051, 'lng' => -20.021],
    ]);
    View::addLocation(__DIR__.'/../Fixtures/views');
}

/**
 * The titles a rendered directory lists, in order.
 *
 * @param  string  $html  The rendered page.
 * @return list<string> The titles.
 */
function directoryTitles(string $html): array
{
    preg_match_all('/data-campus-directory-place data-title="([^"]*)"/', $html, $matches);

    return array_map(html_entity_decode(...), $matches[1]);
}

/**
 * The text of a directory's status region.
 *
 * @param  string  $html  The rendered page.
 */
function directoryStatus(string $html): string
{
    preg_match('/data-campus-directory-status>([^<]*)</', $html, $match);

    return trim($match[1] ?? '');
}
