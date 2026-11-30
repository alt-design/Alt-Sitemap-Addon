<?php

namespace AltDesign\AltSitemap\Tests;

use AltDesign\AltSitemap\Helpers\Data;
use AltDesign\AltSitemap\ServiceProvider;
use Statamic\Testing\AddonTestCase;

abstract class TestCase extends AddonTestCase
{
    protected string $addonServiceProvider = ServiceProvider::class;

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        // The addon checks the Statamic version as it boots, which happens before
        // AddonTestCase gets a chance to mock it out.
        \Facades\Statamic\Version::shouldReceive('get')->andReturn(
            ltrim(\Composer\InstalledVersions::getPrettyVersion('statamic/cms'), 'v')
        );

        // The settings helper reads content/alt-sitemap/settings.yaml from the standard disk.
        $app['config']->set('filesystems.disks.local.root', __DIR__.'/__fixtures__/storage');
        $app->bind('filesystems.paths.standard', fn () => __DIR__.'/__fixtures__/storage');
    }

    /**
     * The old settings file, content/alt-sitemap/settings.yaml, which Statamic 4 and 5 still
     * use and Statamic 6 falls back to until a site has addon settings.
     */
    protected function writeSettings(array $settings): void
    {
        if (! is_dir(dirname($this->legacySettingsPath()))) {
            mkdir(dirname($this->legacySettingsPath()), 0777, true);
        }

        file_put_contents($this->legacySettingsPath(), \Statamic\Facades\YAML::dump($settings));

        $this->app->forgetInstance(Data::BINDING);
    }

    protected function legacySettingsPath(): string
    {
        return __DIR__.'/__fixtures__/storage/content/alt-sitemap/settings.yaml';
    }

    /**
     * Statamic 6 addon settings on the file driver: resources/addons/alt-sitemap.yaml.
     */
    protected function writeAddonSettings(array $settings): void
    {
        if (! is_dir(dirname($this->addonSettingsPath()))) {
            mkdir(dirname($this->addonSettingsPath()), 0777, true);
        }

        file_put_contents($this->addonSettingsPath(), \Statamic\Facades\YAML::dump($settings));

        $this->app->forgetInstance(Data::BINDING);
    }

    protected function addonSettingsPath(): string
    {
        return resource_path('addons/alt-sitemap.yaml');
    }

    protected function tearDown(): void
    {
        foreach ([$this->legacySettingsPath(), $this->addonSettingsPath()] as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }

        parent::tearDown();
    }
}
