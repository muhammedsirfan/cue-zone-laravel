<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Enums\ProjectPanel;
use App\Support\Panels;

it('lists every foundation and project panel', function (): void {
    $all = Panels::all();

    foreach (FoundationPanel::cases() as $case) {
        expect($all)->toContain($case);
    }

    foreach (ProjectPanel::cases() as $case) {
        expect($all)->toContain($case);
    }

    expect($all)->toHaveCount(count(FoundationPanel::cases()) + count(ProjectPanel::cases()));
});

it('resolves the admin panel by value', function (): void {
    expect(Panels::tryFrom('admin'))->toBe(FoundationPanel::Admin);
});

it('returns null for an unknown panel', function (): void {
    expect(Panels::tryFrom('not-a-panel'))->toBeNull();
});

it('never defines the same value twice across the two enums', function (): void {
    $values = Panels::values();

    expect($values)->toBe(array_unique($values));
});
