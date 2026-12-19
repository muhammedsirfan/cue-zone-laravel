<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\User;

const FITS_VIEWPORT = 'document.documentElement.scrollWidth <= window.innerWidth';

function atPhone(string $path): mixed
{
    return visit($path, ['viewport' => ['width' => 375, 'height' => 812], 'hasTouch' => true, 'isMobile' => true]);
}

function atTablet(string $path): mixed
{
    return visit($path, ['viewport' => ['width' => 768, 'height' => 1024], 'hasTouch' => true]);
}

dataset('responsive viewports', [
    'phone 375' => ['atPhone'],
    'tablet 768' => ['atTablet'],
]);

it('keeps every page inside the viewport', function (string $visitAt): void {
    signInBrowser(browserAdmin());

    $product = Product::factory()->create(['name' => 'Overflow Widget']);

    foreach ([
        '/admin/users' => '[aria-label="Go to previous page"]',
        '/admin/products' => '[aria-label="Go to previous page"]',
        "/admin/products/{$product->uuid}" => 'Overflow Widget',
        '/admin/roles/create' => 'What each permission allows',
        '/settings/profile' => 'Profile information',
    ] as $path => $ready) {
        $page = $visitAt($path);

        if (str_starts_with($ready, '[')) {
            $page->assertVisible($ready);
        } else {
            $page->assertSee($ready);
        }

        expect($page->script(FITS_VIEWPORT))->toBeTrue("{$path} overflows horizontally");
        $page->assertNoJavaScriptErrors();
    }
})->with('responsive viewports')->group('browser', 'demo');

it('opens a product from its card actions menu on a phone', function (): void {
    signInBrowser(browserAdmin());

    $product = Product::factory()->create(['name' => 'Cardphone Widget']);

    atPhone('/admin/products')
        ->assertSee('Cardphone Widget')
        ->assertVisible('[aria-label="Actions for Cardphone Widget"]')
        ->click('[aria-label="Actions for Cardphone Widget"]')
        ->click('Edit')
        ->assertPathIs("/admin/products/{$product->uuid}/edit");
})->group('browser', 'demo');

it('shows the next page control on a tablet', function (): void {
    signInBrowser(browserAdmin());

    User::factory()->count(25)->create();

    atTablet('/admin/users')
        ->assertVisible('[data-sidebar="trigger"]')
        ->assertVisible('[aria-label="Go to next page"]');
})->group('browser');

it('lists permission cards with their legend on a phone', function (): void {
    signInBrowser(browserAdmin());

    atPhone('/admin/roles/create')
        ->assertSee('What each permission allows')
        ->assertSee('Users');
})->group('browser');

it('turns the sidebar into a sheet on a tablet', function (): void {
    signInBrowser(browserAdmin());

    atTablet('/admin/dashboard')
        ->assertVisible('[data-sidebar="trigger"]')
        ->assertNotPresent('[data-slot="sidebar"][data-state]')
        ->assertMissing('[data-mobile="true"]')
        ->click('[data-sidebar="trigger"]')
        ->assertVisible('[data-mobile="true"]');
})->group('browser');

it('emulates a coarse pointer on a phone and a fine pointer on desktop', function (): void {
    signInBrowser(browserAdmin());

    atPhone('/admin/dashboard')
        ->assertVisible('[data-sidebar="trigger"]')
        ->assertScript('matchMedia("(pointer: coarse)").matches');

    visit('/admin/dashboard')
        ->assertVisible('[data-sidebar="trigger"]')
        ->assertScript('matchMedia("(pointer: coarse)").matches', false);
})->group('browser');
