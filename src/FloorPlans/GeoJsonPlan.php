<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\FloorPlans;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use League\Flysystem\FilesystemException;
use Statamic\Assets\Asset as AssetObject;
use Statamic\Facades\Asset;

/**
 * The validation rule on a floor plan's `plan` field: each chosen asset is a
 * `.geojson` file that `PlanDrawing` can draw.
 *
 * The extension is read from the file name, because a GeoJSON file's contents
 * are guessed as plain JSON or text, which Statamic's `mimes` rule would
 * accept from any JSON file. The contents are then read and drawn, so a plan
 * that cannot be shown is refused when it is saved rather than when a visitor
 * opens the floor.
 */
final class GeoJsonPlan implements ValidationRule
{
    /**
     * Check every asset the field holds.
     *
     * @param  string  $attribute  The field.
     * @param  mixed  $value  The asset ids, as a list or one id.
     * @param  Closure(string): mixed  $fail  Records a failure.
     */
    #[\Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        foreach (is_array($value) ? $value : [$value] as $id) {
            // Leave an empty field to the field's own rules
            if ($id === null || $id === '') {
                continue;
            }

            // Find the asset and refuse anything that is not a .geojson file
            $asset = is_string($id) ? Asset::find($id) : null;
            if (! $asset instanceof AssetObject) {
                $fail('The floor plan file cannot be found.');

                return;
            }
            if (strtolower((string) $asset->extension()) !== FloorPlanContainer::EXTENSION) {
                $fail('The floor plan must be a .geojson file.');

                return;
            }

            // Draw the plan, and report what in it cannot be drawn
            try {
                PlanDrawing::fromGeoJson(self::contents($asset));
            } catch (InvalidPlanData $invalidPlanData) {
                $fail('The floor plan cannot be drawn. '.$invalidPlanData->getMessage());

                return;
            }
        }
    }

    /**
     * The text of an asset's file, refusing one too large to read.
     *
     * @param  AssetObject  $asset  The asset.
     *
     * @throws InvalidPlanData When the file is too large or cannot be read.
     */
    public static function contents(AssetObject $asset): string
    {
        // Name the file in what is reported
        $path = $asset->path();
        $name = is_string($path) ? $path : 'of this floor';

        // Read the size first, so a large file is not loaded to be refused
        try {
            $size = $asset->meta('size');
            if (is_int($size) && $size > PlanDrawing::MAX_BYTES) {
                throw new InvalidPlanData("The plan file {$name} is larger than ".PlanDrawing::MAX_BYTES.' bytes.');
            }
            $contents = $asset->contents();
        } catch (FilesystemException $filesystemException) {
            throw new InvalidPlanData("The plan file {$name} cannot be read: {$filesystemException->getMessage()}", 0, $filesystemException);
        }

        // A disk set not to throw answers a failed read with null
        if (! is_string($contents)) {
            throw new InvalidPlanData("The plan file {$name} cannot be read.");
        }

        return $contents;
    }
}
