<?php

declare(strict_types=1);

use App\Support\ProductionConfigCheck;
use Illuminate\Support\Facades\Artisan;

// A check rather than a boot-time exception: refusing to boot on a misconfigured
// environment turns a privacy problem into an outage. This runs in CI and at the
// end of a deploy, where a non-zero exit is a useful signal.

// Every case below asserts the EXIT CODE, which the module's master switch gates:
// dormant, the command only reports. The dormant behaviour is covered separately
// at the foot of this file.
beforeEach(fn () => config(['privacy.enabled' => true]));

it('passes on the shipped local configuration', function (): void {
    $this->artisan('privacy:check')->assertSuccessful();
});

it('fails when the log mailer would write email bodies to disk in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    config(['mail.default' => 'log']);

    $this->artisan('privacy:check')->assertFailed();
});

it('audits every non-development environment, not only one named production', function (string $environment): void {
    app()->detectEnvironment(fn (): string => $environment);
    config(['mail.default' => 'log']);

    $this->artisan('privacy:check')->assertFailed();
})->with(['staging', 'prod', 'Production']);

it('reports an unsafe mailer once and still runs its other checks', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    config([
        'mail.default' => 'log',
        'app.debug' => true,
        'app.key' => ProductionConfigCheck::PUBLISHED_APP_KEYS[0],
    ]);

    $exitCode = Artisan::call('privacy:check');
    $output = Artisan::output();

    expect($exitCode)->toBe(1)
        ->and(mb_substr_count($output, 'uses the `log` transport'))->toBe(1)
        ->and($output)->toContain('app.debug is on')->toContain('app.key is a published repository key');
});

it('fails when debug mode is on in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    config(['app.debug' => true, 'mail.default' => 'smtp']);

    $this->artisan('privacy:check')->assertFailed();
});

it('fails when the published example key is still in use', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    config([
        'mail.default' => 'smtp',
        'app.debug' => false,
        'session.secure' => true,
        'backup.backup.password' => 'set',
        'app.key' => 'base64:NClFlYGCLQeVcXUzprmu4wfWvfvT/lE9os2OluDruNI=',
    ]);

    $this->artisan('privacy:check')->assertFailed();
});

it('fails when a published key is still listed as a previous key', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    config([
        'app.debug' => false,
        'session.secure' => true,
        'backup.backup.password' => 'set',
        'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        'mail.default' => 'smtp',
        'app.previous_keys' => [ProductionConfigCheck::PUBLISHED_APP_KEYS[1]],
    ]);

    expect(Artisan::call('privacy:check'))->toBe(1)
        ->and(Artisan::output())->toContain('app.previous_keys');
});

it('fails when the default upload disk is public, in any environment', function (): void {
    config(['uploads.default_disk' => 'public']);

    $this->artisan('privacy:check')->assertFailed();
});

it('fails when the personal data registry is misconfigured', function (): void {
    config(['privacy.sources' => ['App\\Models\\NoSuchModel']]);

    $this->artisan('privacy:check')->assertFailed();
});

it('fails when backup archives are unencrypted in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    config([
        'mail.default' => 'smtp',
        'app.debug' => false,
        'session.secure' => true,
        'app.key' => 'base64:'.base64_encode(random_bytes(32)),
        // The archive holds the whole database plus the application directory.
        'backup.backup.password' => null,
    ]);

    $this->artisan('privacy:check')->assertFailed();
});

it('passes a correctly configured production environment', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    config([
        'mail.default' => 'smtp',
        'app.debug' => false,
        'session.secure' => true,
        'app.key' => 'base64:'.base64_encode(random_bytes(32)),
        'backup.backup.password' => 'a-real-password',
        'telescope.enabled' => false,
    ]);

    $this->artisan('privacy:check')->assertSuccessful();
});

it('fails on an empty backup password, which encrypts nothing', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    config([
        'mail.default' => 'smtp',
        'app.debug' => false,
        'session.secure' => true,
        'app.key' => 'base64:'.base64_encode(random_bytes(32)),
        // The shape a half-finished deploy leaves. ZipArchive treats it as none.
        'backup.backup.password' => '',
    ]);

    $this->artisan('privacy:check')->assertFailed();
});

it('accepts a truthy session.secure that env() left as a string', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    config([
        'mail.default' => 'smtp',
        'app.debug' => false,
        'app.key' => 'base64:'.base64_encode(random_bytes(32)),
        'backup.backup.password' => 'set',
        'telescope.enabled' => false,
        // SESSION_SECURE_COOKIE=1 — genuinely secure; env() does not cast it.
        'session.secure' => '1',
    ]);

    $this->artisan('privacy:check')->assertSuccessful();
});

it('warns without failing when a log window is below the configured minimum', function (): void {
    config(['audit.retention.days' => 90]);

    $this->artisan('privacy:check')
        ->expectsOutputToContain('audit.retention.days is 90 days, below the 365-day minimum.')
        ->assertSuccessful();
});

it('names no law unless the project configures one', function (): void {
    config(['audit.retention.days' => 90]);

    Artisan::call('privacy:check');

    expect(Artisan::output())->not->toContain('DPDP')->not->toContain('(');
});

it('cites the configured law and floor', function (): void {
    config([
        'audit.retention.days' => 90,
        'privacy.minimum_retention.days' => 730,
        'privacy.minimum_retention.citation' => 'Project retention schedule, section 4',
    ]);

    $this->artisan('privacy:check')
        ->expectsOutputToContain('audit.retention.days is 90 days, below the 730-day minimum (Project retention schedule, section 4).')
        ->assertSuccessful();
});

it('checks only the configured keys', function (): void {
    config([
        'audit.retention.days' => 90,
        'privacy.minimum_retention.keys' => ['privacy.retention.operational_days'],
    ]);

    $this->artisan('privacy:check')
        ->doesntExpectOutputToContain('audit.retention.days is 90')
        ->assertSuccessful();
});

it('does not check a minimum when the floor is zero', function (): void {
    config(['audit.retention.days' => 1, 'privacy.minimum_retention.days' => 0]);

    $this->artisan('privacy:check')
        ->doesntExpectOutputToContain('minimum')
        ->assertSuccessful();
});

it('does not warn about a window at the minimum or one kept forever', function (int $days): void {
    config(['audit.retention.days' => $days, 'privacy.retention.operational_days' => 365]);

    $this->artisan('privacy:check')
        ->doesntExpectOutputToContain('minimum')
        ->assertSuccessful();
})->with([365, 0]);

describe('while the module is dormant', function (): void {
    beforeEach(fn () => config(['privacy.enabled' => false]));

    it('reports a hazard without failing the build', function (): void {
        app()->detectEnvironment(fn (): string => 'production');
        config(['mail.default' => 'log']);

        $this->artisan('privacy:check')
            ->expectsOutputToContain('uses the `log` transport')
            ->expectsOutputToContain('advisory')
            ->assertSuccessful();
    });

    it('still fails nothing when the environment is clean', function (): void {
        $this->artisan('privacy:check')->assertSuccessful();
    });
});
