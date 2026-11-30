<?php

use AltDesign\AltSitemap\Helpers\Data;

// The sitemap a visitor gets, from whichever place the settings are kept: the old content
// file (Statamic 4 and 5, and 6 before a site has addon settings) or resources/addons.
dataset('settings stores', [
    'the old content file' => 'writeSettings',
    'resources/addons' => 'writeAddonSettings',
]);

function storeSettings(string $store, array $settings): void
{
    if ($store === 'writeAddonSettings' && ! Data::addonSettingsSupported()) {
        test()->markTestSkipped('Statamic 6 and up only.');
    }

    test()->{$store}($settings);
}

it('lists every entry in one sitemap with no settings', function () {
    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertSee('<urlset', false)
        ->assertSee('<loc>http://localhost/about</loc>', false)
        ->assertSee('<loc>http://localhost/news/hello</loc>', false);
});

it('serves an index of child sitemaps when split is on', function (string $store) {
    storeSettings($store, ['split_sitemap' => true]);

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertSee('<sitemapindex', false)
        ->assertSee('http://localhost/sitemap-news.xml', false)
        ->assertSee('http://localhost/sitemap-pages.xml', false);

    $this->get('/sitemap-news.xml')
        ->assertOk()
        ->assertSee('http://localhost/news/hello', false)
        ->assertDontSee('http://localhost/about', false);
})->with('settings stores');

it('puts everything not chosen for its own sitemap in sitemap-other', function (string $store) {
    storeSettings($store, ['split_sitemap' => true, 'split_collections' => ['news']]);

    $this->get('/sitemap.xml')
        ->assertSee('http://localhost/sitemap-news.xml', false)
        ->assertSee('http://localhost/sitemap-other.xml', false)
        ->assertDontSee('http://localhost/sitemap-pages.xml', false);
})->with('settings stores');

it('serves one sitemap when split is off', function (string $store) {
    storeSettings($store, ['split_sitemap' => false, 'split_collections' => ['news']]);

    $this->get('/sitemap.xml')->assertSee('<urlset', false)->assertDontSee('<sitemapindex', false);
})->with('settings stores');

it('gives a collection its default priority', function (string $store) {
    storeSettings($store, ['default_collection_priorities' => newsPriority(0.9)]);

    $this->get('/sitemap.xml')
        ->assertSee('<loc>http://localhost/news/hello</loc><lastmod>', false)
        ->assertSeeInOrder(['http://localhost/news/hello', '<priority>0.9</priority>', 'http://localhost/about', '<priority>0.5</priority>'], false);
})->with('settings stores');

it('leaves an excluded collection out', function (string $store) {
    storeSettings($store, ['exclude_collections_from_sitemap' => ['news']]);

    $this->get('/sitemap.xml')
        ->assertSee('http://localhost/about', false)
        ->assertDontSee('http://localhost/news/hello', false);
})->with('settings stores');
