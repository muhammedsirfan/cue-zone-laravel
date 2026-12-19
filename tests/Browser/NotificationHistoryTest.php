<?php

declare(strict_types=1);

use App\Enums\NotificationCategoryEnum;

// Run locally before pushing a notifications UI change; see
// .ai/skills/project-conventions/rules/browser-testing.md.

it('has no accessibility violations on the notification history page', function (): void {
    signInBrowser(browserAdmin());

    visit('/notifications')->assertNoAccessibilityIssues();
})->group('browser');

it('filters the history page by category', function (): void {
    $admin = browserAdmin();

    $admin->notifications()->create([
        'id' => (string) Illuminate\Support\Str::uuid(),
        'type' => App\Notifications\CampaignInApp::class,
        'data' => ['title' => 'Quarterly offer', 'body' => '', 'link' => null, 'category' => NotificationCategoryEnum::Marketing->value],
    ]);

    signInBrowser($admin);

    visit('/notifications?category=account')
        ->assertDontSee('Quarterly offer');

    visit('/notifications?category=marketing')
        ->assertSee('Quarterly offer');
})->group('browser');
