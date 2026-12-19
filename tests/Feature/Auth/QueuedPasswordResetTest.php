<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;
use App\Notifications\CustomerResetPassword;
use App\Notifications\StaffResetPassword;
use App\Support\Mail\MailPreviews;
use App\Support\Otp\CodeStash;
use App\Support\SecretStash;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Pest\Arch\Exceptions\ArchExpectationFailedException;
use Tests\Fixtures\Notifications\UnqueuedNotification;

use function Pest\Laravel\postJson;

/**
 * The reset mails run through the real queue path (sync driver) and the real
 * reset endpoints; the link is read out of the mail that was sent.
 *
 * @return list<string>
 */
function sentResetLinks(): array
{
    $links = [];

    foreach (Mail::mailer()->getSymfonyTransport()->messages() as $sent) {
        preg_match_all('/href="([^"]*reset-password[^"]*)"/', (string) $sent->getOriginalMessage()->getHtmlBody(), $matches);

        foreach ($matches[1] as $href) {
            $links[] = html_entity_decode($href);
        }
    }

    return array_values(array_unique($links));
}

/**
 * @return array{path: string, token: string}
 */
function parseResetLink(string $link): array
{
    $path = (string) parse_url($link, PHP_URL_PATH);

    return ['path' => $path.'?'.parse_url($link, PHP_URL_QUERY), 'token' => basename($path)];
}

test('a staff member can reset the password with the emailed link', function (): void {
    config(['security.staff_password_reset' => true]);

    $user = User::factory()->create(['password' => Hash::make('old-Password1!')]);

    $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();

    $links = sentResetLinks();
    expect($links)->toHaveCount(1)->and($links[0])->toStartWith(mb_rtrim((string) config('app.url'), '/'));

    ['path' => $path, 'token' => $token] = parseResetLink($links[0]);

    $this->get($path)->assertOk();

    $this->post(route('password.store'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'new-Password1!',
        'password_confirmation' => 'new-Password1!',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('new-Password1!', $user->refresh()->password))->toBeTrue();
});

test('a customer can reset the password with the emailed link', function (): void {
    $customer = Customer::factory()->create(['password' => Hash::make('old-password-123')]);

    postJson('/api/v1/customer/auth/forgot-password', ['email' => $customer->email])->assertOk();

    $links = sentResetLinks();
    expect($links)->toHaveCount(1)->and($links[0])->toContain('/customer/reset-password/');

    ['path' => $path, 'token' => $token] = parseResetLink($links[0]);

    $this->get($path)->assertOk();

    $this->post(route('customer.password.store'), [
        'token' => $token,
        'email' => $customer->email,
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('new-password-123', $customer->refresh()->password))->toBeTrue();
});

test('a second forgot password request mails a link with the new token', function (): void {
    config(['security.staff_password_reset' => true]);

    $user = User::factory()->create(['password' => Hash::make('old-Password1!')]);

    $this->post(route('password.email'), ['email' => $user->email]);
    $this->travel(2)->minutes();
    $this->post(route('password.email'), ['email' => $user->email]);

    $links = sentResetLinks();
    expect($links)->toHaveCount(2);

    $first = parseResetLink($links[0])['token'];
    $second = parseResetLink($links[1])['token'];
    expect($second)->not->toBe($first);

    $payload = fn (string $token): array => [
        'token' => $token,
        'email' => $user->email,
        'password' => 'new-Password1!',
        'password_confirmation' => 'new-Password1!',
    ];

    $this->post(route('password.store'), $payload($first))->assertSessionHasErrors('email');
    expect(Hash::check('new-Password1!', $user->refresh()->password))->toBeFalse();

    $this->post(route('password.store'), $payload($second))->assertSessionHasNoErrors();
    expect(Hash::check('new-Password1!', $user->refresh()->password))->toBeTrue();
});

test('the serialized queue job never holds the reset token', function (string $panel): void {
    config(['security.staff_password_reset' => true]);

    Queue::fake();

    if ($panel === 'staff') {
        $user = User::factory()->create();
        $this->post(route('password.email'), ['email' => $user->email]);
        $class = StaffResetPassword::class;
    } else {
        $user = Customer::factory()->create();
        postJson('/api/v1/customer/auth/forgot-password', ['email' => $user->email])->assertOk();
        $class = CustomerResetPassword::class;
    }

    Queue::assertPushed(SendQueuedNotifications::class, function (SendQueuedNotifications $job) use ($class): bool {
        $token = $job->notification->plainToken();

        return $job->notification instanceof $class
            && $job->notification instanceof ShouldQueue
            && $job->notification->tries === 1
            && mb_strlen($token) > 20
            && ! str_contains(serialize($job), $token)
            && ! str_contains(json_encode(serialize($job), JSON_THROW_ON_ERROR), $token);
    });
})->with(['staff', 'customer']);

test('a one time code round-trips through the code stash', function (): void {
    $key = CodeStash::put('482913');

    expect($key)->not->toContain('482913')->and(CodeStash::get($key))->toBe('482913');
});

test('a stash key only opens the scope it was stored under', function (): void {
    $key = SecretStash::put('auth:reset', 'a-secret', 10);

    expect(fn (): string => CodeStash::get($key))->toThrow(RuntimeException::class)
        ->and(SecretStash::get('auth:reset', $key))->toBe('a-secret');
});

test('a stash key stops working once its time to live is up', function (): void {
    $key = SecretStash::put('auth:reset', 'a-secret', 10);

    $this->travel(11)->minutes();

    expect(fn (): string => SecretStash::get('auth:reset', $key))->toThrow(RuntimeException::class);
});

test('the mail previews render both reset mails with a working link', function (string $key, string $path): void {
    foreach (['en', 'ar'] as $locale) {
        $html = MailPreviews::render($key, $locale)['html'];

        expect($html)->toContain($path.'sample-token');
    }
})->with([
    'staff' => ['password-reset', '/reset-password/'],
    'customer' => ['customer-password-reset', '/customer/reset-password/'],
]);

test('the notification arch rule rejects a notification that skips the queue', function (): void {
    expect(function (): void {
        expect(UnqueuedNotification::class)->toImplement(ShouldQueue::class);
    })->toThrow(ArchExpectationFailedException::class);
});
