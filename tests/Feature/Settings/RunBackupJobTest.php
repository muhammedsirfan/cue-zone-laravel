<?php

declare(strict_types=1);

use App\Events\BackupStatusUpdated;
use App\Jobs\RunBackupJob;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

it('keeps only one backup on the queue for an hour', function (): void {
    $job = new RunBackupJob(new User);

    expect($job)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($job->uniqueFor())->toBe(3600);
});

it('runs the backup in isolated mode', function (): void {
    $user = User::factory()->create();

    Event::fake();
    Notification::fake();
    Artisan::spy();

    new RunBackupJob($user)->handle();

    Artisan::shouldHaveReceived('call')->once()->with('backup:run', ['--isolated' => 2]);
});

it('reports a backup that is already running instead of claiming success', function (): void {
    $user = User::factory()->create();

    Event::fake();
    Notification::fake();
    Artisan::shouldReceive('call')->once()->andReturn(2);

    new RunBackupJob($user)->handle();

    Event::assertDispatched(BackupStatusUpdated::class, fn (BackupStatusUpdated $event): bool => $event->status === 'failed');
});
