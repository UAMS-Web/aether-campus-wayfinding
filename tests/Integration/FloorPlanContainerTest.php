<?php

declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Statamic\Assets\AssetContainer as AssetContainerObject;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Stache;
use Statamic\Rules\AllowedFile;
use Statamic\Stache\Stores\Store;
use Statamic\Statamic;
use UAMSWeb\Aether\CampusWayfinding\FloorPlans\FloorPlanContainer;

/**
 * The disk of the container with the add-on's handle, or null when there is none.
 */
function floorPlanContainerDisk(): ?string
{
    $container = AssetContainer::findByHandle(FloorPlanContainer::HANDLE);

    $disk = $container instanceof AssetContainerObject ? $container->diskHandle() : null;

    return is_string($disk) ? $disk : null;
}

/**
 * Point the Stache's asset container store at a directory of this test's own,
 * so parallel workers never share the container files written.
 */
beforeEach(function (): void {
    $directory = sys_get_temp_dir().'/aether-floor-plan-containers-'.uniqid('', true);
    File::ensureDirectoryExists($directory);
    $store = Stache::store('asset-containers');
    if (! $store instanceof Store) {
        throw new LogicException('Statamic has no asset container store.');
    }
    $store->directory($directory);
    $this->containers = $directory;
});

afterEach(function (): void {
    File::deleteDirectory($this->containers);
});

it("adds the add-on's disk to the host's filesystems", function (): void {
    // Expect the disk the provider added at registration, under the public storage path
    expect(config('filesystems.disks.'.FloorPlanContainer::DISK))->toBe(FloorPlanContainer::disk())
        ->and(FloorPlanContainer::disk()['root'])->toBe(storage_path('app/public/floor-plans'));
});

it('leaves a host disk of the same name as it is', function (): void {
    // A host disk of the add-on's name, then the registration again
    $hostDisk = ['driver' => 'local', 'root' => '/srv/plans'];
    config()->set('filesystems.disks.'.FloorPlanContainer::DISK, $hostDisk);

    FloorPlanContainer::registerDisk();

    expect(config('filesystems.disks.'.FloorPlanContainer::DISK))->toBe($hostDisk);
});

it("creates the add-on's container on its disk once", function (): void {
    // The first call creates and writes the container; the second finds it and creates nothing
    $created = FloorPlanContainer::ensure();
    $again = FloorPlanContainer::ensure();

    $found = AssetContainer::findByHandle(FloorPlanContainer::HANDLE);
    expect($created)->toBeInstanceOf(AssetContainerObject::class)
        ->and($again)->toBeNull()
        ->and($found)->toBeInstanceOf(AssetContainerObject::class)
        ->and(floorPlanContainerDisk())->toBe(FloorPlanContainer::DISK)
        ->and($found instanceof AssetContainerObject ? $found->title() : null)->toBe('Floor plans')
        ->and(File::exists($this->containers.'/'.FloorPlanContainer::HANDLE.'.yaml'))->toBeTrue();
});

it("keeps a container of the add-on's handle that the host made, whatever its disk", function (): void {
    // A host container of the add-on's handle on a disk of its own
    $container = AssetContainer::make(FloorPlanContainer::HANDLE);
    if (! $container instanceof AssetContainerObject) {
        throw new LogicException('Statamic made an asset container of another class.');
    }
    $container->disk('local');
    $container->save();

    expect(FloorPlanContainer::ensure())->toBeNull()
        ->and(floorPlanContainerDisk())->toBe('local');
});

it('creates nothing when the host names another container', function (?string $configured): void {
    // The host's own container named, or none
    config()->set('aether-campus-wayfinding.floor_plans.container', $configured);

    expect(FloorPlanContainer::ensure())->toBeNull()
        ->and(AssetContainer::findByHandle(FloorPlanContainer::HANDLE))->toBeNull();
})->with([
    'another container' => ['site_files'],
    'an empty value' => [''],
    'none' => [null],
]);

it("names the add-on's container by default", function (): void {
    expect(config('aether-campus-wayfinding.floor_plans.container'))->toBe(FloorPlanContainer::HANDLE);
});

it('creates the container after statamic:install', function (): void {
    // Run the callbacks statamic:install runs, with a command that records what it prints and runs no other command
    $command = new class extends Command
    {
        /** @var list<string> */
        public array $printed = [];

        /**
         * Run nothing: another add-on's callback may call `vendor:publish`.
         *
         * @param  mixed  $command  The command named.
         * @param  array<array-key, mixed>  $arguments  Its arguments.
         */
        #[Override]
        public function call($command, array $arguments = []): int
        {
            return 0;
        }

        #[Override]
        public function info($string, $verbosity = null): void
        {
            $this->printed[] = (string) $string;
        }
    };

    Statamic::runAfterInstalledCallbacks($command);

    expect(floorPlanContainerDisk())->toBe(FloorPlanContainer::DISK)
        ->and($command->printed)->toBe(['Created the floor_plans asset container for floor plans.']);
});

it('lets the Control Panel upload a .geojson file, which Statamic refuses by default', function (): void {
    // Statamic's own list, without what the add-on added at boot, as the control
    $passes = static fn (): bool => Validator::make(['file' => UploadedFile::fake()->create('level-1.geojson')], ['file' => [new AllowedFile]])->passes();
    $added = config('statamic.assets.additional_uploadable_extensions');
    config()->set('statamic.assets.additional_uploadable_extensions', []);
    $refused = ! $passes();
    config()->set('statamic.assets.additional_uploadable_extensions', $added);

    expect($refused)->toBeTrue()
        ->and($passes())->toBeTrue();
});

it('keeps the upload extensions the host lists, and adds its own once', function (): void {
    config()->set('statamic.assets.additional_uploadable_extensions', ['kml']);

    FloorPlanContainer::allowUploads();
    FloorPlanContainer::allowUploads();

    expect(config('statamic.assets.additional_uploadable_extensions'))->toBe(['kml', 'geojson']);
});
