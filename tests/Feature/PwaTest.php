<?php

declare(strict_types=1);

/**
 * The PWA surface is static files rather than routes, so these guard the shape
 * an installable app depends on — the area that previously had no tests at all.
 */
it('serves a manifest with everything an install needs', function (): void {
    $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

    expect($manifest)
        ->toHaveKeys(['id', 'name', 'short_name', 'start_url', 'scope', 'display', 'icons'])
        ->and($manifest['display'])->toBe('standalone');
});

it('ships both icon sizes Chrome requires, in both purposes', function (): void {
    $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

    $byPurpose = [];

    foreach ($manifest['icons'] as $icon) {
        $byPurpose[$icon['purpose']][] = $icon['sizes'];
        // A manifest entry pointing at a missing file fails the install check.
        expect(public_path(mb_ltrim($icon['src'], '/')))->toBeFile();
    }

    // 192 and 512 are the two Chrome checks for installability; maskable keeps
    // the icon from being letterboxed on Android.
    expect($byPurpose['any'])->toContain('192x192', '512x512')
        ->and($byPurpose['maskable'])->toContain('192x192', '512x512');
});

it('keeps every shortcut and the start url inside the manifest scope', function (): void {
    $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);
    $scope = $manifest['scope'];

    // A start_url or shortcut outside scope opens in the browser rather than
    // the installed app, which silently defeats the point of installing it.
    expect($manifest['start_url'])->toStartWith($scope);

    foreach ($manifest['shortcuts'] ?? [] as $shortcut) {
        expect($shortcut['url'])->toStartWith($scope);

        foreach ($shortcut['icons'] ?? [] as $icon) {
            expect(public_path(mb_ltrim($icon['src'], '/')))->toBeFile();
        }
    }
});

it('keeps the manifest colours in step with the light browser chrome', function (): void {
    $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

    $light = mb_strtolower(config('appearance.chrome.light'));

    expect(mb_strtolower($manifest['theme_color']))->toBe($light)
        ->and(mb_strtolower($manifest['background_color']))->toBe($light);
});

it('paints the browser chrome from the appearance config', function (): void {
    config()->set('appearance.chrome', ['light' => '#12332d', 'dark' => '#0b1f1b']);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('content="#12332d"', false)
        ->assertSee('content="#0b1f1b"', false);
});

it('links the manifest and theme colour from the document head', function (): void {
    $blade = file_get_contents(resource_path('views/app.blade.php'));

    expect($blade)
        ->toContain('rel="manifest"')
        ->toContain('manifest.webmanifest')
        ->toContain('name="theme-color"')
        ->toContain('apple-touch-icon');
});

it('serves a service worker that can control the whole origin', function (): void {
    $worker = file_get_contents(public_path('sw.js'));

    expect($worker)
        // Without a fetch handler Chrome will not treat the app as installable.
        ->toContain('addEventListener("fetch"')
        ->toContain('addEventListener("install"')
        ->toContain('addEventListener("activate"')
        // Claiming clients is what lets a fresh worker take over open tabs.
        ->toContain('clients.claim()')
        ->toContain('SKIP_WAITING');
});

it('precaches an offline page that exists', function (): void {
    expect(public_path('offline.html'))->toBeFile();

    $worker = file_get_contents(public_path('sw.js'));

    expect($worker)->toContain('/offline.html');
});

it('never caches API traffic in the service worker', function (): void {
    $worker = file_get_contents(public_path('sw.js'));

    // Caching /api/ would serve a stale device list or notification inbox.
    expect($worker)->toContain('pathname.startsWith("/api/")');
});
