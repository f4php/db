<?php

declare(strict_types=1);

/**
 * Recipe: inserting, updating and deleting records
 *
 * Use for: "create a record and get its id", "update fields", "increment a
 * counter", "delete", "did the update find the row?", "insert several rows",
 * "insert or update", "get or create",
 * "ignore duplicates", "handle a unique constraint violation".
 *
 * Tiers:
 *   Tier 1 — insert / update / delete with RETURNING.
 *   Tier 2 — upsert / get-or-create with ON CONFLICT, for writes that may
 *            collide with an existing row (idempotent operations, concurrent
 *            requests).
 *
 * Related: transactions.php (several writes that must succeed together).
 */

namespace Recipes;

use F4\DB;
use F4\DB\Exception\DuplicateRecordException;

// ---------------------------------------------------------------------------
// Tier 1 — Conventional
// ---------------------------------------------------------------------------

/**
 * values() maps column => value; every value is bound. returning('id') with
 * asValue() returns the generated id.
 *
 * A duplicate slug violates the unique constraint and throws
 * DuplicateRecordException. Let the database enforce uniqueness and catch the
 * exception where a friendly message is needed (see createPostOrNull()).
 */
function createPost(int $authorId, string $slug, string $title): int
{
    return (int) DB::insert()
        ->into('post')
        ->values([
            'author_id' => $authorId,
            'slug' => $slug,
            'title' => $title,
        ])
        ->returning('id')
        ->asValue();
}

/**
 * The same insert when a duplicate is an expected outcome (e.g. a form where
 * the user picks the slug). Catching the specific exception avoids a racy
 * "SELECT first, then INSERT" check.
 */
function createPostOrNull(int $authorId, string $slug, string $title): ?int
{
    try {
        return createPost($authorId, $slug, $title);
    } catch (DuplicateRecordException) {
        return null;
    }
}

/**
 * set() accepts column => value pairs (bound) and SQL expressions (numeric
 * key). An UPDATE returns no rows by itself; returning('id') + asValue()
 * reports whether a row matched: null means "not found or not a draft".
 */
function publishPost(int $postId): bool
{
    return DB::update('post')
        ->set([
            'status' => 'published',
            '"published_at" = NOW()',
        ])
        ->where([
            'id' => $postId,
            'status' => 'draft',
        ])
        ->returning('id')
        ->asValue() !== null;
}

/**
 * Increment in SQL, not read-modify-write in PHP: concurrent requests cannot
 * overwrite each other's increments.
 */
function recordPostView(int $postId): void
{
    DB::update('post')
        ->set(['"view_count" = "view_count" + 1'])
        ->where(['id' => $postId])
        ->commit();
}

function deletePost(int $postId): bool
{
    return DB::delete()
        ->from('post')
        ->where(['id' => $postId])
        ->returning('id')
        ->asValue() !== null;
}

// ---------------------------------------------------------------------------
// Tier 2 — Customized: upsert with ON CONFLICT
// ---------------------------------------------------------------------------
//
// Requirement that justifies it: the row may already exist and that is a
// normal outcome — repeated or concurrent requests, imports, "save" semantics.
// A SELECT followed by INSERT or UPDATE is a race between requests; ON CONFLICT
// makes the decision atomically in one statement. onConflict() names the
// columns of the unique constraint or primary key that defines "the same row".
//
// Note: PostgreSQL consumes an identity/sequence value for every attempted
// insert, including conflicts and failed inserts, so ids have gaps. Never
// rely on ids being consecutive.

/**
 * Idempotent insert: tagging a post twice is not an error. Returns whether a
 * new row was inserted (RETURNING yields no row when the conflict is skipped).
 */
function tagPost(int $postId, string $tag): bool
{
    return DB::insert()
        ->into('post_tag')
        ->values(['post_id' => $postId, 'tag' => $tag])
        ->onConflict('post_id', 'tag')
        ->doNothing()
        ->returning('post_id')
        ->asValue() !== null;
}

/**
 * Several rows in one statement: pass a list of rows to values(); every row
 * has the same columns. ON CONFLICT applies to each row, so tags the post
 * already has are skipped. An empty list would be an error, hence the guard.
 *
 * @param list<string> $tags
 */
