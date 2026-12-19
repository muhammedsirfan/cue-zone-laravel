<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Enums\FoundationRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('aborts when the operator declines the confirmation', function (): void {
    $user = User::factory()->create();

    $this->artisan('app:erase-user', ['user' => $user->email])
        ->expectsConfirmation("Permanently erase {$user->email}? This cannot be undone.", 'no')
        ->assertFailed();

    expect($user->refresh()->erased_at)->toBeNull();
});

it('erases with --force', function (): void {
    $user = User::factory()->create();

    $this->artisan('app:erase-user', ['user' => $user->email, '--force' => true])->assertSuccessful();

    expect(User::withTrashed()->find($user->id)->erased_at)->not->toBeNull();
});

it('refuses to erase the super admin', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(makePanelRole(FoundationRole::Admin->value, FoundationPanel::Admin, true));

    $this->artisan('app:erase-user', ['user' => $admin->email, '--force' => true])->assertFailed();

    expect($admin->refresh()->erased_at)->toBeNull();
});

it('resolves a user by uuid and by email', function (): void {
    $user = User::factory()->create();

    $this->artisan('app:erase-user', ['user' => $user->uuid, '--force' => true])->assertSuccessful();

    expect(User::withTrashed()->find($user->id)->erased_at)->not->toBeNull();
});

it('reports no such user cleanly', function (): void {
    $this->artisan('app:erase-user', ['user' => 'nobody@example.com', '--force' => true])->assertFailed();
});

it('writes nothing on --dry-run', function (): void {
    $user = User::factory()->create(['name' => 'Sam Okafor']);

    $this->artisan('app:erase-user', ['user' => $user->email, '--dry-run' => true])->assertSuccessful();

    expect($user->refresh()->name)->toBe('Sam Okafor')->and($user->erased_at)->toBeNull();
});

it('accounts for erase-only sources in the dry run', function (): void {
    $user = User::factory()->create();

    DB::table('password_reset_tokens')->insert([
        'email' => $user->email,
        'token' => Str::random(60),
        'created_at' => now(),
    ]);

    // password_reset_tokens can be erased but never exported, so a dry run built
    // from the exporters would omit it entirely — in the one report an operator
    // reads before an irreversible action.
    $report = app(App\Support\Privacy\UserEraser::class)->erase($user, dryRun: true);

    expect($report->counts)->toHaveKey('password_reset_tokens')
        ->and($report->counts['password_reset_tokens'])->toBe(1);
});
