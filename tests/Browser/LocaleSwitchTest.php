<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Enums\FoundationRole;
use App\Enums\StatusEnum;
use App\Models\User;

it('moves the document language and direction with each Inertia visit', function (): void {
    config(['app.locale' => 'en']);
    $user = User::factory()->withLocale('ar')->create([
        'email' => 'arabic-locale@example.test',
        'password' => 'password',
        'status' => StatusEnum::Enabled->value,
    ]);
    $user->assignRole(makePanelRole(FoundationRole::Admin->value, FoundationPanel::Admin, true));

    $page = visit('/login')->assertPresent('html[dir="ltr"][lang="en"]');

    // Marks the document: a full reload would drop it, an Inertia visit keeps it.
    $page->script('window.__noReload = true');

    $page->fill('email', $user->email)
        ->fill('password', 'password')
        ->press('Log in')
        ->assertPresent('[data-slot="page-header"]')
        ->assertPresent('html[dir="rtl"][lang="ar"]');

    expect($page->script('window.__noReload === true'))->toBeTrue();

    $page->click('[data-slot="sidebar-footer"] [data-slot="dropdown-menu-trigger"]')
        ->click('[data-test="logout-button"]')
        ->assertPresent('input[name="email"]')
        ->assertPresent('html[dir="ltr"][lang="en"]');

    expect($page->script('window.__noReload === true'))->toBeTrue();
    $page->assertNoJavaScriptErrors();
})->group('browser');
