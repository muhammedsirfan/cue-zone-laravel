<?php

declare(strict_types=1);

use App\Enums\FoundationApiError;
use App\Enums\ProjectApiError;
use Illuminate\Support\Arr;
use Symfony\Component\Finder\Finder;

/**
 * @param  array<string, mixed>  $messages
 * @return array<string, array<int, string>>
 */
function placeholdersByKey(array $messages): array
{
    $placeholders = [];

    foreach (Arr::dot($messages) as $key => $message) {
        if (! is_string($message)) {
            continue;
        }

        preg_match_all('/:([A-Za-z_]+)/', $message, $matches);

        $names = array_unique($matches[1]);
        sort($names);

        $placeholders[$key] = $names;
    }

    ksort($placeholders);

    return $placeholders;
}

/**
 * @return array<int, string>
 */
function sourceFiles(string $directory, string $extensions, string $exclude): array
{
    $files = [];

    foreach (Finder::create()->files()->in($directory)->name($extensions)->notPath($exclude) as $file) {
        $files[] = $file->getPathname();
    }

    return $files;
}

it('keeps the English and Arabic ui strings in step', function (): void {
    $english = placeholdersByKey(require lang_path('en/ui.php'));
    $arabic = placeholdersByKey(require lang_path('ar/ui.php'));

    expect(array_keys($arabic))->toEqualCanonicalizing(array_keys($english))
        ->and($arabic)->toEqual($english);
});

it('keeps the English and Arabic api error strings in step', function (): void {
    $english = placeholdersByKey(require lang_path('en/api.php'));
    $arabic = placeholdersByKey(require lang_path('ar/api.php'));

    expect(array_keys($arabic))->toEqualCanonicalizing(array_keys($english))
        ->and($arabic)->toEqual($english);
});

it('keeps the English and Arabic mail strings in step', function (): void {
    $english = placeholdersByKey(require lang_path('en/mail.php'));
    $arabic = placeholdersByKey(require lang_path('ar/mail.php'));

    expect(array_keys($arabic))->toEqualCanonicalizing(array_keys($english))
        ->and($arabic)->toEqual($english);
});

it('words every api error code in both languages', function (): void {
    $english = require lang_path('en/api.php');
    $arabic = require lang_path('ar/api.php');

    foreach ([...FoundationApiError::cases(), ...ProjectApiError::cases()] as $code) {
        expect($english)->toHaveKey($code->value)
            ->and($arabic)->toHaveKey($code->value);
    }
});

it('translates every Laravel framework message into Arabic', function (string $file): void {
    $english = placeholdersByKey(require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php"));
    $arabic = placeholdersByKey(require lang_path("ar/{$file}.php"));

    expect(array_diff_key($english, $arabic))->toBe([])
        ->and(array_intersect_key($arabic, $english))->toEqual($english);
})->with(['auth', 'pagination', 'passwords', 'validation']);

it('translates every sentence-style string used in app code into Arabic', function (): void {
    $arabic = json_decode((string) file_get_contents(lang_path('ar.json')), true, flags: JSON_THROW_ON_ERROR);
    $groups = array_map(fn (string $path): string => basename($path, '.php'), glob(lang_path('en/*.php')));
    $missing = [];

    foreach (sourceFiles(app_path(), '*.php', '#(^|/)Demo/#') as $path) {
        preg_match_all('/\b(?:__|trans)\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")/', (string) file_get_contents($path), $matches);

        foreach ([...$matches[1], ...$matches[2]] as $literal) {
            $key = stripcslashes($literal);

            if ($key === '' || in_array($key, $groups, true) || preg_match('/^[\w-]+(\.[\w-]+)+$/', $key) === 1) {
                continue;
            }

            if (! array_key_exists($key, $arabic)) {
                $missing[$key] = $key;
            }
        }
    }

    expect(array_values($missing))->toBe([]);
});

it('defines every ui translation key the frontend asks for', function (): void {
    $english = Arr::dot(require lang_path('en/ui.php'));
    $missing = [];

    foreach (sourceFiles(resource_path('js'), '/\.tsx?$/', '#(^|/)(__tests__|test|generated)/#') as $path) {
        preg_match_all('/["\'`](ui\.[a-z0-9_]+(?:\.[a-z0-9_]+)+)["\'`]/', (string) file_get_contents($path), $matches);

        foreach ($matches[1] as $key) {
            if (! array_key_exists(mb_substr($key, 3), $english)) {
                $missing[$key] = $key;
            }
        }
    }

    expect(array_values($missing))->toBe([]);
});

it('keeps the Vitest English ui fixture identical to lang/en/ui.php', function (): void {
    $fixture = json_decode((string) file_get_contents(resource_path('js/test/translations.json')), true, flags: JSON_THROW_ON_ERROR);

    $english = Arr::dot(require lang_path('en/ui.php'));

    expect(Arr::dot($fixture))->toEqual(array_intersect_key($english, Arr::dot($fixture)));
});
