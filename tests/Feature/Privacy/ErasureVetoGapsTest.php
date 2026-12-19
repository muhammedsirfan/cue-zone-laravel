<?php

declare(strict_types=1);

use App\Contracts\ErasesCustomerData;
use App\Contracts\ErasesPersonalData;
use App\Contracts\PersonalDataSubject;
use App\Contracts\RefusesErasure;
use App\Enums\ErasureTier;
use App\Models\ApiUpload;
use App\Models\Customer;
use App\Models\CustomerErasureRequest;
use App\Models\User;
use App\Support\Privacy\CustomerEraser;
use App\Support\Privacy\ErasureRefusal;
use App\Support\Privacy\UserEraser;
use App\Support\Uploads\ApiUploads;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\deleteJson;

/** Refuses on a switch, so one test can flip it between the request and the erasure. */
final class GapsCustomerSource implements ErasesCustomerData, RefusesErasure
{
    public static ?ErasureRefusal $refusal = null;

    public static function customerDataLabel(): string
    {
        return 'gaps_customer';
    }

    public static function countCustomerData(Customer $customer): int
    {
        return 0;
    }

    public static function eraseCustomerData(Customer $customer): int
    {
        return 0;
    }

    public static function erasureRefusal(Model $subject): ?ErasureRefusal
    {
        return self::$refusal;
    }
}

final class GapsSecondCustomerSource implements ErasesCustomerData, RefusesErasure
{
    public static function customerDataLabel(): string
    {
        return 'gaps_customer_two';
    }

    public static function countCustomerData(Customer $customer): int
    {
        return 0;
    }

    public static function eraseCustomerData(Customer $customer): int
    {
        return 0;
    }

    public static function erasureRefusal(Model $subject): ErasureRefusal
    {
        return new ErasureRefusal('open_dispute', 'A dispute is open.');
    }
}

final class GapsUserSourceOne implements ErasesPersonalData, RefusesErasure
{
    public static function personalDataLabel(): string
    {
        return 'gaps_user_one';
    }

    public static function erasureTier(): ErasureTier
    {
        return ErasureTier::Identity;
    }

    public static function countPersonalData(PersonalDataSubject $subject): int
    {
        return 0;
    }

    public static function erasePersonalData(PersonalDataSubject $subject): int
    {
        return 0;
    }

    public static function erasureRefusal(Model $subject): ErasureRefusal
    {
        return new ErasureRefusal('one', 'First.');
    }
}

final class GapsUserSourceTwo implements ErasesPersonalData, RefusesErasure
{
    public static function personalDataLabel(): string
    {
        return 'gaps_user_two';
    }

    public static function erasureTier(): ErasureTier
    {
        return ErasureTier::Identity;
    }

    public static function countPersonalData(PersonalDataSubject $subject): int
    {
        return 0;
    }

    public static function erasePersonalData(PersonalDataSubject $subject): int
    {
        return 0;
    }

    public static function erasureRefusal(Model $subject): ErasureRefusal
    {
        return new ErasureRefusal('two', 'Second.');
    }
}

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
    config(['uploads.temp_disk' => 'local']);

    GapsCustomerSource::$refusal = new ErasureRefusal('open_booking', 'A booking is open.');
});

it('lists every refusal from a user erasure', function (): void {
    config()->set('privacy.sources', [...config('privacy.sources'), GapsUserSourceOne::class, GapsUserSourceTwo::class]);
    $user = User::factory()->create();

    $report = app(UserEraser::class)->erase($user, null, true);

    expect(array_map(static fn (ErasureRefusal $r): string => $r->code, $report->refusals))->toBe(['one', 'two']);
});

