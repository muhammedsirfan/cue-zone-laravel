<?php

declare(strict_types=1);

use App\Support\ProjectConfig;

// The default is the server's, so the first paint of a visitor with no cookie
// already matches what the client will settle on.
it('renders system appearance with no dark class by default', function (): void {
    $html = $this->get('/login')->assertOk()->getContent();

    expect($html)
        ->toContain('data-default-appearance="system"')
        ->not->toMatch('/<html[^>]*class="dark"/')
        ->toContain("const appearance = 'system'");
});

it('renders the configured default for a visitor with no cookie', function (): void {
    config(['appearance.default' => 'dark']);

    $html = $this->get('/login')->assertOk()->getContent();

    expect($html)
        ->toMatch('/<html[^>]*class="dark"/')
        ->toContain('data-default-appearance="dark"');
});

it('lets the visitor\'s own choice win over the default', function (): void {
    config(['appearance.default' => 'dark']);

    $html = $this->withUnencryptedCookie('appearance', 'light')->get('/login')->getContent();

    expect($html)
        ->not->toMatch('/<html[^>]*class="dark"/')
        ->toContain('data-default-appearance="dark"')
        ->toContain("const appearance = 'light'");
});

it('falls back to system for a value that is not an appearance', function (string $bad): void {
    config(['appearance.default' => $bad]);

    $html = $this->withUnencryptedCookie('appearance', $bad)->get('/login')->getContent();

    expect($html)
        ->toContain('data-default-appearance="system"')
        ->toContain("const appearance = 'system'");
})->with(['sepia', '', "x';alert(1);//"]);

it('lets a project set the default from config/project/appearance.php', function (): void {
    config(['project.appearance.default' => 'dark']);

    ProjectConfig::merge(app('config'));

    expect($this->get('/login')->getContent())->toContain('data-default-appearance="dark"');
});
