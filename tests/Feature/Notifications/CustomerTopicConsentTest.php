<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Jobs\SyncCustomerTopicsJob;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\CustomerNotificationPreference;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\Fcm\FcmService;
use App\Support\Notifications\TopicSubscriber;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Support\Facades\Queue;
use Kreait\Firebase\Contract\Messaging;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/** @return array{0: Customer, 1: CustomerDevice} A customer with one device subscribed to nothing yet. */
function customerWithDevice(): array
{
    $customer = Customer::factory()->create();
    $device = CustomerDevice::factory()->create(['customer_id' => $customer->id, 'topics' => []]);

    return [$customer, $device];
}

function consentTo(Customer $customer, NotificationCategoryEnum $category, bool $enabled = true): void
{
    CustomerNotificationPreference::factory()->create([
        'customer_id' => $customer->id,
        'channel' => CampaignChannelEnum::Fcm,
        'category' => $category,
        'enabled' => $enabled,
    ]);
}

function runTopicSync(Customer $customer): SyncCustomerTopicsJob
{
    $job = new SyncCustomerTopicsJob($customer->id);
    $job->withFakeQueueInteractions();
    $job->handle(app(TopicSubscriber::class), app(FcmService::class));

    return $job;
}

it('subscribes a customer to no marketing topic until they consent', function (): void {
    fakeMessaging();
    [$customer, $device] = customerWithDevice();

    app(TopicSubscriber::class)->syncCustomer($customer);

    expect($device->refresh()->topics)->toBe([NotificationCategoryEnum::Account->customerTopic()])
        ->and(array_column(messagingSpy()->topicSubscriptions, 'topic'))
        ->not->toContain(NotificationCategoryEnum::Marketing->customerTopic());
});

it('uses customer-namespaced topics, never the staff ones', function (): void {
    fakeMessaging();
    [$customer] = customerWithDevice();
    consentTo($customer, NotificationCategoryEnum::Marketing);

    app(TopicSubscriber::class)->syncCustomer($customer);

    $topics = array_column(messagingSpy()->topicSubscriptions, 'topic');

    expect($topics)->toEqualCanonicalizing(['customer.account', 'customer.marketing']);
});

it('never subscribes a customer to the service or security topics', function (): void {
    [$customer] = customerWithDevice();
    consentTo($customer, NotificationCategoryEnum::Marketing);

    expect(app(TopicSubscriber::class)->topicsForCustomer($customer))
        ->not->toContain('customer.service', 'customer.security');
});

it('queues a sync that subscribes when marketing consent is granted', function (): void {
    fakeMessaging();
    [$customer, $device] = customerWithDevice();

    Queue::fake();

    putJson('/api/v1/customer/me/notification-preferences', [
        'preferences' => [['channel' => 'fcm', 'category' => 'marketing', 'enabled' => true]],
    ], customerHeaders($customer))->assertOk();

    Queue::assertPushed(SyncCustomerTopicsJob::class, fn (SyncCustomerTopicsJob $job): bool => $job->customerId === $customer->id);

    runTopicSync($customer);

    expect($device->refresh()->topics)->toContain('customer.marketing');
});

it('unsubscribes the marketing topic when consent is withdrawn', function (): void {
    fakeMessaging();
    [$customer, $device] = customerWithDevice();
    consentTo($customer, NotificationCategoryEnum::Marketing);
    app(TopicSubscriber::class)->syncCustomer($customer);

    CustomerNotificationPreference::query()->update(['enabled' => false]);
    app(TopicSubscriber::class)->syncCustomer($customer);

    expect($device->refresh()->topics)->toBe(['customer.account'])
        ->and(array_column(messagingSpy()->topicUnsubscriptions, 'topic'))->toContain('customer.marketing');
});

it('keeps the saved choice and retries when Firebase fails', function (): void {
    fakeMessaging();
    [$customer, $device] = customerWithDevice();
    Queue::fake();

    putJson('/api/v1/customer/me/notification-preferences', [
        'preferences' => [['channel' => 'fcm', 'category' => 'marketing', 'enabled' => true]],
    ], customerHeaders($customer))->assertOk();

    $firebase = Mockery::mock(Messaging::class);
    $firebase->shouldReceive('subscribeToTopic')->andThrow(new RuntimeException('Firebase is down.'));
    app()->instance(Messaging::class, $firebase);

    $job = runTopicSync($customer);

    $job->assertReleased();
    expect(CustomerNotificationPreference::query()->where('customer_id', $customer->id)->sole()->enabled)->toBeTrue()
        ->and($device->refresh()->topics)->toBe([]);
});

