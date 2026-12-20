<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use yii\base\Application;

/**
 * Detects the application object, like `Yii::$app`, in expressions.
 *
 * @internal
 */
final class YiiAppAnalyzer
{
    /**
     * Checks whether the expression is the application, like `Yii::$app` in `Yii::$app->db`.
     */
    public function isPropertyFetch(Expr $expr, Scope $scope): bool
    {
        // Yii declares `Yii::$app` as nullable
        $type = TypeCombinator::removeNull($scope->getType($expr));

        return (new ObjectType(Application::class))->isSuperTypeOf($type)->yes();
    }
}
