<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Privacy\UserDataExporter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

// `UserDataExporter` is well covered; the command that actually writes the
// access response was not covered at all.

// A directory of its own per test: the command writes to a real path, and two
// parallel workers sharing one would delete each other's files mid-run.
beforeEach(function (): void {
    config(['privacy.export_path' => storage_path('app/testing/exports-'.Str::random(16))]);
});

afterEach(function (): void {
    File::deleteDirectory((string) config('privacy.export_path'));
});

it('writes the export where the pruner can find it', function (): void {
    $user = User::factory()->create(['email' => 'subject@example.com']);

    $this->artisan('app:export-user', ['user' => 'subject@example.com'])->assertSuccessful();

    $path = config('privacy.export_path').'/'.app(UserDataExporter::class)->filename($user);

    expect(File::exists($path))->toBeTrue()
        // The pruner filters on *.json; a filename that stopped matching would
        // silently stop these being reaped.
        ->and($path)->toEndWith('.json');

    $payload = json_decode(File::get($path), true, 32, JSON_THROW_ON_ERROR);

    expect($payload['subject']['email'])->toBe('subject@example.com')
        ->and($payload)->toHaveKey('data');
});

it('honours an explicit path', function (): void {
    User::factory()->create(['email' => 'subject@example.com']);
    $path = config('privacy.export_path').'/custom/response.json';

    $this->artisan('app:export-user', ['user' => 'subject@example.com', '--path' => $path])
        ->assertSuccessful();

    expect(File::exists($path))->toBeTrue();
});

it('reports an unknown user rather than writing an empty file', function (): void {
    $this->artisan('app:export-user', ['user' => 'nobody@example.com'])->assertFailed();

    expect(File::isDirectory((string) config('privacy.export_path')))->toBeFalse();
});
