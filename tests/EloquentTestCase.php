<?php

namespace AltDesign\AltSitemap\Tests;

/**
 * A site that keeps its addon settings in the database, through statamic/eloquent-driver.
 */
abstract class EloquentTestCase extends TestCase
{
    protected function getPackageProviders($app)
    {
        return array_merge(parent::getPackageProviders($app), [
            \Statamic\Eloquent\ServiceProvider::class,
        ]);
    }

    protected function resolveApplicationConfiguration($app)
    {
        parent::resolveApplicationConfiguration($app);

        // The driver's own defaults (everything on files), as a site's published
        // config/statamic/eloquent-driver.php, with only addon settings in the database.
        $app['config']->set('statamic.eloquent-driver', require __DIR__.'/../vendor/statamic/eloquent-driver/config/eloquent-driver.php');
        $app['config']->set('statamic.eloquent-driver.addon_settings.driver', 'eloquent');
    }

    protected function setUp(): void
    {
        parent::setUp();

        (require __DIR__.'/../vendor/statamic/eloquent-driver/database/migrations/2025_07_07_100000_create_addon_settings_table.php')->up();

        // The driver only registers its commands once Statamic knows it as an installed addon,
        // which the addon test harness does not arrange.
        $this->app->make(\Illuminate\Contracts\Console\Kernel::class)
            ->registerCommand($this->app->make(\Statamic\Eloquent\Commands\ImportAddonSettings::class));
    }
}
