<?php

declare(strict_types=1);

namespace F4\Tests\Recipes;

use PHPUnit\Framework\TestCase;

/**
 * Runs bin/f4php-db-agents in a throwaway consumer project whose
 * vendor/f4php/db is a symlink to this repository.
 */
final class AgentInstallerTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    private string $project;

    protected function setUp(): void
    {
        $this->project = \sys_get_temp_dir() . '/f4php-db-agents-' . \bin2hex(\random_bytes(4));
        \mkdir($this->project . '/vendor/f4php', 0777, true);
        \symlink(\realpath(self::ROOT), $this->project . '/vendor/f4php/db');
        \file_put_contents($this->project . '/composer.json', '{}');
    }

    protected function tearDown(): void
    {
        \exec('rm -rf ' . \escapeshellarg($this->project));
    }

    /** @return array{int, string} exit code and output */
    private function runInstaller(string $command, ?string $cwd = null): array
    {
        $script = \realpath(self::ROOT . '/bin/f4php-db-agents');
        \exec(
            'cd ' . \escapeshellarg($cwd ?? $this->project) . ' && '
            . \escapeshellarg(PHP_BINARY) . ' ' . \escapeshellarg($script) . ' ' . $command . ' 2>&1',
            $output,
            $exitCode,
        );
        return [$exitCode, \implode("\n", $output)];
    }

    private function read(string $name): ?string
    {
        $file = "{$this->project}/{$name}";
        return \is_file($file) ? (string) \file_get_contents($file) : null;
    }

    private function write(string $name, string $content): void
    {
        \file_put_contents("{$this->project}/{$name}", $content);
    }

    public function testInstallInEmptyProjectCreatesBothEntryPoints(): void
    {
        $this->assertSame([0, "created: AGENTS.md\ncreated: CLAUDE.md"], $this->runInstaller('install'));

        $agents = $this->read('AGENTS.md');
        $this->assertStringContainsString('[vendor/f4php/db/recipes/README.md](vendor/f4php/db/recipes/README.md)', $agents);
        $this->assertMatchesRegularExpression('/^@AGENTS\.md$/m', $this->read('CLAUDE.md'));

        // Every link in the generated block resolves from the project root.
        \preg_match_all('/\]\(([^)]+)\)/', $agents, $matches);
        $this->assertNotEmpty($matches[1]);
        foreach ($matches[1] as $target) {
            $this->assertFileExists("{$this->project}/{$target}");
        }
    }

    public function testInstallIsIdempotent(): void
    {
        $this->runInstaller('install');
        $agents = $this->read('AGENTS.md');
        $claude = $this->read('CLAUDE.md');

        $this->assertSame([0, "unchanged: AGENTS.md\nunchanged: CLAUDE.md"], $this->runInstaller('install'));
        $this->assertSame($agents, $this->read('AGENTS.md'));
        $this->assertSame($claude, $this->read('CLAUDE.md'));
    }

    public function testExistingInstructionsArePreservedAndRestored(): void
    {
        $agents = "# Project rules\n\nUse tabs.\n";
        $claude = "# Claude notes\n\nKeep answers short.\n";
        $this->write('AGENTS.md', $agents);
        $this->write('CLAUDE.md', $claude);

        $this->assertSame([0, "updated: AGENTS.md\nupdated: CLAUDE.md"], $this->runInstaller('install'));
        $this->assertStringStartsWith($agents, $this->read('AGENTS.md'));
        $this->assertStringStartsWith($claude, $this->read('CLAUDE.md'));
        $this->assertStringContainsString('vendor/f4php/db/recipes/README.md', $this->read('CLAUDE.md'));

        $this->assertSame([0, "updated: AGENTS.md\nupdated: CLAUDE.md"], $this->runInstaller('uninstall'));
        $this->assertSame($agents, $this->read('AGENTS.md'));
        $this->assertSame($claude, $this->read('CLAUDE.md'));
    }

    public function testClaudeMdThatImportsAgentsMdIsLeftAlone(): void
    {
        $claude = "@AGENTS.md\n\nClaude-specific notes.\n";
        $this->write('CLAUDE.md', $claude);

        $this->runInstaller('install');

        $this->assertSame($claude, $this->read('CLAUDE.md'));
    }

    public function testBlockIsRefreshedInPlace(): void
    {
        $this->write('AGENTS.md', "# Rules\n");
        $this->runInstaller('install');
        $this->write('AGENTS.md', $this->read('AGENTS.md') . "\n## Added later by the team\n");
        $this->write('AGENTS.md', \str_replace('Shared rules', 'Edited rules', $this->read('AGENTS.md')));

        $this->assertSame([0, "updated: AGENTS.md\nunchanged: CLAUDE.md"], $this->runInstaller('install'));
        $agents = $this->read('AGENTS.md');
        $this->assertStringContainsString('Shared rules', $agents);
        $this->assertStringNotContainsString('Edited rules', $agents);
        $this->assertStringEndsWith("<!-- END f4php/db -->\n\n## Added later by the team\n", $agents);
        $this->assertSame(1, \substr_count($agents, 'BEGIN f4php/db'));
    }

    public function testUninstallRemovesFilesItCreated(): void
    {
        $this->runInstaller('install');

        $this->assertSame([0, "removed: AGENTS.md\nremoved: CLAUDE.md"], $this->runInstaller('uninstall'));
        $this->assertNull($this->read('AGENTS.md'));
        $this->assertNull($this->read('CLAUDE.md'));
    }

    public function testRefusesToRunOutsideProjectRoot(): void
    {
        \mkdir($this->project . '/src');

        [$exitCode, $output] = $this->runInstaller('install', $this->project . '/src');

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('project root', $output);
        $this->assertNull($this->read('AGENTS.md'));
    }
}
