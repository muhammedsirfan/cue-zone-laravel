<?php

declare(strict_types=1);

use App\Enums\ActionEnum;
use App\Enums\FoundationEntity;
use App\Enums\PermissionEnum;

// The sidebar and the ⌘K palette gate each entry on `{action}.{entity}` and fail
// closed, so an entry pointed at an action its entity never declares is a
// permission string nothing seeds — and the destination disappears for every
// user, with no error anywhere. Dashboard shipped exactly that way: gated on
// `read.dashboard` while only `access.dashboard` exists.
it('only defines permissions for actions the entity actually declares', function (): void {
    foreach ([FoundationEntity::Dashboard, FoundationEntity::Settings] as $entity) {
        expect($entity->actions())->toBe([ActionEnum::Access]);
        expect(PermissionEnum::all())->toContain("access.{$entity->value}")
            ->not->toContain("read.{$entity->value}");
    }
});

// Settings is granted per role, not assumed: the section is not the same surface
// for everyone, so a main user must be able to withhold it from a sub-role.
it('lets a main user delegate the settings section', function (): void {
    expect(PermissionEnum::delegatable())->toContain('access.settings');
});

// A delegatable name that is never seeded cannot be granted to anything, so the
// role matrix would offer a checkbox that silently does nothing.
it('never offers a delegatable permission that is not seeded', function (): void {
    expect(array_diff(PermissionEnum::delegatable(), PermissionEnum::all()))->toBe([]);
});
