<?php

declare(strict_types=1);

/**
 * Recipe: pagination
 *
 * Use for: "show 20 per page", "page 3 of the results", "total number of
 * pages", "load more", "infinite scroll", "API cursor".
 *
 * Tiers:
 *   Tier 1 — numbered pages with LIMIT/OFFSET plus a COUNT(*) for the total.
 *   Tier 2 — keyset ("cursor") pagination, for very deep pages on large tables
 *            or feeds where new rows must not shift the next page.
 *
 * Related: optional-filters.php (the filters usually combined with paging).
 */

namespace Recipes;

use F4\DB;

// ---------------------------------------------------------------------------
// Tier 1 — Conventional: page number, LIMIT/OFFSET and a total
// ---------------------------------------------------------------------------

/**
 * The conditions are an ordinary PHP array, so the page query and the count
 * query can both use it without cloning a builder or repeating the filter.
 *
 * ORDER BY must be fully deterministic, otherwise rows with equal sort values
 * can appear on two pages or on none; id is the final tiebreaker.
 *
 * @return array{posts: list<array{id: int, title: string, published_at: string}>, total: int}
 */
function listPublishedPostsPage(int $page, int $perPage = 20): array
{
    $conditions = ['status' => 'published'];

    $posts = DB::select(['id', 'title', 'published_at'])
        ->from('post')
        ->where($conditions)
        ->orderBy(['published_at' => 'DESC'], 'id')
        ->limit($perPage, (max(1, $page) - 1) * $perPage)
        ->asTable();

    $total = (int) DB::select('COUNT(*)')
        ->from('post')
        ->where($conditions)
        ->asValue();

    return ['posts' => $posts, 'total' => $total];
}

// ---------------------------------------------------------------------------
// Tier 2 — Customized: keyset (cursor) pagination
// ---------------------------------------------------------------------------
//
// Requirement that justifies it: OFFSET makes PostgreSQL read and discard every
// skipped row, which becomes slow for deep pages on large tables, and rows
// inserted while a user scrolls shift OFFSET pages so items repeat or vanish.
// Keyset pagination continues after the last row seen instead. Trade-offs:
// no "jump to page N" and no total, and the cursor must contain every ORDER BY
// key. Do not use it for an ordinary admin list.
//
// Only the WHERE condition and the absence of OFFSET differ from Tier 1.
// An index on (published_at, id) makes each page an index range scan.

/**
 * @param array{published_at: string, id: int}|null $after the last row of the
 *        previous page (null for the first page); send it to the client as an
 *        opaque cursor, e.g. base64-encoded JSON
 * @return list<array{id: int, title: string, published_at: string}>
 */
function listPublishedPostsAfter(?array $after, int $limit = 20): array
{
    $query = DB::select(['id', 'title', 'published_at'])
        ->from('post')
        ->where(['status' => 'published']);

    if ($after !== null) {
        // Row comparison: rows strictly "before" the cursor in DESC order.
        // Compares published_at first and id only when published_at is equal.
        $query->where(['("published_at", "id") < ({#}, {#})' => [$after['published_at'], $after['id']]]);
    }

    return $query
        ->orderBy(['published_at' => 'DESC'], ['id' => 'DESC'])
        ->limit($limit)
        ->asTable();
}

/*
 * ---------------------------------------------------------------------------
 * What to avoid
 * ---------------------------------------------------------------------------
 *
 * - Fetching every row and slicing in PHP (array_slice(asTable(), ...)).
 * - A generic Paginator class or a pagination trait for one or two lists. The
 *   five lines above are the whole mechanism. Extract a helper only once
 *   several lists share identical paging rules and response shape.
 * - (clone $query)->select('COUNT(*)') to derive the count query from the page
 *   query: consecutive select() calls extend the select list, producing
 *   SELECT id, title, ..., COUNT(*). Share the conditions array instead.
 * - A window function (COUNT(*) OVER ()) to get the total in the same query.
 *   It saves one round trip but repeats the total on every row and returns no
 *   total for an empty page. Two queries are clearer.
 * - Choosing Tier 2 because it is "more scalable" for a list that is small or
 *   rarely paged deeply. OFFSET is fine for thousands of rows.
 * - ORDER BY a non-unique column alone (published_at) — always end with id.
 *
 * ---------------------------------------------------------------------------
 * Modifying this code
 * ---------------------------------------------------------------------------
 *
 * - Add a filter: add it to $conditions; both queries pick it up. For filters
 *   that are only sometimes present, build $conditions with if statements
 *   ($conditions['author_id'] = $authorId;) before running the queries.
 * - Page count for the UI: (int) ceil($total / $perPage).
 * - Different page size: change $perPage or let the caller pass it (clamp
 *   request input, e.g. min(100, max(1, $perPage))).
 * - Different order (Tier 1): change orderBy() and keep id last.
 * - Different order (Tier 2): the cursor, the row comparison and orderBy()
 *   must list the same columns in the same order and direction.
 */