it('does nothing while push is off, and leaves the stored topics unchanged', function (): void {
    config(['push.enabled' => false]);
    [$customer, $device] = customerWithDevice();
    $device->update(['topics' => ['customer.account']]);
    consentTo($customer, NotificationCategoryEnum::Marketing);

    $job = runTopicSync($customer);

    $job->assertNotReleased();
    expect($device->refresh()->topics)->toBe(['customer.account']);
});

it('unsubscribes a blocked customer from every topic', function (): void {
    fakeMessaging();
    [$customer, $device] = customerWithDevice();
    consentTo($customer, NotificationCategoryEnum::Marketing);
    app(TopicSubscriber::class)->syncCustomer($customer);
    expect($device->refresh()->topics)->not->toBe([]);

    $customer->update(['status' => 0]);
    runTopicSync($customer);

    expect($device->refresh()->topics)->toBe([])
        ->and(array_column(messagingSpy()->topicUnsubscriptions, 'topic'))->toContain('customer.marketing');
});

it('queues a sync when a customer is disabled', function (): void {
    Queue::fake();
    $customer = Customer::factory()->create();

    $customer->update(['status' => 0]);

    Queue::assertPushed(SyncCustomerTopicsJob::class);
});

it('subscribes a newly registered device to the topics its customer consented to', function (): void {
    fakeMessaging();
    $customer = Customer::factory()->create();
    consentTo($customer, NotificationCategoryEnum::Marketing);

    postJson('/api/v1/customer/devices', [
        'device_id' => 'phone-1',
        'token' => str_repeat('t', 150),
        'platform' => 'android',
    ], customerHeaders($customer))->assertCreated();

    expect(CustomerDevice::query()->sole()->topics)->toEqualCanonicalizing(['customer.account', 'customer.marketing']);
});

it('never puts a customer token on a staff topic', function (): void {
    fakeMessaging();
    $customer = Customer::factory()->create();
    $token = str_repeat('c', 150);

    postJson('/api/v1/customer/devices', [
        'device_id' => 'phone-2',
        'token' => $token,
        'platform' => 'android',
    ], customerHeaders($customer))->assertCreated();

    $staffTopics = array_map(fn (NotificationCategoryEnum $category): string => $category->topic(), NotificationCategoryEnum::cases());

    $toStaffTopics = collect(messagingSpy()->topicSubscriptions)
        ->filter(fn (array $subscription): bool => in_array($subscription['topic'], $staffTopics, true) && in_array($token, $subscription['tokens'], true));

    expect($toStaffTopics)->toBeEmpty();
});

it('leaves staff topics unchanged', function (): void {
    fakeMessaging();

    expect(app(TopicSubscriber::class)->topicsFor(User::factory()->create()))
        ->toEqualCanonicalizing(['category-account', 'category-marketing']);
});

it('unsubscribes a token handed from one customer to another from every topic the new owner has not consented to', function (): void {
    fakeMessaging();
    $token = str_repeat('h', 150);
    $first = Customer::factory()->create();
    $second = Customer::factory()->create();
    consentTo($first, NotificationCategoryEnum::Marketing);

    postJson('/api/v1/customer/devices', ['device_id' => 'phone-a', 'token' => $token, 'platform' => 'android'], customerHeaders($first))->assertCreated();
    expect(array_column(messagingSpy()->topicSubscriptions, 'topic'))->toContain('customer.marketing');

    // The first customer signed out without deleting the device; the second signs in on the same phone.
    messagingSpy()->topicUnsubscriptions = [];
    forgetAuthGuards();
    postJson('/api/v1/customer/devices', ['device_id' => 'phone-b', 'token' => $token, 'platform' => 'android'], customerHeaders($second))->assertCreated();

    $unsubscribed = collect(messagingSpy()->topicUnsubscriptions)
        ->filter(fn (array $call): bool => in_array($token, $call['tokens'], true))
        ->pluck('topic');

    expect($unsubscribed)->toContain('customer.marketing', 'category-account', 'category-marketing')
        ->and(CustomerDevice::query()->sole()->topics)->toBe(['customer.account']);
});

