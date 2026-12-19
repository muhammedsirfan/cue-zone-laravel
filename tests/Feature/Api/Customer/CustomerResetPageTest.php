<?php

declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

it('renders the reset form for the link in the email', function (): void {
    get('/customer/reset-password/abc123?email=jo%40example.com')->assertOk()->assertSeeHtml('name="token" value="abc123"')
        ->assertSee('jo@example.com');
});

it('sets the password from the form and revokes the tokens', function (): void {
    $customer = Customer::factory()->create();
    customerToken($customer);
    $token = Password::broker('customers')->createToken($customer);

    post('/customer/reset-password', [
        'token' => $token,
        'email' => $customer->email,
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])
        ->assertRedirect(route('customer.password.reset', ['token' => $token]))
        ->assertSessionHas('status');

    expect(Hash::check('new-password-123', $customer->fresh()->password))->toBeTrue()
        ->and($customer->tokens()->count())->toBe(0);
});

it('sends the person back with an error for a bad token', function (): void {
    $customer = Customer::factory()->create();

    post('/customer/reset-password', [
        'token' => 'bad',
        'email' => $customer->email,
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertSessionHasErrors('email');
});

it('answers an unknown address exactly like a bad token', function (): void {
    $customer = Customer::factory()->create();

    $payload = fn (string $email): array => [
        'token' => 'bad',
        'email' => $email,
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ];

    post('/customer/reset-password', $payload($customer->email))->assertSessionHasErrors('email');
    $badToken = session('errors')->first('email');

    post('/customer/reset-password', $payload('ghost@example.com'))->assertSessionHasErrors('email');

    expect(session('errors')->first('email'))->toBe($badToken)
        ->and($badToken)->toBe(__('passwords.token'));
});
