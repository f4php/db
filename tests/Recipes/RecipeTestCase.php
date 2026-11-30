<?php

declare(strict_types=1);

namespace F4\Tests\Recipes;

use F4\HookManager;
use PHPUnit\Framework\TestCase;

/**
 * Base class for tests that execute recipe functions against PostgreSQL.
 *
 * Before each test the recipe tables are recreated from recipes/schema.sql and
 * filled from seed.sql. Executed SQL is recorded through the library's own
 * BEFORE_SQL_SUBMIT hook so tests can assert on the generated statements.
 */
abstract class RecipeTestCase extends TestCase
{
    public const string RECIPES_DIR = __DIR__ . '/../../recipes';

    /** @var list<string> SQL statements submitted during the current test */
    protected array $statements = [];

    private static ?string $unavailableReason = null;

    protected function setUp(): void
    {
        if (!\extension_loaded('pgsql')) {
            $this->markTestSkipped('ext-pgsql is not loaded');
        }
        $connection = self::connect();
        if ($connection === false) {
            $this->markTestSkipped(self::$unavailableReason ?? 'PostgreSQL is unavailable');
        }
        \pg_query($connection, 'DROP TABLE IF EXISTS post_tag, comment, post, author');
        \pg_query($connection, (string) \file_get_contents(self::RECIPES_DIR . '/schema.sql'));
        \pg_query($connection, (string) \file_get_contents(__DIR__ . '/seed.sql'));
        \pg_close($connection);

        $this->statements = [];
        HookManager::addHook(HookManager::BEFORE_SQL_SUBMIT, function (array $context): void {
            $this->statements[] = $context['statement'];
        });
    }

    protected function tearDown(): void
    {
        HookManager::resetHooks(HookManager::BEFORE_SQL_SUBMIT);
    }

    protected function requirePostgresqlMajor(int $major): void
    {
        $versionNum = (int) \F4\DB::select("current_setting('server_version_num')")->asValue();
        if (\intdiv($versionNum, 10000) < $major) {
            $this->markTestSkipped(\sprintf('Requires PostgreSQL %d+, server is %d', $major, $versionNum));
        }
        $this->statements = [];
    }

    protected function lastStatement(): string
    {
        return $this->statements[\array_key_last($this->statements)] ?? '';
    }

    /** @return \PgSql\Connection|false */
    private static function connect(): mixed
    {
        if (self::$unavailableReason !== null) {
            return false;
        }
        $connectionString = \sprintf(
            "host='%s' port='%s' dbname='%s' user='%s' password='%s' connect_timeout=3",
            F4_RECIPES_DB_HOST,
            F4_RECIPES_DB_PORT,
            F4_RECIPES_DB_NAME,
            F4_RECIPES_DB_USER,
            F4_RECIPES_DB_PASSWORD,
        );
        $connection = @\pg_connect($connectionString, PGSQL_CONNECT_FORCE_NEW);
        if ($connection === false) {
            self::$unavailableReason = \sprintf(
                'PostgreSQL database "%s" on %s is unreachable; see tests/Recipes/bootstrap.php',
                F4_RECIPES_DB_NAME,
                F4_RECIPES_DB_HOST,
            );
            return false;
        }
        \pg_query($connection, 'SET client_min_messages = warning');
        return $connection;
    }
}
