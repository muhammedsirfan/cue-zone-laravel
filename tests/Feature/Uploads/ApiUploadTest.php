<?php

declare(strict_types=1);

use App\Enums\FoundationApiError;
use App\Models\ApiUpload;
use App\Models\Customer;
use App\Models\StoredUpload;
use App\Rules\OwnedApiUpload;
use App\Support\Api\ApiException;
use App\Support\Uploads\ApiUploads;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

use function Pest\Laravel\artisan;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
    config(['uploads.temp_disk' => 'local']);
});

/** A JPEG with an EXIF segment straight after its SOI marker. */
function apiUploadJpegWithExif(): UploadedFile
{
    ob_start();
    imagejpeg(imagecreatetruecolor(40, 20), null, 90);
    $jpeg = (string) ob_get_clean();
    $payload = "Exif\0\0".'SECRET-GPS-DATA';
    $segment = "\xFF\xE1".pack('n', mb_strlen($payload, '8bit') + 2).$payload;

    return UploadedFile::fake()->createWithContent('photo.jpg', "\xFF\xD8".$segment.mb_substr($jpeg, 2, null, '8bit'));
}

function stagedApiUpload(Customer $owner, string $type = 'avatar'): ApiUpload
{
    return ApiUploads::stage($owner, $type, UploadedFile::fake()->image('photo.jpg', 100, 100));
}

it('strips EXIF from the file before it is stored', function (): void {
    $upload = ApiUploads::stage(Customer::factory()->create(), 'avatar', apiUploadJpegWithExif());

    $bytes = Storage::disk('local')->get($upload->path);

    expect($bytes)->not->toContain('SECRET-GPS-DATA')
        ->and($bytes)->not->toContain("Exif\0\0")
        ->and($upload->path)->toStartWith("api-uploads/{$upload->uuid}/")
        ->and($upload->expires_at->isAfter(now()->addHours(23)))->toBeTrue();
});

it('expires a staged file after the configured hours', function (): void {
    config(['uploads.api_ttl_hours' => 2]);

    $upload = stagedApiUpload(Customer::factory()->create());

    expect($upload->expires_at->isBefore(now()->addHours(3)))->toBeTrue();
});

it('refuses a type whose rules the file breaks', function (): void {
    expect(fn () => Validator::make(
        ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')],
        ['file' => App\Support\Uploads\UploadType::make('avatar')->rules()],
    )->validate())->toThrow(Illuminate\Validation\ValidationException::class);
});

