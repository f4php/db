<?php

declare(strict_types=1);

namespace F4\Tests\DB;

use F4\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OnConflictDoSelectTest extends TestCase
{
    public function testDoSelectReturnsExistingRow(): void
    {
        $query = DB::insert()->into('tag')->values(['name' => 'php'])->onConflict('name')->doSelect()->returning('id');

        $this->assertSame(
            'INSERT INTO "tag" ("name") VALUES ($1) ON CONFLICT ("name") DO SELECT RETURNING "id"',
            $query->getPreparedStatement()->query,
        );
        $this->assertSame(['php'], $query->getPreparedStatement()->parameters);
    }

    public static function lockingMethods(): array
    {
        return [
            'update' => ['doSelectForUpdate', 'DO SELECT FOR UPDATE'],
            'no key update' => ['doSelectForNoKeyUpdate', 'DO SELECT FOR NO KEY UPDATE'],
            'share' => ['doSelectForShare', 'DO SELECT FOR SHARE'],
            'key share' => ['doSelectForKeyShare', 'DO SELECT FOR KEY SHARE'],
        ];
    }

    #[DataProvider('lockingMethods')]
    public function testDoSelectWithLocking(string $method, string $sql): void
    {
        $query = DB::insert()->into('tag')->values(['name' => 'php'])->onConflict('name')->{$method}()->returning();

        $this->assertSame(
            'INSERT INTO "tag" ("name") VALUES ($1) ON CONFLICT ("name") ' . $sql . ' RETURNING *',
            $query->getPreparedStatement()->query,
        );
    }

    public function testDoSelectWithConditionAndCompositeTarget(): void
    {
        $query = DB::insert()->into('post_tag pt')
            ->values(['post_id' => 1, 'tag' => 'php'])
            ->onConflict('post_id', 'tag')
            ->doSelectForUpdate()
            ->where(['"pt"."tag" <> "excluded"."tag"', 'pt.post_id' => 2])
            ->returning('post_id', 'tag');

        $this->assertSame(
            'INSERT INTO "post_tag" AS "pt" ("post_id", "tag") VALUES ($1, $2) ON CONFLICT ("post_id", "tag") DO SELECT FOR UPDATE WHERE "pt"."tag" <> "excluded"."tag" AND "pt"."post_id" = $3 RETURNING "post_id", "tag"',
            $query->getPreparedStatement()->query,
        );
        $this->assertSame([1, 'php', 2], $query->getPreparedStatement()->parameters);
    }

    public function testDoSelectIsCallableStatically(): void
    {
        $this->assertSame('DO SELECT', DB::doSelect()->getPreparedStatement()->query);
    }
}
