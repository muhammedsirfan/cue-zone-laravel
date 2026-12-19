<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\CustomerNotificationPreference;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserNotificationPreference;
use App\Support\Fcm\FcmService;
use App\Support\Fcm\PushMessage;
use App\Support\Fcm\TokenOutcome;
use App\Support\Notifications\TopicSubscriber;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Kreait\Firebase\Exception\Messaging\InvalidArgument;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Exception\Messaging\SenderIdMismatch;
use Kreait\Firebase\Messaging\MessageTarget;
use Kreait\Firebase\Messaging\SendReport;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

function registerDeviceWith(string $route, string $token): TestResponse
{
    $payload = ['device_id' => 'device-'.Str::random(8), 'token' => $token, 'platform' => 'android'];

    return match ($route) {
        'customer' => postJson('/api/v1/customer/devices', $payload, customerHeaders(Customer::factory()->create())),
        'staff-api' => postJson('/api/v1/devices', $payload, [
            'Authorization' => 'Bearer '.User::factory()->create()->createToken('t')->plainTextToken,
        ]),
        'internal' => actingAs(User::factory()->create())->postJson(route('devices.register'), $payload),
    };
}

function invalidArgumentFor(string $token): SendReport
{
    return SendReport::failure(
        MessageTarget::with(MessageTarget::TOKEN, $token),
        new InvalidArgument('The registration token is not a valid FCM registration token'),
    );
}

dataset('device register routes', ['customer', 'staff-api', 'internal']);

it('registers a 22 character installation id', function (string $route): void {
    registerDeviceWith($route, 'cAbC123_-xYz9876543210')->assertSuccessful();
})->with('device register routes');

it('still registers a long registration token', function (string $route): void {
    registerDeviceWith($route, Str::random(64).':APA91b'.Str::random(100))->assertSuccessful();
})->with('device register routes');

it('refuses a token that is neither an installation id nor a registration token', function (string $route, string $token): void {
    registerDeviceWith($route, $token)->assertUnprocessable()->assertJsonValidationErrors('token');
})->with('device register routes')->with([
    '21 characters' => str_repeat('a', 21),
    '23 characters' => str_repeat('a', 23),
    '63 characters' => str_repeat('a', 63),
    'a dot' => 'abcdefghij.lmnopqrstuv',
    'a plus' => 'abcdefghij+lmnopqrstuv',
]);

it('keeps an installation id FCM calls invalid while its device is still re-registering', function (): void {
    $device = CustomerDevice::factory()->fid()->create(['token_refreshed_at' => now()->subDays(2)]);

    expect(TokenOutcome::classify(invalidArgumentFor($device->token)))->toBe(TokenOutcome::Retryable);
});

it('retires an installation id FCM calls invalid once its device stops re-registering', function (): void {
    $device = CustomerDevice::factory()->fid()->create(['token_refreshed_at' => now()->subDays(8)]);

    expect(TokenOutcome::classify(invalidArgumentFor($device->token)))->toBe(TokenOutcome::Dead);

    config(['push.invalid_installation_id_days' => 14]);

    expect(TokenOutcome::classify(invalidArgumentFor($device->token)))->toBe(TokenOutcome::Retryable);
});

it('does not log from classify', function (): void {
    Log::spy();

    TokenOutcome::classify(invalidArgumentFor('cAbC123_-xYz9876543210'));

    Log::shouldNotHaveReceived('warning');
});

it('still retires a registration token FCM calls invalid, and a missing installation id', function (): void {
    expect(TokenOutcome::classify(invalidArgumentFor(Str::random(150))))->toBe(TokenOutcome::Dead);

    foreach ([new NotFound('gone'), new SenderIdMismatch('other project')] as $error) {
        $report = SendReport::failure(MessageTarget::with(MessageTarget::TOKEN, 'cAbC123_-xYz9876543210'), $error);

        expect(TokenOutcome::classify($report))->toBe(TokenOutcome::Dead);
    }
});

