<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\CustomerNotificationPreference;
use App\Models\User;

use function Pest\Laravel\getJson;
use function Pest\Laravel\putJson;

const PREFERENCES_URL = '/api/v1/customer/me/notification-preferences';

/**
 * @param  array<int, array{channel: string, category: string, enabled: bool}>  $rows
 * @return array<string, bool>
 */
function preferenceMap(array $rows): array
{
    return collect($rows)->mapWithKeys(fn (array $row): array => ["{$row['channel']}.{$row['category']}" => $row['enabled']])->all();
}

it('requires a customer token', function (): void {
    getJson(PREFERENCES_URL)->assertUnauthorized();
});

it('lists the defaults: marketing off, the rest on, service never by email', function (): void {
    $customer = Customer::factory()->create();

    $response = getJson(PREFERENCES_URL, customerHeaders($customer))->assertOk();
    $map = preferenceMap($response->json('data'));

    expect($map['fcm.marketing'])->toBeFalse()
        ->and($map['mail.marketing'])->toBeFalse()
        ->and($map['fcm.account'])->toBeTrue()
        ->and($map['fcm.service'])->toBeTrue()
        ->and($map['database.service'])->toBeTrue()
        ->and($map['fcm.security'])->toBeTrue()
        ->and($map)->not->toHaveKey('mail.service')
        ->and($response->json('data.0'))->toHaveKeys(['channel', 'category', 'enabled', 'locked']);
});

it('records a choice and returns the new state', function (): void {
    $customer = Customer::factory()->create();

    $response = putJson(PREFERENCES_URL, [
        'preferences' => [['channel' => 'mail', 'category' => 'marketing', 'enabled' => true]],
    ], customerHeaders($customer))->assertOk();

    $map = preferenceMap($response->json('data'));

    expect($map['mail.marketing'])->toBeTrue()
        ->and($map['fcm.marketing'])->toBeFalse()
        ->and(CustomerNotificationPreference::query()->where('customer_id', $customer->id)->count())->toBe(1);
});

it('is idempotent', function (): void {
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);
    $body = ['preferences' => [['channel' => 'fcm', 'category' => 'marketing', 'enabled' => true]]];

    putJson(PREFERENCES_URL, $body, $headers)->assertOk();
    $changedAt = CustomerNotificationPreference::query()->sole()->changed_at;

    $this->travel(5)->minutes();
    putJson(PREFERENCES_URL, $body, $headers)->assertOk();

    expect(CustomerNotificationPreference::query()->count())->toBe(1)
        ->and(CustomerNotificationPreference::query()->sole()->changed_at->equalTo($changedAt))->toBeTrue();
});

it('can switch something off again', function (): void {
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);

    putJson(PREFERENCES_URL, ['preferences' => [['channel' => 'fcm', 'category' => 'account', 'enabled' => false]]], $headers)
        ->assertOk();

    expect(preferenceMap(getJson(PREFERENCES_URL, $headers)->json('data'))['fcm.account'])->toBeFalse();
});

it('refuses to switch security off', function (): void {
    $customer = Customer::factory()->create();

    putJson(PREFERENCES_URL, [
        'preferences' => [['channel' => 'fcm', 'category' => 'security', 'enabled' => false]],
    ], customerHeaders($customer))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors('preferences.0.enabled');

    expect(CustomerNotificationPreference::query()->count())->toBe(0);
});

it('refuses a pair the category is not sent on', function (): void {
    $customer = Customer::factory()->create();

    putJson(PREFERENCES_URL, [
        'preferences' => [['channel' => 'mail', 'category' => 'service', 'enabled' => true]],
    ], customerHeaders($customer))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('preferences.0.channel');
});

it('validates the payload', function (array $body): void {
    putJson(PREFERENCES_URL, $body, customerHeaders(Customer::factory()->create()))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed');
})->with([
    'empty' => [[]],
    'unknown channel' => [['preferences' => [['channel' => 'pigeon', 'category' => 'marketing', 'enabled' => true]]]],
    'unknown category' => [['preferences' => [['channel' => 'fcm', 'category' => 'spam', 'enabled' => true]]]],
    'missing enabled' => [['preferences' => [['channel' => 'fcm', 'category' => 'marketing']]]],
]);

it('never shows or changes another customer\'s choices', function (): void {
    $other = Customer::factory()->create();
    CustomerNotificationPreference::factory()->create(['customer_id' => $other->id, 'channel' => 'mail']);
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);

    expect(preferenceMap(getJson(PREFERENCES_URL, $headers)->json('data'))['mail.marketing'])->toBeFalse();

    putJson(PREFERENCES_URL, ['preferences' => [['channel' => 'mail', 'category' => 'marketing', 'enabled' => false]]], $headers)->assertOk();

    expect(CustomerNotificationPreference::query()->where('customer_id', $other->id)->sole()->enabled)->toBeTrue();
});

it('refuses a staff token', function (): void {
    $token = User::factory()->create()->createToken('staff')->plainTextToken;

    getJson(PREFERENCES_URL, ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
});

it('survives a row created by a concurrent request', function (): void {
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);

    CustomerNotificationPreference::factory()->disabled()->create(['customer_id' => $customer->id, 'channel' => 'fcm', 'category' => 'marketing']);

    putJson(PREFERENCES_URL, ['preferences' => [['channel' => 'fcm', 'category' => 'marketing', 'enabled' => true]]], $headers)->assertOk();

    expect(CustomerNotificationPreference::query()->sole()->enabled)->toBeTrue();
});

it('reports enabled as a boolean', function (): void {
    $customer = Customer::factory()->create();

    $rows = getJson(PREFERENCES_URL, customerHeaders($customer))->json('data');

    expect(collect($rows)->every(fn (array $row): bool => is_bool($row['enabled']) && is_bool($row['locked'])))->toBeTrue();
});

it('lets a customer consent to marketing texts', function (): void {
    $customer = Customer::factory()->create();

    putJson(PREFERENCES_URL, [
        'preferences' => [['channel' => 'sms', 'category' => 'marketing', 'enabled' => true]],
    ], customerHeaders($customer))->assertOk();

    expect($customer->acceptsNotificationOn(App\Enums\CampaignChannelEnum::Sms, App\Enums\NotificationCategoryEnum::Marketing))->toBeTrue();
});
