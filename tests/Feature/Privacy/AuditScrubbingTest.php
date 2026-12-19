<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Privacy\UserEraser;
use OwenIt\Auditing\Models\Audit;

// The trail survives erasure because it has real security value. What must not
// survive is the person inside it.

it('strips the name, address, ip and user agent but keeps the causer link', function (): void {
    $user = User::factory()->create(['name' => 'Dana Reyes', 'email' => 'dana@example.com']);

    $audit = Audit::query()->create([
        'user_type' => $user->getMorphClass(),
        'user_id' => $user->id,
        'event' => 'updated',
        'auditable_type' => $user->getMorphClass(),
        'auditable_id' => $user->id,
        'old_values' => ['name' => 'Dana Reyes', 'email' => 'dana@example.com'],
        'new_values' => ['nested' => ['email' => 'dana@example.com']],
        'url' => 'https://app.test/admin/users?filter[search]=dana@example.com',
        'ip_address' => '203.0.113.9',
        'user_agent' => 'Mozilla/5.0',
    ]);

    app(UserEraser::class)->erase($user);

    $audit->refresh();

    expect($audit->ip_address)->toBeNull()
        ->and($audit->user_agent)->toBeNull()
        // The query string carried the address; the path did not.
        ->and($audit->url)->toBe('https://app.test/admin/users')
        ->and($audit->old_values['name'])->toBe('Deleted user')
        ->and($audit->old_values['email'])->toBe('[erased]')
        ->and($audit->new_values['nested']['email'])->toBe('[erased]')
        // Kept: it points at a now-anonymous row, so "the same actor did these
        // things" is still answerable without saying who they were.
        ->and($audit->user_id)->toBe($user->id);
});

it('deletes failed login rows for the erased address', function (): void {
    $user = User::factory()->create(['email' => 'dana@example.com']);

    $this->post(route('login.store'), ['email' => 'dana@example.com', 'password' => 'wrong']);

    expect(Audit::query()->where('event', 'auth.failed')->count())->toBe(1);

    app(UserEraser::class)->erase($user);

    expect(Audit::query()->where('event', 'auth.failed')->count())->toBe(0);
});

it('finds minimised rows for an unknown address by their fingerprint', function (): void {
    // The attempt is recorded as a keyed hash, so the only way to match it later
    // is to recompute that hash — which is what makes erasure possible at all.
    $this->post(route('login.store'), ['email' => 'ghost@example.com', 'password' => 'wrong']);

    $user = User::factory()->create(['email' => 'ghost@example.com']);

    app(UserEraser::class)->erase($user);

    expect(Audit::query()->where('event', 'auth.failed')->count())->toBe(0);
});

it('never deletes the security trail of a user whose address merely contains the erased one', function (): void {
    // "dan@example.com" is a substring of "jordan@example.com". A LIKE match on
    // the raw address destroys Jordan's trail when Dan is erased.
    User::factory()->create(['email' => 'jordan@example.com']);
    $dan = User::factory()->create(['email' => 'dan@example.com']);

    $this->post(route('login.store'), ['email' => 'jordan@example.com', 'password' => 'wrong']);

    app(UserEraser::class)->erase($dan);

    expect(Audit::query()->where('event', 'auth.failed')->count())->toBe(1);
});

it('treats an underscore in an address as a literal, not a wildcard', function (): void {
    // `_` is a LIKE wildcard, so "dan_smith@…" would otherwise match "danXsmith@…".
    User::factory()->create(['email' => 'danxsmith@example.com']);
    $target = User::factory()->create(['email' => 'dan_smith@example.com']);

    $this->post(route('login.store'), ['email' => 'danxsmith@example.com', 'password' => 'wrong']);

    app(UserEraser::class)->erase($target);

    expect(Audit::query()->where('event', 'auth.failed')->count())->toBe(1);
});

it('scrubs a previous name and address, not only the current one', function (): void {
    $user = User::factory()->create(['name' => 'Zoe Carter', 'email' => 'zoe@example.com']);

    // A rename is itself audited, so the OLD identity is sitting in old_values.
    $user->update(['name' => 'Zoe Fenwick', 'email' => 'zoe.fenwick@example.com']);

    app(UserEraser::class)->erase($user->refresh());

    $trail = json_encode(Audit::query()->get()->toArray());

    expect($trail)->not->toContain('Zoe Carter')
        ->not->toContain('zoe@example.com');
});

it('does not rewrite a colleagues history when the two share a name', function (): void {
    // Common names are common. Both are "John Smith".
    $actor = User::factory()->create(['name' => 'John Smith', 'email' => 'js1@example.com']);
    $colleague = User::factory()->create(['name' => 'John Smith', 'email' => 'js2@example.com']);

    $audit = Audit::query()->create([
        'user_type' => $actor->getMorphClass(),
        'user_id' => $actor->id,
        'event' => 'updated',
        'auditable_type' => $colleague->getMorphClass(),
        'auditable_id' => $colleague->id,
        'old_values' => [],
        'new_values' => ['name' => 'John Smith'],
        'url' => 'https://app.test/admin/users',
        'ip_address' => '203.0.113.9',
        'user_agent' => 'Mozilla/5.0',
    ]);

    app(UserEraser::class)->erase($actor);

    // The row is about the colleague; the actor merely caused it.
    expect($audit->refresh()->new_values['name'])->toBe('John Smith');
});

it('does not rewrite unrelated values that happen to equal the name', function (): void {
    $user = User::factory()->create(['name' => 'Pending']);

    $audit = Audit::query()->create([
        'user_type' => $user->getMorphClass(),
        'user_id' => $user->id,
        'event' => 'updated',
        'auditable_type' => App\Models\Draft::class,
        'auditable_id' => 1,
        'old_values' => [],
        'new_values' => ['status' => 'Pending'],
        'url' => 'https://app.test/admin/drafts',
        'ip_address' => '203.0.113.9',
        'user_agent' => 'Mozilla/5.0',
    ]);

    app(UserEraser::class)->erase($user);

    // A draft's state history is not the erased person's data.
    expect($audit->refresh()->new_values['status'])->toBe('Pending');
});

it('does not rewrite a filename that happens to equal the persons name', function (): void {
    $user = User::factory()->create(['name' => 'Zoe Carter']);

    $audit = Audit::query()->create([
        'user_type' => $user->getMorphClass(),
        'user_id' => $user->id,
        'event' => 'updated',
        'auditable_type' => $user->getMorphClass(),
        'auditable_id' => $user->id,
        'old_values' => [],
        // `filename` contains "name" but is not an identity field.
        'new_values' => ['filename' => 'Zoe Carter', 'name' => 'Zoe Carter'],
        'url' => 'https://app.test/admin/users',
        'ip_address' => '203.0.113.9',
        'user_agent' => 'Mozilla/5.0',
    ]);

    app(UserEraser::class)->erase($user);

    $values = $audit->refresh()->new_values;

    expect($values['name'])->toBe('Deleted user')
        ->and($values['filename'])->toBe('Zoe Carter');
});

it('reports rewritten and removed audit rows separately', function (): void {
    $user = User::factory()->create(['email' => 'leaver@example.com']);

    $this->post(route('login.store'), ['email' => 'leaver@example.com', 'password' => 'wrong']);

    $report = app(UserEraser::class)->erase($user->refresh());

    // Merging these would leave an operator unable to tell whether the trail was
    // rewritten or lost.
    expect($report->counts)->toHaveKeys(['audits_scrubbed', 'audits_deleted'])
        ->and($report->counts['audits_deleted'])->toBe(1)
        ->and($report->counts['audits_scrubbed'])->toBeGreaterThan(0);
});
