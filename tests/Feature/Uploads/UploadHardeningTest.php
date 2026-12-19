<?php

declare(strict_types=1);

use App\Enums\PermissionEnum;
use App\Helpers\FileHelper;
use App\Models\TemporaryFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
});

/** A real PDF header, so the file's contents sniff as `application/pdf`. */
function pdfBytes(): string
{
    return "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
}

/** @return array{0: User, 1: string} */
function stagedPdf(): array
{
    $owner = User::factory()->create();
    actingAs($owner);

    $token = post(route('upload'), [
        'type' => 'document',
        'file' => UploadedFile::fake()->createWithContent('plan.pdf', pdfBytes()),
    ])->assertCreated()->json('file_token');

    return [$owner, $token];
}

describe('per-type permission', function (): void {
    beforeEach(function (): void {
        config(['uploads.types.restricted' => [
            'rules' => ['file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:1024'],
            'extensions' => ['pdf'],
            'permission' => PermissionEnum::all()[0],
        ]]);
    });

    it('refuses staging to a user without the permission, before anything is stored', function (): void {
        actingAs(User::factory()->create());

        post(route('upload'), [
            'type' => 'restricted',
            'file' => UploadedFile::fake()->createWithContent('plan.pdf', pdfBytes()),
        ])->assertForbidden();

        expect(TemporaryFile::query()->count())->toBe(0);
        Storage::disk('local')->assertDirectoryEmpty('uploads');
    });

    it('refuses a user holding a different permission', function (): void {
        actingAs(adminUserWith([PermissionEnum::all()[1]]));

        post(route('upload'), [
            'type' => 'restricted',
            'file' => UploadedFile::fake()->createWithContent('plan.pdf', pdfBytes()),
        ])->assertForbidden();

        expect(TemporaryFile::query()->count())->toBe(0);
        Storage::disk('local')->assertDirectoryEmpty('uploads');
    });

    it('refuses before it validates the file', function (): void {
        actingAs(User::factory()->create());

        post(route('upload'), [
            'type' => 'restricted',
            'file' => UploadedFile::fake()->createWithContent('plan.pdf', 'not a pdf'),
        ])->assertForbidden();
    });

    it('turns a guest away with 401', function (): void {
        post(route('upload'), [
            'type' => 'restricted',
            'file' => UploadedFile::fake()->createWithContent('plan.pdf', pdfBytes()),
        ], ['Accept' => 'application/json'])->assertUnauthorized();

        post(route('upload'), [
            'type' => 'image',
            'file' => UploadedFile::fake()->image('photo.jpg'),
        ], ['Accept' => 'application/json'])->assertUnauthorized();

        expect(TemporaryFile::query()->count())->toBe(0);
        Storage::disk('local')->assertDirectoryEmpty('uploads');
    });

    it('stages for a user holding the permission', function (): void {
        actingAs(adminUserWith([PermissionEnum::all()[0]]));

        post(route('upload'), [
            'type' => 'restricted',
            'file' => UploadedFile::fake()->createWithContent('plan.pdf', pdfBytes()),
        ])->assertCreated();

        expect(TemporaryFile::query()->count())->toBe(1);
    });

    it('lets the super-admin through, as every other gate does', function (): void {
        actingAsAdmin();

        post(route('upload'), [
            'type' => 'restricted',
            'file' => UploadedFile::fake()->createWithContent('plan.pdf', pdfBytes()),
        ])->assertCreated();
    });

    it('leaves a type without a permission open to every signed-in user', function (): void {
        actingAs(User::factory()->create());

        post(route('upload'), ['type' => 'image', 'file' => UploadedFile::fake()->image('photo.jpg')])
            ->assertCreated();
    });
});

