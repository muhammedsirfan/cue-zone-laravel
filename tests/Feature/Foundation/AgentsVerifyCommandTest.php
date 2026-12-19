<?php

declare(strict_types=1);

use App\Console\Commands\Foundation\AgentsVerifyCommand;
use Illuminate\Support\Facades\File;

// The shared instructions are inlined at the top of AGENTS.md rather than
// @-imported, because only Claude Code expands imports. These prove the block
// comes back and stays equal to its source, and that CLAUDE.md remains a bare
// pointer rather than a second copy.

beforeEach(function (): void {
    $this->root = sys_get_temp_dir().'/agents-verify-'.bin2hex(random_bytes(6));
    mkdir($this->root);
});

afterEach(function (): void {
    exec('rm -rf '.escapeshellarg($this->root));
});

/** A checkout with the two agent files and one hand-written skill. */
function scaffoldCheckout(string $root): void
{
    writeAgentFiles($root, sharedBlock("body\n")."\n\nboost\n");

    mkdir($root.'/.ai/skills/project-conventions', 0o755, true);
    file_put_contents($root.'/.ai/skills/project-conventions/SKILL.md', "---\nname: project-conventions\n---\n");

    mkdir($root.'/.claude/skills/vendor-skill', 0o755, true);
    file_put_contents($root.'/.claude/skills/vendor-skill/SKILL.md', "---\nname: vendor-skill\n---\n");
}

function writeSharedSource(string $root, string $source): void
{
    if (! is_dir($root.'/docs/foundation')) {
        mkdir($root.'/docs/foundation', 0o755, true);
    }

    file_put_contents($root.'/'.AgentsVerifyCommand::SHARED_SOURCE, $source);
}

function sharedBlock(string $source): string
{
    return AgentsVerifyCommand::SHARED_START."\n".mb_trim($source)."\n".AgentsVerifyCommand::SHARED_END;
}

function writeAgentFiles(string $root, string $contents): void
{
    writeSharedSource($root, "body\n");
    file_put_contents($root.'/AGENTS.md', $contents);
    file_put_contents($root.'/CLAUDE.md', AgentsVerifyCommand::POINTER."\n");
}

it('passes when AGENTS.md opens with the block in sync and CLAUDE.md points at it', function (): void {
    writeAgentFiles($this->root, sharedBlock("body\n")."\n\n".AgentsVerifyCommand::MARKER."\n\nboost\n");

    $this->artisan('agents:verify --root='.$this->root)->assertExitCode(0);
});

it('fails when the block is missing', function (): void {
    writeAgentFiles($this->root, AgentsVerifyCommand::MARKER."\n\nboost\n");

    $this->artisan('agents:verify --root='.$this->root)->assertExitCode(1);
});

it('fails when the block has gone stale because the source file changed', function (): void {
    writeAgentFiles($this->root, sharedBlock("body\n")."\n\n".AgentsVerifyCommand::MARKER."\n\nboost\n");
    writeSharedSource($this->root, "edited\n");

    $this->artisan('agents:verify --root='.$this->root)->assertExitCode(1);
});

it('rewrites a stale block with --fix', function (): void {
    writeAgentFiles($this->root, sharedBlock("body\n")."\n\n".AgentsVerifyCommand::MARKER."\n\nboost\n");
    writeSharedSource($this->root, "edited\n");

    $this->artisan('agents:verify --fix --root='.$this->root)->assertExitCode(0);

    expect(file_get_contents($this->root.'/AGENTS.md'))
        ->toStartWith(sharedBlock("edited\n"))
        ->not->toContain('body');
});

it('restores the block and the ownership marker with --fix', function (): void {
    writeAgentFiles($this->root, AgentsVerifyCommand::MARKER."\n\nboost\n");

    $this->artisan('agents:verify --fix --root='.$this->root)->assertExitCode(0);

    $contents = (string) file_get_contents($this->root.'/AGENTS.md');

    expect($contents)->toStartWith(sharedBlock("body\n"))
        ->and($contents)->toContain(AgentsVerifyCommand::SHARED_END."\n\n".AgentsVerifyCommand::MARKER."\n\nboost\n");
});

it('migrates the old @-import line instead of leaving it behind', function (): void {
    writeAgentFiles($this->root, AgentsVerifyCommand::IMPORT."\n\n".AgentsVerifyCommand::MARKER."\n\nboost\n");

    $this->artisan('agents:verify --fix --root='.$this->root)->assertExitCode(0);

    $contents = (string) file_get_contents($this->root.'/AGENTS.md');

    expect($contents)->toStartWith(sharedBlock("body\n"))
        ->and($contents)->not->toContain(AgentsVerifyCommand::IMPORT);
});

it('fails when CLAUDE.md holds anything but the pointer', function (): void {
    writeAgentFiles($this->root, sharedBlock("body\n")."\n\n".AgentsVerifyCommand::MARKER."\n\nboost\n");
    file_put_contents($this->root.'/CLAUDE.md', "<laravel-boost-guidelines>\nbody\n");

    $this->artisan('agents:verify --root='.$this->root)->assertExitCode(1);
});

it('restores the CLAUDE.md pointer with --fix, even when the file is gone', function (?string $contents): void {
    writeAgentFiles($this->root, sharedBlock("body\n")."\n\n".AgentsVerifyCommand::MARKER."\n\nboost\n");
    $contents === null
        ? File::delete($this->root.'/CLAUDE.md')
        : file_put_contents($this->root.'/CLAUDE.md', $contents);

    $this->artisan('agents:verify --fix --root='.$this->root)->assertExitCode(0);

    expect(file_get_contents($this->root.'/CLAUDE.md'))->toBe(AgentsVerifyCommand::POINTER."\n");
})->with([
    'a second copy of the guidelines' => ["<laravel-boost-guidelines>\nbody\n"],
    'missing' => [null],
]);

