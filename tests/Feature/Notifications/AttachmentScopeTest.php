<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Models\StoredUpload;
use App\Models\User;
use Illuminate\Support\Str;

// The mail channel resolves an attachment reference with no ownership check of
// its own, and promote() passes an already-stored reference straight through —
// so the only place to stop a sender attaching someone else's private file is
// at validation, by insisting on a fresh upload token.

it('rejects an attachment given as a stored reference rather than a token', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(makePanelRole('admin', FoundationPanel::Admin, true));

    $this->actingAs($admin)
        ->post(route('admin.notifications.store'), [
            'title' => 'Payroll',
            'body' => 'See attached.',
            'channels' => ['mail'],
            'category' => 'account',
            'audience' => 'filters',
            'schedule' => false,
            'content' => ['mail' => [
                'subject' => 'Payroll',
                // Someone else's private document.
                'attachments' => ['local:uploads/attachment/'.Str::uuid()->toString().'/payroll.xlsx'],
            ]],
        ])
        ->assertSessionHasErrors('content.mail.attachments.0');
});

it('accepts a fresh upload token', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(makePanelRole('admin', FoundationPanel::Admin, true));

    $this->actingAs($admin)
        ->post(route('admin.notifications.store'), [
            'title' => 'Payroll',
            'body' => 'See attached.',
            'channels' => ['mail'],
            'category' => 'account',
            'audience' => 'filters',
            'schedule' => false,
            'content' => ['mail' => [
                'subject' => 'Payroll',
                'attachments' => [Str::uuid()->toString()],
            ]],
        ])
        ->assertSessionHasNoErrors('content.mail.attachments.0');
});

it('accepts a stored reference the sender owns, so an unchanged edit still validates', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(makePanelRole('admin', FoundationPanel::Admin, true));

    $reference = 'local:uploads/attachment/'.Str::uuid()->toString().'/price-list.pdf';
    StoredUpload::query()->create([
        'reference' => $reference,
        'type' => 'attachment',
        'user_id' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.notifications.store'), [
            'title' => 'Prices',
            'body' => 'See attached.',
            'channels' => ['mail'],
            'category' => 'account',
            'audience' => 'filters',
            'schedule' => false,
            'content' => ['mail' => ['subject' => 'Prices', 'attachments' => [$reference]]],
        ])
        ->assertSessionHasNoErrors();
});

it('still rejects a stored reference belonging to someone else', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(makePanelRole('admin', FoundationPanel::Admin, true));
    $colleague = User::factory()->create();

    $reference = 'local:uploads/attachment/'.Str::uuid()->toString().'/payroll.xlsx';
    StoredUpload::query()->create([
        'reference' => $reference,
        'type' => 'attachment',
        'user_id' => $colleague->id,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.notifications.store'), [
            'title' => 'Payroll',
            'body' => 'See attached.',
            'channels' => ['mail'],
            'category' => 'account',
            'audience' => 'filters',
            'schedule' => false,
            'content' => ['mail' => ['subject' => 'Payroll', 'attachments' => [$reference]]],
        ])
        ->assertSessionHasErrors('content.mail.attachments.0');
});
