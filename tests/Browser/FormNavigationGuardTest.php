<?php

declare(strict_types=1);

const GUARD_SENTINEL_CURRENT = 'navigation.entries()[navigation.currentEntry.index - 1]?.url === navigation.currentEntry.url';

/** Signs in, then walks Staff Users → Product → Create, so history holds three app entries below the form. */
function dirtyProductForm(): mixed
{
    signInBrowser(browserAdmin());

    return visit('/admin/staff-users')
        ->click('Product')
        ->assertPathIs('/admin/products')
        ->click('Create')
        ->assertPathIs('/admin/products/create')
        ->type('name', 'Half typed')
        ->assertScript(GUARD_SENTINEL_CURRENT);
}

it('asks before browser Back leaves a dirty form', function (): void {
    $page = dirtyProductForm();

    $page->back();

    $page->assertSee('Leave without saving?')
        ->assertPathIs('/admin/products/create')
        ->press('Keep editing')
        ->assertScript(GUARD_SENTINEL_CURRENT)
        ->assertValue('name', 'Half typed');

    $page->back();

    $page->press('Leave page')
        ->assertPathIs('/admin/products')
        ->assertNoJavaScriptErrors();
})->group('browser', 'demo');

it('stays on a dirty form when Back only leaves an in-page #hash entry', function (): void {
    $page = dirtyProductForm();

    $page->script("window.location.hash = 'details'");
    $page->assertFragmentIs('details');

    $page->back();

    $page->assertFragmentIs('')
        ->assertScript(GUARD_SENTINEL_CURRENT)
        ->assertDontSee('Leave without saving?')
        ->assertValue('name', 'Half typed');

    $page->back();

    $page->assertSee('Leave without saving?')
        ->press('Leave page')
        ->assertPathIs('/admin/products')
        ->assertNoJavaScriptErrors();
})->group('browser', 'demo');

it('leaves the form once when a link is followed from an in-page #hash entry', function (): void {
    $page = dirtyProductForm();

    $page->script("window.location.hash = 'details'");
    $page->assertFragmentIs('details');

    $page->click('Staff Users');

    $page->assertSee('Leave without saving?')
        ->press('Leave page')
        ->assertPathIs('/admin/staff-users')
        ->assertSee('Create Staff User');

    $page->back();
    $page->assertPathIs('/admin/products/create');

    $page->back();
    $page->assertPathIs('/admin/products')
        ->assertNoJavaScriptErrors();
})->group('browser', 'demo');

it('returns to the form when a multi-step Back is answered with Keep editing', function (): void {
    $page = dirtyProductForm();

    $page->script('window.history.go(-3)');

    $page->assertSee('Leave without saving?')
        ->press('Keep editing')
        ->assertPathIs('/admin/products/create')
        ->assertScript(GUARD_SENTINEL_CURRENT)
        ->assertValue('name', 'Half typed');

    $page->back();

    $page->assertSee('Leave without saving?')
        ->press('Leave page')
        ->assertPathIs('/admin/products')
        ->assertNoJavaScriptErrors();
})->group('browser', 'demo');

it('lands on the entry a multi-step Back picked when the user leaves', function (): void {
    $page = dirtyProductForm();

    $page->script('window.history.go(-3)');

    $page->assertSee('Leave without saving?')
        ->press('Leave page')
        ->assertPathIs('/admin/staff-users')
        ->assertSee('Create Staff User')
        ->assertNoJavaScriptErrors();
})->group('browser', 'demo');
