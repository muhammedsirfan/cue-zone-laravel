<?php

declare(strict_types=1);

use App\Enums\StatusEnum;
use Illuminate\Support\Facades\Mail;
use Tests\Fixtures\Enums\LoginPanel;

// The panel and the mail faker live in this process, which also serves the
// browser's requests, so the test can read the code the page asked for.

dataset('code sign-in widths', ['phone' => ['mobile'], 'desktop' => ['desktop']]);

it('signs in with an emailed code and passes axe at each step', function (string $device): void {
    Mail::fake();
    config(['captcha.otp' => false]);
    $user = loginPanelUser(LoginPanel::CodeOnly, ['email' => "code-{$device}@example.test", 'status' => StatusEnum::Enabled->value]);

    $page = $device === 'mobile' ? visit('/login/code')->on()->mobile() : visit('/login/code')->on()->desktop();

    $page->assertNoAccessibilityIssues()
        ->fill('email', $user->email)
        ->press('Email me a code')
        ->assertSee('Sign-in code')
        ->assertNoAccessibilityIssues();

    $page->type('code', mailedCode())
        ->press('Sign in')
        ->assertSee('Profile information')
        ->assertNoJavaScriptErrors();
})->with('code sign-in widths')->group('browser');

it('answers an unknown address like a real one', function (): void {
    Mail::fake();
    config(['captcha.otp' => false]);

    visit('/login/code')
        ->fill('email', 'ghost@example.test')
        ->press('Email me a code')
        ->assertSee('Sign-in code')
        ->assertNoJavaScriptErrors();

    Mail::assertNothingSent();
})->group('browser');
