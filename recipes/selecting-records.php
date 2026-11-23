<?php

declare(strict_types=1);

/**
 * Recipe: selecting records
 *
 * Use for: "get all X where…", "find X by id/slug/email", "load one record",
 * "how many X are there", "check whether X exists".
 *
 * Tiers: Tier 1 only. Filtering, single rows and single values are all covered
 * by the builder's defaults; nothing here needs customization.
 *
 * Related: optional-filters.php (conditions that depend on input),
 * joining-tables.php (columns from another table), pagination.php.
 * Example tables: schema.sql.
 */

namespace Recipes;

use F4\DB;

// ---------------------------------------------------------------------------
// Tier 1 — Conventional
// ---------------------------------------------------------------------------

/**
 * A list of rows: asTable() returns a list of associative arrays keyed by
 * column name, or [] when nothing matches.
 *
 * @return list<array{id: int, title: string, published_at: string}>
 */
function findPublishedPostsByAuthor(int $authorId): array
{
    return DB::select(['id', 'title', 'published_at'])
        ->from('post')
        ->where([
            'author_id' => $authorId,
            'status' => 'published',
        ])
        ->orderBy(['published_at' => 'DESC'])
        ->asTable();
}

/**
 * One row: asRow() returns the first row, or null when nothing matches.
 *
 * asRow() stops reading after the first row but does not add LIMIT to the SQL.
 * Here the slug is unique, so at most one row exists anyway. Add ->limit(1) when
 * the condition can match many rows and you only want the first one.
 *
 * @return array{id: int, author_id: int, title: string, status: string}|null
 */
function findPostBySlug(string $slug): ?array
{
    return DB::select(['id', 'author_id', 'title', 'status'])
        ->from('post')
        ->where(['slug' => $slug])
        ->asRow();
}

/**
 * One value: asValue() returns the first column of the first row, or null
 * when there are no rows. PostgreSQL integer types (COUNT included) already
 * arrive as PHP int; the cast only makes the return type explicit.
 */
function countPublishedPosts(): int
{
    return (int) DB::select('COUNT(*)')
        ->from('post')
        ->where(['status' => 'published'])
        ->asValue();
}

/**
 * Conditions other than equality are written as a SQL expression with a {#}
 * placeholder for the value. Inside such expressions you quote identifiers
 * yourself ("view_count"); the value is always bound, never interpolated.
 *
 * @return list<array{id: int, title: string, view_count: int}>
 */
function findPopularPosts(int $minimumViews): array
{
    return DB::select(['id', 'title', 'view_count'])
        ->from('post')
        ->where([
            'status' => 'published',
            '"view_count" >= {#}' => $minimumViews,
        ])
        ->orderBy(['view_count' => 'DESC'], 'id')
        ->asTable();
}

/*
 * ---------------------------------------------------------------------------
 * How where() arrays behave
 * ---------------------------------------------------------------------------
 *
 * Every entry is ANDed. A plain column name as key is quoted for you:
 *
 *   ['status' => 'published']          "status" = $1
 *   ['status' => ['draft', 'archived']] "status" IN ($1, $2)   (empty array throws)
 *   ['published_at' => null]            "published_at" IS NULL
 *   ['p.status' => 'published']         "p"."status" = $1       (table alias)
 *   ['"view_count" >= {#}' => 100]      expression, value bound as $1
 *   ['"published_at" IS NOT NULL']      expression without a value (numeric key)
 *
 * select() takes a column list: 'title', 'p.title', an aliased column written
 * as 'title headline' (renders "title" AS "headline"), or any SQL expression
 * such as 'COUNT(*) AS "total"'. Omitting the argument selects *.
 *
 * Results use PostgreSQL types where PHP has an equivalent: integers become
 * int, booleans bool, json/jsonb arrays; timestamps and numeric stay strings.
 *
 * ---------------------------------------------------------------------------
 * What to avoid
 * ---------------------------------------------------------------------------
 *
 * - A repository or "PostFinder" class wrapping each of these queries. The
 *   builder call already reads like the SQL it runs; put it in the code that
 *   needs the data. A class becomes worthwhile when the same query is used
 *   from several places, not before.
 * - Mapping rows into DTOs or entities "for type safety" when the caller only
 *   renders or serializes them. Associative arrays are the library's result
 *   format; document the shape with a @return array shape instead.
 * - Selecting * and unsetting columns in PHP. List the columns you need.
 * - Fetching rows to count them (count(asTable())); use COUNT(*) + asValue().
 * - Checking existence by fetching full rows; select '1' with ->limit(1) and
 *   compare asValue() !== null, or COUNT(*) when the number is needed anyway.
 * - Hand-writing the whole query in raw(). Use raw SQL only for statements the
 *   builder has no method for.
 * - Putting a PHP variable inside an expression string ("\"id\" = $id").
 *   Always pass values through {#} or an equality key.
 *
 * ---------------------------------------------------------------------------
 * Modifying this code
 * ---------------------------------------------------------------------------
 *
 * - Another column: add it to the select() list.
 * - Another condition: add an entry to the where() array.
 * - Either-or conditions: use F4\DB\AnyConditionCollection as any;
 *   ->where(['status' => 'published', any::of(['author_id' => 1, '"view_count" > {#}' => 100])])
 *   renders "status" = $1 AND ("author_id" = $2 OR "view_count" > $3).
 *   NoneConditionCollection::of([...]) renders NOT (... OR ...).
 * - Different order: change orderBy(); several arguments sort by several keys.
 * - Only the first N rows: add ->limit(N).
 * - Columns from a related table: see joining-tables.php.
 */
