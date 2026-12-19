<?php

declare(strict_types=1);

use App\Support\Uploads\UploadType;

// The merge is wired in FoundationServiceProvider::register(); these prove it
// actually ran against the real config files, not just in isolation.

it('exposes every project upload type as a usable upload type', function (): void {
    // Asserted on the difference rather than inside a loop: a project with no
    // upload types of its own would otherwise run an empty loop and assert
    // nothing, which reads as a passing test.
    $declared = array_keys((array) config('project.uploads.types', []));
    $usable = array_filter($declared, UploadType::exists(...));

    expect(array_diff($declared, $usable))->toBe([]);
});

it('keeps the foundation upload types available', function (): void {
    expect(config('uploads.types'))->toHaveKeys(['image', 'avatar', 'editor', 'document', 'attachment', 'video']);
});

it('registers a delivery class for every campaign channel', function (): void {
    foreach (App\Enums\CampaignChannelEnum::cases() as $case) {
        expect(config("campaigns.channels.{$case->value}"))->not->toBeNull();
    }
});

it('folds a project CSP origin into the emitted policy', function (): void {
    // The whole point of the extension point: `config/security.php`
    // stays as shipped, so a project adding a CDN has
    // to be able to do it from its own file and have the header change.
    config(['project.security.csp.extra' => ['img-src' => ['https://cdn.example.test']]]);

    App\Support\ProjectConfig::merge(app('config'));

    actingAsAdmin();

    $header = $this->get(route('admin.dashboard'))->headers->get('Content-Security-Policy');

    expect($header)->toContain('https://cdn.example.test');
});

it('keeps the foundation CSP directives when a project adds its own', function (): void {
    config(['project.security.csp.extra' => ['img-src' => ['https://cdn.example.test']]]);

    App\Support\ProjectConfig::merge(app('config'));

    actingAsAdmin();

    $header = (string) $this->get(route('admin.dashboard'))->headers->get('Content-Security-Policy');

    // An `extra` entry appends to its directive; it must not replace what the
    // foundation already allows, or adding a CDN would drop `data:` and `blob:`
    // and break every inline preview.
    expect($header)->toContain("img-src 'self' data: blob: https://cdn.example.test")
        ->and($header)->toContain("frame-ancestors 'none'");
});

it('appends a project idle-expiring token model to the foundation list', function (): void {
    config(['project.security.tokens.idle_models' => [Tests\Fixtures\Models\ServiceAccount::class]]);

    App\Support\ProjectConfig::merge(app('config'));

    expect(config('security.tokens.idle_models'))->toBe([App\Models\Customer::class, Tests\Fixtures\Models\ServiceAccount::class]);
});
