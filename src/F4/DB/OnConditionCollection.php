<?php

declare(strict_types=1);

namespace F4\DB;

use F4\DB\{
    ConditionCollection,
    Fragment,
    StaticOfMethodTrait,
    Reference\ColumnReference,
};
use F4\DB\Adapter\AdapterInterface;
use InvalidArgumentException;

use function
    array_is_list,
    array_keys,
    array_map,
    array_values,
    count,
    get_debug_type,
    is_array,
    is_string,
    sprintf
;

/**
 *
 * OnConditionCollection compares columns with columns, typically in a JOIN ... ON clause.
 *
 * Unlike every other condition array in DB, where values are bound as data, both sides
 * here are column references:
 *
 *   use F4\DB\OnConditionCollection as matching;
 *
 *   ->on(matching::of('a.id', 'p.author_id'))                        ON "a"."id" = "p"."author_id"
 *   ->on(matching::of(['a.id' => 'p.author_id', 'a.org' => 'p.org']))  ON ("a"."id" = "p"."author_id" AND "a"."org" = "p"."org")
 *
 * Strings that are not plain column references (optionally table-qualified) are rejected,
 * never treated as SQL or bound values.
 *
 * @package F4\DB
 * @author Dennis Kreminsky <dennis@kreminsky.com>
 *
 */
class OnConditionCollection extends ConditionCollection
{
    use StaticOfMethodTrait;

    public function __construct(...$arguments)
    {
        $pairs = match (true) {
            count($arguments) === 2 && is_string($arguments[0] ?? null) && is_string($arguments[1] ?? null)
                => [[$arguments[0], $arguments[1]]],
            count($arguments) === 1 && is_array($arguments[0] ?? null) && $arguments[0] !== [] && !array_is_list($arguments[0])
                => array_map(null, array_keys($arguments[0]), array_values($arguments[0])),
            default => throw new InvalidArgumentException(
                "OnConditionCollection::of() expects two column names, of('a.id', 'b.a_id'), or an array of column pairs, of(['a.id' => 'b.a_id'])",
            ),
        };
        foreach ($pairs as [$left, $right]) {
            $this->append(new Fragment(
                sprintf('%s = %s', Fragment::SUBQUERY_PARAMETER_PLACEHOLDER, Fragment::SUBQUERY_PARAMETER_PLACEHOLDER),
                [static::column($left), static::column($right)],
            ));
        }
    }

    public function getQuery(?AdapterInterface $adapter = null): string
    {
        // A single equality needs no parentheses; several pairs keep them so the group stays
        // intact when nested, e.g. inside AnyConditionCollection::of().
        return match (count($this->fragments) === 1 && $this->prefix === null) {
            true => $this->fragments[0]->getQuery($adapter),
            default => parent::getQuery($adapter),
        };
    }

    protected static function column(mixed $name): ColumnReference
    {
        if (!is_string($name)) {
            throw new InvalidArgumentException(sprintf('OnConditionCollection expects column names, got %s', get_debug_type($name)));
        }
        return new ColumnReference($name)->getDelimited()
            ?? throw new InvalidArgumentException(sprintf('"%s" is not a column reference', $name));
    }
}
