<?php

declare(strict_types=1);

use App\Support\Foundation\Glob;

// `.ai/rules/*.md` are loaded by PATH. A glob that matches nothing is a rule
// nobody will ever be shown, and it fails silently — the file is still there,
// still reads correctly, and never fires. `api.md` sat that way: it listed
// `routes/api.php`, a three-line shim, while every endpoint lived in
// `routes/foundation/api.php`.

/**
 * @return array<string, list<string>> rule filename => its declared path globs
 */
function ruleGlobs(): array
{
    $rules = [];

    foreach ((array) glob(base_path('.ai/rules/*.md')) as $path) {
        $name = basename((string) $path);

        if ($name === 'index.md') {
            continue;
        }

        $text = (string) file_get_contents((string) $path);

        expect($text)->toMatch('/^---\R/', "{$name} has no frontmatter, so it is never loaded.");

        preg_match('/^---\R(.*?)\R---/s', $text, $matches);

        // Quote-agnostic: a formatter switching the frontmatter from single to
        // double quotes must not silently empty this list and turn the whole
        // check into a no-op. Oxc's did exactly that.
        preg_match_all('/^\s*-\s*(.+?)\s*$/m', $matches[1] ?? '', $globs);

        $rules[$name] = array_map(
            static fn (string $glob): string => mb_trim($glob, '"\''),
            $globs[1],
        );
    }

    return $rules;
}

/** @return list<string> */
function trackedFiles(): array
{
    return array_values(array_filter(explode("\n", (string) shell_exec(
        'git -C '.escapeshellarg(base_path()).' ls-files --cached --others --exclude-standard'
    ))));
}

it('points every rule glob at files that exist', function (): void {
    onlyInTemplate();

    $files = trackedFiles();
    $inert = [];

    foreach (ruleGlobs() as $name => $globs) {
        expect($globs)->not->toBe([], "{$name} declares no paths, so it is never loaded.");

        foreach ($globs as $glob) {
            $matched = array_filter($files, static fn (string $file): bool => Glob::matches($glob, $file));

            if ($matched === []) {
                $inert[] = "{$name}: {$glob}";
            }
        }
    }

    expect($inert)->toBe([]);
});

it('covers every file of a module that has its own rule', function (string $rule, array $moduleGlobs): void {
    onlyInTemplate();

    // A rule named after a module has to fire on all of it. `privacy.md` once
    // missed the four contracts, the trait and the tier enum — which are
    // precisely the files you touch to make a model a personal-data source.
    $globs = ruleGlobs()[$rule];

    $uncovered = array_values(array_filter(
        trackedFiles(),
        static fn (string $file): bool => Glob::matchesAny($moduleGlobs, $file)
            && ! Glob::matchesAny($globs, $file)
            // Markdown is covered by docs.md's `**/*.md` wherever it sits.
            && ! str_ends_with($file, '.md'),
    ));

    expect($uncovered)->toBe([]);
})->with([
    'uploads' => ['uploads.md', [
        'app/Support/Uploads/**',
        'app/Helpers/FileHelper.php',
        'app/Http/Controllers/Api/UploadController.php',
        'app/Http/Controllers/FileController.php',
        'app/Console/Commands/PruneTemporaryFiles.php',
        'config/uploads.php',
        'app/Rules/OwnedUpload.php',
        'app/Rules/OwnedApiUpload.php',
        'app/Http/Controllers/Api/V1/Customer/UploadController.php',
        'app/Console/Commands/PruneApiUploads.php',
    ]],
    'privacy' => ['privacy.md', [
        'app/Contracts/ErasesPersonalData.php',
        'app/Contracts/ExportsPersonalData.php',
        'app/Contracts/PersonalDataSubject.php',
        'app/Contracts/PurgesExternalState.php',
        'app/Contracts/RefusesErasure.php',
        'app/Enums/ErasureTier.php',
        'app/Traits/HasPersonalData.php',
        'app/Support/Privacy/**',
        'app/Policies/StoredUploadPolicy.php',
        'app/Console/Commands/EraseUser.php',
        'app/Console/Commands/EraseCustomer.php',
        'app/Console/Commands/ExportUser.php',
        'app/Console/Commands/PruneNotifications.php',
        'app/Console/Commands/PurgeStaleUsers.php',
        'app/Console/Commands/PruneDataExports.php',
        'app/Console/Commands/PrivacyCheck.php',
        'config/privacy.php',
        'resources/js/pages/settings/privacy.tsx',
        'tests/Feature/Privacy/**',
    ]],
]);
