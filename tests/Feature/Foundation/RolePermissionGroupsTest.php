<?php

declare(strict_types=1);

use App\Enums\ActionEnum;
use App\Enums\FoundationEntity;
use App\Support\Entities;
use Inertia\Testing\AssertableInertia as Assert;

it('orders the foundation groups first', function (): void {
    expect(array_slice(Entities::groups(), 0, 4))
        ->toBe(['General', 'Access control', 'Engagement', 'System']);
});

it('gives every entity a label, group and description', function (): void {
    foreach (Entities::all() as $entity) {
        expect($entity->label())->not->toBe('')
            ->and($entity->group())->not->toBe('')
            ->and($entity->description())->not->toBe('');
    }
});

it('gives every action a label, description and kind', function (): void {
    foreach (ActionEnum::cases() as $action) {
        expect($action->label())->not->toBe('')
            ->and($action->description())->not->toBe('')
            ->and($action->kind())->toBeIn(['Records', 'Special']);
    }
});

it('sends the role form grouped permissions', function (): void {
    actingAsAdmin();

    $this->get(route('admin.roles.create'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->missing('permissions')
            ->where('permissionGroups.0.label', 'General')
            ->has('permissionGroups.0.entities.0', fn (Assert $entity): Assert => $entity
                ->where('key', FoundationEntity::Dashboard->value)
                ->where('label', 'Dashboard')
                ->has('description')
                ->has('actions.0', fn (Assert $action): Assert => $action
                    ->where('action', 'access')
                    ->where('name', 'access.dashboard')
                    ->has('id')))
            ->has('permissionActions')
            ->etc());
});

it('lists only actions in use, in column order', function (): void {
    actingAsAdmin();

    $this->get(route('admin.roles.create'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('permissionActions.0.action', 'create')
            ->where('permissionActions.0.kind', 'Records')
            ->etc());
    // Needs a delegatable CRUD entity; the demo's Products was the only one until
    // QUE ZONE adds its own (Phase 3 onwards).
})->group('demo');
