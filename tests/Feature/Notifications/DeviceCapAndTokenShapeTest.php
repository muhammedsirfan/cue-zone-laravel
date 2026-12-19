<?php

declare(strict_types=1);

use App\Jobs\RetryTopicUnsubscribe;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\User;
use App\Models\UserDevice;
use App\Rules\FcmDeviceToken;
use App\Support\Fcm\FcmService;
use App\Support\Fcm\PushMessage;
use App\Support\Notifications\TopicSubscriber;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

function postDeviceTo(string $route, string $token, string $deviceId = 'dev-1'): TestResponse
{
    $payload = ['device_id' => $deviceId, 'token' => $token, 'platform' => 'android'];

    return match ($route) {
        'customer' => postJson('/api/v1/customer/devices', $payload, customerHeaders(Customer::factory()->create())),
        'staff-api' => postJson('/api/v1/devices', $payload, [
            'Authorization' => 'Bearer '.User::factory()->create()->createToken('t')->plainTextToken,
        ]),
        'internal' => actingAs(User::factory()->create())->postJson(route('devices.register'), $payload),
    };
}

/**
 * @return array<int, string> every log line written while $callback runs, as one string each
 */
function capturedLogs(Closure $callback): array
{
    $lines = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$lines): void {
        $lines[] = $event->message.' '.json_encode($event->context);
    });

    $callback();

    return $lines;
}

dataset('device routes', ['customer', 'staff-api', 'internal']);

it('judges the token rule at every length boundary', function (string $token, bool $valid): void {
    $passes = Validator::make(['token' => $token], ['token' => [new FcmDeviceToken]])->passes();

    expect($passes)->toBe($valid);
})->with([
    '21 characters' => [str_repeat('a', 21), false],
    '22 characters' => [str_repeat('a', 22), true],
    '22 with a dot' => [str_repeat('a', 10).'.'.str_repeat('a', 11), false],
    '22 with a colon' => [str_repeat('a', 10).':'.str_repeat('a', 11), false],
    '22 of dash and underscore' => [str_repeat('-', 11).str_repeat('_', 11), true],
    '23 characters' => [str_repeat('a', 23), false],
    '63 characters' => [str_repeat('a', 63), false],
    '64 characters' => [str_repeat('a', 64), true],
    '64 with a dot' => [str_repeat('a', 63).'.', true],
    '4096 characters' => [str_repeat('a', 4096), true],
    '4097 characters' => [str_repeat('a', 4097), false],
]);

it('enforces the boundaries on every register route', function (string $route): void {
    postDeviceTo($route, str_repeat('b', 22))->assertSuccessful();
    postDeviceTo($route, str_repeat('b', 64))->assertSuccessful();
    postDeviceTo($route, str_repeat('b', 4096))->assertSuccessful();
    postDeviceTo($route, str_repeat('b', 21))->assertUnprocessable()->assertJsonValidationErrors('token');
    postDeviceTo($route, str_repeat('b', 4097))->assertUnprocessable()->assertJsonValidationErrors('token');
})->with('device routes');

it('refreshes token_refreshed_at when an installation id registers again', function (): void {
    $customer = Customer::factory()->create();
    $fid = Str::random(22);

    $this->travelTo(now()->subDays(10));
    CustomerDevice::register($customer, ['device_id' => 'd', 'token' => $fid, 'platform' => 'android']);
    $this->travelBack();

    $device = CustomerDevice::register($customer, ['device_id' => 'd', 'token' => $fid, 'platform' => 'android']);

    expect(CustomerDevice::query()->count())->toBe(1)
        ->and($device->refresh()->token_refreshed_at->isToday())->toBeTrue();

    $user = User::factory()->create();
    $this->travelTo(now()->subDays(10));
    UserDevice::register($user, ['device_id' => 'd', 'token' => $fid.'x', 'platform' => 'android']);
    $this->travelBack();

    $staff = UserDevice::register($user, ['device_id' => 'd', 'token' => $fid.'x', 'platform' => 'android']);

    expect($staff->refresh()->token_refreshed_at->isToday())->toBeTrue();
});

