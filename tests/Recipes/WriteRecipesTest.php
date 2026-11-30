<?php

declare(strict_types=1);

namespace F4\Tests\Recipes;

use F4\DB;
use F4\DB\Exception\DuplicateRecordException;

require_once RecipeTestCase::RECIPES_DIR . '/writing-records.php';
require_once RecipeTestCase::RECIPES_DIR . '/transactions.php';

/**
 * Executes the writing and transaction recipes against the seed data.
 */
final class WriteRecipesTest extends RecipeTestCase
{
    // writing-records.php

    public function testCreatePostReturnsNewId(): void
    {
        $this->assertSame(8, \Recipes\createPost(1, 'new-post', 'New Post'));
        $this->assertSame('draft', DB::select('status')->from('post')->where(['id' => 8])->asValue());
    }

    public function testCreatePostWithDuplicateSlugThrows(): void
    {
        $this->expectException(DuplicateRecordException::class);
        \Recipes\createPost(1, 'hello-world', 'Duplicate');
    }

    public function testCreatePostOrNullReturnsNullOnDuplicate(): void
    {
        $this->assertNull(\Recipes\createPostOrNull(1, 'hello-world', 'Duplicate'));
        // The failed insert consumed an identity value: generated ids can have gaps.
        $this->assertSame(9, \Recipes\createPostOrNull(1, 'fresh', 'Fresh'));
    }

    public function testPublishPostReportsWhetherARowChanged(): void
    {
        $this->assertTrue(\Recipes\publishPost(3));
        $this->assertNotNull(DB::select('published_at')->from('post')->where(['id' => 3])->asValue());
        $this->assertFalse(\Recipes\publishPost(3), 'already published');
        $this->assertFalse(\Recipes\publishPost(999), 'missing');
    }

    public function testRecordPostViewIncrementsInSql(): void
    {
        \Recipes\recordPostView(1);
        \Recipes\recordPostView(1);

        $this->assertSame('UPDATE "post" SET "view_count" = "view_count" + 1 WHERE "id" = $1', $this->lastStatement());
        $this->assertSame(122, DB::select('view_count')->from('post')->where(['id' => 1])->asValue());
    }

    public function testDeletePost(): void
    {
        $this->assertTrue(\Recipes\deletePost(1));
        $this->assertFalse(\Recipes\deletePost(1));
        $this->assertSame(0, DB::select('COUNT(*)')->from('comment')->where(['post_id' => 1])->asValue());
    }

    public function testTagPostIsIdempotent(): void
    {
        $this->assertFalse(\Recipes\tagPost(1, 'intro'));
        $this->assertTrue(\Recipes\tagPost(1, 'php'));
        $this->assertFalse(\Recipes\tagPost(1, 'php'));
        $this->assertSame(2, DB::select('COUNT(*)')->from('post_tag')->where(['post_id' => 1])->asValue());
    }

    public function testTagPostManyInsertsAllRowsInOneStatement(): void
    {
        \Recipes\tagPostMany(1, ['intro', 'php', 'sql']);
        \Recipes\tagPostMany(1, []);

        $this->assertCount(1, $this->statements);
        $this->assertSame(
            'INSERT INTO "post_tag" ("post_id", "tag") VALUES ($1, $2), ($3, $4), ($5, $6) ON CONFLICT ("post_id", "tag") DO NOTHING',
            $this->statements[0],
        );
        $this->assertSame(
            ['intro', 'php', 'sql'],
            \array_column(DB::select('tag')->from('post_tag')->where(['post_id' => 1])->orderBy('tag')->asTable(), 'tag'),
        );
    }

    public function testSaveAuthorByEmailInsertsOrUpdates(): void
    {
        $this->assertSame(1, \Recipes\saveAuthorByEmail('alice@example.com', 'Alice B.', 'ignored'));
        $this->assertSame(
            ['name' => 'Alice B.', 'password_hash' => 'hash-alice'],
            DB::select(['name', 'password_hash'])->from('author')->where(['id' => 1])->asRow(),
        );
        // The conflicting insert above consumed identity value 5.
        $this->assertSame(6, \Recipes\saveAuthorByEmail('erin@example.com', 'Erin', 'hash-erin'));
    }

    public function testAuthorIdByEmailReturnsExistingOrNewId(): void
    {
        $this->requirePostgresqlMajor(19);

        $this->assertSame(1, \Recipes\authorIdByEmail('alice@example.com', 'Ignored', 'ignored'));
        $this->assertSame(
            'INSERT INTO "author" ("email", "name", "password_hash") VALUES ($1, $2, $3) ON CONFLICT ("email") DO SELECT RETURNING "id"',
            $this->lastStatement(),
        );
        $this->assertSame(
            ['name' => 'Alice', 'password_hash' => 'hash-alice'],
            DB::select(['name', 'password_hash'])->from('author')->where(['id' => 1])->asRow(),
        );
        // The conflicting insert above consumed identity value 5.
        $this->assertSame(6, \Recipes\authorIdByEmail('erin@example.com', 'Erin', 'hash-erin'));
        $this->assertSame(6, \Recipes\authorIdByEmail('erin@example.com', 'Erin', 'hash-erin'));
    }

    // transactions.php

    public function testArchiveAuthorUpdatesBothTables(): void
    {
        \Recipes\archiveAuthor(2);

        $this->assertFalse(DB::select('active')->from('author')->where(['id' => 2])->asValue());
        $this->assertSame(
            ['archived'],
            \array_values(\array_unique(\array_column(DB::select('status')->from('post')->where(['author_id' => 2])->asTable(), 'status'))),
        );
    }

    public function testCreatePostWithTags(): void
    {
        $postId = \Recipes\createPostWithTags(1, 'tagged', 'Tagged', ['php', 'sql']);

        $this->assertSame(8, $postId);
        $this->assertSame(
            ['php', 'sql'],
            \array_column(DB::select('tag')->from('post_tag')->where(['post_id' => 8])->orderBy('tag')->asTable(), 'tag'),
        );
    }

    public function testCreatePostWithTagsRollsBackOnFailure(): void
    {
        try {
            \Recipes\createPostWithTags(1, 'tagged', 'Tagged', ['php', 'php']);
            $this->fail('Expected the duplicate tag to fail');
        } catch (DuplicateRecordException) {
        }

        $this->assertNull(DB::select('id')->from('post')->where(['slug' => 'tagged'])->asValue());
    }
}
