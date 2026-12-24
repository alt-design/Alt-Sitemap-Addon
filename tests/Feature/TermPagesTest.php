<?php

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

uses(PreventsSavingStacheItemsToDisk::class);

// Statamic answers "not found" for a term whose template does not exist, so it is only worth
// listing when the template is there or the site serves the address with a route of its own.
beforeEach(function () {
    view()->addLocation(__DIR__ . '/../__fixtures__/views');

    foreach (['brand' => 'acme', 'colour' => 'red'] as $taxonomy => $slug) {
        Taxonomy::make($taxonomy)->title($taxonomy)->save();
        tap(Term::make()->taxonomy($taxonomy)->slug($slug)->data(['title' => $slug]))->save();
    }
});

it('lists a term with a page and leaves out one without', function () {
    $this->get('/brand/acme')->assertOk();
    $this->get('/colour/red')->assertNotFound();

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertSee('<loc>http://localhost/brand/acme</loc>', false)
        ->assertDontSee('http://localhost/colour/red', false);
});

it('keeps a term the site serves with its own route', function () {
    $registered = Route::getRoutes()->getRoutes();
    Route::setRoutes(new RouteCollection);
    Route::get('/colour/{slug}', fn (string $slug) => $slug);

    // A site's own routes come before Statamic's, which answers for every other address.
    foreach ($registered as $route) {
        Route::getRoutes()->add($route);
    }

    $this->get('/colour/red')->assertOk();

    $this->get('/sitemap.xml')->assertSee('<loc>http://localhost/colour/red</loc>', false);
});
