<?php

declare(strict_types=1);

use App\Enums\CampaignStateEnum;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\NotificationCampaign;
use App\Models\UserDevice;
use Maatwebsite\Excel\Facades\Excel;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;

/**
 * Force evaluation of a deferred data-table prop and return its payload.
 *
 * @param  array<string, mixed>  $query
 * @return array{rows: array<int, mixed>, meta: array<string, mixed>, state: array<string, mixed>}
 */
function pushTableProps(string $route, string $component, string $prop, array $query = []): array
{
    $version = app(HandleInertiaRequests::class)->version(request());

    $response = test()->get(route($route, $query), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $version,
        'X-Inertia-Partial-Component' => $component,
        'X-Inertia-Partial-Data' => $prop,
    ]);

    $response->assertOk();

    return $response->json("props.{$prop}");
}

it('lists campaigns newest first', function (): void {
    actingAsAdmin();

    NotificationCampaign::factory()->create(['title' => 'Older']);
    NotificationCampaign::factory()->create(['title' => 'Newer']);

    $props = pushTableProps('admin.notifications.index', 'admin/notifications/index', 'campaigns');

    expect($props['rows'])->toHaveCount(2)
        ->and($props['rows'][0]['title'])->toBe('Newer');
});

it('filters campaigns by state', function (): void {
    actingAsAdmin();

    NotificationCampaign::factory()->sent()->create();
    NotificationCampaign::factory()->failed()->create();

    $props = pushTableProps('admin.notifications.index', 'admin/notifications/index', 'campaigns', [
        'filter' => ['state' => CampaignStateEnum::Sent->value],
    ]);

    expect($props['rows'])->toHaveCount(1)
        ->and($props['rows'][0]['state'])->toBe(CampaignStateEnum::Sent->value);
});

it('searches campaigns by title and body', function (): void {
    actingAsAdmin();

    NotificationCampaign::factory()->create(['title' => 'Scheduled maintenance']);
    NotificationCampaign::factory()->create(['title' => 'New feature']);

    $props = pushTableProps('admin.notifications.index', 'admin/notifications/index', 'campaigns', [
        'filter' => ['search' => 'maintenance'],
    ]);

    expect($props['rows'])->toHaveCount(1);
});

it('lists devices with their owner', function (): void {
    actingAsAdmin();

    UserDevice::factory()->create(['device_name' => 'Work laptop']);

    $props = pushTableProps('admin.devices.index', 'admin/devices/index', 'devices');

    expect($props['rows'])->toHaveCount(1)
        ->and($props['rows'][0]['user_name'])->not->toBeNull()
        ->and($props['rows'][0]['device_name'])->toBe('Work laptop');
});

it('filters devices by platform', function (): void {
    actingAsAdmin();

    UserDevice::factory()->web()->count(2)->create();
    UserDevice::factory()->android()->create();

    $props = pushTableProps('admin.devices.index', 'admin/devices/index', 'devices', [
        'filter' => ['platform' => 'android'],
    ]);

    expect($props['rows'])->toHaveCount(1);
});

it('hides the registration token from the table payload', function (): void {
    actingAsAdmin();

    UserDevice::factory()->create();

    $props = pushTableProps('admin.devices.index', 'admin/devices/index', 'devices');

    expect($props['rows'][0])->not->toHaveKey('token')
        ->and($props['rows'][0])->not->toHaveKey('token_hash');
});

it('toggles a device push flag from the inline cell', function (): void {
    actingAsAdmin();

    $device = UserDevice::factory()->create(['push_enabled' => true]);

    patch(route('admin.devices.cell', $device->uuid), [
        'field' => 'push_enabled',
        'value' => false,
    ])->assertOk();

    expect($device->fresh()->push_enabled)->toBeFalse();
});

it('rejects an unknown cell field', function (): void {
    actingAsAdmin();

    $device = UserDevice::factory()->create();

    patch(route('admin.devices.cell', $device->uuid), [
        'field' => 'token',
        'value' => 'hijacked',
    ])->assertStatus(422);
});

