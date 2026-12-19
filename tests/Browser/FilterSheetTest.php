<?php

declare(strict_types=1);

use App\Models\Product;

const SHEET_HELPERS = <<<'JS_WRAP'
const until = async (test, label) => {
    for (let tries = 0; tries < 60; tries++) {
        const value = test();
        if (value) return value;
        await new Promise((resolve) => setTimeout(resolve, 100));
    }
    throw new Error(`timed out waiting for ${label}`);
};
const toolbarButton = (text) => [...document.querySelectorAll('[data-slot="data-table-toolbar"] button')]
    .find((el) => el.textContent.trim().startsWith(text));
JS_WRAP;

/** Wraps a script body in an async IIFE that has the `until` and `toolbarButton` helpers. */
function sheetScript(string $body): string
{
    return '(async () => {'.SHEET_HELPERS.$body.'})()';
}

it('filters from a bottom sheet on a phone and applies once', function (): void {
    signInBrowser(browserAdmin());
    Product::factory()->count(15)->create();

    $page = visit('/admin/products', [
        'viewport' => ['width' => 390, 'height' => 844],
        'hasTouch' => true,
        'isMobile' => true,
    ])->assertVisible('[data-slot="data-table-toolbar"]');

    $opened = json_decode((string) $page->script(sheetScript(<<<'JS_WRAP'
            await until(() => document.querySelector('article'), 'the cards');
            toolbarButton('Filters').click();
            const dialog = await until(() => document.querySelector('[role="dialog"]'), 'the sheet');
            await until(() => dialog.querySelector('[role="checkbox"][aria-label="Active"]'), 'the Status options');
            // The sheet slides in; measure once it has settled.
            await new Promise((resolve) => setTimeout(resolve, 500));
            const r = dialog.getBoundingClientRect();
            return JSON.stringify({
                title: dialog.querySelector('[data-slot="sheet-title"]').textContent,
                side: dialog.dataset.side,
                bottomEdge: Math.round(r.bottom),
                viewport: window.innerHeight,
                maxHeight: Math.round(r.height) <= Math.round(window.innerHeight * 0.85) + 1,
                inlinePanel: document.querySelector('[data-slot="data-table-toolbar-filters"]') !== null,
            });
        JS_WRAP)), true, flags: JSON_THROW_ON_ERROR);

    expect($opened['title'])->toBe('Filters')
        ->and($opened['side'])->toBe('bottom')
        ->and($opened['bottomEdge'])->toBe($opened['viewport'])
        ->and($opened['maxHeight'])->toBeTrue()
        ->and($opened['inlinePanel'])->toBeFalse();

    $page->assertNoAccessibilityIssues();

    $ticked = json_decode((string) $page->script(sheetScript(<<<'JS_WRAP'
            const dialog = document.querySelector('[role="dialog"]');
            const before = location.search;
            dialog.querySelector('[role="checkbox"][aria-label="Active"]').click();
            const apply = await until(
                () => [...dialog.querySelectorAll('button')].find((el) => /^Show \d+ results?$/.test(el.textContent.trim())),
                'the result count',
            );
            const small = [...dialog.querySelectorAll('button, input:not([type="range"]):not([type="checkbox"]), label:has([role="checkbox"])')]
                .filter((el) => el.getBoundingClientRect().width > 0)
                .map((el) => ({
                    name: (el.getAttribute('aria-label') || el.textContent || el.placeholder || el.tagName).trim().slice(0, 24),
                    h: Math.round(el.getBoundingClientRect().height * 10) / 10,
                }))
                .filter((el) => el.h < 43.5);
            return JSON.stringify({
                urlUnchanged: location.search === before && before === '',
                apply: apply.textContent.trim(),
                small,
            });
        JS_WRAP)), true, flags: JSON_THROW_ON_ERROR);

    expect($ticked['urlUnchanged'])->toBeTrue('a tick in the sheet changed the URL')
        ->and($ticked['apply'])->toStartWith('Show ')
        ->and($ticked['small'])->toBe([]);

    $applied = json_decode((string) $page->script(sheetScript(<<<'JS_WRAP'
            const dialog = document.querySelector('[role="dialog"]');
            [...dialog.querySelectorAll('button')].find((el) => /^Show \d+ results?$/.test(el.textContent.trim())).click();
            await until(() => decodeURIComponent(location.search).includes('filter[status]=1'), 'the URL filter');
            await until(() => !document.querySelector('[role="dialog"]'), 'the sheet to close');
            const chip = await until(() => document.querySelector('[data-slot="data-table-filter-chips"] button[aria-label="Remove filter Status: Active"]'), 'the chip');
            return JSON.stringify({ search: decodeURIComponent(location.search), chip: chip.getAttribute('aria-label') });
        JS_WRAP)), true, flags: JSON_THROW_ON_ERROR);

    expect($applied['search'])->toContain('filter[status]=1')
        ->and($applied['chip'])->toBe('Remove filter Status: Active');
})->group('browser', 'demo');

it('keeps the inline panel and live filtering on a desktop', function (): void {
    signInBrowser(browserAdmin());
    Product::factory()->count(15)->create();

    $page = visit('/admin/products', [
        'viewport' => ['width' => 1440, 'height' => 900],
    ])->assertVisible('[data-slot="data-table-toolbar"]');

    $result = json_decode((string) $page->script(sheetScript(<<<'JS_WRAP'
            await until(() => document.querySelector('tbody tr'), 'the rows');
            toolbarButton('Filters').click();
            await until(() => document.querySelector('[data-slot="data-table-toolbar-filters"]'), 'the inline panel');
            const dialogOpen = document.querySelector('[role="dialog"]') !== null;
            [...document.querySelectorAll('[data-slot="data-table-toolbar-filters"] button')]
                .find((el) => el.textContent.trim().startsWith('Status')).click();
            const option = await until(
                () => [...document.querySelectorAll('[role="option"]')].find((el) => el.textContent.trim().startsWith('Active')),
                'the Status options',
            );
            option.click();
            await until(() => decodeURIComponent(location.search).includes('filter[status]=1'), 'the live URL filter');
            return JSON.stringify({
                dialogOpen,
                reset: toolbarButton('Reset') !== undefined,
            });
        JS_WRAP)), true, flags: JSON_THROW_ON_ERROR);

    expect($result['dialogOpen'])->toBeFalse()
        ->and($result['reset'])->toBeFalse();
})->group('browser', 'demo');