it('keeps the generated content it restores the block above', function (): void {
    writeAgentFiles($this->root, "<laravel-boost-guidelines>\nboost\n</laravel-boost-guidelines>\n");

    $this->artisan('agents:verify --fix --root='.$this->root)->assertExitCode(0);

    expect(file_get_contents($this->root.'/AGENTS.md'))
        ->toContain('<laravel-boost-guidelines>')
        ->toContain('boost')
        ->toContain('</laravel-boost-guidelines>');
});

it('does not leave a second block when one sits lower in the file', function (): void {
    // A regeneration can push the block down rather than delete it. Prepending
    // blindly would then leave two, and the next sync would merge both.
    writeAgentFiles($this->root, "header\n".sharedBlock("body\n")."\n".AgentsVerifyCommand::MARKER."\n");

    $this->artisan('agents:verify --fix --root='.$this->root)->assertExitCode(0);

    $contents = (string) file_get_contents($this->root.'/AGENTS.md');

    expect(mb_substr_count($contents, AgentsVerifyCommand::SHARED_START))->toBe(1)
        ->and(mb_substr_count($contents, AgentsVerifyCommand::MARKER))->toBe(1)
        ->and($contents)->toStartWith(sharedBlock("body\n"));
});

it('fails rather than inventing a file that is missing', function (): void {
    $this->artisan('agents:verify --fix --root='.$this->root)->assertExitCode(1);

    expect(file_exists($this->root.'/AGENTS.md'))->toBeFalse();
});

it('fails rather than inlining instructions whose source file is missing', function (): void {
    mkdir($this->root.'/docs/foundation', 0o755, true);
    file_put_contents($this->root.'/AGENTS.md', AgentsVerifyCommand::MARKER."\n\nboost\n");
    file_put_contents($this->root.'/CLAUDE.md', AgentsVerifyCommand::POINTER."\n");

    $this->artisan('agents:verify --fix --root='.$this->root)->assertExitCode(1);

    expect(file_get_contents($this->root.'/AGENTS.md'))->toBe(AgentsVerifyCommand::MARKER."\n\nboost\n");
});

it('keeps the real AGENTS.md inlining the shared instructions and CLAUDE.md pointing at it', function (): void {
    $this->artisan('agents:verify')->assertExitCode(0);
});

it('reports the skill mirrors a fresh checkout has not built yet', function (): void {
    scaffoldCheckout($this->root);

    $this->artisan('agents:verify --root='.$this->root)->assertExitCode(1);
});

it('rebuilds every mirror in a single --fix run', function (): void {
    // The mirrors are gitignored, so a fresh clone has none of them and one
    // pass has to be enough — nobody runs a repair command twice.
    scaffoldCheckout($this->root);

    $this->artisan('agents:verify --fix --root='.$this->root)->assertExitCode(0);

    expect(is_link($this->root.'/.claude/skills/project-conventions'))->toBeTrue()
        ->and(is_link($this->root.'/.github/skills/project-conventions'))->toBeTrue()
        ->and(is_link($this->root.'/.agents/skills/vendor-skill'))->toBeTrue();
});

it('mirrors a hand-written skill into the Codex tree too', function (): void {
    // Ordering: `.agents` mirrors `.claude`, so the hand-written skills must be
    // linked into `.claude` before it is listed. Enumerating once left
    // project-conventions out of `.agents` entirely.
    scaffoldCheckout($this->root);

    $this->artisan('agents:verify --fix --root='.$this->root)->assertExitCode(0);

    expect(is_link($this->root.'/.agents/skills/project-conventions'))->toBeTrue()
        ->and(is_file($this->root.'/.agents/skills/project-conventions/SKILL.md'))->toBeTrue();
});

it('refuses to replace a real folder standing where a mirror belongs', function (): void {
    // A divorced copy has stopped tracking its source and may hold edits.
    // Deleting it to restore the link would throw those away silently.
    scaffoldCheckout($this->root);

    mkdir($this->root.'/.claude/skills/project-conventions', 0o755, true);
    file_put_contents($this->root.'/.claude/skills/project-conventions/SKILL.md', "edited\n");

    $this->artisan('agents:verify --fix --root='.$this->root)->assertExitCode(1);

    expect(is_link($this->root.'/.claude/skills/project-conventions'))->toBeFalse()
        ->and(file_get_contents($this->root.'/.claude/skills/project-conventions/SKILL.md'))->toBe("edited\n");
});

it('installs no git hook', function (): void {
    writeAgentFiles($this->root, sharedBlock("body\n")."\n\n".AgentsVerifyCommand::MARKER."\n\nboost\n");
    exec('git -C '.escapeshellarg($this->root).' init -q');

    $this->artisan('agents:verify --fix --root='.$this->root)->assertExitCode(0);

    expect(file_exists($this->root.'/.git/hooks/pre-commit'))->toBeFalse();
});

it('does nothing when Composer runs it for a --no-dev install', function (): void {
    putenv('COMPOSER_DEV_MODE=0');

    try {
        $this->artisan('agents:verify --fix --composer --root='.$this->root)->assertExitCode(0);
    } finally {
        putenv('COMPOSER_DEV_MODE');
    }

    expect(file_exists($this->root.'/AGENTS.md'))->toBeFalse();
});