function tagPostMany(int $postId, array $tags): void
{
    if ($tags === []) {
        return;
    }

    $rows = [];
    foreach ($tags as $tag) {
        $rows[] = ['post_id' => $postId, 'tag' => $tag];
    }

    DB::insert()
        ->into('post_tag')
        ->values($rows)
        ->onConflict('post_id', 'tag')
        ->doNothing()
        ->commit();
}

/**
 * Insert or update by a natural key. The doUpdateSet() values are bound
 * again; PostgreSQL's "excluded" row ('"name" = "excluded"."name"') is the
 * alternative when the inserted values should be reused verbatim.
 */
function saveAuthorByEmail(string $email, string $name, string $passwordHash): int
{
    return (int) DB::insert()
        ->into('author')
        ->values([
            'email' => $email,
            'name' => $name,
            'password_hash' => $passwordHash,
        ])
        ->onConflict('email')
        ->doUpdateSet(['name' => $name])
        ->returning('id')
        ->asValue();
}

/**
 * Get or create by a natural key (PostgreSQL 19+): returns the id of the
 * author with this email, inserting the author first if there is none. On a
 * conflict doSelect() leaves the existing row unchanged and RETURNING yields
 * it, so $name and $passwordHash are only used for a new author. RETURNING is
 * required with DO SELECT.
 */
function authorIdByEmail(string $email, string $name, string $passwordHash): int
{
    return (int) DB::insert()
        ->into('author')
        ->values([
            'email' => $email,
            'name' => $name,
            'password_hash' => $passwordHash,
        ])
        ->onConflict('email')
        ->doSelect()
        ->returning('id')
        ->asValue();
}

/*
 * ---------------------------------------------------------------------------
 * What to avoid
 * ---------------------------------------------------------------------------
 *
 * - SELECT-before-INSERT to check uniqueness or existence. It races under
 *   concurrency and costs a round trip; rely on the constraint (Tier 1 catch)
 *   or ON CONFLICT (Tier 2).
 * - doUpdateSet() with a no-op assignment ('"email" = "excluded"."email"')
 *   only to get the existing row back from RETURNING. On PostgreSQL 19+ use
 *   doSelect(); it does not write or fire update triggers.
 * - SELECT-before-UPDATE to find out whether the row exists. Use RETURNING.
 * - Reading a value, changing it in PHP and writing it back (counters,
 *   balances). Express the change in SQL in set().
 * - A generic save(array $data) / ActiveRecord-style helper that decides
 *   between INSERT and UPDATE. Explicit functions per operation make each
 *   write's columns and conditions visible.
 * - Passing request arrays straight into values() or set(). The keys become
 *   column names (SQL); pick the allowed fields explicitly.
 * - new Fragment('NOW()') in values() when a column DEFAULT already sets it
 *   (created_at here). Only write what the database does not default.
 * - Inserting many rows with one statement per row in a loop. Pass a list of
 *   rows to values() (see tagPostMany()). For very large imports (tens of
 *   thousands of rows) use PostgreSQL COPY instead of one huge statement.
 *
 * ---------------------------------------------------------------------------
 * Modifying this code
 * ---------------------------------------------------------------------------
 *
 * - Another column on insert: add it to values().
 * - Several rows at once: values([['author_id' => 1, ...], ['author_id' => 2, ...]]).
 * - A value from another table: pass a builder,
 *   'author_id' => DB::select('id')->from('author')->where(['email' => $email]).
 * - An SQL expression as an inserted value: 'published_at' => new F4\DB\Fragment('NOW()').
 * - Update another field: add 'title' => $title to set().
 * - Return the updated row instead of a bool: ->returning('id', 'status',
 *   'published_at')->asRow(), or ->returning() for all columns.
 * - Soft delete: replace delete() with update('post')->set(['status' => 'archived']).
 * - Get-or-create that then modifies the existing row in the same transaction:
 *   doSelectForUpdate() instead of doSelect() locks it (doSelectForShare(),
 *   doSelectForNoKeyUpdate() and doSelectForKeyShare() for weaker locks).
 */