it('stops staging at 20 uploads, expired ones included', function (): void {
    $customer = Customer::factory()->create();
    ApiUpload::factory()->count(19)->for($customer, 'owner')->create();
    ApiUpload::factory()->expired()->for($customer, 'owner')->create();

    expect(fn (): ApiUpload => stagedApiUpload($customer))->toThrow(Illuminate\Validation\ValidationException::class)
        ->and(ApiUpload::query()->count())->toBe(20)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('promotes to a permanent reference, moves the file and deletes the row', function (): void {
    $customer = Customer::factory()->create();
    $upload = stagedApiUpload($customer);

    $reference = ApiUploads::promote($upload->uuid, 'avatar', $customer, 'public');

    expect($reference)->toStartWith('public:uploads/avatar/')
        ->and(ApiUpload::query()->count())->toBe(0)
        ->and(StoredUpload::query()->where('reference', $reference)->exists())->toBeTrue();
    Storage::disk('public')->assertExists(mb_substr($reference, mb_strlen('public:')));
    Storage::disk('local')->assertMissing($upload->path);
});

it('promotes to several disks in one call', function (): void {
    $customer = Customer::factory()->create();
    $upload = stagedApiUpload($customer);

    $references = ApiUploads::promote($upload->uuid, 'avatar', $customer, ['public', 'local']);

    expect(array_keys($references))->toBe(['public', 'local']);
    Storage::disk('local')->assertExists(mb_substr($references['local'], mb_strlen('local:')));
});

it('answers a second promote of the same token with not found', function (): void {
    $customer = Customer::factory()->create();
    $upload = stagedApiUpload($customer);

    ApiUploads::promote($upload->uuid, 'avatar', $customer, 'public');

    expect(fn (): string|array => ApiUploads::promote($upload->uuid, 'avatar', $customer, 'public'))->toThrow(ModelNotFoundException::class);
});

it('promotes once under a lock so only one of two competing calls succeeds', function (): void {
    $customer = Customer::factory()->create();
    $upload = stagedApiUpload($customer);
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $outcomes = collect(range(1, 2))->map(function () use ($upload, $customer): string {
        try {
            ApiUploads::promote($upload->uuid, 'avatar', $customer, 'public');

            return 'ok';
        } catch (ModelNotFoundException) {
            return 'missing';
        }
    });

    expect($outcomes->sort()->values()->all())->toBe(['missing', 'ok'])
        ->and(collect($queries)->contains(fn (string $sql): bool => str_contains($sql, 'from `api_uploads`') && str_contains($sql, 'for update')))->toBeTrue()
        ->and(StoredUpload::query()->where('type', 'avatar')->count())->toBe(1);
});

it('refuses another owner, another type and an expired token', function (): void {
    $customer = Customer::factory()->create();
    $upload = stagedApiUpload($customer);

    expect(fn (): string|array => ApiUploads::promote($upload->uuid, 'avatar', Customer::factory()->create(), 'public'))->toThrow(ModelNotFoundException::class)
        ->and(fn (): string|array => ApiUploads::promote($upload->uuid, 'image', $customer, 'public'))->toThrow(ModelNotFoundException::class);

    $this->travel(25)->hours();

    expect(fn (): string|array => ApiUploads::promote($upload->uuid, 'avatar', $customer, 'public'))->toThrow(ModelNotFoundException::class)
        ->and(ApiUpload::query()->count())->toBe(1);
});

it('validates a token only for its owner and type before it expires', function (): void {
    $customer = Customer::factory()->create();
    $upload = stagedApiUpload($customer);
    $passes = fn (Customer $who, string $type, mixed $value) => Validator::make(['t' => $value], ['t' => [new OwnedApiUpload($who, $type)]])->passes();

    expect($passes($customer, 'avatar', $upload->uuid))->toBeTrue()
        ->and($passes(Customer::factory()->create(), 'avatar', $upload->uuid))->toBeFalse()
        ->and($passes($customer, 'image', $upload->uuid))->toBeFalse()
        ->and($passes($customer, 'avatar', ['x']))->toBeFalse();

    $this->travel(25)->hours();

    expect($passes($customer, 'avatar', $upload->uuid))->toBeFalse();
});

it('treats a token that is not a uuid as unknown instead of querying with it', function (string $token): void {
    $customer = Customer::factory()->create();
    $passes = Validator::make(['t' => $token], ['t' => [new OwnedApiUpload($customer, 'avatar')]])->passes();

    expect($passes)->toBeFalse()
        ->and(fn (): string|array => ApiUploads::promote($token, 'avatar', $customer, 'public'))->toThrow(ModelNotFoundException::class);
})->with(['é', 'not-a-uuid']);

it('prunes expired uploads with their bytes and keeps live ones', function (): void {
    $expired = ApiUpload::factory()->expired()->create();
    $live = ApiUpload::factory()->create();
    Storage::disk('local')->put($expired->path, 'x');
    Storage::disk('local')->put($live->path, 'x');

    artisan('uploads:prune-api')->assertSuccessful();

    expect(ApiUpload::query()->sole()->is($live))->toBeTrue();
    Storage::disk('local')->assertMissing($expired->path);
    Storage::disk('local')->assertExists($live->path);
});

it('erases and purges only the customer\'s own uploads', function (): void {
    $customer = Customer::factory()->create();
    $mine = ApiUpload::factory()->for($customer, 'owner')->create();
    $other = ApiUpload::factory()->create();
    Storage::disk('local')->put($mine->path, 'x');
    Storage::disk('local')->put($other->path, 'x');

    expect(ApiUpload::countCustomerData($customer))->toBe(1)
        ->and(ApiUpload::purgeExternalState($customer))->toBe(1);
    Storage::disk('local')->assertMissing($mine->path);

    expect(ApiUpload::eraseCustomerData($customer))->toBe(1)
        ->and(ApiUpload::eraseCustomerData($customer))->toBe(0)
        ->and(ApiUpload::query()->sole()->is($other))->toBeTrue();
    Storage::disk('local')->assertExists($other->path);
});

it('is registered with the customer eraser', function (): void {
    expect(config('mobile.erasers'))->toContain(ApiUpload::class);
});

it('answers a busy staging lock with a coded 429 and Retry-After, and leaves no file behind', function (): void {
    $lock = Mockery::mock(Lock::class);
    $lock->shouldReceive('block')->once()->andThrow(new LockTimeoutException);
    Cache::shouldReceive('lock')->once()->andReturn($lock);

    try {
        ApiUploads::stage(Customer::factory()->create(), 'avatar', UploadedFile::fake()->image('photo.jpg', 100, 100));
        $this->fail('Expected the busy lock to throw.');
    } catch (ApiException $e) {
        expect($e->getStatusCode())->toBe(429)
            ->and($e->errorCode())->toBe(FoundationApiError::TooManyRequests)
            ->and($e->getHeaders()['Retry-After'])->toBe('5');
    }

    expect(Storage::disk('local')->allFiles())->toBe([])
        ->and(ApiUpload::query()->count())->toBe(0);
});

it('stages normally on a retry once the busy lock is released', function (): void {
    $customer = Customer::factory()->create();
    $held = Cache::lock("api-uploads:{$customer->getMorphClass()}:{$customer->getKey()}", 30);
    $held->get();

    expect(fn (): ApiUpload => ApiUploads::stage($customer, 'avatar', UploadedFile::fake()->image('a.jpg', 100, 100)))
        ->toThrow(ApiException::class);
    expect(Storage::disk('local')->allFiles())->toBe([]);

    $held->release();

    $upload = ApiUploads::stage($customer, 'avatar', UploadedFile::fake()->image('b.jpg', 100, 100));

    expect($upload->exists)->toBeTrue()
        ->and(ApiUpload::query()->count())->toBe(1);
});
