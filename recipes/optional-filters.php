<?php

declare(strict_types=1);

/**
 * Recipe: optional filters (search forms, list filters, API query parameters)
 *
 * Use for: "filter by status if given", "search by title", "build the query
 * depending on request parameters", "let the user sort the list".
 *
 * Tiers:
 *   Tier 1 — add where() calls inside plain if statements.
 *   Tier 2 — the user also chooses the sort order: map the choice through an
 *            allowlist, because ORDER BY is SQL structure, not a bound value.
 *
 * Related: selecting-records.php (fixed conditions), pagination.php (combining
 * filters with pages and a total count).
 */

namespace Recipes;

use F4\DB;
use InvalidArgumentException;

// ---------------------------------------------------------------------------
// Tier 1 — Conventional: one query, conditions added when a filter is present
// ---------------------------------------------------------------------------

/**
 * Every where() call adds its conditions to the same WHERE clause with AND,
 * so each optional filter is an independent if statement. When no filter is
 * given, no WHERE clause is rendered at all.
 *
 * The builder is mutable: $query->where(...) changes $query in place, so there
 * is no need to reassign the result.
 *
 * @return list<array{id: int, title: string, status: string}>
 */
function searchPosts(?string $status = null, ?int $authorId = null, ?string $titleContains = null): array
{
    $query = DB::select(['id', 'title', 'status'])
        ->from('post');

    if ($status !== null) {
        $query->where(['status' => $status]);
    }
    if ($authorId !== null) {
        $query->where(['author_id' => $authorId]);
    }
    if ($titleContains !== null && $titleContains !== '') {
        // ILIKE is PostgreSQL's case-insensitive LIKE. % and _ typed by the user
        // are escaped so they match literally instead of acting as wildcards.
        $query->where(['"title" ILIKE {#}' => '%' . addcslashes($titleContains, '%_\\') . '%']);
    }

    return $query
        ->orderBy(['created_at' => 'DESC'], 'id')
        ->asTable();
}

// ---------------------------------------------------------------------------
// Tier 2 — Customized: user-selected sort order
// ---------------------------------------------------------------------------
//
// Requirement that justifies it: the sort column or direction comes from the
// request (?sort=title). Values are protected by placeholders, but column names
// and ASC/DESC are SQL text, so request input must never reach orderBy()
// directly. A match expression maps each allowed choice to a fixed ORDER BY.
// Filtering stays exactly as in Tier 1.

/**
 * @return list<array{id: int, title: string, view_count: int}>
 */
function listPostsSorted(string $sort = 'newest', ?string $status = null): array
{
    $orderBy = match ($sort) {
        'newest' => ['created_at' => 'DESC'],
        'oldest' => ['created_at' => 'ASC'],
        'title' => ['title' => 'ASC'],
        'popular' => ['view_count' => 'DESC'],
        default => throw new InvalidArgumentException("Unknown sort option: {$sort}"),
    };

    $query = DB::select(['id', 'title', 'view_count'])
        ->from('post');

    if ($status !== null) {
        $query->where(['status' => $status]);
    }

    // id as the final key keeps the order stable when the sort values are equal.
    return $query
        ->orderBy($orderBy, 'id')
        ->asTable();
}

/*
 * ---------------------------------------------------------------------------
 * What to avoid
 * ---------------------------------------------------------------------------
 *
 * - A "filter object", criteria builder or specification classes for a handful
 *   of filters. A few if statements next to the query are easier to read and
 *   change. Consider a dedicated structure only when the same filter set is
 *   shared by several screens or APIs.
 * - Building a conditions array with array_filter() over the input. It drops
 *   legitimate values such as 0 and false and hides which filters exist.
 * - Concatenating SQL strings for optional parts. where() already combines
 *   conditions, and an unused builder method renders nothing.
 * - Passing request input to orderBy(), select(), from() or array keys of
 *   where(). Only values are bound; everything else is SQL. Use Tier 2's match.
 * - Silently ignoring an unknown sort option. Throwing (or responding 400)
 *   makes bugs and probing visible; fall back to a default only if the product
 *   explicitly wants that.
 *
 * ---------------------------------------------------------------------------
 * Modifying this code
 * ---------------------------------------------------------------------------
 *
 * - New optional filter: add a parameter and one more if block.
 * - Filter accepting several values (?status[]=a&status[]=b): pass the array
 *   as the value, ['status' => $statuses]; it renders IN (...). Skip the
 *   filter when the array is empty — an empty IN list throws.
 * - Date range: two ifs with ['"created_at" >= {#}' => $from] and
 *   ['"created_at" < {#}' => $to]. DateTimeInterface values are accepted.
 * - Search across several columns: use F4\DB\AnyConditionCollection::of() with
 *   one ILIKE expression per column inside the same if block.
 * - New sort option: add one arm to the match.
 * - Pages and a total count: see pagination.php.
 */
