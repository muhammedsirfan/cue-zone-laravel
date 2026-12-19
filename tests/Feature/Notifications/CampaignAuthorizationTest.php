<?php

declare(strict_types=1);

use App\Enums\CampaignAudienceEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\CampaignStateEnum;
use App\Enums\NotificationCategoryEnum;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\NotificationCampaign;
use App\Models\UserDevice;
use Illuminate\Support\Facades\Bus;
use Maatwebsite\Excel\Facades\Excel;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

it('lets an admin view the campaign list', function (): void {
    actingAsAdmin();

    get(route('admin.notifications.index'))->assertOk();
});

it('blocks a user without read.notifications', function (): void {
    actingAs(adminUserWith(['access.dashboard']));

    get(route('admin.notifications.index'))->assertForbidden();
});

it('blocks a user without create.notifications from composing', function (): void {
    actingAs(adminUserWith(['read.notifications']));

    get(route('admin.notifications.create'))->assertForbidden();
});

it('live-validates one field without running the send-time checks', function (): void {
    actingAsAdmin();

    post(route('admin.notifications.store'), ['title' => 'Service update'], [
        'Precognition' => 'true',
        'Precognition-Validate-Only' => 'title',
    ])->assertNoContent();

    expect(NotificationCampaign::query()->exists())->toBeFalse();
});

it('queues a campaign immediately when not scheduled', function (): void {
    Bus::fake();
    $admin = actingAsAdmin();

    post(route('admin.notifications.store'), [
        'channels' => [CampaignChannelEnum::Fcm->value],
        'category' => NotificationCategoryEnum::Marketing->value,
        'title' => 'Service update',
        'body' => 'We are back online.',
        'audience' => CampaignAudienceEnum::Filters->value,
        'schedule' => false,
    ])->assertRedirect(route('admin.notifications.index'));

    Bus::assertDispatched(SendNotificationCampaignJob::class);

    $campaign = NotificationCampaign::query()->sole();

    expect($campaign->state)->toBe(CampaignStateEnum::Queued)
        ->and($campaign->created_by)->toBe($admin->id);
});

it('stores a scheduled campaign without queuing it', function (): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), [
        'channels' => [CampaignChannelEnum::Fcm->value],
        'category' => NotificationCategoryEnum::Marketing->value,
        'title' => 'Planned maintenance',
        'body' => 'Starting at midnight.',
        'audience' => CampaignAudienceEnum::Filters->value,
        'schedule' => true,
        'scheduled_at' => now()->addDay()->toDateTimeString(),
    ])->assertRedirect();

    Bus::assertNotDispatched(SendNotificationCampaignJob::class);
    expect(NotificationCampaign::query()->sole()->state)->toBe(CampaignStateEnum::Scheduled);
});

it('rejects a scheduled campaign set in the past', function (): void {
    actingAsAdmin();

    post(route('admin.notifications.store'), [
        'channels' => [CampaignChannelEnum::Fcm->value],
        'category' => NotificationCategoryEnum::Marketing->value,
        'title' => 'Too late',
        'body' => 'Nope.',
        'audience' => CampaignAudienceEnum::Filters->value,
        'schedule' => true,
        'scheduled_at' => now()->subHour()->toDateTimeString(),
    ])->assertSessionHasErrors('scheduled_at');
});

it('derives the topic from the category rather than taking one', function (): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), [
        'channels' => [CampaignChannelEnum::Fcm->value],
        'category' => NotificationCategoryEnum::Marketing->value,
        'title' => 'Topic send',
        'body' => 'Body.',
        'audience' => CampaignAudienceEnum::Topic->value,
        'schedule' => false,
    ])->assertRedirect(route('admin.notifications.index'));

    // A free-text topic would be a broadcast list nobody's preferences apply
    // to; tying it to the category keeps a topic send inside the opt-out.
    expect(NotificationCampaign::query()->sole()->topic)
        ->toBe(NotificationCategoryEnum::Marketing->topic());
});

