<?php

declare(strict_types=1);

use App\Contracts\ErasesCustomerData;
use App\Contracts\PersonalDataSubject;
use App\Contracts\PurgesExternalState;
use App\Contracts\RefusesErasure;
use App\Models\Customer;
use App\Models\CustomerErasureRequest;
use App\Support\Privacy\CustomerEraser;
use App\Support\Privacy\ErasureRefusal;
use Illuminate\Database\Eloquent\Model;

use function Pest\Laravel\deleteJson;

/** A stand-in for a project table with an unsettled booking. */
final class VetoCustomerSource implements ErasesCustomerData, PurgesExternalState, RefusesErasure
{
    public static bool $refuse = true;

    public static int $purged = 0;

    public static function customerDataLabel(): string
    {
        return 'veto_customer_source';
    }

    public static function countCustomerData(Customer $customer): int
    {
        return 0;
    }

    public static function eraseCustomerData(Customer $customer): int
    {
        return 0;
    }

    public static function purgeExternalState(PersonalDataSubject $subject): int
    {
        self::$purged++;

        return 1;
    }

    public static function erasureRefusal(Model $subject): ?ErasureRefusal
    {
        return self::$refuse ? new ErasureRefusal('open_booking', 'A booking is still open.') : null;
    }
}

beforeEach(function (): void {
    VetoCustomerSource::$refuse = true;
    VetoCustomerSource::$purged = 0;

    config()->set('mobile.erasers', [...config('mobile.erasers'), VetoCustomerSource::class]);
});

it('answers 409 with the reasons and leaves the account untouched', function (): void {
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);

    deleteJson('/api/v1/customer/me', ['password' => 'password'], $headers)
        ->assertStatus(409)
        ->assertJsonPath('code', 'deletion_blocked')
        ->assertJsonPath('meta.reasons', [['code' => 'open_booking', 'message' => 'A booking is still open.']]);

    expect($customer->fresh()->isActive())->toBeTrue()
        ->and($customer->tokens()->count())->toBe(1)
        ->and(CustomerErasureRequest::query()->count())->toBe(0);
});

it('still queues the request when nothing refuses', function (): void {
    VetoCustomerSource::$refuse = false;
    $customer = Customer::factory()->create();

    deleteJson('/api/v1/customer/me', ['password' => 'password'], customerHeaders($customer))->assertStatus(202);

    expect(CustomerErasureRequest::query()->count())->toBe(1);
});

it('stops the customer eraser before any purge, in a dry run too', function (): void {
    $customer = Customer::factory()->create();
    customerToken($customer);

    $dry = app(CustomerEraser::class)->erase($customer, true);
    $real = app(CustomerEraser::class)->erase($customer);

    expect($dry->isRefused())->toBeTrue()
        ->and($real->isRefused())->toBeTrue()
        ->and(VetoCustomerSource::$purged)->toBe(0)
        ->and($customer->fresh()->erased_at)->toBeNull()
        ->and($customer->tokens()->count())->toBe(1);
});

it('purges external state once nothing refuses', function (): void {
    VetoCustomerSource::$refuse = false;
    $customer = Customer::factory()->create();

    $report = app(CustomerEraser::class)->erase($customer);

    expect($report->isRefused())->toBeFalse()
        ->and(VetoCustomerSource::$purged)->toBe(1)
        ->and($customer->fresh()->erased_at)->not->toBeNull();
});

it('prints the refusal and fails from customers:erase', function (): void {
    $customer = Customer::factory()->create();
    customerToken($customer);

    $this->artisan('customers:erase', ['uuid' => $customer->uuid, '--force' => true])
        ->expectsOutputToContain('open_booking')
        ->assertFailed();

    expect($customer->fresh()->erased_at)->toBeNull()
        ->and($customer->tokens()->count())->toBe(1);
});

it('answers 409 for a password sent in the query too', function (): void {
    $customer = Customer::factory()->create();

    deleteJson('/api/v1/customer/me?password=password', [], customerHeaders($customer))
        ->assertStatus(409)
        ->assertJsonPath('code', 'deletion_blocked');
});

it('answers 409 for a password sent in the body', function (): void {
    $customer = Customer::factory()->create();

    deleteJson('/api/v1/customer/me', ['password' => 'password'], customerHeaders($customer))
        ->assertStatus(409)
        ->assertJsonPath('code', 'deletion_blocked');

    expect($customer->fresh()->erased_at)->toBeNull()
        ->and($customer->fresh()->isActive())->toBeTrue()
        ->and($customer->tokens()->count())->toBe(1);
});
