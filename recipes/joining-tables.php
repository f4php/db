<?php

declare(strict_types=1);

/**
 * Recipe: joining tables
 *
 * Use for: "show posts with the author's name", "include data from the
 * related table", "filter by a column of another table", "posts whose author
 * is active" — one related row per result row (many-to-one).
 *
 * Tiers: Tier 1 only. For one-to-many data (a post with all its comments) see
 * related-records.php; for counts per related row see counting-and-grouping.php.
 */

namespace Recipes;

use F4\DB;
use F4\DB\OnConditionCollection as matching;

// ---------------------------------------------------------------------------
// Tier 1 — Conventional
// ---------------------------------------------------------------------------

/**
 * join() (INNER JOIN) keeps only posts that have a matching author.
 *
 * - Table aliases come from 'post p' / 'author a' and render "post" AS "p".
 * - matching::of('a.id', 'p.author_id') compares two columns and renders
 *   "a"."id" = "p"."author_id". It is needed because in on([...]), as in every
 *   DB array, values are bound data: on(['a.id' => 'p.author_id']) would
 *   compare with the string 'p.author_id'. An SQL string,
 *   on('"a"."id" = "p"."author_id"'), is the equivalent long form.
 * - Columns are listed explicitly and same-named columns are aliased
 *   ('a.name author_name'). Duplicate output names (two "id" columns from
 *   SELECT *) throw DuplicateColumnException instead of overwriting values.
 * - where() keys may be qualified with an alias: 'a.active', 'p.status'.
 *
 * @return list<array{id: int, title: string, author_name: string}>
 */
function listPublishedPostsWithAuthor(): array
{
    return DB::select(['p.id', 'p.title', 'a.name author_name'])
        ->from('post p')
        ->join('author a')->on(matching::of('a.id', 'p.author_id'))
        ->where([
            'p.status' => 'published',
            'a.active' => true,
        ])
        ->orderBy(['p.published_at' => 'DESC'], 'p.id')
        ->asTable();
}

/**
 * leftJoin() keeps every row of the left table even without a match; the
 * joined columns are then null. Use it when missing related rows must still
 * be listed — here, authors who have not published anything yet.
 *
 * Conditions on the left-joined table belong in on(), not where(): a
 * WHERE "p"."status" = ... would drop the authors without posts again.
 * on() accepts the same array forms as where(), and matching::of() can be
 * one of the entries.
 *
 * Each author appears once per matching post (one-to-many rows are repeated).
 * To nest posts under authors instead, see related-records.php.
 *
 * @return list<array{author_id: int, author_name: string, post_title: ?string}>
 */
function listAuthorsWithPublishedPosts(): array
{
    return DB::select(['a.id author_id', 'a.name author_name', 'p.title post_title'])
        ->from('author a')
        ->leftJoin('post p')->on([
            matching::of('p.author_id', 'a.id'),
            'p.status' => 'published',
        ])
        ->orderBy('a.name', 'p.title')
        ->asTable();
}

/*
 * ---------------------------------------------------------------------------
 * What to avoid
 * ---------------------------------------------------------------------------
 *
 * - Running one query per row to fetch the related record (a query inside a
 *   foreach). A join returns everything in one query.
 * - SELECT * across joins. Same-named columns (id, created_at) throw
 *   DuplicateColumnException; list the columns and alias the duplicates.
 *   'p.*' is fine when only one table contributes all its columns.
 * - LEFT JOIN "to be safe". It changes the result: rows without a match are
 *   kept with nulls. Use join() unless missing related rows must be shown.
 * - Moving a condition on the left-joined table into where() when unmatched
 *   rows must be kept — WHERE "p"."status" = ... removes them. Put such conditions
 *   into on() instead.
 *
 * ---------------------------------------------------------------------------
 * Modifying this code
 * ---------------------------------------------------------------------------
 *
 * - Another column from the joined table: add 'a.email author_email' to select().
 * - Another table: chain ->join('other o')->on(matching::of('o.id', 'p.other_id')).
 * - Join on several columns: matching::of(['o.id' => 'p.other_id', 'o.org' => 'p.org']).
 * - Filter by the joined table: add 'a.name' => $name to where().
 * - Optional relation: switch join() to leftJoin() and move conditions on the
 *   joined table from where() into on().
 * - Same column name in both tables: ->join('author a')->using('author_id')
 *   when the joined key has the same name on both sides.
 */