it('refuses to broadcast security to a topic', function (): void {
    actingAsAdmin();

    // Nobody can unsubscribe from a topic, and nobody may be forced onto a
    // security list they cannot leave.
    post(route('admin.notifications.store'), [
        'channels' => [CampaignChannelEnum::Fcm->value],
        'category' => NotificationCategoryEnum::Security->value,
        'title' => 'Security topic',
        'body' => 'Body.',
        'audience' => CampaignAudienceEnum::Topic->value,
        'schedule' => false,
    ])->assertSessionHasErrors('category');
});

it('stores only the filters belonging to the chosen audience mode', function (): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), [
        'channels' => [CampaignChannelEnum::Fcm->value],
        'category' => NotificationCategoryEnum::Marketing->value,
        'title' => 'Device targeted',
        'body' => 'Body.',
        'audience' => CampaignAudienceEnum::Devices->value,
        'schedule' => false,
        'filters' => [
            'platforms' => ['web'],
            'search' => 'should-be-dropped',
            'roles' => ['also-dropped'],
        ],
    ])->assertRedirect();

    expect(NotificationCampaign::query()->sole()->filters)
        ->toHaveKey('platforms')
        ->not->toHaveKey('search')
        ->not->toHaveKey('roles');
});

it('previews the audience using the same resolver the send uses', function (): void {
    actingAsAdmin();
    UserDevice::factory()->web()->count(2)->create();
    UserDevice::factory()->android()->create();

    postJson(route('admin.notifications.preview'), [
        'audience' => CampaignAudienceEnum::Devices->value,
        'category' => NotificationCategoryEnum::Marketing->value,
        'channels' => [CampaignChannelEnum::Fcm->value],
        'filters' => ['platforms' => ['web']],
    ])->assertOk()->assertJson([
        'countable' => true,
        'channels' => [CampaignChannelEnum::Fcm->value => 2],
    ]);
});

it('reports a topic audience as uncountable', function (): void {
    actingAsAdmin();

    postJson(route('admin.notifications.preview'), [
        'audience' => CampaignAudienceEnum::Topic->value,
        'category' => NotificationCategoryEnum::Marketing->value,
        'channels' => [CampaignChannelEnum::Fcm->value],
    ])->assertOk()->assertJson(['countable' => false, 'channels' => []]);
});

it('stores the push sound option the operator chose', function (): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), [
        'channels' => [CampaignChannelEnum::Fcm->value],
        'category' => NotificationCategoryEnum::Marketing->value,
        'content' => ['fcm' => ['sound' => false]],
        'title' => 'Quiet update',
        'body' => 'Delivered silently.',
        'audience' => CampaignAudienceEnum::Filters->value,
        'schedule' => false,
    ])->assertRedirect(route('admin.notifications.index'));

    expect(NotificationCampaign::query()->sole()->contentFor(CampaignChannelEnum::Fcm))
        ->toBe(['sound' => false]);
});

it('drops the push sound option when push is not a selected channel', function (): void {
    Bus::fake();
    actingAsAdmin();

    // The compose page keeps every channel's fields mounted, so unticking push
    // must not leave its option behind.
    post(route('admin.notifications.store'), [
        'channels' => [CampaignChannelEnum::Mail->value],
        'category' => NotificationCategoryEnum::Marketing->value,
        'content' => [
            'fcm' => ['sound' => false],
            'mail' => ['subject' => 'Hello', 'html' => '<p>Hi</p>'],
        ],
        'title' => 'Email only',
        'body' => 'No push here.',
        'audience' => CampaignAudienceEnum::Filters->value,
        'schedule' => false,
    ])->assertRedirect(route('admin.notifications.index'));

    expect(NotificationCampaign::query()->sole()->content)->not->toHaveKey('fcm');
});

it('rejects a malformed date on the audience preview instead of erroring', function (): void {
    actingAsAdmin();

    // Reached Carbon::parse() inside the resolver and threw, turning a typo into
    // a 500.
    postJson(route('admin.notifications.preview'), [
        'audience' => CampaignAudienceEnum::Filters->value,
        'category' => NotificationCategoryEnum::Marketing->value,
        'channels' => [CampaignChannelEnum::Fcm->value],
        'filters' => ['registered_from' => 'not-a-date'],
    ])->assertSessionHasErrors('filters.registered_from');
});

