<?php

declare(strict_types=1);

use App\Models\User;
use OwenIt\Auditing\Models\Audit;

// An export is a bulk read of data the viewer could otherwise only page through,
// so the trail records who took it, which filters narrowed it and how many rows
// left. It must not record what they searched for.

it('audits a streamed export with the filter names and row count, never the values', function (): void {
    $admin = actingAsAdmin();
    User::factory()->count(2)->create();

    $csv = $this->get(route('admin.audits.export', [
        'filter' => ['event' => 'created', 'search' => 'Wilhelmina Ashgrove'],
        'sort' => '-created_at',
    ]))->assertOk()->streamedContent();

    $audit = Audit::query()->where('event', 'audits.exported')->latest('id')->firstOrFail();

    expect($audit->user_id)->toBe($admin->id)
        ->and($audit->new_values['format'])->toBe('csv')
        ->and($audit->new_values['filters'])->toBe(['event', 'search'])
        ->and($audit->new_values['sort'])->toBe('-created_at')
        ->and($audit->new_values['rows'])->toBeInt()
        ->and(json_encode($audit->new_values))->not->toContain('Wilhelmina')
        ->and($csv)->not->toBe('');
});

it('audits an xlsx export with its format', function (): void {
    actingAsAdmin();

    $this->get(route('admin.audits.export', ['format' => 'xlsx']))->assertOk();

    expect(Audit::query()->where('event', 'audits.exported')->latest('id')->firstOrFail()->new_values['format'])->toBe('xlsx');
});

it('audits a users export', function (): void {
    actingAsAdmin();

    $this->get(route('admin.users.export'))->assertOk()->streamedContent();

    expect(Audit::query()->where('event', 'users.exported')->exists())->toBeTrue();
});

it('keeps the streamed csv byte for byte as it was', function (): void {
    actingAsAdmin();

    $csv = $this->get(route('admin.audits.export'))->assertOk()->streamedContent();

    // No BOM on the streamed download; only the queued file carries one.
    expect($csv)->toStartWith("When,Actor,Event,Record,Changed,\"IP Address\",Tags\n");
});
