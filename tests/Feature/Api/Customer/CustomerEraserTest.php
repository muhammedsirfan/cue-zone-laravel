<?php

declare(strict_types=1);

use App\Contracts\ErasesCustomerData;
use App\Enums\ErasureRequestStatusEnum;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\CustomerErasureRequest;
use App\Models\CustomerNotificationPreference;
use App\Support\Audit\SecurityAudit;
use App\Support\Privacy\CustomerEraser;
use App\Support\ProjectConfig;
use Illuminate\Config\Repository;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Models\Audit;

/** A stand-in for a project table that holds customer data. */
final class FakeCustomerDataSource implements ErasesCustomerData
{
    public static int $erased = 0;

    public static function customerDataLabel(): string
    {
        return 'fake_source';
    }

    public static function countCustomerData(Customer $customer): int
    {
        return 4;
    }

    public static function eraseCustomerData(Customer $customer): int
    {
        self::$erased++;

        return 4;
    }
}

/** A customer with something in every table the eraser is responsible for. */
function customerWithData(string $email = 'dana@example.com'): Customer
{
    $customer = Customer::factory()->create(['email' => $email, 'name' => 'Dana Reyes']);

    customerToken($customer, 'Phone');
    customerToken($customer, 'Tablet');
    CustomerDevice::factory()->count(2)->create(['customer_id' => $customer->id, 'topics' => ['marketing']]);
    customerNotification($customer);
    customerNotification($customer);
    customerNotification($customer);
    DB::table('customer_password_reset_tokens')->insert(['email' => $email, 'token' => 'x', 'created_at' => now()]);
    SecurityAudit::record('customer.login', $customer, ['device_name' => 'Phone']);
    CustomerErasureRequest::query()->create([
        'customer_id' => $customer->id,
        'status' => ErasureRequestStatusEnum::Pending,
        'requested_at' => now(),
    ]);

    return $customer;
}

function customerRowCounts(Customer $customer): array
{
    return [
        'tokens' => DB::table('personal_access_tokens')->where('tokenable_type', Customer::class)->where('tokenable_id', $customer->id)->count(),
        'devices' => CustomerDevice::query()->where('customer_id', $customer->id)->count(),
        'notifications' => DatabaseNotification::query()->where('notifiable_type', Customer::class)->where('notifiable_id', $customer->id)->count(),
    ];
}

beforeEach(function (): void {
    FakeCustomerDataSource::$erased = 0;
});

it('anonymises the identity and clears every operational table', function (): void {
    $customer = customerWithData();

    app(CustomerEraser::class)->erase($customer);

    $customer->refresh();

    expect($customer->name)->toBe('Deleted user')
        ->and($customer->email)->toBe("erased-{$customer->uuid}@erased.invalid")
        ->and($customer->status)->toBe(0)
        ->and($customer->erased_at)->not->toBeNull()
        ->and($customer->trashed())->toBeTrue()
        ->and(customerRowCounts($customer))->toBe(['tokens' => 0, 'devices' => 0, 'notifications' => 0])
        ->and(DB::table('customer_password_reset_tokens')->where('email', 'dana@example.com')->count())->toBe(0);
});

it('leaves only the erasure receipt in the audit trail', function (): void {
    $customer = customerWithData();

    app(CustomerEraser::class)->erase($customer);

    $events = Audit::query()
        ->where('auditable_type', Customer::class)
        ->where('auditable_id', $customer->id)
        ->pluck('event')
        ->all();

    expect($events)->toBe(['customer.erased']);
});

it('writes a receipt with counts and no personal data', function (): void {
    $customer = customerWithData();

    app(CustomerEraser::class)->erase($customer);

    $receipt = Audit::query()->where('event', 'customer.erased')->sole();
    $json = json_encode($receipt->new_values, JSON_THROW_ON_ERROR);

    expect($receipt->new_values['counts']['api_tokens'])->toBe(2)
        ->and($receipt->new_values['counts']['devices'])->toBe(2)
        ->and($receipt->new_values['counts']['notifications'])->toBe(3)
        ->and($json)->not->toContain('dana@example.com')
        ->and($json)->not->toContain('Dana');
});