it('moves a token between a staff device and a customer device without leaving the old owner\'s topics', function (): void {
    fakeMessaging();
    $token = str_repeat('s', 150);
    $user = User::factory()->create();
    $customer = Customer::factory()->create();

    actingAs($user)->postJson(route('devices.register'), [
        'device_id' => 'shared-phone', 'platform' => 'web', 'token' => $token,
    ])->assertCreated();
    messagingSpy()->topicUnsubscriptions = [];
    forgetAuthGuards();

    postJson('/api/v1/customer/devices', ['device_id' => 'phone-c', 'token' => $token, 'platform' => 'android'], customerHeaders($customer))->assertCreated();

    expect(UserDevice::query()->count())->toBe(0)
        ->and(collect(messagingSpy()->topicUnsubscriptions)->pluck('topic'))->toContain('category-account', 'category-marketing');

    messagingSpy()->topicUnsubscriptions = [];
    forgetAuthGuards();
    actingAs($user)->postJson(route('devices.register'), [
        'device_id' => 'shared-phone', 'platform' => 'web', 'token' => $token,
    ])->assertCreated();

    expect(CustomerDevice::query()->count())->toBe(0)
        ->and(collect(messagingSpy()->topicUnsubscriptions)->pluck('topic'))->toContain('customer.account');
});

it('queues the sync only after the surrounding transaction commits', function (): void {
    Queue::fake();
    $customer = Customer::factory()->create();

    $customer->update(['status' => 0]);

    Queue::assertPushed(SyncCustomerTopicsJob::class, fn (SyncCustomerTopicsJob $job): bool => $job->afterCommit === true);
});

it('collapses repeated syncs for one customer while one is waiting', function (): void {
    $job = new SyncCustomerTopicsJob(42);

    expect($job)->toBeInstanceOf(ShouldBeUniqueUntilProcessing::class)
        ->and($job->uniqueId())->toBe('42');
});

it('does not subscribe a category missing from the configured defaults', function (): void {
    config(['campaigns.customer_defaults' => []]);
    [$customer] = customerWithDevice();

    expect($customer->acceptsNotificationOn(CampaignChannelEnum::Fcm, NotificationCategoryEnum::Account))->toBeFalse()
        ->and($customer->acceptsNotificationOn(CampaignChannelEnum::Fcm, NotificationCategoryEnum::Security))->toBeTrue();
});

it('unsubscribes every device of a customer from marketing when they withdraw consent through the API', function (): void {
    fakeMessaging();
    $customer = Customer::factory()->create();
    $devices = CustomerDevice::factory()->count(3)->create(['customer_id' => $customer->id, 'topics' => []]);
    consentTo($customer, NotificationCategoryEnum::Marketing);
    app(TopicSubscriber::class)->syncCustomer($customer);

    expect($devices->every(fn (CustomerDevice $device): bool => in_array('customer.marketing', $device->refresh()->topics, true)))->toBeTrue();

    messagingSpy()->topicUnsubscriptions = [];
    Queue::fake();

    putJson('/api/v1/customer/me/notification-preferences', [
        'preferences' => [['channel' => 'fcm', 'category' => 'marketing', 'enabled' => false]],
    ], customerHeaders($customer))->assertOk();

    runTopicSync($customer);

    $unsubscribedTokens = collect(messagingSpy()->topicUnsubscriptions)
        ->where('topic', 'customer.marketing')
        ->flatMap(fn (array $call): array => $call['tokens']);

    expect($unsubscribedTokens)->toContain(...$devices->pluck('token')->all())
        ->and($devices->every(fn (CustomerDevice $device): bool => $device->refresh()->topics === ['customer.account']))->toBeTrue();
});

