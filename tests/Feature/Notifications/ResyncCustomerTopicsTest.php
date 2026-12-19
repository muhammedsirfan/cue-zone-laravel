<?php

declare(strict_types=1);

use App\Enums\NotificationCategoryEnum;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\CustomerNotificationPreference;

use function Pest\Laravel\artisan;

it('refuses to run while push is off', function (): void {
    config(['push.enabled' => false]);
    $device = CustomerDevice::factory()->create(['topics' => ['category-marketing']]);

    artisan('customers:resync-topics')->assertFailed();

    expect($device->refresh()->topics)->toBe(['category-marketing']);
});

it('moves a device off the staff topics onto the ones its customer consented to', function (): void {
    fakeMessaging();
    $customer = Customer::factory()->create();
    $device = CustomerDevice::factory()->create([
        'customer_id' => $customer->id,
        'topics' => ['category-account', 'category-marketing'],
    ]);
    CustomerNotificationPreference::factory()->disabled()->create([
        'customer_id' => $customer->id,
        'category' => NotificationCategoryEnum::Marketing,
    ]);

    artisan('customers:resync-topics')->assertSuccessful();

    expect($device->refresh()->topics)->toBe(['customer.account']);
});

it('drops a blocked customer and is safe to repeat', function (): void {
    fakeMessaging();
    $customer = Customer::factory()->inactive()->create();
    $device = CustomerDevice::factory()->create(['customer_id' => $customer->id, 'topics' => ['category-marketing']]);

    artisan('customers:resync-topics')->assertSuccessful();
    artisan('customers:resync-topics')->expectsOutputToContain('0 changed')->assertSuccessful();

    expect($device->refresh()->topics)->toBe([]);
});
