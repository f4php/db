<?php

declare(strict_types=1);

namespace F4\Tests\DB;

use F4\DB;
use F4\DB\Adapter\SqliteAdapter;
use F4\DB\Fragment;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

final class InsertValuesTest extends TestCase
{
    public function testListOfRowsInsertsSeveralRows(): void
    {
        $query = DB::insert()->into('t')->values([
            ['a' => 1, 'b' => 'x'],
            ['a' => 2, 'b' => 'y'],
        ]);

        $this->assertSame('INSERT INTO "t" ("a", "b") VALUES ($1, $2), ($3, $4)', $query->getPreparedStatement()->query);
        $this->assertSame([1, 'x', 2, 'y'], $query->getPreparedStatement()->parameters);
    }

    public function testRowsFollowTheColumnOrderOfTheFirstRow(): void
    {
        $query = DB::insert()->into('t')->values([['a' => 1, 'b' => 2], ['b' => 4, 'a' => 3]]);

        $this->assertSame([1, 2, 3, 4], $query->getPreparedStatement()->parameters);
    }

    public function testRowsSupportExpressionsAndTheRestOfTheStatement(): void
    {
        $query = DB::insert()->into('t')
            ->values([
                ['a' => new Fragment('NOW()'), 'b' => ['{#} + 1' => 5]],
                ['a' => null, 'b' => 7],
            ])
            ->onConflict('a')
            ->doNothing()
            ->returning('a');

        $this->assertSame(
            'INSERT INTO "t" ("a", "b") VALUES (NOW(), $1 + 1), ($2, $3) ON CONFLICT ("a") DO NOTHING RETURNING "a"',
            $query->getPreparedStatement()->query,
        );
        $this->assertSame([5, null, 7], $query->getPreparedStatement()->parameters);
    }

    public function testRowsWithDifferentColumnsThrow(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('row 1 has columns (a, c)');
        DB::insert()->into('t')->values([['a' => 1, 'b' => 2], ['a' => 3, 'c' => 4]]);
    }

    public function testRowsWithoutColumnNamesThrow(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DB::insert()->into('t')->values([[1, 2], [3, 4]]);
    }

    public function testRowsAfterASingleRowThrow(): void
    {
        $this->expectException(LogicException::class);
        DB::insert()->into('t')->values(['a' => 1])->values([['a' => 2]]);
    }

    public function testSingleRowAfterRowsThrows(): void
    {
        $this->expectException(LogicException::class);
        DB::insert()->into('t')->values([['a' => 1]])->values(['b' => 2]);
    }

    public function testRepeatedColumnAcrossArgumentsThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Column "a" already has a value');
        DB::insert()->into('t')->values(['a' => 1], ['a' => 2]);
    }

    public function testRepeatedColumnAcrossCallsThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DB::insert()->into('t')->values(['a' => 1, 'b' => 2])->values(['a' => 3]);
    }

    public function testEmptyValuesThrow(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DB::insert()->into('t')->values([]);
    }

    public function testListOfScalarsThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DB::insert()->into('t')->values([1, 2]);
    }

    public function testBuilderValueIsParenthesized(): void
    {
        $query = DB::insert()->into('tag')->values([
            'post_id' => DB::select('id')->from('post')->where(['slug' => 'x']),
            'tag' => 'php',
        ]);

        $this->assertSame(
            'INSERT INTO "tag" ("post_id", "tag") VALUES ((SELECT "id" FROM "post" WHERE "slug" = $1), $2)',
            $query->getPreparedStatement()->query,
        );
        $this->assertSame(['x', 'php'], $query->getPreparedStatement()->parameters);
    }

    #[RequiresPhpExtension('sqlite3')]
    public function testMultiRowInsertExecutes(): void
    {
        $adapter = new SqliteAdapter(':memory:');
        $db = fn (): DB => new DB(adapter: $adapter);
        $db()->raw('CREATE TABLE item (id INTEGER PRIMARY KEY, name TEXT)')->commit();
        $db()->insert()->into('item')->values([['id' => 2, 'name' => 'b'], ['name' => 'a', 'id' => 1]])->commit();
        $db()->insert()->into('item')->values(['id' => 3, 'name' => $db()->select('UPPER("name")')->from('item')->where(['id' => 1])])->commit();

        $this->assertSame(
            [['id' => 1, 'name' => 'a'], ['id' => 2, 'name' => 'b'], ['id' => 3, 'name' => 'A']],
            $db()->select()->from('item')->orderBy('id')->asTable(),
        );
    }
}
