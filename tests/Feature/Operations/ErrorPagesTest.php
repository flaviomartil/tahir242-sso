<?php

use App\Domain\Helpdesk\Models\Ticket;
use App\Exceptions\ShownToUserHttpException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/error-pages/shown-403', fn () => throw new ShownToUserHttpException(403, 'This ticket belongs to another department.'));
    Route::get('/error-pages/shown-404', fn () => throw new ShownToUserHttpException(404, 'This ticket could not be found.'));
    Route::get('/error-pages/shown-429', fn () => throw new ShownToUserHttpException(429, 'Wait a minute before trying again.'));
    Route::get('/error-pages/shown-403-without-reason', fn () => throw new ShownToUserHttpException(403));
    Route::get('/error-pages/403-with-reason', fn () => abort(403, 'This ticket belongs to another department.'));
    Route::get('/error-pages/403-without-reason', fn () => abort(403));
    Route::get('/error-pages/404-with-reason', fn () => abort(404, 'This ticket could not be found.'));
    Route::get('/error-pages/404-without-reason', fn () => abort(404));
    Route::get('/error-pages/429-with-reason', fn () => abort(429, 'Wait a minute before trying again.'));
    Route::get('/error-pages/429-without-reason', fn () => abort(429));
    Route::get('/error-pages/500-with-reason', fn () => abort(500, 'Database connection failed for user sso on db-01.'));
    Route::get('/error-pages/503-with-reason', fn () => abort(503, 'The sign-in service restarts at midnight.'));
    Route::get('/error-pages/find-or-fail', fn () => Ticket::findOrFail(999999));
    Route::get('/error-pages/policy-denied', fn () => throw new AuthorizationException('This action is unauthorized.'));
    Route::get('/error-pages/throttled-exception', fn () => throw new ThrottleRequestsException('Too Many Attempts.'));
    Route::get('/error-pages/throttled', fn () => 'ok')->middleware('throttle:1,1');
});

it('shows a ShownToUserHttpException reason for a 403 instead of the default text', function () {
    $this->get('/error-pages/shown-403')
        ->assertForbidden()
        ->assertSee('You can’t open this page')
        ->assertSee('This ticket belongs to another department.')
        ->assertDontSee('Your account doesn’t have access to it.');
});

it('shows a ShownToUserHttpException reason for a 404 instead of the default text', function () {
    $this->get('/error-pages/shown-404')
        ->assertNotFound()
        ->assertSee('Page not found')
        ->assertSee('This ticket could not be found.')
        ->assertDontSee('The link may be old or mistyped, or the item was removed.');
});

it('shows a ShownToUserHttpException reason for a 429 instead of the default text', function () {
    $this->get('/error-pages/shown-429')
        ->assertStatus(429)
        ->assertSee('Too many attempts')
        ->assertSee('Wait a minute before trying again.')
        ->assertDontSee('Please wait a few minutes and try again.');
});

it('shows the default text when a ShownToUserHttpException has no reason', function () {
    $this->get('/error-pages/shown-403-without-reason')
        ->assertForbidden()
        ->assertSee('You can’t open this page')
        ->assertSee('Your account doesn’t have access to it. If you need it for your work, ask your head of department or the IT helpdesk.');
});

it('does not show a plain abort reason for a 403', function () {
    $this->get('/error-pages/403-with-reason')
        ->assertForbidden()
        ->assertSee('You can’t open this page')
        ->assertSee('Your account doesn’t have access to it. If you need it for your work, ask your head of department or the IT helpdesk.')
        ->assertDontSee('This ticket belongs to another department.');
});

it('shows the default text when a 403 has no reason', function () {
    $this->get('/error-pages/403-without-reason')
        ->assertForbidden()
        ->assertSee('You can’t open this page')
        ->assertSee('Your account doesn’t have access to it. If you need it for your work, ask your head of department or the IT helpdesk.');
});

it('does not show a plain abort reason for a 404', function () {
    $this->get('/error-pages/404-with-reason')
        ->assertNotFound()
        ->assertSee('Page not found')
        ->assertSee('The link may be old or mistyped, or the item was removed.')
        ->assertDontSee('This ticket could not be found.');
});

it('shows the default text when a 404 has no reason', function () {
    $this->get('/error-pages/404-without-reason')
        ->assertNotFound()
        ->assertSee('Page not found')
        ->assertSee('The link may be old or mistyped, or the item was removed.');
});

it('does not show a plain abort reason for a 429', function () {
    $this->get('/error-pages/429-with-reason')
        ->assertStatus(429)
        ->assertSee('Too many attempts')
        ->assertSee('Please wait a few minutes and try again.')
        ->assertDontSee('Wait a minute before trying again.');
});

it('shows the default text when a 429 has no reason', function () {
    $this->get('/error-pages/429-without-reason')
        ->assertStatus(429)
        ->assertSee('Too many attempts')
        ->assertSee('Please wait a few minutes and try again.');
});

it('shows the default text for an unknown URL', function () {
    $this->get('/no-such-page-xyz')
        ->assertNotFound()
        ->assertSee('Page not found')
        ->assertSee('The link may be old or mistyped, or the item was removed.')
        ->assertDontSee('The route no-such-page-xyz could not be found.')
        ->assertDontSee('no-such-page-xyz');
});

it('shows the default text for a missing record instead of the model message', function () {
    $this->get('/error-pages/find-or-fail')
        ->assertNotFound()
        ->assertSee('Page not found')
        ->assertSee('The link may be old or mistyped, or the item was removed.')
        ->assertDontSee('No query results for model')
        ->assertDontSee('App\Domain\Helpdesk\Models\Ticket')
        ->assertDontSee('999999');
});

it('shows the default text for a policy denial instead of the authorization message', function () {
    $this->get('/error-pages/policy-denied')
        ->assertForbidden()
        ->assertSee('You can’t open this page')
        ->assertSee('Your account doesn’t have access to it. If you need it for your work, ask your head of department or the IT helpdesk.')
        ->assertDontSee('This action is unauthorized.');
});

it('shows the default text for a throttling exception instead of its message', function () {
    $this->get('/error-pages/throttled-exception')
        ->assertStatus(429)
        ->assertSee('Too many attempts')
        ->assertSee('Please wait a few minutes and try again.')
        ->assertDontSee('Too Many Attempts.');
});

it('shows the default text for a throttled request instead of its message', function () {
    $this->get('/error-pages/throttled')->assertOk();

    $this->get('/error-pages/throttled')
        ->assertStatus(429)
        ->assertSee('Too many attempts')
        ->assertSee('Please wait a few minutes and try again.')
        ->assertDontSee('Too Many Attempts.');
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
