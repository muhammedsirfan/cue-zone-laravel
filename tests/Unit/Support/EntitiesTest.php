<?php

declare(strict_types=1);

use App\Enums\FoundationEntity;
use App\Enums\ProjectEntity;
use App\Support\Entities;

it('lists every foundation and project entity', function (): void {
    $all = Entities::all();

    foreach (FoundationEntity::cases() as $case) {
        expect($all)->toContain($case);
    }

    foreach (ProjectEntity::cases() as $case) {
        expect($all)->toContain($case);
    }

    expect($all)->toHaveCount(count(FoundationEntity::cases()) + count(ProjectEntity::cases()));
});

it('resolves a foundation entity by value', function (): void {
    expect(Entities::tryFrom('users'))->toBe(FoundationEntity::Users);
});

it('resolves a project entity by value', function (): void {
    foreach (ProjectEntity::cases() as $case) {
        expect(Entities::tryFrom($case->value))->toBe($case);
    }
})->skip(ProjectEntity::cases() === [], 'No project entities are defined.');

it('returns null for an unknown entity', function (): void {
    expect(Entities::tryFrom('not-an-entity'))->toBeNull();
});

// A project re-declaring a foundation value would silently shadow it in every
// permission name, so the resolver must never see a duplicate.
it('never defines the same value twice across the two enums', function (): void {
    $values = Entities::values();

    expect($values)->toBe(array_unique($values));
});
