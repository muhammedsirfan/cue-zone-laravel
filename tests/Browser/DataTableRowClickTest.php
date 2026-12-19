<?php

declare(strict_types=1);

// A clickable table row is only real in a browser. The jsdom tests prove the
// handler and its guard in isolation; what they cannot prove is that a click
// on a rendered cell reaches the `<tr>` carrying them — past column pinning,
// the action buttons, and Inertia's router.
//
// The products table is deliberately the hardest case in the app: rows are
// drag-reorderable, so they render through `DraggableRow`, where the row props
// have to merge with the drag transform rather than replace it.

it('opens the record when its row is clicked', function (): void {
    signInBrowser(browserAdmin());

    $product = App\Models\Product::factory()->create([
        'name' => 'Rowclick Widget',
        'type' => 'Rowclick Carton',
    ]);

    // The type is plain text inside the product cell, so this covers the click
    // bubbling up from cell content to the row that owns the handler. Every
    // other column here is an inline-editable cell, which must NOT navigate.
    visit('/admin/products')
        ->assertSee('Rowclick Carton')
        ->click('Rowclick Carton')
        ->assertPathIs("/admin/products/{$product->uuid}");
})->group('browser', 'demo');

it('does not navigate when the row checkbox is clicked', function (): void {
    signInBrowser(browserAdmin());

    App\Models\Product::factory()->create(['name' => 'Selectable Widget']);

    // The selection checkbox lives inside the clickable row. Selecting rows for
    // a bulk action must never navigate away from the list.
    visit('/admin/products')
        ->assertSee('Selectable Widget')
        ->click('[aria-label="Select row"]')
        ->assertPathIs('/admin/products');
})->group('browser', 'demo');

it('tints the whole row on hover', function (): void {
    signInBrowser(browserAdmin());

    App\Models\Product::factory()->create(['name' => 'Hover Widget']);

    // Cells paint an opaque background inline and sit above the row, so a
    // background set on the `<tr>` alone is invisible. This asserts the tint
    // reaches a CELL, which is what the eye actually sees.
    $readCellBackground = <<<'JS'
        (() => {
            const cell = [...document.querySelectorAll('td')].find(td => td.textContent.includes('Hover Widget'));
            return getComputedStyle(cell).backgroundColor;
        })()
    JS;

    $page = visit('/admin/products');
    $page->assertSee('Hover Widget');

    $resting = $page->script($readCellBackground);

    $page->hover('Hover Widget');

    $restingColor = json_encode($resting, JSON_THROW_ON_ERROR);

    $page->page()->waitForFunction(<<<JS
        (() => {
            const cell = [...document.querySelectorAll('td')].find(td => td.textContent.includes('Hover Widget'));
            return getComputedStyle(cell).backgroundColor !== {$restingColor} && cell.getAnimations().length === 0;
        })()
    JS);
})->group('browser', 'demo');