it('includes a timestamp late on the final day of a date range', function (): void {
    // DateRangeFilter emits plain datetime bounds instead of whereDate(), which
    // wrapped the column in SQL DATE() and could not use an index. The upper
    // bound is half-open (< the next midnight) so the whole end day still
    // counts — this pins that, since a naive `<= '2026-03-02'` would compare
    // against midnight and silently drop everything after it.
    actingAsAdmin();

    NotificationCampaign::factory()->create([
        'title' => 'Late In The Day',
        'created_at' => '2026-03-02 23:59:59',
    ]);
    NotificationCampaign::factory()->create([
        'title' => 'Next Morning',
        'created_at' => '2026-03-03 00:00:01',
    ]);

    $props = pushTableProps('admin.notifications.index', 'admin/notifications/index', 'campaigns', [
        'filter' => ['created_at' => '2026-03-01,2026-03-02'],
    ]);

    $titles = array_column($props['rows'], 'title');

    expect($titles)->toContain('Late In The Day')
        ->and($titles)->not->toContain('Next Morning');
});

it('streams a devices csv with a header row and the created rows', function (): void {
    actingAsAdmin();

    UserDevice::factory()->create(['device_name' => 'Alpha Phone']);
    UserDevice::factory()->create(['device_name' => 'Beta Tablet']);

    $response = get(route('admin.devices.export'));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');

    $csv = $response->streamedContent();
    $lines = array_values(array_filter(explode("\n", mb_trim($csv))));

    expect($lines)->toHaveCount(3)
        ->and($lines[0])->toContain('Platform')
        ->and($csv)->toContain('Alpha Phone')
        ->and($csv)->toContain('Beta Tablet');
});

it('narrows the devices export by the filter query params', function (): void {
    actingAsAdmin();

    UserDevice::factory()->create(['device_name' => 'Keep Me']);
    UserDevice::factory()->create(['device_name' => 'Drop Me']);

    $csv = get(route('admin.devices.export', ['filter' => ['device_name' => 'Keep']]))
        ->assertOk()
        ->streamedContent();

    expect($csv)->toContain('Keep Me')
        ->and($csv)->not->toContain('Drop Me');
});

it('downloads a devices xlsx workbook when format=xlsx', function (): void {
    Excel::fake();
    actingAsAdmin();
    UserDevice::factory()->count(2)->create();

    get(route('admin.devices.export', ['format' => 'xlsx']))->assertOk();

    Excel::assertDownloaded('devices.xlsx');
});

it('blocks the devices export without read.devices', function (): void {
    actingAs(adminUserWith(['access.dashboard']));

    get(route('admin.devices.export'))->assertForbidden();
});

it('bulk deletes only the selected devices by uuid', function (): void {
    fakeMessaging();
    actingAsAdmin();

    $a = UserDevice::factory()->create();
    $b = UserDevice::factory()->create();
    $keep = UserDevice::factory()->create();

    from(route('admin.devices.index'))
        ->delete(route('admin.devices.bulk-destroy'), ['ids' => [$a->uuid, $b->uuid]])
        ->assertRedirect(route('admin.devices.index'));

    expect(UserDevice::query()->count())->toBe(1)
        ->and(UserDevice::query()->whereKey($keep->id)->exists())->toBeTrue();
});

it('requires at least one id to bulk delete devices', function (): void {
    actingAsAdmin();
    UserDevice::factory()->create();

    from(route('admin.devices.index'))
        ->delete(route('admin.devices.bulk-destroy'), ['ids' => []])
        ->assertSessionHasErrors('ids');

    expect(UserDevice::query()->count())->toBe(1);
});

it('forbids bulk deleting devices without delete.devices', function (): void {
    actingAs(adminUserWith(['read.devices']));

    $device = UserDevice::factory()->create();

    delete(route('admin.devices.bulk-destroy'), ['ids' => [$device->uuid]])->assertForbidden();

    expect(UserDevice::query()->count())->toBe(1);
});
