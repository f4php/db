<?php

declare(strict_types=1);

/*
 * Bootstrap for the recipe tests (composer test:recipes).
 *
 * The recipes are application code: they call DB::select() etc. without
 * passing an adapter, so they run against whatever F4\Config configures. This
 * bootstrap therefore defines its own F4\Config that points at a real
 * PostgreSQL database, separate from tests/F4/Config.php (which uses
 * MockAdapter for the unit tests).
 *
 * The database is a scratch database: every test drops and recreates the
 * recipe tables in it. Configure it with environment variables:
 *
 *   F4_RECIPES_DB_HOST      default "localhost" (a path such as /tmp means a Unix socket)
 *   F4_RECIPES_DB_PORT      default "5432"
 *   F4_RECIPES_DB_NAME      default "f4php_db_recipes"
 *   F4_RECIPES_DB_USER      default: the current OS user
 *   F4_RECIPES_DB_PASSWORD  default ""
 *
 * Tests that need the database are skipped when it is unreachable; the other
 * recipe checks (syntax, links, packaging, consumer integration) still run.
 */

define('F4_RECIPES_DB_HOST', getenv('F4_RECIPES_DB_HOST') ?: 'localhost');
define('F4_RECIPES_DB_PORT', getenv('F4_RECIPES_DB_PORT') ?: '5432');
define('F4_RECIPES_DB_NAME', getenv('F4_RECIPES_DB_NAME') ?: 'f4php_db_recipes');
define('F4_RECIPES_DB_USER', getenv('F4_RECIPES_DB_USER') ?: (getenv('USER') ?: 'postgres'));
define('F4_RECIPES_DB_PASSWORD', getenv('F4_RECIPES_DB_PASSWORD') ?: '');

require_once __DIR__ . '/Config.php';
require_once __DIR__ . '/RecipeTestCase.php';
