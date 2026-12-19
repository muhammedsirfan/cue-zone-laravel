<?php

declare(strict_types=1);

use App\Models\Product;

// Delete in a Trash table removes the row at once, with no confirm dialog, and
// the server's flash offers Undo. Only a real browser proves the chain: the
// optimistic prop, the redirect back to the same filtered list, the toast action
// and the PATCH it sends.

it('deletes a product without a dialog and brings it back with Undo', function (): void {
    signInBrowser(browserAdmin());

    $name = 'Undo Widget '.fake()->unique()->numerify('####');
    $product = Product::factory()->create(['name' => $name]);
    $url = '/admin/products?'.http_build_query(['filter' => ['name' => $name]]);

    $rowPresent = <<<JS
        [...document.querySelectorAll('tbody tr')].some(tr => tr.textContent.includes('{$name}'))
    JS;

    $page = visit($url)->assertSee($name);

    $page->script(<<<JS
        [...document.querySelectorAll('tbody tr')]
            .find(tr => tr.textContent.includes('{$name}'))
            .querySelector('[aria-label="Delete"]')
            .click()
    JS);

    $page->assertSee('Product deleted.')
        ->assertMissing('[data-slot="dialog-content"]');

    expect($page->script($rowPresent))->toBeFalse();
    expect(Product::query()->whereKey($product->id)->exists())->toBeFalse();

    $page->press('Undo')->assertSee('Product restored.')->assertSee($name);

    expect($product->fresh()->trashed())->toBeFalse()
        ->and(parse_url((string) $page->script('location.href'), PHP_URL_QUERY))->toContain('filter');
})->group('browser', 'demo');
