<?php

declare(strict_types=1);

use App\Jobs\RetryTopicUnsubscribe;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\Notifications\TopicSubscriber;
use App\Support\Privacy\CustomerEraser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

use function Pest\Laravel\artisan;

it('queues a retry for the topics a refused unsubscribe left behind when the eraser deletes the device', function (): void {
    fakeMessaging();
    Queue::fake();
    $customer = Customer::factory()->create();
    $device = CustomerDevice::factory()->create(['customer_id' => $customer->id, 'topics' => ['customer.marketing']]);
    messagingSpy()->refusedTokens[$device->token] = 'INTERNAL';

    app(CustomerEraser::class)->erase($customer);

    expect(CustomerDevice::query()->count())->toBe(0);

    Queue::assertPushed(RetryTopicUnsubscribe::class, fn (RetryTopicUnsubscribe $job): bool => $job->token === $device->token
        && $job->topics === ['customer.marketing']);
});

it('queues nothing when every unsubscribe succeeded', function (): void {
    fakeMessaging();
    Queue::fake();
    $device = CustomerDevice::factory()->create(['topics' => ['customer.marketing']]);

    app(TopicSubscriber::class)->releaseDevice($device);

    Queue::assertNothingPushed();
});

it('queues nothing while push is off', function (): void {
    config(['push.enabled' => false]);
    Queue::fake();
    $device = CustomerDevice::factory()->create(['topics' => ['customer.marketing']]);

    app(TopicSubscriber::class)->releaseDevice($device);

    Queue::assertNothingPushed();
});

it('stores the stuck topics on an orphaned device so a later resync retries them', function (): void {
    fakeMessaging();
    $device = CustomerDevice::factory()->create(['topics' => ['customer.marketing']]);
    messagingSpy()->refusedTokens[$device->token] = 'INTERNAL';

    Schema::disableForeignKeyConstraints();
    DB::table('customers')->where('id', $device->customer_id)->delete();
    Schema::enableForeignKeyConstraints();

    artisan('customers:resync-topics')->assertSuccessful();

    expect($device->refresh()->topics)->toBe(['customer.marketing']);

    messagingSpy()->refusedTokens = [];
    artisan('customers:resync-topics')->assertSuccessful();

    expect($device->refresh()->topics)->toBe([]);
});

it('unsubscribes the token from every stuck topic when the job runs', function (): void {
    fakeMessaging();

    dispatch_sync(new RetryTopicUnsubscribe('token-1', ['customer.marketing', 'customer.account']));

    expect(messagingSpy()->topicUnsubscriptions)->toHaveCount(2);
});

it('fails the job while Firebase still refuses, and logs once it gives up', function (): void {
    fakeMessaging();
    Log::spy();
    messagingSpy()->refusedTokens['token-1'] = 'INTERNAL';
    $job = new RetryTopicUnsubscribe('token-1', ['customer.marketing']);

    expect(fn () => $job->handle(app(App\Support\Fcm\FcmService::class)))->toThrow(RuntimeException::class);

    $job->failed(new RuntimeException('x'));

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context): bool => ! str_contains(json_encode($context), 'token-1'))
        ->atLeast()->once();
});

it('deletes the least recently used device instead of refusing past the cap', function (): void {
    fakeMessaging();
    config(['push.max_devices_per_owner' => 2]);
    $customer = Customer::factory()->create();
    $oldest = CustomerDevice::factory()->create(['customer_id' => $customer->id, 'last_used_at' => now()->subDays(3)]);
    $newer = CustomerDevice::factory()->create(['customer_id' => $customer->id, 'last_used_at' => now()->subDay()]);
    $other = CustomerDevice::factory()->create(['last_used_at' => now()->subYear()]);

    $fresh = CustomerDevice::register($customer, ['device_id' => 'new', 'token' => Str::random(22), 'platform' => 'android']);

    expect(CustomerDevice::query()->where('customer_id', $customer->id)->pluck('id')->all())
        ->toEqualCanonicalizing([$newer->id, $fresh->id])
        ->and(CustomerDevice::query()->find($oldest->id))->toBeNull()
        ->and(CustomerDevice::query()->find($other->id))->not->toBeNull();
});

it('applies the cap to staff devices and leaves a re-registration alone', function (): void {
    fakeMessaging();
    config(['push.max_devices_per_owner' => 1]);
    $user = User::factory()->create();

    $first = UserDevice::register($user, ['device_id' => 'a', 'token' => Str::random(22), 'platform' => 'android']);
    UserDevice::register($user, ['device_id' => 'a', 'token' => Str::random(22), 'platform' => 'android']);

    expect(UserDevice::query()->where('user_id', $user->id)->count())->toBe(1);

    UserDevice::register($user, ['device_id' => 'b', 'token' => Str::random(22), 'platform' => 'android']);

    expect(UserDevice::query()->where('user_id', $user->id)->pluck('device_id')->all())->toBe(['b'])
        ->and(UserDevice::query()->find($first->id))->toBeNull();
});
