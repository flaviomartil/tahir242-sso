<?php

use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/error-pages/403-with-reason', fn () => abort(403, 'This ticket belongs to another department.'));
    Route::get('/error-pages/403-without-reason', fn () => abort(403));
    Route::get('/error-pages/404-with-reason', fn () => abort(404, 'This ticket could not be found.'));
    Route::get('/error-pages/404-without-reason', fn () => abort(404));
    Route::get('/error-pages/429-with-reason', fn () => abort(429, 'Wait a minute before trying again.'));
    Route::get('/error-pages/429-without-reason', fn () => abort(429));
    Route::get('/error-pages/500-with-reason', fn () => abort(500, 'Database connection failed for user sso on db-01.'));
    Route::get('/error-pages/503-with-reason', fn () => abort(503, 'The sign-in service restarts at midnight.'));
});

it('shows the reason given for a 403 instead of the default text', function () {
    $this->get('/error-pages/403-with-reason')
        ->assertForbidden()
        ->assertSee('You can’t open this page')
        ->assertSee('This ticket belongs to another department.')
        ->assertDontSee('Your account doesn’t have access to it.');
});

it('shows the default text when a 403 has no reason', function () {
    $this->get('/error-pages/403-without-reason')
        ->assertForbidden()
        ->assertSee('You can’t open this page')
        ->assertSee('Your account doesn’t have access to it. If you need it for your work, ask your head of department or the IT helpdesk.');
});

it('shows the reason given for a 404 instead of the default text', function () {
    $this->get('/error-pages/404-with-reason')
        ->assertNotFound()
        ->assertSee('Page not found')
        ->assertSee('This ticket could not be found.')
        ->assertDontSee('The link may be old or mistyped, or the item was removed.');
});

it('shows the default text when a 404 has no reason', function () {
    $this->get('/error-pages/404-without-reason')
        ->assertNotFound()
        ->assertSee('Page not found')
        ->assertSee('The link may be old or mistyped, or the item was removed.');
});

it('shows the reason given for a 429 instead of the default text', function () {
    $this->get('/error-pages/429-with-reason')
        ->assertStatus(429)
        ->assertSee('Too many attempts')
        ->assertSee('Wait a minute before trying again.')
        ->assertDontSee('Please wait a few minutes and try again.');
});

it('shows the default text when a 429 has no reason', function () {
    $this->get('/error-pages/429-without-reason')
        ->assertStatus(429)
        ->assertSee('Too many attempts')
        ->assertSee('Please wait a few minutes and try again.');
});

it('never shows the reason given for a 500', function () {
    $this->get('/error-pages/500-with-reason')
        ->assertStatus(500)
        ->assertSee('Something went wrong on our side')
        ->assertSee('The error has been logged. Try again in a minute; if it keeps happening, tell the IT helpdesk what you were doing.')
        ->assertDontSee('Database connection failed for user sso on db-01.');
});

it('does not show the reason given for a 503', function () {
    $this->get('/error-pages/503-with-reason')
        ->assertStatus(503)
        ->assertSee('Down for maintenance')
        ->assertSee('The sign-in service is being updated and will be back shortly.')
        ->assertDontSee('The sign-in service restarts at midnight.');
});
