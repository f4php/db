<?php

declare(strict_types=1);

namespace F4;

/** Recipe-test configuration; values come from tests/Recipes/bootstrap.php. */
class Config
{
    public const string DB_ADAPTER_CLASS = \F4\DB\Adapter\PostgresqlAdapter::class;
    public const string DB_HOST = F4_RECIPES_DB_HOST;
    public const string DB_CHARSET = 'UTF8';
    public const string DB_PORT = F4_RECIPES_DB_PORT;
    public const string DB_NAME = F4_RECIPES_DB_NAME;
    public const string DB_USERNAME = F4_RECIPES_DB_USER;
    public const string DB_PASSWORD = F4_RECIPES_DB_PASSWORD;
    public const string DB_SCHEMA = 'public';
    public const ?string DB_APP_NAME = 'f4php-db-recipe-tests';
    public const bool DB_PERSIST = false;
    public const bool DB_OVERWRITE_DUPLICATE_RESPONSE_COLUMNS = false;
    public const bool DB_STRICT_CONCEAL = true;
    public const bool DEBUG_MODE = true;
    public const string TIMEZONE = 'UTC';
}
