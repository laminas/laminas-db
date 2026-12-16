<?php

namespace LaminasTest\Db\TestAsset;

class ArrayColumnValues
{
    /** @psalm-return array<string, array{0: array}> */
    public static function provide(): array
    {
        return [
            'column reference with fromTable'    => [
                ['isIdentifier' => true, 'column' => 'x', 'fromTable' => "'admin' -- "],
            ],
            'column reference without fromTable' => [['isIdentifier' => true, 'column' => 'x']],
            'list of values'                     => [['a', 'b']],
            'empty array'                        => [[]],
        ];
    }
}
