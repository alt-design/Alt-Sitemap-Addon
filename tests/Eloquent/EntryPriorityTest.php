<?php

use Illuminate\Support\Facades\DB;

// A site that keeps its entries in the database. The sitemap reads them straight from the
// entries table, so the rows are written the way statamic/eloquent-driver stores them.
beforeEach(function () {
    (require __DIR__ . '/../../vendor/statamic/eloquent-driver/database/migrations/entries/2024_03_07_100000_create_entries_table_with_string_ids.php')->up();

    config()->set('statamic.eloquent-driver.entries.driver', 'eloquent');
});

function databaseEntry(string $id, string $collection, string $uri, array $data = []): void
{
    DB::table('entries')->insert([
        'id' => $id,
        'site' => 'default',
        'published' => true,
        'slug' => basename($uri),
        'uri' => $uri,
        'collection' => $collection,
        'data' => json_encode(array_merge(['title' => $id], $data)),
        'created_at' => '2026-11-30 10:00:00',
        'updated_at' => '2026-11-30 10:00:00',
    ]);
}

it('gives a database entry with no priority of its own the default', function () {
    databaseEntry('about', 'pages', '/about');

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertSeeInOrder(['http://localhost/about', '<priority>0.5</priority>'], false);
});

it('gives a database entry with no priority of its own its collection default', function () {
    $this->writeSettings([
        'default_collection_priorities' => [['id' => 'abc', 'type' => 'collection_priority', 'enabled' => true, 'collection' => ['news'], 'priority' => 0.9]],
    ]);

    databaseEntry('hello', 'news', '/news/hello');
    databaseEntry('about', 'pages', '/about');

    $this->get('/sitemap.xml')
        ->assertSeeInOrder(['http://localhost/news/hello', '<priority>0.9</priority>', 'http://localhost/about', '<priority>0.5</priority>'], false);
});

it('keeps the priority set on a database entry', function () {
    databaseEntry('about', 'pages', '/about', ['sitemap_priority' => 0.3]);
    databaseEntry('contact', 'pages', '/contact', ['sitemap_priority' => '0.7']);
    databaseEntry('legal', 'pages', '/legal', ['sitemap_priority' => 0]);

    $this->get('/sitemap.xml')
        ->assertSeeInOrder([
            'http://localhost/about', '<priority>0.3</priority>',
            'http://localhost/contact', '<priority>0.7</priority>',
            'http://localhost/legal', '<priority>0</priority>',
        ], false);
});
