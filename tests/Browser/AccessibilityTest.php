<?php

declare(strict_types=1);

// Runtime axe checks. These are not redundant with the linter: `biome.jsonc`
// has `noPositiveTabindex` off, and a11y rules only catch what is statically
// visible in one file — not what the composed page ends up rendering.
//
// This suite exists because the login form shipped `tabIndex={1..5}`, which axe
// rates SERIOUS: a positive tabindex hoists those controls above every other
// focusable element on the page. Nothing in CI noticed.

it('has no accessibility violations on the login page', function (): void {
    visit('/login')->assertNoAccessibilityIssues();
})->group('browser');

it('has no accessibility violations on the password reset page', function (): void {
    config(['security.staff_password_reset' => true]);

    visit('/forgot-password')->assertNoAccessibilityIssues();
})->group('browser');

it('has no accessibility violations in dark mode', function (): void {
    // Contrast rules resolve against computed colours, so the dark palette is a
    // genuinely different check rather than a repeat of the one above.
    visit('/login')->inDarkMode()->assertNoAccessibilityIssues();
})->group('browser');

it('has no accessibility violations on the dashboard', function (): void {
    // Sign in, THEN visit. Asserting on the page `signInBrowser()` returns
    // races the redirect and passed against a page that had these very
    // violations.
    signInBrowser(browserAdmin());

    visit('/admin/dashboard')->assertNoAccessibilityIssues();
})->group('browser');

it('has no accessibility violations on a datatable page', function (): void {
    // The densest UI in the app — sortable headers, filter controls, row
    // actions, pagination — and the one most likely to regress.
    signInBrowser(browserAdmin());

    visit('/admin/roles')->assertNoAccessibilityIssues();
})->group('browser');

it('has no accessibility violations on the settings pages', function (): void {
    signInBrowser(browserAdmin());

    visit('/settings/profile')->assertNoAccessibilityIssues();
})->group('browser');