describe('PDF responses', function (): void {
    it('sandboxes a staged PDF', function (): void {
        [, $token] = stagedPdf();

        $response = $this->get(TemporaryFile::query()->where('folder', $token)->sole()->previewUrl())->assertOk();

        expect($response->headers->get('Content-Security-Policy'))->toBe('sandbox')
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
            ->and($response->headers->get('Content-Type'))->toBe('application/pdf');
    });

    it('sandboxes a PDF served from a private disk', function (): void {
        [$owner, $token] = stagedPdf();

        $reference = FileHelper::promoteToPrivate($token, 'document', $owner->id);

        $response = $this->get(FileHelper::url($reference))->assertOk();

        expect($response->headers->get('Content-Security-Policy'))->toBe('sandbox')
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    });

    it('does not sandbox an image served from a private disk', function (): void {
        actingAs($owner = User::factory()->create());

        $token = post(route('upload'), ['type' => 'image', 'file' => UploadedFile::fake()->image('photo.jpg')])
            ->assertCreated()
            ->json('file_token');

        $reference = FileHelper::promoteToPrivate($token, 'image', $owner->id);

        $response = $this->get(FileHelper::url($reference))->assertOk();

        expect($response->headers->get('Content-Security-Policy'))->toBeNull()
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    });

    it('does not sandbox an image', function (): void {
        actingAs(User::factory()->create());

        $token = post(route('upload'), ['type' => 'image', 'file' => UploadedFile::fake()->image('photo.jpg')])
            ->assertCreated()
            ->json('file_token');

        $response = $this->get(TemporaryFile::query()->where('folder', $token)->sole()->previewUrl())->assertOk();

        expect($response->headers->get('Content-Security-Policy'))->toBeNull()
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    });
});

describe('content decides the image type', function (): void {
    it('refuses text uploaded as an image, whatever its name says', function (): void {
        actingAs(User::factory()->create());

        // A real temp file, not a fake: a fake reports the MIME type of its name.
        $path = tempnam(sys_get_temp_dir(), 'not-an-image');
        file_put_contents($path, "just,some,text\n1,2,3");

        try {
            post(route('upload'), [
                'type' => 'image',
                'file' => new UploadedFile($path, 'x.jpg', 'image/jpeg', null, true),
            ])->assertUnprocessable()->assertJsonValidationErrors('file');
        } finally {
            File::delete($path);
        }

        expect(TemporaryFile::query()->count())->toBe(0);
        Storage::disk('local')->assertDirectoryEmpty('uploads');
    });

    it('refuses HTML and SVG uploaded as an image, whatever their name says', function (string $name, string $declared, string $content): void {
        actingAs(User::factory()->create());

        $path = tempnam(sys_get_temp_dir(), 'not-an-image');
        file_put_contents($path, $content);

        try {
            post(route('upload'), [
                'type' => 'image',
                'file' => new UploadedFile($path, $name, $declared, null, true),
            ])->assertUnprocessable()->assertJsonValidationErrors('file');
        } finally {
            File::delete($path);
        }

        expect(TemporaryFile::query()->count())->toBe(0);
        Storage::disk('local')->assertDirectoryEmpty('uploads');
    })->with([
        'html as png' => ['x.png', 'image/png', '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>'],
        'html as jpg' => ['x.jpg', 'image/jpeg', '<html><script>alert(1)</script></html>'],
        'svg as png' => ['x.png', 'image/png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
    ]);

    it('makes no thumbnail of a text file named like an image', function (): void {
        $token = Str::uuid()->toString();
        Storage::disk('public')->put("uploads/image/{$token}/x.jpg", "just,some,text\n1,2,3");

        expect(FileHelper::thumbnail("public:uploads/image/{$token}/x.jpg", 100))->toBeNull();

        Storage::disk('public')->assertMissing("uploads/image/{$token}/x_100x100.jpg");
    });

    it('makes a thumbnail of a real image whose extension is missing', function (): void {
        $token = Str::uuid()->toString();
        Storage::disk('public')->putFileAs("uploads/image/{$token}", UploadedFile::fake()->image('photo.jpg', 300, 300), 'photo');

        expect(FileHelper::thumbnail("public:uploads/image/{$token}/photo", 100))->not->toBeNull();
    });
});
