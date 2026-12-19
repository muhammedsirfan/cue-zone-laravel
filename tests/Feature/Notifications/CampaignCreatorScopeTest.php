<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Enums\FoundationPanel;
use App\Enums\NotificationCategoryEnum;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Support\Notifications\CampaignAudience;
use Tests\Fixtures\Enums\FixturePanel;

// A campaign is scoped to the panel its author composed it under. That boundary
// has to survive the author being offboarded between scheduling and sending.

it('keeps the panel constraint after the author is soft-deleted', function (): void {
    $author = User::factory()->create();
    $author->assignRole(makePanelRole('admin-lead', FoundationPanel::Admin, true));

    $campaign = NotificationCampaign::factory()->create(['created_by' => $author->id]);

    $author->delete();

    // One live user in the author's panel, one in another.
    $insider = User::factory()->create();
    $insider->assignRole(makePanelRole('admin-member', FoundationPanel::Admin, false, 10));

    $outsider = User::factory()->create();
    $outsider->assignRole(makePanelRole('outside-member', FixturePanel::Other, false, 10));

    $query = User::query();
    CampaignAudience::fromCampaign($campaign->refresh())
        ->applyUserConstraints($query, CampaignChannelEnum::Mail, NotificationCategoryEnum::Account);

    $reachable = $query->pluck('id');

    // Asserting the CONSTRAINT, not that Eloquent loaded a relation: the panel
    // clause is the whole point, and it is dropped entirely when the author
    // cannot be placed.
    expect($reachable)->toContain($insider->id)
        ->and($reachable)->not->toContain($outsider->id);
});

it('cannot orphan a campaigns author, so the panel is always derivable', function (): void {
    $author = User::factory()->create();
    NotificationCampaign::factory()->create(['created_by' => $author->id]);

    // `created_by` is RESTRICT, so the author can never be hard-deleted out from
    // under a campaign. Combined with withTrashed() on the relation, the creator
    // — and therefore the panel constraint — is always resolvable.
    expect(fn () => $author->forceDelete())
        ->toThrow(Illuminate\Database\QueryException::class);
});

it('reaches nobody when the author has been stripped of every role', function (): void {
    $author = User::factory()->create();
    $author->assignRole(makePanelRole('admin-lead', FoundationPanel::Admin, true));

    $campaign = NotificationCampaign::factory()->create(['created_by' => $author->id]);

    // What erasure leaves behind: `syncRoles([])`, then a soft-delete. The row
    // still resolves, so the "author is gone" guard in fromCampaign() does not
    // fire — but the author now has no panel, which used to read as "no panel
    // constraint" and sent the campaign to every user in every panel.
    $author->syncRoles([]);
    $author->delete();

    $insider = User::factory()->create();
    $insider->assignRole(makePanelRole('admin-member', FoundationPanel::Admin, false, 10));

    $query = User::query();
    CampaignAudience::fromCampaign($campaign->refresh())
        ->applyUserConstraints($query, CampaignChannelEnum::Mail, NotificationCategoryEnum::Account);

    expect($query->count())->toBe(0);
});

it('still lets a super-admin author reach every panel', function (): void {
    $author = User::factory()->superAdmin()->create();
    $campaign = NotificationCampaign::factory()->create(['created_by' => $author->id]);

    $outsider = User::factory()->create();
    $outsider->assignRole(makePanelRole('outside-member', FixturePanel::Other, false, 10));

    $query = User::query();
    CampaignAudience::fromCampaign($campaign->refresh())
        ->applyUserConstraints($query, CampaignChannelEnum::Mail, NotificationCategoryEnum::Account);

    // The super-admin is the one actor with no panel constraint, and that must
    // not be conflated with the role-less case above.
    expect($query->pluck('id'))->toContain($outsider->id);
});
