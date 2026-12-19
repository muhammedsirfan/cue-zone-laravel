<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia;

it('is hidden until a contact email is configured', function (): void {
    config(['privacy.notice.contact.email' => null]);

    $this->actingAs(User::factory()->create())
        ->get(route('privacy.show'))
        ->assertNotFound();
});

it('requires a signed-in user', function (): void {
    config(['privacy.notice.contact.email' => 'grievance@example.com']);

    $this->get(route('privacy.show'))->assertRedirect(route('login'));
});

it('publishes the contact details to every signed-in user, whether or not the module is enabled', function (bool $enabled): void {
    config([
        'privacy.enabled' => $enabled,
        'privacy.notice.contact.email' => 'grievance@example.com',
        'privacy.notice.contact.name' => 'A. Officer',
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('privacy.show'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('settings/privacy')
            ->where('notice.contact.email', 'grievance@example.com')
            ->where('notice.contact.name', 'A. Officer')
            ->where('privacyNotice', true));
})->with([true, false]);

it('names no country and no regulator until a project configures them', function (): void {
    config(['privacy.notice.contact.email' => 'privacy@example.com']);

    $this->actingAs(User::factory()->create())
        ->get(route('privacy.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('notice.contact.designation', 'Privacy contact')
            ->where('notice.regulator', null)
            ->where('notice.extra_rights', []));
});

it('publishes the regulator, title and extra rights a project configures', function (): void {
    config([
        'privacy.notice.contact.email' => 'privacy@example.com',
        'project.privacy.notice.regulator' => 'the national data protection authority',
        'project.privacy.notice.contact.designation' => 'Data Protection Officer',
        'project.privacy.notice.extra_rights' => [['Portability', 'a copy you can move.']],
    ]);

    App\Support\ProjectConfig::merge(app('config'));

    $this->actingAs(User::factory()->create())
        ->get(route('privacy.show'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('notice.regulator', 'the national data protection authority')
            ->where('notice.contact.designation', 'Data Protection Officer')
            ->where('notice.extra_rights', [['Portability', 'a copy you can move.']]));
});
