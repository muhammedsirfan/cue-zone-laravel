<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Audit\SecurityAudit;
use Illuminate\Support\Facades\Request;
use OwenIt\Auditing\Models\Audit;

// audits.user_agent holds 1023 characters of UTF-8. The header is the client's,
// so a value the column cannot hold used to fail the insert and 500 a request
// that was otherwise fine.

function assertStorableAgent(?string $agent): void
{
    expect(mb_check_encoding((string) $agent, 'UTF-8'))->toBeTrue()
        ->and(mb_strlen((string) $agent))->toBeLessThanOrEqual(1023)
        ->and($agent)->not->toBe('');
}

it('answers a failed login normally when the header will not fit the column', function (string $header): void {
    $user = User::factory()->create();

    $response = $this->withHeader('User-Agent', $header)->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertStatus(302)->assertSessionHasErrors('email');

    assertStorableAgent(Audit::query()->where('event', 'auth.failed')->sole()->user_agent);
})->with([
    'too long' => [str_repeat('a', 2000)],
    'invalid UTF-8' => ["\xB1Mozilla"],
]);

it('writes a storable agent from the security audit helper', function (string $header): void {
    $user = User::factory()->create();
    Request::swap(request()->duplicate(server: ['HTTP_USER_AGENT' => $header]));

    SecurityAudit::record('test.event', $user, [], $user);

    assertStorableAgent(Audit::query()->where('event', 'test.event')->sole()->user_agent);
})->with([
    'too long' => [str_repeat('a', 2000)],
    'invalid UTF-8' => ["\xB1Mozilla"],
]);

it('writes a storable agent for an audited model change', function (): void {
    $user = User::factory()->create();

    $this->withHeader('User-Agent', str_repeat('a', 2000))->get(route('login'))->assertOk();

    $user->update(['name' => 'Changed While An Odd Header Was Sent']);

    $audit = Audit::query()
        ->where('auditable_type', User::class)
        ->where('auditable_id', $user->id)
        ->where('event', 'updated')
        ->sole();

    assertStorableAgent($audit->user_agent);
});
