<?php

declare(strict_types=1);

use App\Models\ApiUpload;
use App\Models\Customer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

const UPLOADS_URL = '/api/v1/customer/uploads';

beforeEach(function (): void {
    Storage::fake('local');
    config(['uploads.temp_disk' => 'local']);
});

/** @return array<string, string> */
function uploadHeaders(Customer $customer): array
{
    return [...customerHeaders($customer), 'Accept' => 'application/json'];
}

it('stages a file and returns a token without a path or id', function (): void {
    $customer = Customer::factory()->create();

    $response = post(UPLOADS_URL, ['type' => 'avatar', 'file' => UploadedFile::fake()->image('me.jpg', 300, 300)], uploadHeaders($customer))
        ->assertCreated()
        ->assertJsonStructure(['data' => ['upload_token', 'filename', 'mime', 'size', 'expires_at']]);

    $upload = ApiUpload::query()->sole();

    expect($response->json('data'))->not->toHaveKeys(['path', 'id', 'disk'])
        ->and($response->json('data.upload_token'))->toBe($upload->uuid)
        ->and($upload->owner->is($customer))->toBeTrue();
    Storage::disk('local')->assertExists($upload->path);
});

it('refuses an unknown type, a wrong file type and an array of files', function (): void {
    $headers = uploadHeaders(Customer::factory()->create());

    post(UPLOADS_URL, ['type' => 'nope', 'file' => UploadedFile::fake()->image('a.jpg')], $headers)->assertUnprocessable()->assertJsonValidationErrors('type');
    post(UPLOADS_URL, ['type' => 'avatar', 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], $headers)->assertUnprocessable()->assertJsonValidationErrors('file');
    post(UPLOADS_URL, ['type' => 'avatar', 'file' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]], $headers)->assertUnprocessable();

    expect(ApiUpload::query()->count())->toBe(0);
});

it('refuses a type needing a permission a customer cannot hold, before storing anything', function (): void {
    config(['uploads.types.restricted' => [
        'rules' => ['file', 'mimes:pdf', 'max:1024'],
        'extensions' => ['pdf'],
        'permission' => 'read.users',
    ]]);

    post(UPLOADS_URL, ['type' => 'restricted', 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], uploadHeaders(Customer::factory()->create()))
        ->assertForbidden();

    expect(ApiUpload::query()->count())->toBe(0);
    Storage::disk('local')->assertDirectoryEmpty('/');
});

it('refuses a type that has not opted in to the API, before storing anything', function (): void {
    post(UPLOADS_URL, ['type' => 'video', 'file' => UploadedFile::fake()->create('a.mp4', 10, 'video/mp4')], uploadHeaders(Customer::factory()->create()))
        ->assertForbidden();

    expect(ApiUpload::query()->count())->toBe(0);
    Storage::disk('local')->assertDirectoryEmpty('/');
});

it('stages an opted-in type and refuses it once the opt-in is removed', function (): void {
    $headers = uploadHeaders(Customer::factory()->create());
    $file = fn (): UploadedFile => UploadedFile::fake()->image('me.jpg', 100, 100);

    post(UPLOADS_URL, ['type' => 'image', 'file' => $file()], $headers)->assertCreated();

    config(['uploads.types.image.api' => false]);

    post(UPLOADS_URL, ['type' => 'image', 'file' => $file()], $headers)->assertForbidden();
});

it('refuses staging at the pending cap', function (): void {
    $customer = Customer::factory()->create();
    ApiUpload::factory()->count(20)->for($customer, 'owner')->create();

    post(UPLOADS_URL, ['type' => 'avatar', 'file' => UploadedFile::fake()->image('a.jpg')], uploadHeaders($customer))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');
});

