<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;
use App\Notifications\CustomerResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

use function Pest\Laravel\postJson;

const CUSTOMER_FORGOT_URL = '/api/v1/customer/auth/forgot-password';
const CUSTOMER_RESET_URL = '/api/v1/customer/auth/reset-password';

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function customerResetPayload(Customer $customer, string $token, array $overrides = []): array
{
    return [
        'token' => $token,
        'email' => $customer->email,
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
        ...$overrides,
    ];
}

it('emails a reset link to an active customer', function (): void {
    Notification::fake();
    $customer = Customer::factory()->create();

    postJson(CUSTOMER_FORGOT_URL, ['email' => $customer->email])->assertOk()->assertJsonStructure(['data' => ['message']]);

    Notification::assertSentTo($customer, CustomerResetPassword::class);
});

it('points the emailed link at the customer web page', function (): void {
    Notification::fake();
    $customer = Customer::factory()->create();

    postJson(CUSTOMER_FORGOT_URL, ['email' => $customer->email])->assertOk();

    Notification::assertSentTo($customer, CustomerResetPassword::class, function (CustomerResetPassword $notification) use ($customer): bool {
        $url = $notification->toMail($customer)->actionUrl;

        return str_contains($url, '/customer/reset-password/')
            && str_contains($url, 'email='.rawurlencode($customer->email));
    });
});

it('answers unknown, disabled and erased addresses exactly like a real one', function (): void {
    Notification::fake();
    $active = Customer::factory()->create();
    $disabled = Customer::factory()->inactive()->create();
    $erased = Customer::factory()->create(['erased_at' => now()]);

    $real = postJson(CUSTOMER_FORGOT_URL, ['email' => $active->email])->assertOk()->json('data');

    foreach ([$disabled->email, $erased->email, 'ghost@example.com'] as $email) {
        expect(postJson(CUSTOMER_FORGOT_URL, ['email' => $email])->assertOk()->json('data'))->toBe($real);
    }

    Notification::assertSentToTimes($active, CustomerResetPassword::class, 1);
    Notification::assertNotSentTo($disabled, CustomerResetPassword::class);
    Notification::assertNotSentTo($erased, CustomerResetPassword::class);
});

it('validates the forgot-password payload', function (): void {
    postJson(CUSTOMER_FORGOT_URL, [])->assertUnprocessable()->assertJsonValidationErrors('email');
    postJson(CUSTOMER_FORGOT_URL, ['email' => 'not-an-email'])->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('throttles the public auth routes', function (): void {
    foreach (range(1, 10) as $ignored) {
        postJson(CUSTOMER_FORGOT_URL, ['email' => 'ghost@example.com'])->assertOk();
    }

    postJson(CUSTOMER_FORGOT_URL, ['email' => 'ghost@example.com'])->assertStatus(429);
});

it('resets the password and revokes every token', function (): void {
    $customer = Customer::factory()->create();
    customerToken($customer, 'Phone');
    customerToken($customer, 'Tablet');
    $token = Password::broker('customers')->createToken($customer);

    postJson(CUSTOMER_RESET_URL, customerResetPayload($customer, $token))->assertOk();

    expect(Hash::check('new-password-123', $customer->fresh()->password))->toBeTrue()
        ->and($customer->tokens()->count())->toBe(0);

    postJson('/api/v1/customer/auth/login', ['email' => $customer->email, 'password' => 'new-password-123', 'device_name' => 'Phone'])
        ->assertOk();
});

it('rejects a wrong token', function (): void {
    $customer = Customer::factory()->create();

    postJson(CUSTOMER_RESET_URL, customerResetPayload($customer, 'wrong-token'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    expect(Hash::check('password', $customer->fresh()->password))->toBeTrue();
});

it('answers an unknown address exactly like a bad token', function (): void {
    $customer = Customer::factory()->create();

    $badToken = postJson(CUSTOMER_RESET_URL, customerResetPayload($customer, 'wrong-token'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email')
        ->json('errors.email');

    $unknown = postJson(CUSTOMER_RESET_URL, customerResetPayload($customer, 'wrong-token', ['email' => 'ghost@example.com']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email')
        ->json('errors.email');

    expect($unknown)->toBe($badToken)
        ->and($badToken)->toBe([__('passwords.token')]);
});

it('rejects a mismatched confirmation and a missing token', function (): void {
    $customer = Customer::factory()->create();
    $token = Password::broker('customers')->createToken($customer);

    postJson(CUSTOMER_RESET_URL, customerResetPayload($customer, $token, ['password_confirmation' => 'different-123']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    postJson(CUSTOMER_RESET_URL, ['email' => $customer->email, 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('token');
});

it('does not accept a staff reset token for a customer', function (): void {
    $customer = Customer::factory()->create(['email' => 'both@example.com']);
    $user = User::factory()->create(['email' => 'both@example.com']);
    $staffToken = Password::broker('users')->createToken($user);

    postJson(CUSTOMER_RESET_URL, customerResetPayload($customer, $staffToken))->assertUnprocessable();

    expect(Hash::check('password', $customer->fresh()->password))->toBeTrue();
});

it('lets a reset token be used once', function (): void {
    $customer = Customer::factory()->create();
    $token = Password::broker('customers')->createToken($customer);

    postJson(CUSTOMER_RESET_URL, customerResetPayload($customer, $token))->assertOk();
    postJson(CUSTOMER_RESET_URL, customerResetPayload($customer, $token, ['password' => 'another-pass-456', 'password_confirmation' => 'another-pass-456']))
        ->assertUnprocessable();
});
