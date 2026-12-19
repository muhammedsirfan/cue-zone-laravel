<?php

declare(strict_types=1);

// Every unauthenticated page, in a real browser. Feature tests assert the
// Inertia RESPONSE; these assert the page still works once React has it.
//
// The gap they close is concrete: a `breadcrumbs.at(-1)` autofix once dropped
// an optional chain and crashed `XPage` on every page without breadcrumbs.
// Nothing server-side noticed, and jsdom component tests did not either.
//
// `assertSee` here reads the rendered DOM, so it only passes if React mounted.

it('renders the login page', function (): void {
    visit('/login')
        ->assertSee('Email address')
        ->assertSee('Remember me')
        ->assertNoJavaScriptErrors();
})->group('browser');

it('renders the password reset request page', function (): void {
    config(['security.staff_password_reset' => true]);

    visit('/forgot-password')
        ->assertNoJavaScriptErrors();
})->group('browser');

it('serves the offline page the service worker falls back to', function (): void {
    // Plain HTML, deliberately outside the bundle: it has to render when the
    // app cannot load at all.
    visit('/offline.html')
        ->assertNoJavaScriptErrors();
})->group('browser');

it('renders the error page for an unknown url', function (): void {
    // Local and testing fall back to Laravel's own error pages, so the Inertia
    // error page only renders in production. An unmatched route never starts
    // the session, so `auth.user` is null and the page must not mount the
    // app shell, which reads the signed-in user.
    app()->detectEnvironment(fn (): string => 'production');

    visit('/this-page-does-not-exist')
        ->assertSee('Page not found')
        ->assertNoJavaScriptErrors();
})->group('browser');
