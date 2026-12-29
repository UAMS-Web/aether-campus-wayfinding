<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\FloorPlans;

use Statamic\Assets\AssetContainer as ContainerObject;
use Statamic\Facades\AssetContainer;

/**
 * The asset container the add-on owns for floor plan files, and the disk it
 * keeps them on.
 *
 * Statamic knows a container only as a file in the host's `content/assets/`,
 * so the add-on writes that file itself: `ensure()` runs after every
 * `statamic:install`, which a Statamic host runs from Composer's
 * `post-autoload-dump`, and creates the container once. The disk is the
 * add-on's own, added to the host's `filesystems.disks` unless the host
 * defines one of that name. A host that names another container in
 * `aether-campus-wayfinding.floor_plans.container` keeps it, and the add-on
 * creates nothing.
 */
final class FloorPlanContainer
{
    /**
     * The handle of the add-on's container, and the config's default.
     */
    public const string HANDLE = 'floor_plans';

    /**
     * The name of the add-on's disk in `filesystems.disks`.
     */
    public const string DISK = 'aether-campus-wayfinding-floor-plans';

    /**
     * The extension of a floor plan file.
     */
    public const string EXTENSION = 'geojson';

    /**
     * The disk's configuration: a public local disk under `storage/app/public`,
     * served at `/storage/floor-plans` once the host has run `php artisan storage:link`.
     *
     * @return array{driver: string, root: string, url: string, visibility: string, throw: bool} The disk.
     */
    public static function disk(): array
    {
        return [
            'driver' => 'local',
            'root' => storage_path('app/public/floor-plans'),
            'url' => '/storage/floor-plans',
            'visibility' => 'public',
            'throw' => false,
        ];
    }

    /**
     * Add the add-on's disk to the host's filesystems, unless the host defines one of that name.
     */
    public static function registerDisk(): void
    {
        if (config('filesystems.disks.'.self::DISK) === null) {
            config()->set('filesystems.disks.'.self::DISK, self::disk());
        }
    }

    /**
     * Let the Control Panel upload `.geojson` files, which Statamic refuses
     * unless the site lists the extension. The setting covers every container.
     */
    public static function allowUploads(): void
    {
        $allowed = config('statamic.assets.additional_uploadable_extensions');
        $allowed = is_array($allowed) ? $allowed : [];
        if (! in_array(self::EXTENSION, $allowed, true)) {
            config()->set('statamic.assets.additional_uploadable_extensions', [...$allowed, self::EXTENSION]);
        }
    }

    /**
     * Create the add-on's container on its disk, once.
     *
     * Nothing is created when the config names another container, or when a
     * container with the add-on's handle already exists, whatever its disk.
     *
     * @return ?ContainerObject The container created, or null when none was.
     */
    public static function ensure(): ?ContainerObject
    {
        // Leave a host that names its own container, and one that already has the add-on's
        $configured = config('aether-campus-wayfinding.floor_plans.container');
        if (! is_string($configured) || trim($configured) !== self::HANDLE || AssetContainer::findByHandle(self::HANDLE) !== null) {
            return null;
        }

        // Write the container's file to the host's content
        $container = AssetContainer::make(self::HANDLE);
        if (! $container instanceof ContainerObject) {
            return null;
        }
        $container->disk(self::DISK);
        $container->title('Floor plans');
        $container->save();

        return $container;
    }
}
