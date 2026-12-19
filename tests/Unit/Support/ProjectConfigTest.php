<?php

declare(strict_types=1);

use App\Support\ProjectConfig;
use Illuminate\Config\Repository;

// Project-owned config lives under `config/project/*.php` so the starter's
// own config files stay as shipped and a project never edits them. This is
// the merge that puts the two halves back together at boot.

it('merges a project upload type into the foundation set', function (): void {
    $config = new Repository([
        'uploads' => ['types' => ['image' => ['rules' => ['file']]]],
        'project' => ['uploads' => ['types' => ['invoice' => ['rules' => ['file', 'mimes:pdf']]]]],
    ]);

    ProjectConfig::merge($config);

    expect($config->get('uploads.types'))->toHaveKeys(['image', 'invoice'])
        ->and($config->get('uploads.types.invoice.rules'))->toBe(['file', 'mimes:pdf']);
});

it('lets a project override a foundation upload type', function (): void {
    // A project that needs a bigger avatar should not have to edit the whole
    // uploads config to get one.
    $config = new Repository([
        'uploads' => ['types' => ['avatar' => ['max_width' => 512]]],
        'project' => ['uploads' => ['types' => ['avatar' => ['max_width' => 1024]]]],
    ]);

    ProjectConfig::merge($config);

    expect($config->get('uploads.types.avatar.max_width'))->toBe(1024);
});

it('merges a project campaign channel into the foundation set', function (): void {
    $config = new Repository([
        'campaigns' => ['channels' => ['mail' => 'MailChannel']],
        'project' => ['campaigns' => ['channels' => ['sms' => 'SmsChannel']]],
    ]);

    ProjectConfig::merge($config);

    expect($config->get('campaigns.channels'))->toBe(['mail' => 'MailChannel', 'sms' => 'SmsChannel']);
});

it('leaves the foundation config alone when the project defines nothing', function (): void {
    $config = new Repository([
        'uploads' => ['types' => ['image' => ['rules' => ['file']]]],
        'campaigns' => ['channels' => ['mail' => 'MailChannel']],
    ]);

    ProjectConfig::merge($config);

    expect($config->get('uploads.types'))->toBe(['image' => ['rules' => ['file']]])
        ->and($config->get('campaigns.channels'))->toBe(['mail' => 'MailChannel']);
});

it('only replaces whole entries, never merges two definitions together', function (): void {
    // A half-overridden upload type would validate against a mix of both rule
    // sets, which is never what a project means by redefining one.
    $config = new Repository([
        'uploads' => ['types' => ['document' => ['rules' => ['file', 'mimes:pdf'], 'extensions' => ['pdf']]]],
        'project' => ['uploads' => ['types' => ['document' => ['rules' => ['file', 'mimes:docx']]]]],
    ]);

    ProjectConfig::merge($config);

    expect($config->get('uploads.types.document'))->toBe(['rules' => ['file', 'mimes:docx']]);
});

it('lets a project replace a foundation scalar', function (): void {
    $config = new Repository([
        'appearance' => ['default' => 'system'],
        'project' => ['appearance' => ['default' => 'dark']],
    ]);

    ProjectConfig::merge($config);

    expect($config->get('appearance.default'))->toBe('dark');
});

it('keeps the foundation scalar when the project leaves it unset', function (): void {
    // null means "not decided", so an env-driven foundation value survives a
    // project file that only documents the key.
    $config = new Repository([
        'appearance' => ['default' => 'light'],
        'project' => ['appearance' => ['default' => null]],
    ]);

    ProjectConfig::merge($config);

    expect($config->get('appearance.default'))->toBe('light');
});

it('lets a project replace the browser chrome colours and keeps them when null', function (): void {
    $config = new Repository([
        'appearance' => ['chrome' => ['light' => '#fcfcfc', 'dark' => '#292929']],
        'project' => ['appearance' => ['chrome' => ['light' => '#12332d', 'dark' => null]]],
    ]);

    ProjectConfig::merge($config);

    expect($config->get('appearance.chrome.light'))->toBe('#12332d')
        ->and($config->get('appearance.chrome.dark'))->toBe('#292929');
});

it('treats false and zero as a decision, not as unset', function (): void {
    $config = new Repository([
        'security' => ['staff_password_reset' => true],
        'privacy' => ['minimum_retention' => ['days' => 365]],
        'project' => [
            'security' => ['staff_password_reset' => false],
            'privacy' => ['minimum_retention' => ['days' => 0]],
        ],
    ]);

    ProjectConfig::merge($config);

    expect($config->get('security.staff_password_reset'))->toBeFalse()
        ->and($config->get('privacy.minimum_retention.days'))->toBe(0);
});

it('merges the project retention floor over the foundation one key by key', function (): void {
    $config = new Repository([
        'privacy' => ['minimum_retention' => ['days' => 365, 'keys' => ['audit.retention.days'], 'citation' => null]],
        'project' => ['privacy' => ['minimum_retention' => ['citation' => 'Project law']]],
    ]);

    ProjectConfig::merge($config);

    expect($config->get('privacy.minimum_retention'))
        ->toBe(['days' => 365, 'keys' => ['audit.retention.days'], 'citation' => 'Project law']);
});
