<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Name;
use PhpParser\Node\VarLikeIdentifier;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;
use yii\base\Application;
use yii\BaseYii;

/**
 * Detects the application object, like `Yii::$app`, in expressions.
 *
 * @internal
 */
final class YiiAppAnalyzer
{
    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(ExpressionTypeAnalyzer $expressionTypeAnalyzer)
    {
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    /**
     * Checks whether the expression is the application, like `Yii::$app` in `Yii::$app->db`.
     */
    public function isPropertyFetch(Expr $expr, Scope $scope): bool
    {
        // Yii declares `Yii::$app` as nullable
        $type = TypeCombinator::removeNull($scope->getType($expr));

        return (new ObjectType(Application::class))->isSuperTypeOf($type)->yes();
    }

    /**
     * Returns the class in `Yii::$app`, which is `Yii` or another subclass of `yii\BaseYii`, or `null` when the expression
     * isn't such a fetch. Code read from a declaration has no scope, so its class name is taken as written.
     */
    public function findYiiClassName(Expr $expr, ?Scope $scope = null): ?string
    {
        if (!$expr instanceof StaticPropertyFetch || !$expr->class instanceof Name) {
            return null;
        }

        if (!$expr->name instanceof VarLikeIdentifier || $expr->name->toString() !== 'app') {
            return null;
        }

        $className = $scope === null ? $expr->class->toString() : $scope->resolveName($expr->class);

        return $this->expressionTypeAnalyzer->isClassNameOf($className, BaseYii::class) ? $className : null;
    }
}
