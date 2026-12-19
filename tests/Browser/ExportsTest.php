<?php

declare(strict_types=1);

use App\Enums\ExportStatus;
use App\Models\DataExport;

// Run locally before pushing an exports UI change; see
// .ai/skills/project-conventions/rules/browser-testing.md.

it('lists the signed-in users exports with a download link only while one is usable', function (): void {
    $admin = browserAdmin();

    $ready = DataExport::factory()->ready()->create(['user_id' => $admin->id, 'key' => 'audits']);
    $ready->forceFill(['path' => "data-exports/{$ready->uuid}.csv"])->save();
    DataExport::factory()->create(['user_id' => $admin->id, 'key' => 'users', 'status' => ExportStatus::Failed]);

    signInBrowser($admin);

    visit('/settings/exports')
        ->assertSee('Audit log')
        ->assertSee('Failed')
        ->assertSee('Download')
        ->assertNoAccessibilityIssues();
})->group('browser');

it('shows the empty state when nothing was exported', function (): void {
    signInBrowser(browserAdmin());

    visit('/settings/exports')->assertSee('No exports yet.');
})->group('browser');
