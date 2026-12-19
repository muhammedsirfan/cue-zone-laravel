<?php

declare(strict_types=1);

use App\Helpers\Toast;
use Inertia\Support\SessionKey;

/**
 * The payload `use-flash-toast` reads out of Inertia's flash bag.
 *
 * @return array<string, mixed>
 */
function flashedToast(): array
{
    return session()->get(SessionKey::FLASH_DATA, [])['toast'] ?? [];
}

it('flashes the type and message for every level', function (string $level, string $type): void {
    Toast::{$level}("A {$level} message.");

    expect(flashedToast())->toBe(['type' => $type, 'message' => "A {$level} message."]);
})->with([
    ['success', 'success'],
    ['error', 'error'],
    ['warning', 'warning'],
    ['info', 'info'],
]);

it('omits the action key entirely when no action is given', function (): void {
    Toast::success('Saved.');

    expect(flashedToast())->not->toHaveKey('action');
});

it('flashes an action so the toast can render a button', function (): void {
    Toast::success('Product deleted.', [
        'label' => 'View products',
        'url' => '/dashboard/products',
    ]);

    expect(flashedToast())->toBe([
        'type' => 'success',
        'message' => 'Product deleted.',
        'action' => ['label' => 'View products', 'url' => '/dashboard/products'],
    ]);
});

it('keeps an action method only when one is given', function (): void {
    Toast::success('Deleted.', ['label' => 'Undo', 'url' => '/restore', 'method' => 'patch']);

    expect(flashedToast()['action'])->toBe(['label' => 'Undo', 'url' => '/restore', 'method' => 'patch']);

    Toast::success('Deleted.', ['label' => 'View', 'url' => '/list']);

    expect(flashedToast()['action'])->not->toHaveKey('method');
});