it('keeps every other filter when validating the date keys', function (): void {
    actingAsAdmin();
    UserDevice::factory()->web()->count(2)->create();
    UserDevice::factory()->android()->create();

    // Declaring nested `filters.*` rules narrows validated() to those keys, which
    // would silently drop `platforms` and widen the audience.
    postJson(route('admin.notifications.preview'), [
        'audience' => CampaignAudienceEnum::Devices->value,
        'category' => NotificationCategoryEnum::Marketing->value,
        'channels' => [CampaignChannelEnum::Fcm->value],
        'filters' => ['platforms' => ['web']],
    ])->assertOk()->assertJson(['channels' => [CampaignChannelEnum::Fcm->value => 2]]);
});

it('streams a campaigns csv with a header row and the created rows', function (): void {
    actingAsAdmin();

    NotificationCampaign::factory()->create(['title' => 'Alpha Launch']);
    NotificationCampaign::factory()->create(['title' => 'Beta Reminder']);

    $response = get(route('admin.notifications.export'));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');

    $csv = $response->streamedContent();
    $lines = array_values(array_filter(explode("\n", mb_trim($csv))));

    expect($lines)->toHaveCount(3)
        ->and($lines[0])->toContain('Title')
        ->and($csv)->toContain('Alpha Launch')
        ->and($csv)->toContain('Beta Reminder');
});

it('narrows the campaigns export by the filter query params', function (): void {
    actingAsAdmin();

    NotificationCampaign::factory()->create(['title' => 'Keep Me']);
    NotificationCampaign::factory()->create(['title' => 'Drop Me']);

    $csv = get(route('admin.notifications.export', ['filter' => ['title' => 'Keep']]))
        ->assertOk()
        ->streamedContent();

    expect($csv)->toContain('Keep Me')
        ->and($csv)->not->toContain('Drop Me');
});

it('downloads a campaigns xlsx workbook when format=xlsx', function (): void {
    Excel::fake();
    actingAsAdmin();
    NotificationCampaign::factory()->count(2)->create();

    get(route('admin.notifications.export', ['format' => 'xlsx']))->assertOk();

    Excel::assertDownloaded('campaigns.xlsx');
});

it('blocks the campaigns export without read.notifications', function (): void {
    actingAs(adminUserWith(['access.dashboard']));

    get(route('admin.notifications.export'))->assertForbidden();
});

it('bulk deletes only the selected campaigns by uuid', function (): void {
    actingAsAdmin();

    $a = NotificationCampaign::factory()->create();
    $b = NotificationCampaign::factory()->create();
    $keep = NotificationCampaign::factory()->create();

    from(route('admin.notifications.index'))
        ->delete(route('admin.notifications.bulk-destroy'), ['ids' => [$a->uuid, $b->uuid]])
        ->assertRedirect(route('admin.notifications.index'));

    expect(NotificationCampaign::query()->count())->toBe(1)
        ->and(NotificationCampaign::query()->whereKey($keep->id)->exists())->toBeTrue();
});

it('requires at least one id to bulk delete campaigns', function (): void {
    actingAsAdmin();
    NotificationCampaign::factory()->create();

    from(route('admin.notifications.index'))
        ->delete(route('admin.notifications.bulk-destroy'), ['ids' => []])
        ->assertSessionHasErrors('ids');

    expect(NotificationCampaign::query()->count())->toBe(1);
});

it('forbids bulk deleting campaigns without delete.notifications', function (): void {
    actingAs(adminUserWith(['read.notifications']));

    $campaign = NotificationCampaign::factory()->create();

    delete(route('admin.notifications.bulk-destroy'), ['ids' => [$campaign->uuid]])->assertForbidden();

    expect(NotificationCampaign::query()->count())->toBe(1);
});