it('unsubscribes a blocked customer from all topics on every device', function (): void {
    fakeMessaging();
    $customer = Customer::factory()->create();
    $devices = CustomerDevice::factory()->count(2)->create(['customer_id' => $customer->id, 'topics' => []]);
    consentTo($customer, NotificationCategoryEnum::Marketing);
    app(TopicSubscriber::class)->syncCustomer($customer);

    messagingSpy()->topicSubscriptions = [];
    messagingSpy()->topicUnsubscriptions = [];
    $customer->update(['status' => 0]);
    runTopicSync($customer);

    $unsubscribed = collect(messagingSpy()->topicUnsubscriptions);

    foreach ($devices as $device) {
        $topics = $unsubscribed
            ->filter(fn (array $call): bool => in_array($device->token, $call['tokens'], true))
            ->pluck('topic');

        expect($topics)->toContain('customer.account', 'customer.marketing')
            ->and($device->refresh()->topics)->toBe([]);
    }

    expect(messagingSpy()->topicSubscriptions)->toBeEmpty();
});

it('keeps only consented topics when a customer signs back in with the same token after logout', function (): void {
    fakeMessaging();
    $customer = Customer::factory()->create();
    $token = str_repeat('r', 150);
    $payload = ['device_id' => 'phone-r', 'token' => $token, 'platform' => 'android'];
    consentTo($customer, NotificationCategoryEnum::Marketing);

    postJson('/api/v1/customer/devices', $payload, customerHeaders($customer))->assertCreated();
    expect(CustomerDevice::query()->sole()->topics)->toContain('customer.marketing');

    // Signing out removes the device and its subscriptions; consent is withdrawn while signed out.
    $headers = customerHeaders($customer);
    $this->deleteJson('/api/v1/customer/devices/phone-r', [], $headers)->assertNoContent();
    expect(CustomerDevice::query()->count())->toBe(0);

    CustomerNotificationPreference::query()->where('customer_id', $customer->id)->update(['enabled' => false]);
    messagingSpy()->topicSubscriptions = [];
    messagingSpy()->topicUnsubscriptions = [];
    forgetAuthGuards();

    postJson('/api/v1/customer/devices', $payload, customerHeaders($customer))->assertCreated();

    $subscribed = collect(messagingSpy()->topicSubscriptions)->pluck('topic');
    $unsubscribed = collect(messagingSpy()->topicUnsubscriptions)->pluck('topic');

    expect(CustomerDevice::query()->sole()->topics)->toBe(['customer.account'])
        ->and($subscribed->all())->toBe(['customer.account'])
        ->and($unsubscribed)->toContain('customer.marketing');
});

it('keeps staff devices on staff topics only, never a customer topic', function (): void {
    fakeMessaging();
    $user = User::factory()->create();

    actingAs($user)->postJson(route('devices.register'), [
        'device_id' => 'staff-phone', 'platform' => 'web', 'token' => str_repeat('u', 150),
    ])->assertCreated();

    $subscribed = collect(messagingSpy()->topicSubscriptions)->pluck('topic');
    $unsubscribed = collect(messagingSpy()->topicUnsubscriptions)->pluck('topic');

    expect($subscribed->all())->toEqualCanonicalizing(['category-account', 'category-marketing'])
        ->and($subscribed->merge($unsubscribed)->filter(fn (string $topic): bool => str_starts_with($topic, 'customer.')))->toBeEmpty()
        ->and(UserDevice::query()->sole()->topics)->toEqualCanonicalizing(['category-account', 'category-marketing']);
});

it('releases the per-customer lock after a sync, and after a failing one', function (): void {
    fakeMessaging();
    [$customer, $device] = customerWithDevice();
    $key = "customer-topics:{$customer->id}";

    app(TopicSubscriber::class)->syncCustomer($customer);
    $lock = Illuminate\Support\Facades\Cache::lock($key, 5);
    expect($lock->get())->toBeTrue();
    $lock->release();

    $firebase = Mockery::mock(Messaging::class);
    $firebase->shouldReceive('subscribeToTopic')->andThrow(new RuntimeException('Firebase is down.'));
    $firebase->shouldReceive('unsubscribeFromTopic')->andReturn([]);
    app()->instance(Messaging::class, $firebase);
    app()->forgetInstance(FcmService::class);
    app()->forgetInstance(TopicSubscriber::class);
    $device->refresh()->update(['topics' => []]);

    expect(fn () => app(TopicSubscriber::class)->syncCustomer($customer))->toThrow(RuntimeException::class);

    $lock = Illuminate\Support\Facades\Cache::lock($key, 5);
    expect($lock->get())->toBeTrue();
    $lock->release();
});
