<?php

declare(strict_types=1);

/**
 * Recipe: counting and grouping
 *
 * Use for: "how many posts per status", "authors with their post counts",
 * "totals for a dashboard", "only groups with more than N", sums/averages.
 *
 * Tiers: Tier 1 only. GROUP BY, HAVING and aggregate functions map directly
 * onto builder methods and plain SQL expressions.
 *
 * Related: selecting-records.php (a single total via asValue()),
 * joining-tables.php (the join used in the second example).
 */

namespace Recipes;

use F4\DB;
use F4\DB\OnConditionCollection as matching;

// ---------------------------------------------------------------------------
// Tier 1 — Conventional
// ---------------------------------------------------------------------------

/**
 * Aggregates are SQL expressions in select(); give them an alias so the
 * result key is predictable. array_column() turns the rows into a
 * status => count map in PHP — no loop needed.
 *
 * Statuses without posts are absent from the result; callers that need a
 * zero for them can merge with defaults: [...['draft' => 0, ...], ...$counts].
 *
 * @return array<string, int> e.g. ['draft' => 3, 'published' => 5]
 */
function countPostsByStatus(): array
{
    $rows = DB::select(['status', 'COUNT(*) AS "total"'])
        ->from('post')
        ->groupBy('status')
        ->asTable();

    return array_column($rows, 'total', 'status');
}

/**
 * Join + GROUP BY + HAVING.
 *
 * - COUNT("p"."id") counts only matched posts, so authors without posts get 0.
 *   COUNT(*) would count the null row produced by the LEFT JOIN as 1.
 * - having() filters groups by an aggregate and accepts the same forms as
 *   where(); the value is bound.
 * - orderBy(['post_count' => 'DESC']) refers to the output alias.
 *
 * @return list<array{id: int, name: string, post_count: int}>
 */
function listAuthorsWithPostCount(int $minimumPosts = 0): array
{
    return DB::select(['a.id', 'a.name', 'COUNT("p"."id") AS "post_count"'])
        ->from('author a')
        ->leftJoin('post p')->on(matching::of('p.author_id', 'a.id'))
        ->groupBy('a.id', 'a.name')
        ->having(['COUNT("p"."id") >= {#}' => $minimumPosts])
        ->orderBy(['post_count' => 'DESC'], 'a.name')
        ->asTable();
}

/*
 * ---------------------------------------------------------------------------
 * Behavior worth knowing
 * ---------------------------------------------------------------------------
 *
 * - COUNT() and SUM() of an integer column are bigint and arrive as PHP int.
 *   AVG(), and SUM() of bigint or numeric columns, return numeric, which
 *   arrives as a string to keep precision. Cast deliberately: in PHP
 *   ((float), or keep the string for money) or in SQL (AVG(...)::float8).
 * - An aggregate over zero rows returns null except COUNT, which returns 0;
 *   COALESCE(SUM("view_count"), 0) gives a 0 instead.
 * - groupBy() renders GROUP BY ("a"."id", "a"."name"); the parentheses are
 *   valid PostgreSQL and mean the same as without them.
 *
 * ---------------------------------------------------------------------------
 * What to avoid
 * ---------------------------------------------------------------------------
 *
 * - Fetching all rows and counting or summing in PHP. Let the database
 *   aggregate; return only the numbers.
 * - One COUNT query per group (a query inside a foreach over statuses or
 *   authors). One GROUP BY query returns all groups.
 * - Statistics/report service classes for a single dashboard query. A function
 *   returning an array is enough until several reports share real logic.
 *
 * ---------------------------------------------------------------------------
 * Modifying this code
 * ---------------------------------------------------------------------------
 *
 * - Another aggregate: add 'SUM("p"."view_count") AS "total_views"' to select().
 * - Filter rows before grouping: add where() (e.g. ['p.status' => 'published']
 *   — in the LEFT JOIN example, put it into on() to keep authors with 0 posts).
 * - Filter groups after aggregation: having().
 * - Group by a date part: select and group by the same expression, e.g.
 *   'date_trunc(\'month\', "published_at") AS "month"' and ->groupBy('month').
 */
