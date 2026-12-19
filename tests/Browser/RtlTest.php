<?php

declare(strict_types=1);

/** @return array{viewport: array{width: int, height: int}, hasTouch: bool, isMobile: bool} */
function rtlOptions(int $width, int $height, bool $touch): array
{
    return [
        'viewport' => ['width' => $width, 'height' => $height],
        'hasTouch' => $touch,
        'isMobile' => $touch && $width < 500,
    ];
}

/** @return array<string, mixed> */
function rtlMeasure(mixed $page, string $script): array
{
    return json_decode((string) $page->script($script), true, flags: JSON_THROW_ON_ERROR);
}

/** @return list<string> What is wrong with a page rendered in Arabic. */
function rtlProblems(mixed $page, string $path, int $width): array
{
    $problems = [];

    $page->assertPresent('html[dir="rtl"][lang="ar"]');

    // Deferred props fill the page after the header mounts; measure the finished layout.
    $page->script('new Promise((resolve) => setTimeout(resolve, 800))');

    if (! $page->script('document.documentElement.scrollWidth <= window.innerWidth')) {
        $problems[] = "{$path} overflows horizontally";
    }

    if (preg_match('/\bui\.[a-z_]+\.[a-z_]+/', (string) $page->script('document.body.innerText'), $raw) === 1) {
        $problems[] = "{$path} shows the raw key {$raw[0]}";
    }

    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues();
    $page->screenshot(filename: 'rtl-'.(mb_trim(str_replace('/', '-', $path), '-') ?: 'root')."-{$width}");

    return $problems;
}

it('renders the foundation pages right to left without errors', function (int $width, int $height, bool $touch): void {
    // The browser server runs in this process, so the override reaches the pages it serves.
    config(['app.locale' => 'ar']);
    signInBrowser(browserAdmin());

    $options = rtlOptions($width, $height, $touch);
    $failures = [];

    foreach ([
        '/admin/dashboard',
        '/admin/users',
        '/admin/roles',
        '/admin/roles/create',
        '/admin/audits',
        '/admin/notifications',
        '/admin/notifications/create',
        '/admin/devices',
        '/settings/profile',
        '/settings/password',
        '/settings/appearance',
        '/settings/notifications',
    ] as $path) {
        $page = visit($path, $options)->assertPresent('[data-slot="page-header"]');

        array_push($failures, ...rtlProblems($page, $path, $width));
    }

    expect($failures)->toBe([]);
})->with('sweep viewports')->group('browser');

it('renders the login page right to left', function (int $width, int $height, bool $touch): void {
    config(['app.locale' => 'ar']);

    $page = visit('/login', rtlOptions($width, $height, $touch))->assertPresent('input[name="email"]');

    expect(rtlProblems($page, '/login', $width))->toBe([]);
})->with('sweep viewports')->group('browser');

it('docks the sidebar and the user menu at the inline end', function (int $width, int $height, bool $touch): void {
    config(['app.locale' => 'ar']);
    signInBrowser(browserAdmin());

    $page = visit('/admin/dashboard', rtlOptions($width, $height, $touch))
        ->assertPresent('[data-slot="sidebar-trigger"]');

    if ($width >= 1024) {
        $sidebar = rtlMeasure($page, <<<'JS_WRAP'
        JSON.stringify((() => {
            const r = document.querySelector('[data-slot="sidebar-container"]').getBoundingClientRect();
            return { right: r.right, width: window.innerWidth };
        })())
        JS_WRAP);

        expect(abs($sidebar['right'] - $sidebar['width']))->toBeLessThanOrEqual(1, json_encode($sidebar));
    }

    if ($width < 1024) {
        $page->click('[data-slot="sidebar-trigger"]')->assertVisible('[data-slot="sidebar"][data-mobile="true"]');

        $sheet = rtlMeasure($page, <<<'JS_WRAP'
        (async () => {
            await new Promise((resolve) => setTimeout(resolve, 600));
            const r = document.querySelector('[data-slot="sidebar"][data-mobile="true"]').getBoundingClientRect();
            return JSON.stringify({ right: r.right, width: window.innerWidth });
        })()
        JS_WRAP);

        expect(abs($sheet['right'] - $sheet['width']))->toBeLessThanOrEqual(1, json_encode($sheet));
    }

    $page->click('[data-slot="sidebar-footer"] [data-slot="dropdown-menu-trigger"]')
        ->assertSee('تسجيل الخروج');

    $menu = rtlMeasure($page, <<<'JS_WRAP'
    JSON.stringify((() => {
        const r = document.querySelector('[data-test="logout-button"]').getBoundingClientRect();
        return { inside: r.left >= 0 && r.right <= window.innerWidth && r.top >= 0 && r.bottom <= window.innerHeight };
    })())
    JS_WRAP);

    expect($menu)->toBe(['inside' => true]);
    $page->assertNoJavaScriptErrors();
})->with('sweep viewports')->group('browser');

it('opens the create sheet from the inline end with Close at the inline end', function (int $width, int $height, bool $touch): void {
    config(['app.locale' => 'ar']);
    signInBrowser(browserAdmin());

    $page = visit('/admin/users', rtlOptions($width, $height, $touch))
        ->assertVisible('[data-slot="data-table-toolbar"]');

    // Page copy is not translated yet, so the button keeps its English label.
    $page->click('Create User')->assertVisible('[data-slot="sheet-content"] form');

    $sheet = rtlMeasure($page, <<<'JS_WRAP'
    (async () => {
        await new Promise((resolve) => setTimeout(resolve, 600));
        const s = document.querySelector('[data-slot="sheet-content"]').getBoundingClientRect();
        const c = document.querySelector('[data-slot="sheet-content"] [data-slot="sheet-close"]').getBoundingClientRect();
        return JSON.stringify({
            side: document.querySelector('[data-slot="sheet-content"]').dataset.side,
            sheetLeft: s.left,
            closeInLeftHalf: (c.left + c.right) / 2 < (s.left + s.right) / 2,
            inside: s.left >= -1 && s.right <= window.innerWidth + 1 && c.left >= 0 && c.right <= window.innerWidth,
        });
    })()
    JS_WRAP);

    expect($sheet['closeInLeftHalf'])->toBeTrue(json_encode($sheet))
        ->and($sheet['inside'])->toBeTrue(json_encode($sheet));

    if ($width >= 768) {
        expect($sheet['side'])->toBe('left')
            ->and($sheet['sheetLeft'])->toBeLessThanOrEqual(1);
    }

    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues();
})->with('sweep viewports')->group('browser');