it('stores only the topics Firebase accepted and logs the refusal', function (): void {
    fakeMessaging();
    Log::spy();
    $customer = Customer::factory()->create();
    $device = CustomerDevice::factory()->fid()->create(['customer_id' => $customer->id, 'topics' => []]);
    CustomerNotificationPreference::factory()->create([
        'customer_id' => $customer->id,
        'channel' => CampaignChannelEnum::Fcm,
        'category' => NotificationCategoryEnum::Marketing,
        'enabled' => true,
    ]);
    messagingSpy()->refusedTokens[$device->token] = 'INVALID_ARGUMENT';

    app(TopicSubscriber::class)->syncCustomer($customer);

    expect($device->refresh()->topics)->not->toContain('customer.marketing');

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context): bool => $context['reason'] === 'INVALID_ARGUMENT'
            && ! str_contains($context['token'], $device->token))
        ->atLeast()->once();

    // Once the refusal clears, the next sync retries instead of trusting the row.
    messagingSpy()->refusedTokens = [];
    app(TopicSubscriber::class)->syncCustomer($customer);

    expect($device->refresh()->topics)->toContain('customer.marketing');
});

it('keeps a topic stored when Firebase refuses to unsubscribe from it', function (): void {
    fakeMessaging();
    $customer = Customer::factory()->create();
    $device = CustomerDevice::factory()->create(['customer_id' => $customer->id, 'topics' => ['customer.marketing']]);
    messagingSpy()->refusedTokens[$device->token] = 'INTERNAL';

    app(TopicSubscriber::class)->syncCustomer($customer);

    expect($device->refresh()->topics)->toBe(['customer.marketing']);
});

it('reports which tokens Firebase refused', function (): void {
    fakeMessaging();
    messagingSpy()->refusedTokens['bad'] = 'INVALID_ARGUMENT';

    expect(app(FcmService::class)->subscribeToTopic('news', ['good', 'bad']))->toBe(['bad']);
});

it('logs a hash of the token rather than any of its characters', function (): void {
    Log::spy();
    fakeMessaging(static fn (string $token): SendReport => tokenDead($token));
    $fid = 'cAbC123_-xYz9876543210';

    app(FcmService::class)->sendToTokens([$fid], new PushMessage(title: 'T', body: 'B'));

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => $context['sample_token'] === 'sha256:'.mb_substr(hash('sha256', $fid), 0, 12));
});

it('counts a missing topic result as a failure', function (): void {
    fakeMessaging();
    messagingSpy()->answersNothing = true;

    expect(app(FcmService::class)->subscribeToTopic('news', ['a', 'b']))->toBe(['a', 'b']);
});

it('fails every token when Firebase rejects the whole request', function (): void {
    fakeMessaging();
    Log::spy();
    messagingSpy()->rejectedRequest = 'INVALID_ARGUMENT';

    expect(app(FcmService::class)->unsubscribeFromTopic('news', ['a', 'b']))->toBe(['a', 'b']);

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context): bool => $context['reason'] === 'INVALID_ARGUMENT')
        ->twice();
});

it('keeps a staff topic stored when Firebase refuses to unsubscribe from it', function (): void {
    fakeMessaging();
    $user = User::factory()->create();
    $topic = NotificationCategoryEnum::Marketing->topic();
    $device = UserDevice::factory()->create(['user_id' => $user->id, 'topics' => [$topic]]);
    UserNotificationPreference::query()->create([
        'user_id' => $user->id,
        'channel' => CampaignChannelEnum::Fcm->value,
        'category' => NotificationCategoryEnum::Marketing->value,
        'opted_out_at' => now(),
    ]);
    messagingSpy()->refusedTokens[$device->token] = 'INTERNAL';

    app(TopicSubscriber::class)->syncUser($user);

    expect($device->refresh()->topics)->toContain($topic);

    messagingSpy()->refusedTokens = [];
    app(TopicSubscriber::class)->syncUser($user);

    expect($device->refresh()->topics)->not->toContain($topic);
});