it('replays a retried request with the same key and refuses the key with another file', function (): void {
    $headers = [...uploadHeaders(Customer::factory()->create()), 'Idempotency-Key' => 'upload-key-1'];

    $first = post(UPLOADS_URL, ['type' => 'avatar', 'file' => UploadedFile::fake()->image('a.png', 100, 100)], $headers)->assertCreated();

    post(UPLOADS_URL, ['type' => 'avatar', 'file' => UploadedFile::fake()->image('a.png', 100, 100)], $headers)
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('data.upload_token', $first->json('data.upload_token'));

    post(UPLOADS_URL, ['type' => 'avatar', 'file' => UploadedFile::fake()->image('a.png', 120, 90)], $headers)->assertStatus(409);

    expect(ApiUpload::query()->count())->toBe(1);
});

it('needs a customer token', function (): void {
    postJson(UPLOADS_URL, [])->assertUnauthorized();
});

it('sits behind the mobile-api limiter and the idempotency middleware', function (): void {
    $route = app('router')->getRoutes()->getByName('api.v1.customer.uploads.store');

    expect($route->gatherMiddleware())->toContain('throttle:mobile-api', 'idempotent');
});

it('refuses content that disguises itself as an image, before storing anything', function (string $name, string $content): void {
    post(UPLOADS_URL, ['type' => 'avatar', 'file' => UploadedFile::fake()->createWithContent($name, $content)], uploadHeaders(Customer::factory()->create()))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    expect(ApiUpload::query()->count())->toBe(0);
    Storage::disk('local')->assertDirectoryEmpty('/');
})->with([
    'svg named png' => ['x.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
    'html named jpg' => ['x.jpg', '<html><script>alert(1)</script></html>'],
    'php named jpg' => ['x.jpg', '<?php echo 1;'],
    'svg extension' => ['x.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'],
]);

it('refuses an image whose extension is not allowed for the type', function (): void {
    ob_start();
    imagepng(imagecreatetruecolor(20, 20));
    $png = (string) ob_get_clean();

    post(UPLOADS_URL, ['type' => 'avatar', 'file' => UploadedFile::fake()->createWithContent('x.php', $png)], uploadHeaders(Customer::factory()->create()))
        ->assertUnprocessable();

    expect(ApiUpload::query()->count())->toBe(0);
    Storage::disk('local')->assertDirectoryEmpty('/');
});

it('refuses a file over the type size limit', function (): void {
    post(UPLOADS_URL, ['type' => 'avatar', 'file' => UploadedFile::fake()->image('big.jpg', 100, 100)->size(6000)], uploadHeaders(Customer::factory()->create()))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    expect(ApiUpload::query()->count())->toBe(0);
});

it('strips EXIF from a file staged through the endpoint', function (): void {
    ob_start();
    imagejpeg(imagecreatetruecolor(40, 20), null, 90);
    $jpeg = (string) ob_get_clean();
    $payload = "Exif\0\0".'SECRET-GPS-DATA';
    $segment = "\xFF\xE1".pack('n', mb_strlen($payload, '8bit') + 2).$payload;
    $file = UploadedFile::fake()->createWithContent('photo.jpg', "\xFF\xD8".$segment.mb_substr($jpeg, 2, null, '8bit'));

    post(UPLOADS_URL, ['type' => 'avatar', 'file' => $file], uploadHeaders(Customer::factory()->create()))->assertCreated();

    expect(Storage::disk('local')->get(ApiUpload::query()->sole()->path))->not->toContain('SECRET-GPS-DATA');
});

it('removes staged rows and files when the customer is erased', function (): void {
    $customer = Customer::factory()->create();
    $mine = ApiUpload::factory()->for($customer, 'owner')->create();
    $other = ApiUpload::factory()->create();
    Storage::disk('local')->put($mine->path, 'x');
    Storage::disk('local')->put($other->path, 'x');

    $this->artisan('customers:erase', ['uuid' => $customer->uuid, '--force' => true])->assertExitCode(0);

    expect(ApiUpload::query()->sole()->is($other))->toBeTrue();
    Storage::disk('local')->assertMissing($mine->path);
    Storage::disk('local')->assertExists($other->path);
});
