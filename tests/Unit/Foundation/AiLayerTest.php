<?php

declare(strict_types=1);

// Claude Code loads `.claude/rules/**`; the rules live in `.ai/rules` for every agent and are reached through
// one symlinked directory. Boost writes `.ai/rules/index.md` from each rule's `paths:` front matter, so a row
// that no longer matches means the index was edited or reformatted by hand.

function aiLayerRoot(): string
{
    return dirname(__DIR__, 3);
}

/** @return list<string> */
function aiRulePaths(string $file): array
{
    $text = (string) file_get_contents($file);
    expect(preg_match('/\A---\n(.*?)\n---\n/s', $text, $front))->toBe(1, basename($file).' has no front matter');
    preg_match_all('/^\s+-\s+"([^"]+)"\s*$/m', $front[1], $paths);

    return $paths[1];
}

it('links .claude/rules/ai to .ai/rules', function (): void {
    $link = aiLayerRoot().'/.claude/rules/ai';

    expect(is_link($link))->toBeTrue()
        ->and(readlink($link))->toBe('../../.ai/rules');
});

it('indexes every rule file with the globs from its front matter', function (string $file): void {
    $index = (string) file_get_contents(aiLayerRoot().'/.ai/rules/index.md');
    $row = '| '.implode(', ', aiRulePaths($file)).' | .ai/rules/'.basename($file).' |';

    expect(aiRulePaths($file))->not->toBeEmpty()
        ->and($index)->toContain($row);
})->with(fn (): array => array_values(array_filter(
    glob(dirname(__DIR__, 3).'/.ai/rules/*.md') ?: [],
    fn (string $file): bool => basename($file) !== 'index.md',
)));

// ultracite comes from the Ultracite package and keeps its own wording.
it('describes each project skill in the third person and says when it applies', function (string $file): void {
    $text = (string) file_get_contents($file);
    expect(preg_match('/^description:\s*"?(.*?)"?\s*$/m', $text, $match))->toBe(1);
    $description = $match[1];

    expect(mb_strlen($description))->toBeLessThanOrEqual(1024)
        ->and($description)->toMatch('/^[A-Z][a-z]+s\b/')
        ->and($description)->toContain('Use when');
})->with(fn (): array => array_values(array_filter(
    glob(dirname(__DIR__, 3).'/.ai/skills/*/SKILL.md') ?: [],
    fn (string $file): bool => basename(dirname($file)) !== 'ultracite',
)));

// A file in `.ai/guidelines/<package>/` or `.ai/skills/<name>/` that shares a name with one Boost ships replaces
// it wholesale, so a Boost update that changes the original would go unnoticed. Each override records the
// sha256 of the Boost file it was last reconciled with as `boost-sha256: <hash>`.

/** @return array<string, string> override path => the Boost file it replaces */
function boostOverrides(): array
{
    $root = aiLayerRoot();
    $boost = $root.'/vendor/laravel/boost/.ai';
    $pairs = [];

    foreach (glob($root.'/.ai/guidelines/*/core.blade.php') ?: [] as $file) {
        $source = $boost.'/'.basename(dirname($file)).'/core.blade.php';
        if (is_file($source)) {
            $pairs[$file] = $source;
        }
    }

    foreach (glob($root.'/.ai/skills/*/SKILL.md') ?: [] as $file) {
        foreach (glob($boost.'/*/skill/'.basename(dirname($file)).'/SKILL.blade.php') ?: [] as $source) {
            $pairs[$file] = $source;
        }
    }

    return $pairs;
}

it('finds the Boost guidelines and skills this project overrides', function (): void {
    $overrides = array_map(
        fn (string $file): string => mb_substr($file, mb_strlen(aiLayerRoot()) + 1),
        array_keys(boostOverrides()),
    );

    expect($overrides)->toContain('.ai/guidelines/wayfinder/core.blade.php')
        ->and($overrides)->toContain('.ai/skills/wayfinder-development/SKILL.md');
});

it('keeps each override reconciled with the Boost file it replaces', function (string $override, string $source): void {
    $recorded = preg_match('/boost-sha256:\s*"?([0-9a-f]{64})/', (string) file_get_contents($override), $match) === 1
        ? $match[1]
        : null;

    expect($recorded)->toBe(
        hash_file('sha256', $source),
        "Boost changed {$source}. Diff it against the last reconciled version, carry the change into {$override}, then record the new boost-sha256.",
    );
})->with(fn (): array => array_map(
    fn (string $override, string $source): array => [$override, $source],
    array_keys(boostOverrides()),
    array_values(boostOverrides()),
));
