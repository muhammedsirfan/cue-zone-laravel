<?php

declare(strict_types=1);

use App\Models\NotificationCampaign;
use App\Models\User;
use App\Support\Privacy\Sources\CampaignFilterSource;
use App\Support\Privacy\UserEraser;
use Illuminate\Database\Query\Grammars\MariaDbGrammar;
use Illuminate\Database\Query\Grammars\MySqlGrammar;
use Illuminate\Support\Facades\DB;

// `notification_campaigns.filters` is stored verbatim so a campaign records who
// it was aimed at. That means it keeps recipient uuids, and whatever the operator
// typed to find them — frequently an email address.

it('removes an erased users uuid from a campaigns targeting snapshot', function (): void {
    $target = User::factory()->create();
    $other = User::factory()->create();

    $campaign = NotificationCampaign::factory()->create(['filters' => ['user_uuids' => [$target->uuid, $other->uuid]]]);

    app(UserEraser::class)->erase($target);

    $filters = $campaign->refresh()->filters;

    expect($filters['user_uuids'])->toBe([$other->uuid]);
});

it('removes an erased users address from a saved search filter', function (): void {
    $target = User::factory()->create(['email' => 'leaver@example.com']);

    $campaign = NotificationCampaign::factory()->create(['filters' => ['search' => 'leaver@example.com']]);

    app(UserEraser::class)->erase($target);

    expect($campaign->refresh()->filters)->not->toHaveKey('search');
});

it('keeps the campaign itself, which is a business record', function (): void {
    $target = User::factory()->create();

    $campaign = NotificationCampaign::factory()->create(['filters' => ['user_uuids' => [$target->uuid]]]);

    app(UserEraser::class)->erase($target);

    expect(NotificationCampaign::query()->whereKey($campaign->id)->exists())->toBeTrue();
});

it('matches a saved search term regardless of the case it was typed in', function (): void {
    $target = User::factory()->create(['email' => 'leaver@example.com']);

    $campaign = NotificationCampaign::factory()->create(['filters' => ['search' => 'Leaver@Example.com']]);

    app(UserEraser::class)->erase($target);

    expect($campaign->refresh()->filters)->not->toHaveKey('search');
});

it('removes a saved search that named the person rather than their address', function (): void {
    // Operators pick people by name far more often than by full address.
    $target = User::factory()->create(['name' => 'Alice Brown', 'email' => 'alice@example.com']);

    $campaign = NotificationCampaign::factory()->create(['filters' => ['search' => 'Alice Brown']]);

    app(UserEraser::class)->erase($target);

    expect($campaign->refresh()->filters)->not->toHaveKey('search');
});

it('keeps a broad search term that merely overlaps the name', function (): void {
    $target = User::factory()->create(['name' => 'Alice Brown', 'email' => 'alice@example.com']);

    $campaign = NotificationCampaign::factory()->create(['filters' => ['search' => 'Brown']]);

    app(UserEraser::class)->erase($target);

    // "Brown" is an audience filter, not this person's identity.
    expect($campaign->refresh()->filters['search'])->toBe('Brown');
});

it('matches a saved search term typed with surrounding spaces', function (): void {
    $target = User::factory()->create(['email' => 'leaver@example.com']);

    $campaign = NotificationCampaign::factory()->create(['filters' => ['search' => '  Leaver@Example.com ']]);

    app(UserEraser::class)->erase($target);

    expect($campaign->refresh()->filters)->not->toHaveKey('search');
});

it('compiles the saved search match without JSON arrow operators', function (string $grammar): void {
    // MariaDB has no `->>`, so the path has to go through each driver's grammar.
    // Created before the grammar swap: inserting through another engine's
    // grammar would send that engine's SQL to the real database server.
    $user = User::factory()->create();
    $connection = DB::connection();
    $connection->setQueryGrammar(new $grammar($connection));

    $sql = new ReflectionMethod(CampaignFilterSource::class, 'matching')
        ->invoke(null, $user)
        ->toSql();

    expect($sql)->not->toContain('->')->toContain('trim(');
})->with([
    'mysql' => MySqlGrammar::class,
    'mariadb' => MariaDbGrammar::class,
]);
