<?php

use AltDesign\AltSitemap\Helpers\Data;
use AltDesign\AltSitemap\UpdateScripts\CopySettingsToResources;
use Statamic\Facades\User;
use Statamic\Facades\YAML;

// Statamic 6 has addon settings; 4 and 5 do not, and carry on with the old content file.
function onStatamic6(): void
{
    if (! Data::addonSettingsSupported()) {
        test()->markTestSkipped('Statamic 6 and up only.');
    }
}

function saveThroughControlPanel(array $values)
{
    return test()
        ->actingAs(User::make()->id('sitemap-tester')->email('sitemap@example.com')->makeSuper())
        ->post(cp_route('alt-sitemap.update'), $values);
}

function newsPriority(float $priority): array
{
    return [['id' => 'abc', 'type' => 'collection_priority', 'enabled' => true, 'collection' => ['news'], 'priority' => $priority]];
}

it('reads the settings from resources/addons', function () {
    onStatamic6();

    $this->writeAddonSettings(['split_collections' => ['news']]);

    expect((new Data('settings'))->get('split_collections'))->toBe(['news']);
});

it('falls back to the old content file while the site has no addon settings', function () {
    $this->writeSettings(['split_collections' => ['pages']]);

    expect((new Data('settings'))->get('split_collections'))->toBe(['pages']);
});

it('has no settings at all on a fresh install', function () {
    expect((new Data('settings'))->all())->toBe([]);
});

it('copes with an old settings file that is empty', function () {
    $this->writeSettings([]);
    file_put_contents($this->legacySettingsPath(), '');

    expect((new Data('settings'))->all())->toBe([]);

    $this->get('/sitemap.xml')->assertOk();
});

it('prefers addon settings over the old content file', function () {
    onStatamic6();

    $this->writeSettings(['split_collections' => ['pages']]);
    $this->writeAddonSettings(['split_collections' => ['news']]);

    expect((new Data('settings'))->get('split_collections'))->toBe(['news']);
});

it('saves from the control panel into resources/addons and leaves the old file alone', function () {
    onStatamic6();

    $this->writeSettings(['split_sitemap' => false]);
    $before = file_get_contents($this->legacySettingsPath());

    saveThroughControlPanel([
        'split_sitemap' => true,
        'split_collections' => ['news'],
        'default_collection_priorities' => newsPriority(0.8),
    ])->assertOk();

    $saved = YAML::file($this->addonSettingsPath())->parse();

    expect($saved['split_sitemap'])->toBeTrue()
        ->and($saved['split_collections'])->toBe(['news'])
        ->and($saved['default_collection_priorities'][0]['priority'])->toBe(0.8)
        ->and(file_get_contents($this->legacySettingsPath()))->toBe($before)
        ->and((new Data('settings'))->get('split_sitemap'))->toBeTrue();
});

it('reads a save back within the same request', function () {
    onStatamic6();

    $this->writeAddonSettings(['split_collections' => ['pages']]);

    $data = new Data('settings');
    expect($data->get('split_collections'))->toBe(['pages']);

    $data->setAll(['split_collections' => ['news']]);

    expect((new Data('settings'))->get('split_collections'))->toBe(['news']);
});

it('does not bring the old values back when every field is cleared', function () {
    onStatamic6();

    $this->writeSettings(['split_sitemap' => true, 'exclude_collections_from_sitemap' => ['news']]);

    saveThroughControlPanel(['split_sitemap' => false])->assertOk();

    expect((new Data('settings'))->get('split_sitemap'))->toBeFalsy()
        ->and((new Data('settings'))->get('exclude_collections_from_sitemap'))->toBeEmpty();
});

it('copies the old settings file to resources/addons when a site updates', function () {
    onStatamic6();

    $this->writeSettings(['split_sitemap' => true, 'split_collections' => ['news']]);

    (new CopySettingsToResources('alt-design/alt-sitemap'))->update();

    expect(file_get_contents($this->addonSettingsPath()))->toBe(file_get_contents($this->legacySettingsPath()))
        ->and(file_exists($this->legacySettingsPath()))->toBeTrue();
});

it('never overwrites addon settings that already exist when a site updates', function () {
    onStatamic6();

    $this->writeSettings(['split_collections' => ['pages']]);
    $this->writeAddonSettings(['split_collections' => ['news']]);

    (new CopySettingsToResources('alt-design/alt-sitemap'))->update();

    expect(YAML::file($this->addonSettingsPath())->parse()['split_collections'])->toBe(['news']);
});

it('does nothing on update when the site has no old settings file', function () {
    (new CopySettingsToResources('alt-design/alt-sitemap'))->update();

    expect(file_exists($this->addonSettingsPath()))->toBeFalse();
});

it('carries on saving to the old content file on Statamic 4 and 5', function () {
    if (Data::addonSettingsSupported()) {
        $this->markTestSkipped('Statamic 4 and 5 only.');
    }

    $this->writeSettings(['split_sitemap' => false]);

    saveThroughControlPanel(['split_sitemap' => true, 'split_collections' => ['news']]);

    expect(YAML::file($this->legacySettingsPath())->parse()['split_collections'])->toBe(['news'])
        ->and(file_exists($this->addonSettingsPath()))->toBeFalse()
        ->and((new Data('settings'))->get('split_sitemap'))->toBeTrue();
});

it('does not ask to run the update script before Statamic 6', function () {
    if (Data::addonSettingsSupported()) {
        $this->markTestSkipped('Statamic 4 and 5 only.');
    }

    expect((new CopySettingsToResources('alt-design/alt-sitemap'))->shouldUpdate('1.7.0', '1.6.0'))->toBeFalse();
});
