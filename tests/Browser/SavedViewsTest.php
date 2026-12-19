<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Models\Product;
use App\Models\SavedTableView;
use App\Support\DataTable\SavedViews;

const VIEWS_HELPERS = <<<'JS_WRAP'
const until = async (test, label) => {
    for (let tries = 0; tries < 80; tries++) {
        const value = test();
        if (value) return value;
        await new Promise((resolve) => setTimeout(resolve, 100));
    }
    throw new Error(`timed out waiting for ${label}`);
};
const byText = (selector, text) => [...document.querySelectorAll(selector)].find((el) => el.textContent.trim() === text);
const typeInto = (input, value) => {
    Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set.call(input, value);
    input.dispatchEvent(new Event('input', { bubbles: true }));
};
JS_WRAP;

/** Wraps a script body in an async IIFE that has the `until`, `byText` and `typeInto` helpers. */
function viewsScript(string $body): string
{
    return '(async () => {'.VIEWS_HELPERS.$body.'})()';
}

// A view is saved from the filtered URL, applied from a bare URL, and only
// visible to a colleague in the same panel once it is shared. Only a real
// browser proves the chain: the sheet's payload, the deferred reload that
// carries the new view, and the one visit that applies it.

it('saves a filtered view, applies it from a bare URL and shares it within the panel', function (): void {
    $owner = browserAdmin();
    $colleague = browserAdmin();
    signInBrowser($owner);

    Product::factory()->count(3)->create(['status' => 1]);
    Product::factory()->count(2)->create(['status' => 0]);

    $page = visit('/admin/products?filter[status]=1', ['viewport' => ['width' => 1440, 'height' => 900]])
        ->assertVisible('[data-slot="data-table-toolbar"]');

    $before = $page->script("document.querySelector('[data-slot=\"data-table-views\"] button').getAttribute('aria-label')");

    // Real keystrokes: a scripted `input` event never reaches the form's state.
    $page->click('[data-slot="data-table-views"] button')
        ->click('[data-slot="popover-content"] button:has-text("Save current view")')
        ->type('[data-slot="sheet-content"] #name', 'Active cheap')
        ->press('Save')
        ->assertPresent('[data-slot="data-table-views"] button[aria-label="View: Active cheap"]');

    $sheetClosed = json_decode((string) $page->script(viewsScript(<<<'JS_WRAP'
            await until(() => document.querySelector('[data-slot="sheet-content"]') === null, 'the sheet to close');
            return 'true';
        JS_WRAP)), true, flags: JSON_THROW_ON_ERROR);

    expect($before)->toBe('Views')
        ->and($sheetClosed)->toBeTrue();

    $view = SavedTableView::query()->sole();

    expect($view)->name->toBe('Active cheap')
        ->and($view->table_key)->toBe('products')
        ->and($view->is_shared)->toBeFalse()
        ->and($view->state['filter'])->toBe(['status' => '1'])
        ->and(SavedViews::forTable($colleague, FoundationPanel::Admin, 'products', ['status']))->toBe([]);

    $bare = visit('/admin/products', ['viewport' => ['width' => 1440, 'height' => 900]])
        ->assertVisible('[data-slot="data-table-toolbar"]');

    $applied = json_decode((string) $bare->script(viewsScript(<<<'JS_WRAP'
            const views = await until(() => document.querySelector('[data-slot="data-table-views"] button'), 'the Views button');
            const before = { label: views.getAttribute('aria-label'), search: location.search };
            views.click();
            (await until(() => byText('[data-slot="popover-content"] button', 'Active cheap'), 'the saved view')).click();
            const chip = await until(
                () => document.querySelector('[data-slot="data-table-filter-chips"] button[aria-label="Remove filter Status: Active"]'),
                'the filter chip',
            );
            await until(() => document.querySelector('[data-slot="data-table-views"] button')?.getAttribute('aria-label') === 'View: Active cheap', 'the active view');
            return JSON.stringify({ before, search: decodeURIComponent(location.search), chip: chip.getAttribute('aria-label') });
        JS_WRAP)), true, flags: JSON_THROW_ON_ERROR);

    expect($applied['before'])->toBe(['label' => 'Views', 'search' => ''])
        ->and($applied['search'])->toContain('filter[status]=1')
        ->and($applied['chip'])->toBe('Remove filter Status: Active');

    // The test server shares this process, so wait in the page: a PHP sleep would stall the request.
    $unshareOffered = json_decode((string) $bare->script(viewsScript(<<<'JS_WRAP'
            const open = async () => {
                document.querySelector('[data-slot="data-table-views"] button').click();
                (await until(() => document.querySelector('button[aria-label="Actions for view Active cheap"]'), 'the actions')).click();
            };
            await open();
            (await until(() => byText('[role="menuitem"]', 'Share'), 'Share')).click();
            await new Promise((resolve) => setTimeout(resolve, 500));
            await until(() => document.querySelector('[data-slot="data-table-views"] button'), 'the table');
            await open();
            return JSON.stringify(Boolean(await until(() => byText('[role="menuitem"]', 'Unshare'), 'Unshare')));
        JS_WRAP)), true, flags: JSON_THROW_ON_ERROR);

    expect($unshareOffered)->toBeTrue()
        ->and($view->fresh()->is_shared)->toBeTrue();

    $seen = SavedViews::forTable($colleague, FoundationPanel::Admin, 'products', ['status']);

    expect($seen)->toHaveCount(1)
        ->and($seen[0])->toMatchArray(['name' => 'Active cheap', 'shared' => true, 'mine' => false]);
})->group('browser', 'demo');