it('evicts the oldest last_used_at first, nulls before dates, and ties by lowest id', function (): void {
    fakeMessaging();
    config(['push.max_devices_per_owner' => 3]);
    $customer = Customer::factory()->create();
    $at = now()->subDay()->startOfSecond();

    $tieFirst = CustomerDevice::factory()->create(['customer_id' => $customer->id, 'last_used_at' => $at]);
    $tieSecond = CustomerDevice::factory()->create(['customer_id' => $customer->id, 'last_used_at' => $at]);
    $never = CustomerDevice::factory()->create(['customer_id' => $customer->id, 'last_used_at' => null]);

    // 4 devices with a cap of 3: the null one goes.
    $a = CustomerDevice::register($customer, ['device_id' => 'a', 'token' => Str::random(22), 'platform' => 'android']);

    expect(CustomerDevice::query()->find($never->id))->toBeNull()
        ->and(CustomerDevice::query()->where('customer_id', $customer->id)->count())->toBe(3);

    // Now two over: tie goes lowest id first, then the next tied one.
    config(['push.max_devices_per_owner' => 2]);
    $b = CustomerDevice::register($customer, ['device_id' => 'b', 'token' => Str::random(22), 'platform' => 'android']);

    expect(CustomerDevice::query()->find($tieFirst->id))->toBeNull()
        ->and(CustomerDevice::query()->find($tieSecond->id))->toBeNull()
        ->and(CustomerDevice::query()->where('customer_id', $customer->id)->pluck('id')->all())
        ->toEqualCanonicalizing([$a->id, $b->id]);
});

it('never evicts the device that just registered, even with a null last_used_at history', function (): void {
    fakeMessaging();
    config(['push.max_devices_per_owner' => 1]);
    $customer = Customer::factory()->create();
    CustomerDevice::factory()->create(['customer_id' => $customer->id, 'last_used_at' => now()->addYear()]);

    $fresh = CustomerDevice::register($customer, ['device_id' => 'new', 'token' => Str::random(22), 'platform' => 'android']);

    expect(CustomerDevice::query()->where('customer_id', $customer->id)->pluck('id')->all())->toBe([$fresh->id]);
});

it('treats a cap of zero as one and keeps the new device', function (): void {
    fakeMessaging();
    config(['push.max_devices_per_owner' => 0]);
    $user = User::factory()->create();
    UserDevice::factory()->create(['user_id' => $user->id]);

    $fresh = UserDevice::register($user, ['device_id' => 'new', 'token' => Str::random(22), 'platform' => 'android']);

    expect(UserDevice::query()->where('user_id', $user->id)->pluck('id')->all())->toBe([$fresh->id]);
});

