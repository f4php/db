<?php

declare(strict_types=1);

namespace F4\Tests\Recipes;

use InvalidArgumentException;

require_once RecipeTestCase::RECIPES_DIR . '/selecting-records.php';
require_once RecipeTestCase::RECIPES_DIR . '/optional-filters.php';
require_once RecipeTestCase::RECIPES_DIR . '/pagination.php';
require_once RecipeTestCase::RECIPES_DIR . '/joining-tables.php';
require_once RecipeTestCase::RECIPES_DIR . '/counting-and-grouping.php';
require_once RecipeTestCase::RECIPES_DIR . '/related-records.php';

/**
 * Executes the read-only recipes against the seed data (see seed.sql for ids).
 */
final class QueryRecipesTest extends RecipeTestCase
{
    // selecting-records.php

    public function testFindPublishedPostsByAuthor(): void
    {
        $posts = \Recipes\findPublishedPostsByAuthor(1);

        $this->assertSame([2, 1], \array_column($posts, 'id'));
        $this->assertSame(['id', 'title', 'published_at'], \array_keys($posts[0]));
        $this->assertSame(
            'SELECT "id", "title", "published_at" FROM "post" WHERE "author_id" = $1 AND "status" = $2 ORDER BY "published_at" DESC',
            $this->lastStatement(),
        );
    }

    public function testFindPostBySlug(): void
    {
        $this->assertSame(
            ['id' => 1, 'author_id' => 1, 'title' => 'Hello World', 'status' => 'published'],
            \Recipes\findPostBySlug('hello-world'),
        );
        $this->assertNull(\Recipes\findPostBySlug('missing'));
    }

    public function testCountPublishedPosts(): void
    {
        $this->assertSame(4, \Recipes\countPublishedPosts());
    }

    public function testFindPopularPosts(): void
    {
        $this->assertSame([4, 1], \array_column(\Recipes\findPopularPosts(100), 'id'));
    }

    // optional-filters.php

    public function testSearchPostsWithoutFiltersRendersNoWhereClause(): void
    {
        $this->assertSame([7, 6, 3, 4, 2, 1, 5], \array_column(\Recipes\searchPosts(), 'id'));
        $this->assertSame(
            'SELECT "id", "title", "status" FROM "post" ORDER BY "created_at" DESC, "id"',
            $this->lastStatement(),
        );
    }

    public function testSearchPostsCombinesGivenFilters(): void
    {
        $this->assertSame([7, 3], \array_column(\Recipes\searchPosts(status: 'draft'), 'id'));
        $this->assertSame([6, 4], \array_column(\Recipes\searchPosts(status: 'published', authorId: 2), 'id'));
        $this->assertStringContainsString('WHERE "status" = $1 AND "author_id" = $2', $this->lastStatement());
    }

    public function testSearchPostsTitleIsCaseInsensitiveAndEscapesWildcards(): void
    {
        $this->assertSame([7, 3], \array_column(\Recipes\searchPosts(titleContains: 'DRAFT'), 'id'));
        $this->assertSame([6], \array_column(\Recipes\searchPosts(titleContains: '%'), 'id'));
        $this->assertSame([], \Recipes\searchPosts(titleContains: '_x'));
    }

    public function testListPostsSortedUsesAllowlist(): void
    {
        $this->assertSame([4, 1, 5, 2, 6, 3, 7], \array_column(\Recipes\listPostsSorted('popular'), 'id'));
        $this->assertSame([6, 4, 1, 2], \array_column(\Recipes\listPostsSorted('title', 'published'), 'id'));
    }

    public function testListPostsSortedRejectsUnknownSort(): void
    {
        $this->expectException(InvalidArgumentException::class);
        \Recipes\listPostsSorted('"id"; DROP TABLE post');
    }

    // pagination.php

    public function testListPublishedPostsPage(): void
    {
        $this->assertSame(
            [[6, 2], 4],
            [\array_column(($page = \Recipes\listPublishedPostsPage(1, 2))['posts'], 'id'), $page['total']],
        );
        $this->assertStringEndsWith('LIMIT 2 OFFSET 0', $this->statements[0]);
        $this->assertSame([4, 1], \array_column(\Recipes\listPublishedPostsPage(2, 2)['posts'], 'id'));
        $this->assertSame(['posts' => [], 'total' => 4], \Recipes\listPublishedPostsPage(3, 2));
        $this->assertSame([6, 2], \array_column(\Recipes\listPublishedPostsPage(0, 2)['posts'], 'id'));
    }

