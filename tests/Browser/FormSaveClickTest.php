<?php

declare(strict_types=1);

use App\Models\Product;

// The first edit in a rich-text field only reaches the form on blur, so the
// mouse-down on Save is what turns the form dirty. The status text that then
// appears must not move Save, or the mouse-up lands on Reset and the click is lost.

dataset('save click viewports', [
    'phone' => [390, 844, true],
    'tablet' => [820, 1180, true],
    'desktop' => [1440, 900, false],
]);

it('saves when the first change is a rich-text edit followed straight by a click on Save', function (int $width, int $height, bool $touch): void {
    signInBrowser(browserAdmin());

    $product = Product::factory()->create(['long_description' => '<p>Before</p>']);

    $page = visit("/admin/products/{$product->uuid}/edit", [
        'viewport' => ['width' => $width, 'height' => $height],
        'hasTouch' => $touch,
        'isMobile' => $touch && $width < 500,
    ])->assertPresent('[data-slot="page-header"]');

    $page->type('#long_description', 'Typed then saved')
        ->click('button[type="submit"]')
        ->assertSee('Product updated successfully.');

    expect($product->fresh()->long_description)->toContain('Typed then saved');
})->with('save click viewports')->group('browser', 'demo');
