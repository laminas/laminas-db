<?php

namespace Laminas\Db\Sql\Ddl\Constraint;

use Laminas\Db\Sql\ExpressionInterface;

interface ConstraintInterface extends ExpressionInterface
{
    /** @return string[] */
    public function getColumns();
}
