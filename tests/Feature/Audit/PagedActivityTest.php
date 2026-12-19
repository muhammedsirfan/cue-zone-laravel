<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Audit\AuditTrail;
use App\Support\Audit\PagedActivity;
use Illuminate\Http\Request;
use Inertia\ScrollProp;

beforeEach(function (): void {
    config(['audit.console' => true, 'audit.enabled' => true]);
});

function requestPage(string $pageName, int $page): void
{
    app()->instance('request', Request::create('/', 'GET', [$pageName => $page]));
}

it('pages a model\'s audits ten at a time, newest first, with the full count', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 11) as $number) {
        $user->update(['name' => "Name {$number}"]);
    }

    $first = AuditTrail::paged($user);

    expect($first)->toBeInstanceOf(ScrollProp::class)
        ->and($first()['total'])->toBe(12)
        ->and($first()['data'])->toHaveCount(10)
        ->and($first()['data'][0]['event'])->toBe('updated')
        ->and($first()['data'][0])->toHaveKeys(['id', 'event', 'user_name', 'created_at'])
        ->and($first->metadata())->toMatchArray(['pageName' => 'audits_page', 'currentPage' => 1, 'nextPage' => 2]);

    requestPage('audits_page', 2);

    $second = AuditTrail::paged($user);

    expect($second()['data'])->toHaveCount(2)
        ->and($second()['data'][1]['event'])->toBe('created')
        ->and($second->metadata()['nextPage'])->toBeNull();
});

it('names a system write "System" and sends no changed values', function (): void {
    $user = User::factory()->create();

    $row = AuditTrail::paged($user)()['data'][0];

    expect($row['user_name'])->toBe('System')
        ->and($row)->not->toHaveKeys(['modified', 'ip_address']);
});

it('pages a merged list by the rows\' at instant and keys replaced rows on the match field', function (): void {
    $rows = collect(range(1, 12))->map(fn (int $number): array => [
        'key' => "row-{$number}",
        'at' => now()->subMinutes(20 - $number)->toIso8601String(),
    ]);

    $prop = PagedActivity::rows(fn () => $rows->shuffle(), 'timeline_page');

    expect($prop()['total'])->toBe(12)
        ->and($prop()['data'][0]['key'])->toBe('row-12')
        ->and($prop()['data'])->toHaveCount(10)
        ->and($prop->matchesOn())->toBe(['data.key']);
});
