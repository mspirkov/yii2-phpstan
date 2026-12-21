<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\ApplicationConfigAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\YiiAppAnalyzer;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Resolves a component or `params` read as a property of an application to the type that the application configs of
 * the file give it.
 *
 * @internal
 */
final class ApplicationPropertyExpressionTypeResolverExtension implements ExpressionTypeResolverExtension
{
    private ApplicationConfigAnalyzer $applicationConfigAnalyzer;

    private YiiAppAnalyzer $yiiAppAnalyzer;

    public function __construct(
        ApplicationConfigAnalyzer $applicationConfigAnalyzer,
        YiiAppAnalyzer $yiiAppAnalyzer
    ) {
        $this->applicationConfigAnalyzer = $applicationConfigAnalyzer;
        $this->yiiAppAnalyzer = $yiiAppAnalyzer;
    }

    public function getType(Expr $expr, Scope $scope): ?Type
    {
        // The extensions run before the types the scope keeps, e.g. after an assignment, which are left to it
        if (
            !$expr instanceof PropertyFetch
            || !$expr->name instanceof Identifier
            || $scope->hasExpressionType($expr)->yes()
        ) {
            return null;
        }

        $name = $expr->name->toString();
        $type = $this->applicationConfigAnalyzer->resolveApplicationPropertyType($name, $scope);
        if ($type === null || !$this->yiiAppAnalyzer->isPropertyFetch($expr->var, $scope)) {
            return null;
        }

        return $this->applicationConfigAnalyzer->narrowToDeclaredPropertyType(
            $type,
            TypeCombinator::removeNull($scope->getType($expr->var)),
            $name,
            $scope
        );
    }
}
