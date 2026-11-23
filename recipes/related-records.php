<?php

declare(strict_types=1);

/**
 * Recipe: loading related records (one-to-many) without N+1 queries
 *
 * Use for: "posts with their comments", "orders with their lines", "each
 * author with a list of posts", "embed children in an API response".
 *
 * Tiers:
 *   Tier 1 — two queries: the parent rows, then all children with one IN
 *            query, grouped in PHP.
 *   Tier 2 — one query that returns the children as a JSON list per row
 *            (PostgreSQL jsonb_agg in a LATERAL subquery).
 *
 * Related: joining-tables.php (one related row per result row),
 * counting-and-grouping.php (only the number of children).
 */

namespace Recipes;

use F4\DB;
use F4\DB\OnConditionCollection as matching;

// ---------------------------------------------------------------------------
// Tier 1 — Conventional: parents, then children in one IN query
// ---------------------------------------------------------------------------

/**
 * Always exactly two queries, however many posts there are. Both queries stay
 * simple, and the grouping is an ordinary foreach anyone can step through.
 *
 * The early return matters: an empty array in an IN condition throws.
 *
 * @return list<array{id: int, title: string, comments: list<array{id: int, author_name: string, body: string}>}>
 */
function listRecentPostsWithComments(int $limit = 10): array
{
    $posts = DB::select(['id', 'title'])
        ->from('post')
        ->where(['status' => 'published'])
        ->orderBy(['published_at' => 'DESC'], 'id')
        ->limit($limit)
        ->asTable();

    if ($posts === []) {
        return [];
    }

    $comments = DB::select(['id', 'post_id', 'author_name', 'body'])
        ->from('comment')
        ->where(['post_id' => array_column($posts, 'id')])
        ->orderBy('created_at', 'id')
        ->asTable();

    $commentsByPost = [];
    foreach ($comments as $comment) {
        $postId = $comment['post_id'];
        unset($comment['post_id']);
        $commentsByPost[$postId][] = $comment;
    }

    foreach ($posts as &$post) {
        $post['comments'] = $commentsByPost[$post['id']] ?? [];
    }
    unset($post);

    return $posts;
}

// ---------------------------------------------------------------------------
// Tier 2 — Customized: nested JSON built by PostgreSQL in one query
// ---------------------------------------------------------------------------
//
// Requirement that justifies it: the nested structure is the actual output
// (typically a JSON API payload), it has more than one related collection or
// level, and you want it from a single query — or you are already selecting
// whole related rows and need concealing() to strip a sensitive field inside
// them. The PostgreSQL adapter decodes json/jsonb columns into PHP arrays, so
// no manual json_decode() is needed.
//
// Cost: the SQL is denser and PostgreSQL-specific. Prefer Tier 1 when PHP-side
// grouping is not a burden.

/**
 * - leftJoinLateral() runs the subquery once per post; {#::#} embeds a
 *   builder (its parameters are bound in order with the outer query).
 * - on('true') is the standard LATERAL join condition.
 * - to_jsonb("comment".*) turns each comment row into an object with all its
 *   columns; jsonb_agg() collects them into a list, in the given ORDER BY.
 * - COALESCE(..., '[]') turns "no comments" into an empty list instead of null.
 * - to_jsonb("a".*) embeds the whole author row; concealing() removes the
 *   password_hash key inside it from the returned data (the SQL is unchanged).
 *   Paths start with the output column name: $.author.password_hash.
 *
 * @return list<array{id: int, title: string, author: array<string, mixed>, comments: list<array<string, mixed>>}>
 */
function listRecentPostsAsDocuments(int $limit = 10): array
{
    return DB::select(['p.id', 'p.title', 'to_jsonb("a".*) AS "author"', '"c"."comments"'])
        ->from('post p')
        ->join('author a')->on(matching::of('a.id', 'p.author_id'))
        ->leftJoinLateral([
            '({#::#}) AS "c"' => DB::select('COALESCE(jsonb_agg(to_jsonb("comment".*) ORDER BY "comment"."created_at", "comment"."id"), \'[]\') AS "comments"')
                ->from('comment')
                ->where(['"comment"."post_id" = "p"."id"']),
        ])->on('true')
        ->where(['p.status' => 'published'])
        ->orderBy(['p.published_at' => 'DESC'], 'p.id')
        ->limit($limit)
        ->concealing('$.author.password_hash')
        ->asTable();
}

/*
 * ---------------------------------------------------------------------------
 * What to avoid
 * ---------------------------------------------------------------------------
 *
 * - A query per parent inside a loop (N+1): 50 posts → 51 queries.
 * - A plain JOIN of posts and comments followed by de-duplicating the repeated
 *   post columns in PHP. It works, but the IN query in Tier 1 is easier to
 *   read and does not repeat parent data per child.
 * - An ORM-like "with('comments')" helper or relation classes. The pattern is
 *   ten lines; repeat it where needed until a real shared shape emerges.
 * - Tier 2 for a server-rendered page that just loops over comments: the PHP
 *   grouping in Tier 1 is simpler and works with any SQL dialect.
 * - unset()-ing secrets in PHP loops over nested data — use concealing().
 *
 * ---------------------------------------------------------------------------
 * Modifying this code
 * ---------------------------------------------------------------------------
 *
 * - Tier 1, another child collection (tags): add one more IN query and one
 *   more grouping loop, keyed by post_id.
 * - Tier 1, more child columns: add them to the second select(); post_id is
 *   only needed for grouping and is removed in the loop.
 * - Tier 2, only some child fields: replace to_jsonb("comment".*) with
 *   jsonb_build_object('id', "comment"."id", 'body', "comment"."body").
 * - Tier 2, hide another nested field: add a path to concealing(), e.g.
 *   '$.author.email'.
 */