it('does not touch another owner, staff or customer, when the cap bites', function (): void {
    fakeMessaging();
    config(['push.max_devices_per_owner' => 1]);
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();

    $theirStaff = UserDevice::factory()->count(3)->create(['user_id' => $otherUser->id, 'last_used_at' => now()->subYear()]);
    $theirCustomer = CustomerDevice::factory()->count(3)->create(['customer_id' => $otherCustomer->id, 'last_used_at' => now()->subYear()]);
    UserDevice::factory()->create(['user_id' => $user->id, 'last_used_at' => now()->subDay()]);
    CustomerDevice::factory()->create(['customer_id' => $customer->id, 'last_used_at' => now()->subDay()]);

    UserDevice::register($user, ['device_id' => 'n', 'token' => Str::random(22), 'platform' => 'android']);
    CustomerDevice::register($customer, ['device_id' => 'n', 'token' => Str::random(22), 'platform' => 'android']);

    expect(UserDevice::query()->where('user_id', $otherUser->id)->count())->toBe(3)
        ->and(CustomerDevice::query()->where('customer_id', $otherCustomer->id)->count())->toBe(3)
        ->and(UserDevice::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(CustomerDevice::query()->where('customer_id', $customer->id)->count())->toBe(1);
});

it('queues a retry and unsubscribes when an evicted device holds a topic Firebase refuses', function (): void {
    fakeMessaging();
    Queue::fake();
    config(['push.max_devices_per_owner' => 1]);
    $customer = Customer::factory()->create();
    $old = CustomerDevice::factory()->create([
        'customer_id' => $customer->id,
        'last_used_at' => now()->subDay(),
        'topics' => ['customer.marketing'],
    ]);
    messagingSpy()->refusedTokens[$old->token] = 'INTERNAL';

    CustomerDevice::register($customer, ['device_id' => 'new', 'token' => Str::random(22), 'platform' => 'android']);

    Queue::assertPushed(RetryTopicUnsubscribe::class, fn (RetryTopicUnsubscribe $job): bool => $job->token === $old->token);
});

it('gives up after the job tries and logs only a hash of the token', function (): void {
    fakeMessaging();
    $token = 'cAbC123_-xYz9876543210';
    messagingSpy()->refusedTokens[$token] = 'INTERNAL';
    $job = new RetryTopicUnsubscribe($token, ['customer.marketing']);

    expect($job->tries)->toBe(5)
        ->and($job->backoff())->toHaveCount(4);

    $lines = capturedLogs(function () use ($job): void {
        expect(fn () => $job->handle(app(FcmService::class)))->toThrow(RuntimeException::class);

        $job->failed(new RuntimeException('x'));
    });

    $logged = implode("\n", $lines);

    expect($logged)->toContain('Gave up unsubscribing')
        ->toContain('sha256:'.mb_substr(hash('sha256', $token), 0, 12))
        ->not->toContain($token);
});

it('never writes a raw token to any log line across failing sends and topic changes', function (): void {
    $fid = 'cAbC123_-xYz9876543210';
    $long = Str::random(40).':APA91b'.Str::random(100);

    fakeMessaging(static fn (string $token): Kreait\Firebase\Messaging\SendReport => tokenDead($token));
    messagingSpy()->refusedTokens = [$fid => 'INVALID_ARGUMENT', $long => 'INTERNAL'];

    $lines = capturedLogs(function () use ($fid, $long): void {
        $fcm = app(FcmService::class);
        $fcm->sendToTokens([$fid, $long], new PushMessage(title: 'T', body: 'B'));
        $fcm->subscribeToTopic('news', [$fid, $long]);
        $fcm->unsubscribeFromTopic('news', [$fid, $long]);
        $fcm->syncTopics($fid, ['a'], ['b']);
    });

    expect($lines)->not->toBeEmpty();

    foreach ($lines as $line) {
        expect($line)->not->toContain($fid)->not->toContain($long)->not->toContain(mb_substr($long, 0, 12));
    }
});

it('does nothing at Firebase and stores nothing different while push is disabled', function (): void {
    Queue::fake();
    config(['push.enabled' => false, 'push.max_devices_per_owner' => 1]);
    $customer = Customer::factory()->create();
    $old = CustomerDevice::factory()->create([
        'customer_id' => $customer->id,
        'last_used_at' => now()->subDay(),
        'topics' => ['customer.marketing'],
    ]);

    $fcm = app(FcmService::class);

    expect($fcm->subscribeToTopic('news', ['a']))->toBe([])
        ->and($fcm->unsubscribeFromTopic('news', ['a']))->toBe([])
        ->and($fcm->syncTopics('a', ['x'], ['y']))->toBe(['y'])
        ->and(app(TopicSubscriber::class)->unsubscribeDevice($old))->toBe([]);

    $fresh = CustomerDevice::register($customer, ['device_id' => 'new', 'token' => Str::random(22), 'platform' => 'android']);

    Queue::assertNothingPushed();

    // The cap still applies, and the new row holds no topics it never subscribed to.
    expect(CustomerDevice::query()->find($old->id))->toBeNull()
        ->and($fresh->refresh()->topics)->toBeNull();
});

it('keeps staff and customer topics untouched while push is disabled', function (): void {
    Queue::fake();
    config(['push.enabled' => false]);
    $user = User::factory()->create();
    $device = UserDevice::factory()->create(['user_id' => $user->id, 'topics' => ['staff.x']]);

    app(TopicSubscriber::class)->syncUser($user);
    app(TopicSubscriber::class)->releaseDevice($device);

    Queue::assertNothingPushed();
    expect($device->refresh()->topics)->toBe(['staff.x']);
});
