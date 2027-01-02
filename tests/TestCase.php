<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Tests;

use Illuminate\Foundation\Application;
use Statamic\Addons\Manifest;
use Statamic\Facades\Path;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use Statamic\Stache\Stores\Store;
use Statamic\Testing\AddonTestCase;
use UAMSWeb\Aether\Campus\ServiceProvider as CampusServiceProvider;
use UAMSWeb\Aether\CampusWayfinding\ServiceProvider;
use UAMSWeb\Aether\CampusWayfinding\Tests\Support\TemporaryPaths;
use UAMSWeb\Aether\PageBuilder\ServiceProvider as PageBuilderServiceProvider;
use UAMSWeb\Aether\Shared\ServiceProvider as SharedServiceProvider;

/**
 * Base class for the Integration suite: boots a minimal Statamic through
 * Orchestra Testbench with this add-on's provider registered.
 */
abstract class TestCase extends AddonTestCase
{
    /**
     * The add-on provider Statamic's test case registers before each test.
     *
     * @var string Class name of this add-on's service provider.
     */
    protected string $addonServiceProvider = ServiceProvider::class;

    /**
     * The directory a test using `PreventsSavingStacheItemsToDisk` points the
     * Stache at, which Statamic's test case sets and deletes after each test.
     *
     * @var string The directory.
     */
    protected string $fakeStacheDirectory = '';

    /**
     * The sites to set up before the add-on registers its routes, or null for
     * the default single site. A test file sets it in `beforeAll()` and clears
     * it in `afterAll()`.
     *
     * @var ?array<string, array<string, string>> The sites, by handle.
     */
    public static ?array $bootSites = null;

