<?php

declare(strict_types=1);

namespace F4\Tests\Recipes;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks that do not need a database: syntax, index coverage, Markdown links
 * and packaging of the recipe files.
 */
final class RecipeFilesTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    /** @return array<string, array{string}> */
    public static function recipeFiles(): array
    {
        $files = [];
        foreach (\glob(self::ROOT . '/recipes/*.php') as $file) {
            $files[\basename($file)] = [$file];
        }
        return $files;
    }

    #[DataProvider('recipeFiles')]
    public function testRecipeHasValidSyntax(string $file): void
    {
        \exec(\escapeshellarg(PHP_BINARY) . ' -l ' . \escapeshellarg($file) . ' 2>&1', $output, $exitCode);
        $this->assertSame(0, $exitCode, \implode("\n", $output));
    }

    #[DataProvider('recipeFiles')]
    public function testRecipeIsListedInIndexAndHasTier1(string $file): void
    {
        $name = \basename($file);
        $index = (string) \file_get_contents(self::ROOT . '/recipes/README.md');
        $this->assertStringContainsString("]({$name})", $index, "{$name} is missing from recipes/README.md");

        $source = (string) \file_get_contents($file);
        $this->assertStringContainsString('Tier 1', $source);
        $this->assertStringContainsString('What to avoid', $source);
        $this->assertStringContainsString('Modifying this code', $source);
    }

    /** @return array<string, array{string}> */
    public static function markdownFiles(): array
    {
        $files = [];
        foreach (['AGENTS.md', 'CLAUDE.md', 'README.md', ...\glob(self::ROOT . '/recipes/*.md')] as $path) {
            $name = \str_starts_with($path, self::ROOT) ? \substr($path, \strlen(self::ROOT) + 1) : $path;
            $files[$name] = [self::ROOT . '/' . $name];
        }
        return $files;
    }

    #[DataProvider('markdownFiles')]
    public function testRelativeMarkdownLinksResolve(string $file): void
    {
        \preg_match_all('/\]\(([^)\s]+)\)/', (string) \file_get_contents($file), $matches);
        foreach ($matches[1] as $target) {
            if (\preg_match('/^(https?:|mailto:|#)/', $target)) {
                continue;
            }
            $path = \dirname($file) . '/' . \explode('#', $target)[0];
            $this->assertFileExists($path, \sprintf('Broken link "%s" in %s', $target, \basename($file)));
        }
        $this->addToAssertionCount(1);
    }

    public function testRecipesAndInstallerAreDistributed(): void
    {
        $composer = \json_decode((string) \file_get_contents(self::ROOT . '/composer.json'), true);
        $this->assertContains('bin/f4php-db-agents', $composer['bin'] ?? []);
        $this->assertArrayNotHasKey('archive', $composer, 'archive.exclude could drop recipes from dist packages');

        // Packagist dist archives are built with "git archive", which honours export-ignore.
        $files = ['recipes/README.md', 'recipes/conventions.md', 'recipes/schema.sql', 'bin/f4php-db-agents'];
        foreach (\glob(self::ROOT . '/recipes/*.php') as $file) {
            $files[] = 'recipes/' . \basename($file);
        }
        \exec('cd ' . \escapeshellarg(self::ROOT) . ' && git check-attr export-ignore -- ' . \implode(' ', \array_map(\escapeshellarg(...), $files)) . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0) {
            $this->markTestSkipped('git is not available: ' . \implode("\n", $output));
        }
        foreach ($output as $line) {
            $this->assertStringEndsWith(': export-ignore: unspecified', $line);
        }
    }
}
