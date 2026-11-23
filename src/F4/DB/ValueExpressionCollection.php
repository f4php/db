<?php

declare(strict_types=1);

namespace F4\DB;

use InvalidArgumentException;

use function
    is_array,
    is_numeric,
    is_scalar,
    sprintf
;

/**
 * 
 * SelectExpressionCollection is an abstraction of sql expressions allowed inside an "INSERT ... VALUES (...)" part of a statement
 * 
 * @package F4\DB
 * @author Dennis Kreminsky <dennis@kreminsky.com>
 * 
 */
class ValueExpressionCollection extends FragmentCollection
{
    protected const string GLUE = ', ';
    public function __construct(...$arguments)
    {
        $this->addExpression($arguments);
    }
    public function addExpression(mixed $expression): void
    {
        if (is_array($expression)) {
            foreach ($expression as $key => $value) {
                if (is_numeric($key)) {
                    $this->addExpression($value);
                } else {
                    if ($value === null || is_scalar($value)) {
                        $this->append(new Fragment($key, [$value]));
                    } else if (is_array($value)) {
                        throw new InvalidArgumentException("Complex references are not supported");
                    } else if ($value instanceof FragmentInterface) {
                        throw new InvalidArgumentException("Complex references are not supported");
                    } else {
                        throw new InvalidArgumentException("Unsupported expression");
                    }
                }
            }
        } elseif ($expression instanceof QueryBuilderInterface) {
            // A subquery used as a value must be parenthesized: VALUES ($1, (SELECT ...))
            $this->append(new Fragment(sprintf('(%s)', Fragment::SUBQUERY_PARAMETER_PLACEHOLDER), [$expression]));
        } elseif ($expression instanceof FragmentInterface) {
            $this->append($expression);
        } else {
            $this->append(new Fragment(Fragment::SINGLE_PARAMETER_PLACEHOLDER, [$expression]));
        }
    }
}