it('lists every reason in the 409 meta', function (): void {
    config()->set('mobile.erasers', [...config('mobile.erasers'), GapsCustomerSource::class, GapsSecondCustomerSource::class]);

    deleteJson('/api/v1/customer/me', ['password' => 'password'], customerHeaders(Customer::factory()->create()))
        ->assertStatus(409)
        ->assertJsonPath('meta.reasons', [
            ['code' => 'open_booking', 'message' => 'A booking is open.'],
            ['code' => 'open_dispute', 'message' => 'A dispute is open.'],
        ]);
});

it('treats a source returning null as no refusal', function (): void {
    GapsCustomerSource::$refusal = null;
    config()->set('mobile.erasers', [...config('mobile.erasers'), GapsCustomerSource::class]);
    $customer = Customer::factory()->create();

    $report = app(CustomerEraser::class)->erase($customer);

    expect($report->isRefused())->toBeFalse()
        ->and($customer->fresh()->erased_at)->not->toBeNull();
});

it('answers 422 for a wrong password without leaking the reasons', function (): void {
    config()->set('mobile.erasers', [...config('mobile.erasers'), GapsCustomerSource::class]);
    $customer = Customer::factory()->create();

    $response = deleteJson('/api/v1/customer/me', ['password' => 'wrong-password'], customerHeaders($customer))
        ->assertStatus(422);

    expect($response->getContent())->not->toContain('open_booking')
        ->and($customer->fresh()->isActive())->toBeTrue();
});

it('re-checks when the operator erases a request queued before the refusal appeared', function (): void {
    GapsCustomerSource::$refusal = null;
    config()->set('mobile.erasers', [...config('mobile.erasers'), GapsCustomerSource::class]);
    $customer = Customer::factory()->create();

    deleteJson('/api/v1/customer/me', ['password' => 'password'], customerHeaders($customer))->assertStatus(202);

    GapsCustomerSource::$refusal = new ErasureRefusal('open_booking', 'A booking is open.');

    $this->artisan('customers:erase', ['uuid' => $customer->uuid, '--force' => true])
        ->expectsOutputToContain('open_booking')
        ->assertFailed();

    expect($customer->fresh()->erased_at)->toBeNull()
        ->and(CustomerErasureRequest::query()->pending()->where('customer_id', $customer->getKey())->count())->toBe(1);
});

it('reports a customer refusal in a dry run without changing anything', function (): void {
    config()->set('mobile.erasers', [...config('mobile.erasers'), GapsCustomerSource::class]);
    $customer = Customer::factory()->create();
    customerToken($customer);

    $this->artisan('customers:erase', ['uuid' => $customer->uuid, '--dry-run' => true])
        ->expectsOutputToContain('open_booking')
        ->assertFailed();

    expect($customer->fresh()->erased_at)->toBeNull()
        ->and($customer->tokens()->count())->toBe(1);
});

it('removes the customer upload files through the eraser purge', function (): void {
    GapsCustomerSource::$refusal = null;
    $customer = Customer::factory()->create();
    $upload = ApiUploads::stage($customer, 'avatar', UploadedFile::fake()->image('photo.jpg', 100, 100));
    $disk = Storage::disk($upload->disk);

    expect($disk->exists($upload->path))->toBeTrue();

    $report = app(CustomerEraser::class)->erase($customer);

    expect($report->isRefused())->toBeFalse()
        ->and($disk->exists($upload->path))->toBeFalse()
        ->and(ApiUpload::query()->where('uuid', $upload->uuid)->exists())->toBeFalse();
});

it('keeps the upload files when a source refuses', function (): void {
    config()->set('mobile.erasers', [...config('mobile.erasers'), GapsCustomerSource::class]);
    $customer = Customer::factory()->create();
    $upload = ApiUploads::stage($customer, 'avatar', UploadedFile::fake()->image('photo.jpg', 100, 100));

    expect(app(CustomerEraser::class)->erase($customer)->isRefused())->toBeTrue()
        ->and(Storage::disk($upload->disk)->exists($upload->path))->toBeTrue()
        ->and(ApiUpload::query()->where('uuid', $upload->uuid)->exists())->toBeTrue();
});
