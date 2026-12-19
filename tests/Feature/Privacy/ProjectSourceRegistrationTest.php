<?php

declare(strict_types=1);

use App\Contracts\ErasesPersonalData;
use App\Contracts\ExportsPersonalData;
use App\Contracts\PersonalDataSubject;
use App\Contracts\RefusesErasure;
use App\Enums\ErasureTier;
use App\Models\User;
use App\Support\Privacy\ErasureRefusal;
use App\Support\Privacy\PersonalDataRegistry;
use App\Support\Privacy\UserDataExporter;
use App\Support\Privacy\UserEraser;
use App\Support\ProjectConfig;
use Illuminate\Database\Eloquent\Model;

// The whole point of the config-driven registry: a project adds its own tables
// without touching a foundation file. If this breaks, the extension point
// is decorative.

final class ProjectInvoiceSource implements ErasesPersonalData, ExportsPersonalData
{
    public static array $erased = [];

    public static function personalDataLabel(): string
    {
        return 'project_invoices';
    }

    public static function erasureTier(): ErasureTier
    {
        return ErasureTier::Identity;
    }

    public static function exportPersonalData(PersonalDataSubject $subject): iterable
    {
        yield ['invoice' => 'INV-1', 'subject' => $subject->getKey()];
    }

    public static function countPersonalData(PersonalDataSubject $subject): int
    {
        return 1;
    }

    public static function erasePersonalData(PersonalDataSubject $subject): int
    {
        self::$erased[] = $subject->getKey();

        return 1;
    }
}

final class OperationalRefusingSource implements ErasesPersonalData, RefusesErasure
{
    public static function personalDataLabel(): string
    {
        return 'operational_refusing';
    }

    public static function erasureTier(): ErasureTier
    {
        return ErasureTier::Operational;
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
        return new ErasureRefusal('open', 'Open.');
    }
}

beforeEach(function (): void {
    ProjectInvoiceSource::$erased = [];

    // Exactly what config/project/privacy.php does, through the same merge.
    config()->set('project.privacy.sources', [ProjectInvoiceSource::class]);
    ProjectConfig::merge(config());
});

it('appends a project source rather than replacing the foundation list', function (): void {
    expect(PersonalDataRegistry::all())
        ->toContain(ProjectInvoiceSource::class)
        ->toContain(App\Models\UserDevice::class);
});

it('exports a project source alongside the foundation ones', function (): void {
    $user = User::factory()->create();

    $export = app(UserDataExporter::class)->toArray($user);

    expect($export['data'])->toHaveKey('project_invoices')
        ->and($export['data']['project_invoices'][0]['invoice'])->toBe('INV-1');
});

it('erases a project source', function (): void {
    $user = User::factory()->create();

    app(UserEraser::class)->erase($user);

    expect(ProjectInvoiceSource::$erased)->toBe([$user->id]);
});

it('rejects a source that implements neither contract', function (): void {
    config()->set('privacy.sources', [stdClass::class]);

    expect(fn () => PersonalDataRegistry::validate())->toThrow(RuntimeException::class);
});

it('rejects a source class that does not exist', function (): void {
    config()->set('privacy.sources', ['App\\Models\\NoSuchModel']);

    expect(fn () => PersonalDataRegistry::validate())->toThrow(RuntimeException::class);
});

it('rejects a refusing source that is not identity tier', function (): void {
    config()->set('privacy.sources', [OperationalRefusingSource::class]);

    expect(fn () => PersonalDataRegistry::validate())->toThrow(RuntimeException::class, 'must be Identity tier');
});
