<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

it('defaults mobile locales to en and ar without an override', function (): void {
    expect(config('mobile.locales'))->toBe(['en', 'ar']);
});

describe('locale negotiation', function (): void {
    beforeEach(function (): void {
        config(['mobile.locales' => ['en', 'ar', 'pt-BR'], 'app.locale' => 'en', 'app.fallback_locale' => 'en']);

        Route::middleware('api')->get('api/v1/_probe/locale', fn () => response()->json(['locale' => app()->getLocale()]));
    });

    it('switches to a supported language', function (): void {
        getJson('/api/v1/_probe/locale', ['Accept-Language' => 'ar-SA,ar;q=0.9,en;q=0.8'])
            ->assertOk()
            ->assertJsonPath('locale', 'ar');
    });

    it('matches a regional locale', function (): void {
        getJson('/api/v1/_probe/locale', ['Accept-Language' => 'pt-BR'])->assertJsonPath('locale', 'pt-BR');
    });

    it('falls back to the app locale for an unsupported language', function (): void {
        getJson('/api/v1/_probe/locale', ['Accept-Language' => 'xx-YY'])->assertOk()->assertJsonPath('locale', 'en');
    });

    it('ignores the wildcard', function (): void {
        getJson('/api/v1/_probe/locale', ['Accept-Language' => '*'])->assertOk()->assertJsonPath('locale', 'en');
    });

    it('returns to the default when the header is absent', function (): void {
        getJson('/api/v1/_probe/locale', ['Accept-Language' => 'ar'])->assertJsonPath('locale', 'ar');
        getJson('/api/v1/_probe/locale')->assertJsonPath('locale', 'en');
    });

    it('does not fall back to the previous request\'s language', function (): void {
        getJson('/api/v1/_probe/locale', ['Accept-Language' => 'ar'])->assertJsonPath('locale', 'ar');
        getJson('/api/v1/_probe/locale', ['Accept-Language' => 'xx-YY'])->assertJsonPath('locale', 'en');
    });
});

it('returns the Arabic required message for an empty customer login', function (): void {
    postJson('/api/v1/customer/auth/login', [], ['Accept-Language' => 'ar'])
        ->assertStatus(422)
        ->assertJsonPath('errors.email.0', 'email مطلوب.');
});

it('returns the Arabic auth.failed message for a failed customer login', function (): void {
    postJson('/api/v1/customer/auth/login', [
        'email' => 'nobody@example.com',
        'password' => 'wrong-password',
        'device_name' => 'test-device',
    ], ['Accept-Language' => 'ar'])
        ->assertStatus(422)
        ->assertJsonPath('errors.email.0', 'بيانات الاعتماد هذه غير متطابقة مع سجلاتنا.');
});
