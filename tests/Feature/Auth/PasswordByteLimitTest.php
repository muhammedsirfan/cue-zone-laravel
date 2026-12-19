<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/*
 * bcrypt reads 72 bytes and ignores the rest, so two long passwords that
 * differ only after byte 72 would sign in as one. A multibyte character takes
 * more than one byte, so the limit counts bytes.
 */

function passwordErrors(string $password): array
{
    return Validator::make(['password' => $password], ['password' => ['required', 'string', Password::default()]])
        ->errors()
        ->get('password');
}

it('accepts a password of 72 ASCII characters', function (): void {
    expect(passwordErrors(str_repeat('a', 72)))->toBe([]);
});

it('refuses 72 characters that take 73 bytes, naming bytes', function (): void {
    $password = str_repeat('a', 71).'é';

    expect(mb_strlen($password))->toBe(72)
        ->and(mb_strlen($password, '8bit'))->toBe(73)
        ->and(passwordErrors($password))->toBe(['The password field may not be longer than 72 bytes.']);
});

it('refuses 64 characters with emoji that total more than 72 bytes', function (): void {
    $password = str_repeat('a', 55).str_repeat('😀', 9);

    expect(mb_strlen($password))->toBe(64)
        ->and(mb_strlen($password, '8bit'))->toBeGreaterThan(72)
        ->and(passwordErrors($password))->toBe(['The password field may not be longer than 72 bytes.']);
});

it('refuses an ASCII password longer than 72 bytes', function (): void {
    expect(passwordErrors(str_repeat('a', 73)))->toBe(['The password field may not be longer than 72 bytes.']);
});

it('keeps the minimum length', function (): void {
    expect(passwordErrors('short'))->not->toBe([]);
});

it('applies the limit in production too', function (): void {
    $this->app['env'] = 'production';

    expect(passwordErrors(str_repeat('Ab1!', 18).'é'))->toContain('The password field may not be longer than 72 bytes.');
});

describe('every password-setting path', function (): void {
    beforeEach(function (): void {
        $this->tooLong = str_repeat('a', 71).'é';
    });

    it('refuses it on the settings password update', function (): void {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('password.edit'))
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => $this->tooLong,
                'password_confirmation' => $this->tooLong,
            ])
            ->assertSessionHasErrors(['password' => 'The password field may not be longer than 72 bytes.']);
    });

    it('accepts 72 ASCII characters on the settings password update', function (): void {
        $user = User::factory()->create();
        $password = str_repeat('a', 72);

        $this->actingAs($user)
            ->from(route('password.edit'))
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => $password,
                'password_confirmation' => $password,
            ])
            ->assertSessionHasNoErrors();

        expect(Hash::check($password, $user->refresh()->password))->toBeTrue();
    });

    it('refuses it on the web password reset', function (): void {
        config(['security.staff_password_reset' => true]);

        $this->post(route('password.store'), [
            'token' => 'token',
            'email' => 'someone@example.com',
            'password' => $this->tooLong,
            'password_confirmation' => $this->tooLong,
        ])->assertSessionHasErrors(['password' => 'The password field may not be longer than 72 bytes.']);
    });

    it('refuses it when an admin creates a user', function (): void {
        actingAsAdmin();
        makePanelRole('admin-member', FoundationPanel::Admin, false, 10);

        $this->post(route('admin.users.store'), [
            'name' => 'New',
            'email' => 'new@example.com',
            'password' => $this->tooLong,
            'role' => 'admin-member',
        ])->assertSessionHasErrors(['password' => 'The password field may not be longer than 72 bytes.']);
    });

    it('refuses it when an admin changes a user password', function (): void {
        actingAsAdmin();
        makePanelRole('admin-member', FoundationPanel::Admin, false, 10);
        $member = User::factory()->create();

        $this->patch(route('admin.users.update', $member->uuid), [
            'name' => $member->name,
            'email' => $member->email,
            'password' => $this->tooLong,
            'role' => 'admin-member',
        ])->assertSessionHasErrors(['password' => 'The password field may not be longer than 72 bytes.']);
    });

    it('refuses it on the customer password reset', function (): void {
        postJson('/api/v1/customer/auth/reset-password', [
            'token' => 'token',
            'email' => 'someone@example.com',
            'password' => $this->tooLong,
            'password_confirmation' => $this->tooLong,
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    });

    it('refuses it on the customer password change', function (): void {
        $customer = Customer::factory()->create();

        putJson('/api/v1/customer/me/password', [
            'current_password' => 'password',
            'password' => $this->tooLong,
            'password_confirmation' => $this->tooLong,
        ], customerHeaders($customer))->assertUnprocessable()->assertJsonValidationErrors('password');

        expect(Hash::check('password', $customer->fresh()->password))->toBeTrue();
    });

    it('refuses it on the customer web reset page', function (): void {
        $this->post(route('customer.password.store'), [
            'token' => 'token',
            'email' => 'someone@example.com',
            'password' => $this->tooLong,
            'password_confirmation' => $this->tooLong,
        ])->assertSessionHasErrors(['password' => 'The password field may not be longer than 72 bytes.']);
    });

    it('refuses it on customer registration', function (): void {
        if (! Route::has('api.v1.customer.auth.register')) {
            $this->markTestSkipped('The demo registration route is removed in a project.');
        }

        postJson('/api/v1/customer/auth/register', [
            'name' => 'New',
            'email' => 'new-customer@example.com',
            'password' => $this->tooLong,
            'password_confirmation' => $this->tooLong,
            'device_name' => 'Pixel',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        expect(Customer::query()->where('email', 'new-customer@example.com')->exists())->toBeFalse();
    });

    it('accepts 72 ASCII characters on the customer password reset and change', function (): void {
        $password = str_repeat('a', 72);

        postJson('/api/v1/customer/auth/reset-password', [
            'token' => 'token',
            'email' => 'someone@example.com',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertJsonMissingValidationErrors('password');

        $customer = Customer::factory()->create();

        putJson('/api/v1/customer/me/password', [
            'current_password' => 'password',
            'password' => $password,
            'password_confirmation' => $password,
        ], customerHeaders($customer))->assertSuccessful();

        expect(Hash::check($password, $customer->fresh()->password))->toBeTrue();
    });

    it('accepts 72 ASCII characters on the web reset and on admin user create', function (): void {
        $password = str_repeat('a', 72);

        $this->post(route('password.store'), [
            'token' => 'token',
            'email' => 'someone@example.com',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertSessionDoesntHaveErrors('password');

        actingAsAdmin();
        makePanelRole('admin-member', FoundationPanel::Admin, false, 10);

        $this->post(route('admin.users.store'), [
            'name' => 'New',
            'email' => 'ok@example.com',
            'password' => $password,
            'role' => 'admin-member',
        ])->assertSessionDoesntHaveErrors('password');

        expect(User::query()->where('email', 'ok@example.com')->exists())->toBeTrue();
    });
});
