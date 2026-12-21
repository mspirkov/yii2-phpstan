<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Types\ComponentWithBehaviorsType;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Clone_;
use PHPStan\Analyser\Scope;
use PHPStan\Node\Expr\TypeExpr;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\Type;

/**
 * `Component::__clone()` drops the behaviors, so a clone has only those `behaviors()` declares, attached anew.
 *
 * @internal
 */
final class ComponentCloneExpressionTypeResolverExtension implements ExpressionTypeResolverExtension
{
    public function getType(Expr $expr, Scope $scope): ?Type
    {
        if (!$expr instanceof Clone_) {
            return null;
        }

        $type = $scope->getType($expr->expr);
        $typeWithoutBehaviors = ComponentWithBehaviorsType::removeFrom($type);

        // A type without behaviors is left to PHPStan. This also ends the recursion of the `getType()` call below.
        if ($typeWithoutBehaviors->equals($type)) {
            return null;
        }

        // PHPStan types the clone of a type without behaviors itself, e.g. `static` for `$this`
        return $scope->getType(new Clone_(new TypeExpr($typeWithoutBehaviors)));
    }
}