    public function testListPublishedPostsAfterCursor(): void
    {
        $first = \Recipes\listPublishedPostsAfter(null, 2);
        $this->assertSame([6, 4], \array_column($first, 'id'));

        $second = \Recipes\listPublishedPostsAfter(\end($first), 2);
        $this->assertSame([2, 1], \array_column($second, 'id'));
        $this->assertStringContainsString('("published_at", "id") < ($2, $3)', $this->lastStatement());

        $this->assertSame([], \Recipes\listPublishedPostsAfter(\end($second), 2));
    }

    // joining-tables.php

    public function testListPublishedPostsWithAuthor(): void
    {
        $this->assertSame(
            [
                ['id' => 6, 'title' => '100% Coverage', 'author_name' => 'Bob'],
                ['id' => 2, 'title' => 'Second Thoughts', 'author_name' => 'Alice'],
                ['id' => 4, 'title' => "Bob's First Post", 'author_name' => 'Bob'],
                ['id' => 1, 'title' => 'Hello World', 'author_name' => 'Alice'],
            ],
            \Recipes\listPublishedPostsWithAuthor(),
        );
    }

    public function testListAuthorsWithPublishedPostsKeepsAuthorsWithoutPosts(): void
    {
        $this->assertSame(
            [
                ['Alice', 'Hello World'],
                ['Alice', 'Second Thoughts'],
                ['Bob', '100% Coverage'],
                ['Bob', "Bob's First Post"],
                ['Carol', null],
                ['Dave', null],
            ],
            \array_map(
                fn (array $row): array => [$row['author_name'], $row['post_title']],
                \Recipes\listAuthorsWithPublishedPosts(),
            ),
        );
    }

    // counting-and-grouping.php

    public function testCountPostsByStatus(): void
    {
        $counts = \Recipes\countPostsByStatus();
        \ksort($counts);
        $this->assertSame(['archived' => 1, 'draft' => 2, 'published' => 4], $counts);
    }

    public function testListAuthorsWithPostCount(): void
    {
        $this->assertSame(
            [['Bob', 4], ['Alice', 3], ['Carol', 0], ['Dave', 0]],
            \array_map(fn (array $row): array => [$row['name'], $row['post_count']], \Recipes\listAuthorsWithPostCount()),
        );
        $this->assertSame(['Bob', 'Alice'], \array_column(\Recipes\listAuthorsWithPostCount(3), 'name'));
    }

    // related-records.php

    public function testListRecentPostsWithCommentsUsesTwoQueries(): void
    {
        $posts = \Recipes\listRecentPostsWithComments();

        $this->assertCount(2, $this->statements);
        $this->assertStringContainsString('WHERE "post_id" IN ($1,$2,$3,$4)', $this->statements[1]);
        $this->assertSame([6, 2, 4, 1], \array_column($posts, 'id'));
        $this->assertSame([], $posts[0]['comments']);
        $this->assertSame(
            [
                ['id' => 1, 'author_name' => 'Eve', 'body' => 'Great start!'],
                ['id' => 2, 'author_name' => 'Frank', 'body' => 'Welcome.'],
            ],
            $posts[3]['comments'],
        );
    }

    public function testListRecentPostsWithCommentsHandlesNoPosts(): void
    {
        \F4\DB::update('post')->set(['status' => 'draft'])->commit();

        $this->assertSame([], \Recipes\listRecentPostsWithComments());
    }

    public function testListRecentPostsAsDocumentsUsesOneQueryAndConcealsSecrets(): void
    {
        $posts = \Recipes\listRecentPostsAsDocuments();

        $this->assertCount(1, $this->statements);
        $this->assertSame([6, 2, 4, 1], \array_column($posts, 'id'));
        $this->assertSame([], $posts[0]['comments']);
        $this->assertSame(['Eve', 'Frank'], \array_column($posts[3]['comments'], 'author_name'));
        $this->assertSame('Alice', $posts[3]['author']['name']);
        $this->assertArrayNotHasKey('password_hash', $posts[3]['author']);
        // Concealment filters the result only; the SQL still selects the whole row.
        $this->assertStringContainsString('to_jsonb("a".*)', $this->statements[0]);
    }
}
