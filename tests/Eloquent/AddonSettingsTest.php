<?php

use AltDesign\AltSitemap\Helpers\Data;
use Statamic\Eloquent\AddonSettings\AddonSettingsModel;
use Statamic\Facades\User;

function saveToDatabaseThroughControlPanel(array $values)
{
    return test()
        ->actingAs(User::make()->id('sitemap-tester')->email('sitemap@example.com')->makeSuper())
        ->post(cp_route('alt-sitemap.update'), $values);
}

it('stores addon settings in the database on this site', function () {
    expect(app(\Statamic\Contracts\Addons\SettingsRepository::class))
        ->toBeInstanceOf(\Statamic\Eloquent\AddonSettings\AddonSettingsRepository::class);
});

it('reads the settings from the database', function () {
    AddonSettingsModel::create(['addon' => 'alt-design/alt-sitemap', 'settings' => ['split_collections' => ['news']]]);

    expect((new Data('settings'))->get('split_collections'))->toBe(['news']);
});

it('falls back to the old content file while the database has no row', function () {
    $this->writeSettings(['split_collections' => ['pages']]);

    expect((new Data('settings'))->get('split_collections'))->toBe(['pages']);
});

it('saves from the control panel into the database, not to disk', function () {
    $this->writeSettings(['split_sitemap' => false]);

    saveToDatabaseThroughControlPanel([
        'split_sitemap' => true,
        'split_collections' => ['news'],
        'default_collection_priorities' => [['id' => 'abc', 'type' => 'collection_priority', 'enabled' => true, 'collection' => ['news'], 'priority' => 0.8]],
    ])->assertOk();

    $row = AddonSettingsModel::find('alt-design/alt-sitemap')->settings;

    expect($row['split_sitemap'])->toBeTrue()
        ->and($row['split_collections'])->toBe(['news'])
        ->and(file_exists($this->addonSettingsPath()))->toBeFalse();

    $this->get('/sitemap.xml')
        ->assertSee('<sitemapindex', false)
        ->assertSee('http://localhost/sitemap-news.xml', false)
        ->assertSee('http://localhost/sitemap-other.xml', false);

    $this->get('/sitemap-news.xml')->assertSee('<priority>0.8</priority>', false);
});

it('serves one sitemap again once split is switched off, whatever the old file says', function () {
    $this->writeSettings(['split_sitemap' => true, 'exclude_collections_from_sitemap' => ['news']]);

    // The driver drops false and empty values as it saves, so nothing of this reaches the row.
    saveToDatabaseThroughControlPanel(['split_sitemap' => false])->assertOk();

    expect(AddonSettingsModel::find('alt-design/alt-sitemap'))->not->toBeNull();

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertSee('<urlset', false)
        ->assertSee('http://localhost/news/hello', false);
});

it('takes the committed resources/addons file into the database with the driver\'s import command', function () {
    $this->writeAddonSettings(['split_sitemap' => true, 'split_collections' => ['news']]);

    $this->artisan('statamic:eloquent:import-addon-settings')->assertExitCode(0);
    unlink($this->addonSettingsPath());

    // The command reads through the file repository and leaves it bound, which only matters
    // here because the test carries on in the same process. Put the site's own back.
    \Statamic\Statamic::repository(
        \Statamic\Contracts\Addons\SettingsRepository::class,
        \Statamic\Eloquent\AddonSettings\AddonSettingsRepository::class
    );
    app()->forgetInstance(Data::BINDING);

    expect((new Data('settings'))->get('split_collections'))->toBe(['news']);

    $this->get('/sitemap.xml')->assertSee('http://localhost/sitemap-other.xml', false);
});