it('closes the pending erasure request', function (): void {
    $customer = customerWithData();

    app(CustomerEraser::class)->erase($customer);

    $request = CustomerErasureRequest::query()->sole();

    expect($request->status)->toBe(ErasureRequestStatusEnum::Done)
        ->and($request->processed_at)->not->toBeNull();
});

it('unsubscribes the devices at FCM before deleting them', function (): void {
    fakeMessaging();
    $customer = customerWithData();

    app(CustomerEraser::class)->erase($customer);

    expect(messagingSpy()->topicUnsubscriptions)->not->toBeEmpty();
});

it('is safe to run twice', function (): void {
    $customer = customerWithData();

    app(CustomerEraser::class)->erase($customer);
    $second = app(CustomerEraser::class)->erase($customer->fresh());

    expect($second->alreadyErased)->toBeTrue()
        ->and(Audit::query()->where('event', 'customer.erased')->count())->toBe(1);
});

it('frees the address for a new registration', function (): void {
    $customer = customerWithData();

    app(CustomerEraser::class)->erase($customer);

    expect(Customer::factory()->create(['email' => 'dana@example.com'])->email)->toBe('dana@example.com');
});

it('changes nothing on a dry run and says what it would remove', function (): void {
    $customer = customerWithData();

    $report = app(CustomerEraser::class)->erase($customer, dryRun: true);

    expect($report->dryRun)->toBeTrue()
        ->and($report->counts['api_tokens'])->toBe(2)
        ->and($report->counts['devices'])->toBe(2)
        ->and($report->counts['notifications'])->toBe(3)
        ->and($customer->fresh()->erased_at)->toBeNull()
        ->and(customerRowCounts($customer))->toBe(['tokens' => 2, 'devices' => 2, 'notifications' => 3]);
});

it('never touches another customer', function (): void {
    $customer = customerWithData();
    $other = customerWithData('other@example.com');

    app(CustomerEraser::class)->erase($customer);

    expect(customerRowCounts($other))->toBe(['tokens' => 2, 'devices' => 2, 'notifications' => 3])
        ->and($other->fresh()->erased_at)->toBeNull();
});

it('runs every registered customer data source', function (): void {
    config(['mobile.erasers' => [FakeCustomerDataSource::class]]);
    $customer = customerWithData();

    $report = app(CustomerEraser::class)->erase($customer);

    expect($report->counts['fake_source'])->toBe(4)
        ->and(FakeCustomerDataSource::$erased)->toBe(1);
});

it('refuses a misconfigured source before changing anything', function (): void {
    config(['mobile.erasers' => ['Nope\\Missing']]);
    $customer = customerWithData();

    expect(fn () => app(CustomerEraser::class)->erase($customer))->toThrow(RuntimeException::class)
        ->and($customer->fresh()->erased_at)->toBeNull()
        ->and(customerRowCounts($customer)['tokens'])->toBe(2);
});

it('lets a project register a source without editing the foundation config', function (): void {
    $config = new Repository([
        'mobile' => ['erasers' => []],
        'project' => ['mobile' => ['erasers' => [FakeCustomerDataSource::class]]],
    ]);

    ProjectConfig::merge($config);

    expect($config->get('mobile.erasers'))->toBe([FakeCustomerDataSource::class]);
});

it('deletes the customer\'s notification preferences and nobody else\'s', function (): void {
    $customer = customerWithData();
    $other = Customer::factory()->create();
    CustomerNotificationPreference::factory()->create(['customer_id' => $customer->id]);
    CustomerNotificationPreference::factory()->create(['customer_id' => $other->id]);

    $report = app(CustomerEraser::class)->erase($customer);

    expect(CustomerNotificationPreference::query()->where('customer_id', $customer->id)->count())->toBe(0)
        ->and(CustomerNotificationPreference::query()->where('customer_id', $other->id)->count())->toBe(1)
        ->and($report->counts['notification_preferences'])->toBe(1);
});
