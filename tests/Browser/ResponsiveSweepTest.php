<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\SavedTableView;
use App\Models\User;

it('renders every page inside the viewport without errors', function (int $width, int $height, bool $touch): void {
    // The privacy page answers 404 until a contact is configured.
    config(['privacy.notice.contact.email' => 'privacy@example.test']);
    signInBrowser(browserAdmin());

    $product = Product::factory()->count(30)->create()->first();
    $role = makePanelRole('Sweep Editors', App\Enums\FoundationPanel::Admin, false, 5);
    User::factory()->count(5)->create();

    $options = [
        'viewport' => ['width' => $width, 'height' => $height],
        'hasTouch' => $touch,
        'isMobile' => $touch && $width < 500,
    ];

    $lists = ['/admin/products', '/admin/users', '/admin/roles', '/admin/audits', '/admin/notifications', '/admin/devices', '/admin/staff-users'];

    $pages = [
        ...$lists,
        '/admin/dashboard',
        '/admin/products/create',
        "/admin/products/{$product->uuid}",
        "/admin/products/{$product->uuid}/edit",
        '/admin/roles/create',
        "/admin/roles/{$role->uuid}/edit",
        '/admin/notifications/create',
        '/settings/profile',
        '/settings/password',
        '/settings/appearance',
        '/settings/notifications',
        '/settings/privacy',
    ];

    $failures = [];

    foreach ($pages as $path) {
        $page = visit($path, $options)->assertPresent('[data-slot="page-header"]');

        // Roles is a grouped list, not a data table.
        if (in_array($path, $lists, true) && $path !== '/admin/roles') {
            $page->assertVisible('[data-slot="data-table-toolbar"]');
        }

        if (! $page->script('document.documentElement.scrollWidth <= window.innerWidth')) {
            $failures[] = "{$path} overflows horizontally";
        }

        $page->assertNoJavaScriptErrors();

        if (in_array($path, $lists, true)) {
            $page->assertNoAccessibilityIssues();
        }

        $page->screenshot(filename: 'sweep-'.mb_trim(str_replace('/', '-', $path), '-')."-{$width}");
    }

    expect($failures)->toBe([]);
})->with('sweep viewports')->group('browser', 'demo');

it('has no accessibility issues on the form pages', function (int $width, int $height, bool $touch): void {
    signInBrowser(browserAdmin());

    $product = Product::factory()->create();
    $role = makePanelRole('Sweep Form Editors', App\Enums\FoundationPanel::Admin, false, 5);

    $options = [
        'viewport' => ['width' => $width, 'height' => $height],
        'hasTouch' => $touch,
        'isMobile' => $touch && $width < 500,
    ];

    $pages = [
        '/admin/products/create',
        "/admin/products/{$product->uuid}/edit",
        '/admin/roles/create',
        "/admin/roles/{$role->uuid}/edit",
    ];

    foreach ($pages as $path) {
        visit($path, $options)
            ->assertPresent('[data-slot="page-header"]')
            ->assertNoJavaScriptErrors()
            ->assertNoAccessibilityIssues();
    }

    // The required date-time picker only mounts once the campaign is scheduled.
    visit('/admin/notifications/create', $options)
        ->assertPresent('[data-slot="page-header"]')
        ->click('Schedule for later')
        ->assertSee('Send at')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();

    $page = visit('/admin/users', $options)->assertVisible('[data-slot="data-table-toolbar"]');
    $page->click('Create User')->assertVisible('[data-slot="sheet-content"] form');
    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues();
})->with('sweep viewports')->group('browser', 'demo');

it('renders the filtered empty state inside the viewport', function (int $width, int $height, bool $touch): void {
    signInBrowser(browserAdmin());
    Product::factory()->count(3)->create();

    $page = visit('/admin/products?filter[search]=zzzz-no-match', [
        'viewport' => ['width' => $width, 'height' => $height],
        'hasTouch' => $touch,
        'isMobile' => $touch && $width < 500,
    ])->assertSee('No products match these filters');

    expect($page->script('document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
    $page->assertPresent('[data-slot="data-table-empty"][role="status"]')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues();
})->with('sweep viewports')->group('browser', 'demo');

it('keeps the Views list and save sheet inside the viewport', function (int $width, int $height, bool $touch): void {
    $user = browserAdmin();
    signInBrowser($user);
    Product::factory()->count(3)->create();
    SavedTableView::factory()->create(['user_id' => $user->id, 'panel' => 'admin', 'table_key' => 'products', 'name' => 'A view with a rather long name to test truncation']);

    $page = visit('/admin/products', [
        'viewport' => ['width' => $width, 'height' => $height],
        'hasTouch' => $touch,
        'isMobile' => $touch && $width < 500,
    ])->assertVisible('[data-slot="data-table-toolbar"]');

    $page->click('[data-slot="data-table-views"] button')->assertSee('My views');

    $list = json_decode((string) $page->script(<<<'JS_WRAP'
        (() => {
            const r = document.querySelector('[data-slot="popover-content"]').getBoundingClientRect();
            return JSON.stringify({ inside: r.left >= 0 && r.right <= window.innerWidth, fits: document.documentElement.scrollWidth <= window.innerWidth });
        })()
        JS_WRAP), true, flags: JSON_THROW_ON_ERROR);

    // No axe pass while the popover is open: Base UI puts aria-hidden, focusable guard spans beside the trigger of every open non-modal popover.
    expect($list)->toBe(['inside' => true, 'fits' => true]);

    $page->click('[data-slot="popover-content"] button:has-text("Save current view")')->assertVisible('[data-slot="sheet-content"] #name');

    expect($page->script('document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues();
})->with('sweep viewports')->group('browser', 'demo');

it('keeps phone cards inside the viewport with every column chosen as a card field', function (): void {
    signInBrowser(browserAdmin());
    Product::factory()->count(5)->create();

    $page = visit('/admin/products', [
        'viewport' => ['width' => 360, 'height' => 740],
        'hasTouch' => true,
        'isMobile' => true,
    ])->assertVisible('[data-slot="data-table-toolbar"]');

    $page->script("localStorage.setItem('x:table:/admin/products:cards', JSON.stringify(['name', 'category', 'litres', 'available_on', 'status']))");
    $page->refresh();

    $measured = json_decode((string) $page->script(<<<'JS_WRAP'
        (async () => {
            for (let tries = 0; tries < 60 && !document.querySelector('article dl'); tries++) {
                await new Promise((resolve) => setTimeout(resolve, 100));
            }
            return JSON.stringify({
                fields: document.querySelector('article dl')?.children.length ?? 0,
                stored: localStorage.getItem('x:table:/admin/products:cards'),
                fits: document.documentElement.scrollWidth <= window.innerWidth,
            });
        })()
        JS_WRAP), true, flags: JSON_THROW_ON_ERROR);

    expect($measured['fields'])->toBe(5, json_encode($measured))
        ->and($measured['fits'])->toBeTrue();
    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues();

    $page->click('[aria-label="Toggle card fields"]')->assertSee('Card fields');
    $page->script('localStorage.clear()');
})->group('browser', 'demo');

it('renders the login page inside the viewport', function (int $width, int $height, bool $touch): void {
    $page = visit('/login', [
        'viewport' => ['width' => $width, 'height' => $height],
        'hasTouch' => $touch,
        'isMobile' => $touch && $width < 500,
    ])->assertSee('Log in');

    expect($page->script('document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues();
})->with('sweep viewports')->group('browser');
