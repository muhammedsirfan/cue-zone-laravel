<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Process;

function deployFiles(): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('deploy'), FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        $files[] = $file->getPathname();
    }

    return $files;
}

it('has a syntactically valid deploy script', function (): void {
    $result = Process::run(['bash', '-n', base_path('deploy/deploy.sh')]);

    expect($result->successful())->toBeTrue($result->errorOutput());
});

it('has a syntactically valid cloudflare refresh script', function (): void {
    $python = mb_trim((string) Process::run(['which', 'python3'])->output());
    if ($python === '') {
        $this->markTestSkipped('python3 is not installed.');
    }

    $result = Process::run([$python, '-I', '-c', 'import ast, sys; ast.parse(open(sys.argv[1]).read())', base_path('deploy/cloudflare/refresh')]);

    expect($result->successful())->toBeTrue($result->errorOutput());
});

it('runs the deploy script strictly, with a private umask, a lock and isolated migrations', function (): void {
    $script = file_get_contents(base_path('deploy/deploy.sh'));

    expect($script)
        ->toContain('set -euo pipefail')
        ->toContain('umask 027')
        ->toContain('.deploy.lock')
        ->toContain('mkdir ')
        ->toContain('migrate --force --isolated')
        ->toContain('mv -T')
        ->toContain('mktemp -d')
        ->toContain('DEPLOY_HOST:?')
        ->toContain('DEPLOY_PATH:?')
        ->toContain('DEPLOY_USER:?')
        ->not->toContain('eval ')
        ->not->toMatch('/curl[^\n]*\|\s*(ba)?sh/');
});

it('refuses a ref that starts with a dash', function (): void {
    $result = Process::env(['DEPLOY_HOST' => 'h', 'DEPLOY_PATH' => '/var/www/x', 'DEPLOY_USER' => 'x'])
        ->run(['bash', base_path('deploy/deploy.sh'), '--upload-pack=x']);

    expect($result->exitCode())->toBe(64);
});

it('fails closed when the deploy variables are unset', function (): void {
    $result = Process::env(['DEPLOY_HOST' => '', 'DEPLOY_PATH' => '', 'DEPLOY_USER' => ''])
        ->run(['bash', base_path('deploy/deploy.sh')]);

    expect($result->failed())->toBeTrue()
        ->and($result->errorOutput())->toContain('is not set');
});

it('hardens the systemd units', function (): void {
    foreach (glob(base_path('deploy/systemd/*.service')) as $unit) {
        expect(file_get_contents($unit))
            ->toContain('NoNewPrivileges=true')
            ->toContain('PrivateTmp=true')
            ->toContain('ProtectSystem=strict')
            ->toContain('ReadWritePaths=-/var/www/%i/shared')
            ->not->toMatch('/ReadWritePaths=[^\n]*releases/')
            ->toContain('User=%i');
    }
});

it('flips current in its own remote call and marks it before any later step', function (): void {
    $script = file_get_contents(base_path('deploy/deploy.sh'));

    expect($script)->toMatch('/mv -T[^\n]*current\'"\n\s*FLIPPED=1\n/')
        ->and($script)->not->toMatch('/mv -T[^\n]*\n[^\n]*systemctl/')
        ->and($script)->toContain('readlink -f')
        ->and(mb_strpos($script, 'FLIPPED=1'))->toBeLessThan(mb_strpos($script, 'systemctl reload'));
});

it('drops requests for unknown hosts in the nginx example', function (): void {
    $config = file_get_contents(base_path('deploy/nginx/app.conf.example'));

    expect($config)
        ->toMatch('/listen 80 default_server;[^}]*return 444;/')
        ->toMatch('/listen 443 ssl default_server;[^}]*ssl_reject_handshake on;[^}]*return 444;/');
});

it('never turns debug on and names no project', function (): void {
    foreach (deployFiles() as $path) {
        $content = file_get_contents($path);

        expect($content)->not->toContain('APP_DEBUG=true');
        expect(preg_match('/nautiqa|makthab|maktab/i', $content))->toBe(0, $path);
    }
});