    /**
     * Give each parallel worker its own fake Stache directory.
     *
     * Statamic's test case points every worker's Stache at one directory,
     * `tests/__fixtures__/dev-null`, and deletes it after each test, so a worker
     * finishing a test removed a term file another worker was reading ("Failed
     * to open stream: No such file or directory" on a taxonomy term).
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // Leave a test that writes no Stache items, and a run in one process, as Statamic sets them
        $token = $_SERVER['TEST_TOKEN'] ?? null;
        if ($this->fakeStacheDirectory === '' || (! \is_string($token) && ! \is_int($token))) {
            return;
        }

        // Move every store into this worker's directory, which tearDown() then deletes
        $shared = $this->fakeStacheDirectory;
        $worker = $shared.'-'.$token;
        Stache::stores()->each(function (Store $store) use ($shared, $worker): void {
            $store->directory(str_replace($shared, $worker, Path::tidy($store->directory())));
        });
        $this->fakeStacheDirectory = $worker;
    }

    /**
     * Remove the temporary files and directories the test wrote, whether it passed or failed.
     */
    #[\Override]
    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            TemporaryPaths::removeAll();
        }
    }

    /**
     * Boot the page builder add-on ahead of this one, as a host does, so its block
     * registry is bound when this add-on registers the campus map block.
     *
     * This method also gives each parallel worker its own add-on manifest.
     * Testbench's workers share one application skeleton, and Testbench gives each
     * its own `services.php` and `packages.php` but not Statamic's `addons.php`.
     * On Windows two workers rewriting that file at once can fail with "Access is
     * denied" (UAMS-Web/aether-logo-list#89). Statamic reads `STATAMIC_ADDONS_CACHE`
     * when its provider registers, so it is set on every boot before that:
     * Testbench calls this method ahead of registering providers, while
     * `getEnvironmentSetUp()` runs after they have registered.
     *
     * @param  Application  $app  The application being configured.
     * @return array<int, class-string> The providers to register, in boot order.
     */
    #[\Override]
    protected function getPackageProviders($app)
    {
        // Point Statamic's add-on manifest at this worker's file, if any
        $manifest = self::addonsCachePath($_SERVER['TEST_TOKEN'] ?? null);
        if ($manifest !== null) {
            $_SERVER['STATAMIC_ADDONS_CACHE'] = $manifest;
        }

        // Put the add-ons this one reads directly before it: the shared fields, the campus collections and the page builder
        $providers = parent::getPackageProviders($app);
        $at = array_search($this->addonServiceProvider, $providers, true);
        array_splice($providers, $at === false ? \count($providers) : $at, 0, [
            SharedServiceProvider::class,
            CampusServiceProvider::class,
            PageBuilderServiceProvider::class,
        ]);

        return $providers;
    }

    /**
     * Give each parallel worker its own license-check cache, after Statamic's
     * test case sets the shared one.
     *
     * Every authenticated Control Panel page asks Statamic's license check, which
     * takes a file lock in the `outpost` cache store. Statamic's `AddonTestCase`
     * points that store at one directory for every worker, so on Windows a worker
     * opening the lock file while another holds it fails with "Permission denied",
     * failing whichever test was rendering a page (UAMS-Web/aether-multisite-forms#126). A directory per worker
     * keeps the lock and the cached response apart, and still keeps the response
     * between tests, so the check does not reach the network on every test.
     *
     * Statamic sets the store here rather than in `defineEnvironment()`, which runs
     * first, so the override must follow the parent call.
     *
     * @param  Application  $app  The application being configured.
     */
    #[\Override]
    protected function getEnvironmentSetUp($app): void
    {
        // Let Statamic's test case configure the environment first
        parent::getEnvironmentSetUp($app);

        // Point the license-check cache at this worker's directory, if any
        $path = self::outpostCachePath($_SERVER['TEST_TOKEN'] ?? null);
        if ($path !== null) {
            $app['config']->set('cache.stores.outpost.path', $path);
        }

        // List the add-ons this one reads beside it, so Statamic boots them as a host would
        $manifest = $app->make(Manifest::class);
        foreach ([SharedServiceProvider::class, CampusServiceProvider::class] as $provider) {
            $manifest->manifest = [...$manifest->manifest ?? [], ...self::addonManifestEntry($provider)];
        }
    }

    /**
     * The add-on manifest entry Statamic would write for an installed add-on,
     * read from the composer.json beside its provider's `src/` directory.
     *
     * @param  class-string  $provider  The add-on's service provider.
     * @return array<string, array<string, mixed>> The entry, keyed by package name.
     */
    private static function addonManifestEntry(string $provider): array
    {
        // Read the package's composer.json, one level above its provider
        $directory = \dirname((string) new \ReflectionClass($provider)->getFileName());
        $json = json_decode((string) file_get_contents($directory.'/../composer.json'), true, flags: JSON_THROW_ON_ERROR);
        if (! \is_array($json) || ! \is_string($json['name'] ?? null)) {
            throw new \RuntimeException("The composer.json beside {$provider} names no package.");
        }

        // Describe it the way Statamic's test case describes this add-on
        $namespace = substr($provider, 0, (int) strrpos($provider, '\\'));
        $extra = \is_array($json['extra'] ?? null) && \is_array($json['extra']['statamic'] ?? null) ? $json['extra']['statamic'] : [];

        return [$json['name'] => [
            'id' => $json['name'],
            'slug' => $extra['slug'] ?? null,
            'version' => 'dev-main',
            'namespace' => $namespace,
            'autoload' => 'src',
            'provider' => $provider,
        ]];
    }

    /**
     * The license-check cache directory for a parallel worker token, or null
     * outside a parallel run.
     *
     * @param  mixed  $token  The parallel worker token, or null outside a parallel run.
     * @return ?string The worker's cache directory, or null without a usable token.
     */
    public static function outpostCachePath(mixed $token): ?string
    {
        return is_string($token) || is_int($token) ? storage_path("framework/cache/outpost-data-{$token}") : null;
    }

    /**
     * The add-on manifest path for a parallel worker token, or null outside a
     * parallel run. It is relative to the application's base path, because
     * Statamic treats a Windows drive path as relative.
     *
     * @param  mixed  $token  The parallel worker token, or null outside a parallel run.
     * @return ?string The worker's manifest path, or null without a usable token.
     */
    public static function addonsCachePath(mixed $token): ?string
    {
        return is_string($token) || is_int($token) ? "bootstrap/cache/test_{$token}_addons.php" : null;
    }

    /**
     * Give the application an encryption key, which a Control Panel request
     * needs for its session, and register the REST and GraphQL routes.
     *
     * @param  Application  $app  The application being configured.
     */
    protected function defineEnvironment($app): void
    {
        // Put a file's sites in place while routes are still to be registered
        if (self::$bootSites !== null) {
            Site::setSites(self::$bootSites);
        }

        // Serve the campus collection under its current handle alone, so nothing here can lean on the old one
        $app['config']->set('aether-campus.legacy_handle_fallback', false);

        // Set an encryption key for the session
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));

        // Statamic registers the REST and GraphQL routes while booting, and only when
        // enabled, so they are enabled here; which resources they expose, and the Pro
        // edition they require, are read per request and left to each test.
        $app['config']->set('statamic.api.enabled', true);
        $app['config']->set('statamic.graphql.enabled', true);

        // Saving an entry or term updates Statamic's search indexes, which the local driver
        // writes to Testbench's storage, one directory every parallel worker shares: two
        // workers creating it at once failed a save with "mkdir(): File exists". The add-on
        // does not search, so the tests keep no index, the Control Panel's built-in `cp` included.
        foreach (['cp', ...array_keys((array) $app['config']->get('statamic.search.indexes', []))] as $index) {
            $app['config']->set("statamic.search.indexes.{$index}.driver", 'null');
        }
    }
}
