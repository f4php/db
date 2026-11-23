<?php

declare(strict_types=1);

namespace F4\Tests\DB;

use F4\DB;
use F4\DB\AnyConditionCollection as any;
use F4\DB\OnConditionCollection as matching;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OnConditionCollectionTest extends TestCase
{
    public function testTwoColumnsRenderAnEquality(): void
    {
        $query = DB::select()->from('post p')->join('author a')->on(matching::of('a.id', 'p.author_id'));

        $this->assertSame('SELECT * FROM "post" AS "p" JOIN "author" AS "a" ON "a"."id" = "p"."author_id"', $query->getPreparedStatement()->query);
        $this->assertSame([], $query->getPreparedStatement()->parameters);
    }

    public function testColumnPairsAreAndedInParentheses(): void
    {
        $query = DB::select()->from('post p')->join('author a')->on(matching::of(['a.id' => 'p.author_id', 'a.org' => 'p.org']));

        $this->assertSame(
            'SELECT * FROM "post" AS "p" JOIN "author" AS "a" ON ("a"."id" = "p"."author_id" AND "a"."org" = "p"."org")',
            $query->getPreparedStatement()->query,
        );
    }

    public function testCombinesWithBoundConditions(): void
    {
        $query = DB::select()->from('post p')->join('author a')->on([
            matching::of('a.id', 'p.author_id'),
            'a.active' => true,
            '"a"."score" > {#}' => 5,
        ]);

        $this->assertSame(
            'SELECT * FROM "post" AS "p" JOIN "author" AS "a" ON "a"."id" = "p"."author_id" AND "a"."active" = $1 AND "a"."score" > $2',
            $query->getPreparedStatement()->query,
        );
        $this->assertSame([true, 5], $query->getPreparedStatement()->parameters);
    }

    public function testArrayValuesInOnStayBoundData(): void
    {
        // The existing array semantics are unchanged: a string value is data, not a column.
        $query = DB::select()->from('post p')->join('author a')->on(['a.id' => 'p.author_id']);

        $this->assertSame('SELECT * FROM "post" AS "p" JOIN "author" AS "a" ON "a"."id" = $1', $query->getPreparedStatement()->query);
        $this->assertSame(['p.author_id'], $query->getPreparedStatement()->parameters);
    }

    public function testNestsInsideAnyAndWorksInWhere(): void
    {
        $query = DB::select()->from('post p')->join('author a')
            ->on(any::of([matching::of(['a.id' => 'p.author_id', 'a.org' => 'p.org']), 'a.admin' => true]))
            ->where([matching::of('p.editor_id', 'a.id')]);

        $this->assertSame(
            'SELECT * FROM "post" AS "p" JOIN "author" AS "a" ON (("a"."id" = "p"."author_id" AND "a"."org" = "p"."org") OR "a"."admin" = $1) WHERE "p"."editor_id" = "a"."id"',
            $query->getPreparedStatement()->query,
        );
    }

    public function testQuotesWithTheActiveAdapter(): void
    {
        $query = DB::select()->from('post p')->join('author a')->on(matching::of('a.id', 'p.author_id'))->useAdapter(new BracketMockAdapter());

        $this->assertSame('SELECT * FROM [post] AS [p] JOIN [author] AS [a] ON [a].[id] = [p].[author_id]', $query->getPreparedStatement()->query);
    }

    /** @return array<string, array{list<mixed>}> */
    public static function invalidArguments(): array
    {
        return [
            'no arguments' => [[]],
            'one column' => [['a.id']],
            'three columns' => [['a.id', 'b.id', 'c.id']],
            'empty array' => [[[]]],
            'list instead of pairs' => [[['a.id', 'b.id']]],
            'expression' => [['a.id + 1', 'b.id']],
            'quoted identifier' => [['"a"', 'b']],
            'non-string value' => [[['a.id' => 5]]],
            'null value' => [[['a.id' => null]]],
        ];
    }

    /** @param list<mixed> $arguments */
    #[DataProvider('invalidArguments')]
    public function testRejectsAnythingButColumnReferences(array $arguments): void
    {
        $this->expectException(InvalidArgumentException::class);
        matching::of(...$arguments);
    }
}
