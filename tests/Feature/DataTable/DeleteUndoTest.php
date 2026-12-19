<?php

declare(strict_types=1);

use App\Models\Product;
use Inertia\Support\SessionKey;

use function Pest\Laravel\from;

pest()->group('demo');

/**
 * @return array<string, mixed>
 */
function undoToast(): array
{
    return session()->get(SessionKey::FLASH_DATA, [])['toast'] ?? [];
}

it('flashes a patch Undo that points at restore after a delete', function (): void {
    actingAsAdmin();
    $product = Product::factory()->create();

    from(route('admin.products.index'))->delete(route('admin.products.destroy', $product))->assertRedirect();

    expect(undoToast())->toMatchArray([
        'type' => 'success',
        'message' => 'Product deleted.',
        'action' => [
            'label' => 'Undo',
            'url' => route('admin.products.restore', $product->uuid),
            'method' => 'patch',
        ],
    ]);
});

it('returns to the same filtered list after a delete from the list', function (): void {
    actingAsAdmin();
    $product = Product::factory()->create();
    $list = route('admin.products.index', ['filter' => ['name' => 'run'], 'page' => 2, 'tab' => ['trashed' => 'without']]);

    from($list)->delete(route('admin.products.destroy', $product))->assertRedirect($list);
});

it('goes to the index after a delete from the show page', function (): void {
    actingAsAdmin();
    $product = Product::factory()->create();

    from(route('admin.products.show', $product))
        ->delete(route('admin.products.destroy', $product))
        ->assertRedirect(route('admin.products.index'));
});

it('goes to the index after a delete with no previous page', function (): void {
    actingAsAdmin();
    $product = Product::factory()->create();

    $this->delete(route('admin.products.destroy', $product))->assertRedirect(route('admin.products.index'));
});

it('flashes an Undo that bulk-restores the deleted ids', function (): void {
    actingAsAdmin();
    $a = Product::factory()->create();
    $b = Product::factory()->create();

    from(route('admin.products.index'))
        ->delete(route('admin.products.bulk-destroy'), ['ids' => [$a->uuid, $b->uuid]])
        ->assertRedirect(route('admin.products.index'));

    $action = undoToast()['action'];

    expect($action['label'])->toBe('Undo')
        ->and($action['url'])->toBe(route('admin.products.bulk-restore'))
        ->and($action['method'])->toBe('patch')
        ->and($action['data']['ids'])->toEqualCanonicalizing([$a->uuid, $b->uuid]);
});

it('leaves rows that were already trashed out of the bulk Undo', function (): void {
    actingAsAdmin();
    $live = Product::factory()->create();
    $trashed = Product::factory()->create();
    $trashed->delete();

    from(route('admin.products.index'))
        ->delete(route('admin.products.bulk-destroy'), ['ids' => [$live->uuid, $trashed->uuid]])
        ->assertRedirect();

    expect(undoToast()['message'])->toBe('1 product(s) deleted.')
        ->and(undoToast()['action']['data']['ids'])->toBe([$live->uuid]);
});

it('restores the selected products with a bulk restore', function (): void {
    actingAsAdmin();
    $a = Product::factory()->create();
    $b = Product::factory()->create();
    $a->delete();
    $b->delete();

    from(route('admin.products.index'))
        ->patch(route('admin.products.bulk-restore'), ['ids' => [$a->uuid, $b->uuid]])
        ->assertRedirect(route('admin.products.index'));

    expect(Product::query()->count())->toBe(2)
        ->and(undoToast()['message'])->toBe('2 product(s) restored.');
});

it('needs the delete permission to bulk restore', function (): void {
    $this->actingAs(adminUserWith(['read.products', 'update.products']));
    $product = Product::factory()->create();
    $product->delete();

    $this->patch(route('admin.products.bulk-restore'), ['ids' => [$product->uuid]])->assertForbidden();

    expect($product->fresh()->trashed())->toBeTrue();
});

it('ignores uuids that are not trashed when bulk restoring', function (): void {
    actingAsAdmin();
    $live = Product::factory()->create();
    $gone = Product::factory()->create();
    $gone->delete();

    $this->patch(route('admin.products.bulk-restore'), ['ids' => [$live->uuid, $gone->uuid, fake()->uuid()]])
        ->assertRedirect();

    expect($gone->fresh()->trashed())->toBeFalse()
        ->and(undoToast()['message'])->toBe('1 product(s) restored.');
});

it('rejects ids that are not uuids when bulk restoring', function (): void {
    actingAsAdmin();

    $this->patch(route('admin.products.bulk-restore'), ['ids' => ['not-a-uuid']])
        ->assertSessionHasErrors('ids.0');
});
