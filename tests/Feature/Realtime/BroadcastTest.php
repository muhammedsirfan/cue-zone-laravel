<?php

declare(strict_types=1);

use App\Enums\FoundationEntity;
use App\Enums\FoundationPanel;
use App\Events\BackupStatusUpdated;
use App\Models\User;
use App\Models\UserDevice;
use App\Notifications\BackupCompleted;
use Illuminate\Database\Eloquent\BroadcastableModelEventOccurred;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    // The suite broadcasts to the `null` driver so model events never reach the
    // network (see phpunit.xml). These tests need a signable connection, so
    // they swap it back — and because `Broadcast::channel()` registers its
    // callbacks on whichever driver was default at boot, routes/channels.php
    // has to run again to register them on the driver we just switched to.
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-id',
    ]);

    require base_path('routes/channels.php');
});

it('broadcasts on the initiating user private channel', function (): void {
    $user = User::factory()->create();

    $event = new BackupStatusUpdated($user, 'success', 'Backup completed successfully.');

    expect($event->broadcastOn()[0]->name)->toBe("private-App.Models.User.{$user->id}")
        ->and($event->broadcastAs())->toBe('BackupStatusUpdated')
        ->and($event->broadcastWith())->toBe([
            'status' => 'success',
            'message' => 'Backup completed successfully.',
        ]);
});

it('authorizes a user on their own private channel', function (): void {
    $user = User::factory()->create();

    actingAs($user);

    postJson('/broadcasting/auth', [
        'socket_id' => '1234.1234',
        'channel_name' => "private-App.Models.User.{$user->id}",
    ])->assertOk();
});

it('rejects a user on another user private channel', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();

    actingAs($user);

    postJson('/broadcasting/auth', [
        'socket_id' => '1234.1234',
        'channel_name' => "private-App.Models.User.{$other->id}",
    ])->assertForbidden();
});

it('broadcasts model lifecycle events on the shared entity channel', function (): void {
    Event::fake([BroadcastableModelEventOccurred::class]);

    $attributes = UserDevice::factory()->make(['user_id' => User::factory()->create()->id])->getAttributes();
    unset($attributes['id']);

    $record = new BroadcastProbe;
    $record->forceFill($attributes)->save();

    Event::assertDispatched(
        BroadcastableModelEventOccurred::class,
        fn (BroadcastableModelEventOccurred $event): bool => $event->broadcastOn()[0]->name === 'private-entity.devices'
            // Named by verb alone, so a generic table can subscribe without
            // knowing which model class backs the entity.
            && $event->broadcastAs() === 'created'
            // Only the key travels; subscribers re-fetch through Inertia.
            && $event->broadcastWith() === ['id' => $record->getKey()],
    );
});

it('authorizes a user on an entity channel they can read', function (): void {
    actingAsAdmin();

    postJson('/broadcasting/auth', [
        'socket_id' => '1234.1234',
        'channel_name' => 'private-entity.devices',
    ])->assertOk();
});

it('rejects a user on an entity channel they cannot read', function (): void {
    $user = User::factory()->create();

    // A role that can read devices and nothing else — permissions come from
    // the role, so the role itself has to be narrowed.
    $role = makePanelRole('viewer', FoundationPanel::Admin, level: 1);
    $role->syncPermissions(['read.devices']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $user->assignRole($role);

    actingAs($user);

    postJson('/broadcasting/auth', [
        'socket_id' => '1234.1234',
        'channel_name' => 'private-entity.users',
    ])->assertForbidden();
});

it('rejects an unknown entity channel', function (): void {
    actingAsAdmin();

    postJson('/broadcasting/auth', [
        'socket_id' => '1234.1234',
        'channel_name' => 'private-entity.not-an-entity',
    ])->assertForbidden();
});

it('sends the backup outcome as a broadcast notification', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    $user->notify(new BackupCompleted(true, 'Backup completed successfully.'));

    Notification::assertSentTo($user, BackupCompleted::class, fn (BackupCompleted $notification): bool => $notification->via($user) === ['broadcast']
        && $notification->broadcastType() === 'BackupCompleted'
        && $notification->toBroadcast($user)->data === [
            'status' => 'success',
            'message' => 'Backup completed successfully.',
            'action' => ['label' => 'View backups', 'url' => route('backups.edit')],
        ]);
});

it('delivers broadcast notifications on the user private channel', function (): void {
    $user = User::factory()->create();

    $event = new BroadcastNotificationCreated(
        $user,
        new BackupCompleted(false, 'Backup failed.'),
        ['status' => 'failed', 'message' => 'Backup failed.'],
    );

    expect($event->broadcastOn()[0]->name)->toBe("private-App.Models.User.{$user->id}");
});

/**
 * A stand-in for a model that opts into entity broadcasting. Bound to a
 * foundation table so the trait can be exercised without a real model carrying
 * broadcast behaviour purely for the sake of this test.
 */
#[Illuminate\Database\Eloquent\Attributes\Unguarded]
#[Illuminate\Database\Eloquent\Attributes\Table(name: 'user_devices')]
final class BroadcastProbe extends Illuminate\Database\Eloquent\Model
{
    use App\Traits\BroadcastsToEntity;
    use App\Traits\HasUuid;

    public function broadcastEntity(): App\Contracts\Entity
    {
        return FoundationEntity::Devices;
    }
}
