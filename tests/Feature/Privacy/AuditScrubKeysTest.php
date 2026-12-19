<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Privacy\UserEraser;
use App\Support\ProjectConfig;
use OwenIt\Auditing\Models\Audit;

/** @param array<string, mixed> $values */
function auditWithValues(User $causer, User $about, array $values): Audit
{
    return Audit::query()->create([
        'user_type' => $causer->getMorphClass(),
        'user_id' => $causer->id,
        'event' => 'updated',
        'auditable_type' => $about->getMorphClass(),
        'auditable_id' => $about->id,
        'old_values' => [],
        'new_values' => $values,
        'url' => 'https://app.test/admin/users',
    ]);
}

it('redacts a configured key on the erased subject own rows', function (): void {
    config()->set('project.privacy.scrub.keys', ['phone', 'national_id']);
    ProjectConfig::merge(config());

    $user = User::factory()->create();
    $audit = auditWithValues($user, $user, ['phone' => '+15550100', 'national_id' => 12345, 'note' => 'keep']);

    app(UserEraser::class)->erase($user);

    expect($audit->refresh()->new_values)->toBe(['phone' => '[erased]', 'national_id' => '[erased]', 'note' => 'keep']);
});

it('leaves the same key alone on a row about someone else', function (): void {
    config()->set('project.privacy.scrub.keys', ['phone']);
    ProjectConfig::merge(config());

    $actor = User::factory()->create();
    $colleague = User::factory()->create();
    $audit = auditWithValues($actor, $colleague, ['phone' => '+15550199']);

    app(UserEraser::class)->erase($actor);

    expect($audit->refresh()->new_values['phone'])->toBe('+15550199');
});

it('keeps today matching when no key is configured', function (): void {
    $user = User::factory()->create(['name' => 'Zoe Carter', 'email' => 'zoe@example.com']);
    $audit = auditWithValues($user, $user, [
        'phone' => '+15550100',
        'name' => 'Zoe Carter',
        'owner_name' => 'Zoe Carter',
        'filename' => 'Zoe Carter',
        'email' => 'zoe@example.com',
    ]);

    app(UserEraser::class)->erase($user);

    expect($audit->refresh()->new_values)->toBe([
        'phone' => '+15550100',
        'name' => 'Deleted user',
        'owner_name' => 'Deleted user',
        'filename' => 'Zoe Carter',
        'email' => '[erased]',
    ]);
});

it('appends project name and email keys to the defaults', function (): void {
    config()->set('project.privacy.scrub.name_keys', ['display']);
    config()->set('project.privacy.scrub.email_keys', ['*_mail']);
    ProjectConfig::merge(config());

    expect(config('privacy.scrub.name_keys'))->toBe(['name', 'username', '*_name', 'display'])
        ->and(config('privacy.scrub.email_keys'))->toBe(['email', '*_email', '*_mail']);
});

it('scrubs representative default keys exactly as before', function (): void {
    $user = User::factory()->create(['name' => 'Zoe Carter', 'email' => 'zoe@example.com']);
    $audit = auditWithValues($user, $user, [
        'name' => 'Zoe Carter',
        'username' => 'Zoe Carter',
        'first_name' => 'Zoe Carter',
        'email' => 'zoe@example.com',
        'work_email' => 'zoe@example.com',
        'display_name' => 'Zoe Carter',
        'other' => 'Zoe Carter',
        'other_mail' => 'zoe@example.com',
    ]);

    app(UserEraser::class)->erase($user);

    expect($audit->refresh()->new_values)->toBe([
        'name' => 'Deleted user',
        'username' => 'Deleted user',
        'first_name' => 'Deleted user',
        'email' => '[erased]',
        'work_email' => '[erased]',
        'display_name' => 'Deleted user',
        'other' => 'Zoe Carter',
        'other_mail' => 'zoe@example.com',
    ]);
});

it('redacts a configured key nested inside other values', function (): void {
    config()->set('project.privacy.scrub.keys', ['phone']);
    ProjectConfig::merge(config());

    $user = User::factory()->create();
    $audit = auditWithValues($user, $user, ['profile' => ['contact' => ['phone' => '+15550100', 'city' => 'Lyon']]]);

    app(UserEraser::class)->erase($user);

    expect($audit->refresh()->new_values)->toBe(['profile' => ['contact' => ['phone' => '[erased]', 'city' => 'Lyon']]]);
});

it('redacts a configured key whose value is an array', function (): void {
    config()->set('project.privacy.scrub.keys', ['address']);
    ProjectConfig::merge(config());

    $user = User::factory()->create();
    $audit = auditWithValues($user, $user, ['address' => ['line1' => '1 Main St', 'city' => 'Lyon'], 'note' => 'keep']);

    app(UserEraser::class)->erase($user);

    expect($audit->refresh()->new_values)->toBe(['address' => '[erased]', 'note' => 'keep']);
});

it('ignores empty and bare wildcard patterns and still honours a suffix pattern', function (): void {
    config()->set('project.privacy.scrub.keys', ['*', '', '*name', '*_x']);
    ProjectConfig::merge(config());

    $user = User::factory()->create();
    $audit = auditWithValues($user, $user, ['note' => 'keep', 'filename' => 'a.txt', 'hostname' => 'h', 'ref_x' => '1']);

    app(UserEraser::class)->erase($user);

    expect($audit->refresh()->new_values)->toBe(['note' => 'keep', 'filename' => 'a.txt', 'hostname' => 'h', 'ref_x' => '[erased]']);
});

it('harvests historical names from configured exact name keys', function (): void {
    config()->set('project.privacy.scrub.name_keys', ['nickname']);
    ProjectConfig::merge(config());

    $user = User::factory()->create(['name' => 'Zoe Carter']);
    auditWithValues($user, $user, ['nickname' => 'Zozo']);
    $other = auditWithValues($user, $user, ['nickname' => 'Zozo', 'name' => 'Zoe Carter']);

    app(UserEraser::class)->erase($user);

    expect($other->refresh()->new_values)->toBe(['nickname' => 'Deleted user', 'name' => 'Deleted user']);
});
