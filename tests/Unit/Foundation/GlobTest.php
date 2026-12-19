<?php

declare(strict_types=1);

use App\Support\Foundation\Glob;

// fnmatch() has no `**`, and the starter manifest leans on it heavily, so the matcher is
// first-party. It also has to run inside the guard hook without booting Laravel.

it('matches a literal path', function (): void {
    expect(Glob::matches('composer.json', 'composer.json'))->toBeTrue()
        ->and(Glob::matches('composer.json', 'composer.lock'))->toBeFalse();
});

it('matches a single segment with *', function (): void {
    expect(Glob::matches('config/*.php', 'config/uploads.php'))->toBeTrue()
        // A single star must not reach across a separator, or `config/*.php`
        // would swallow the project's own `config/project/uploads.php`.
        ->and(Glob::matches('config/*.php', 'config/project/uploads.php'))->toBeFalse();
});

it('matches any depth with **', function (): void {
    expect(Glob::matches('app/Support/**', 'app/Support/DataTable/Filters/RangeFilter.php'))->toBeTrue()
        ->and(Glob::matches('app/Support/**', 'app/Support/Entities.php'))->toBeTrue()
        ->and(Glob::matches('app/Support/**', 'app/Models/User.php'))->toBeFalse();
});

it('matches a ** in the middle of a pattern', function (): void {
    expect(Glob::matches('resources/js/**/__tests__/*', 'resources/js/hooks/__tests__/use-ability.test.tsx'))->toBeTrue()
        ->and(Glob::matches('resources/js/**/__tests__/*', 'resources/js/hooks/use-ability.ts'))->toBeFalse();
});

it('matches alternatives in braces', function (): void {
    expect(Glob::matches('routes/{web,api}.php', 'routes/web.php'))->toBeTrue()
        ->and(Glob::matches('routes/{web,api}.php', 'routes/api.php'))->toBeTrue()
        ->and(Glob::matches('routes/{web,api}.php', 'routes/console.php'))->toBeFalse();
});

it('matches a single character with ?', function (): void {
    expect(Glob::matches('config/v?.php', 'config/v1.php'))->toBeTrue()
        ->and(Glob::matches('config/v?.php', 'config/v10.php'))->toBeFalse();
});

it('treats regex metacharacters in a pattern as literal', function (): void {
    // A pattern like `_ide_helper.php` must not let the dot match any character.
    expect(Glob::matches('_ide_helper.php', '_ide_helperXphp'))->toBeFalse()
        ->and(Glob::matches('_ide_helper.php', '_ide_helper.php'))->toBeTrue();
});

it('normalises a leading ./ on either side', function (): void {
    expect(Glob::matches('./app/Support/**', 'app/Support/Entities.php'))->toBeTrue()
        ->and(Glob::matches('app/Support/**', './app/Support/Entities.php'))->toBeTrue();
});

it('reports whether any pattern in a list matches', function (): void {
    $patterns = ['app/Support/**', 'routes/foundation/**'];

    expect(Glob::matchesAny($patterns, 'routes/foundation/admin.php'))->toBeTrue()
        ->and(Glob::matchesAny($patterns, 'routes/web.php'))->toBeFalse()
        ->and(Glob::matchesAny([], 'routes/web.php'))->toBeFalse();
});
