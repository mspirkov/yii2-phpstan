<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\ArrayHelperAnalyzer;
use MSpirkov\Yii2\PHPStan\Resolvers\ArrayHelperValueResolver;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\NullType;
use PHPStan\Type\Type;
use yii\helpers\BaseArrayHelper;

/**
 * Resolves `BaseArrayHelper::getValue()` to the type of the value it finds.
 *
 * @internal
 */
final class ArrayHelperGetValueDynamicReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
{
    /**
     * The methods of `BaseArrayHelper` whose lookup rules are followed, so a subclass mustn't override them.
     */
    private const LOOKUP_METHODS = [
        ArrayHelperAnalyzer::METHOD_GET_VALUE,
        ArrayHelperAnalyzer::METHOD_KEY_EXISTS,
    ];

    private ArrayHelperAnalyzer $arrayHelperAnalyzer;

    private ArrayHelperValueResolver $arrayHelperValueResolver;

    public function __construct(
        ArrayHelperAnalyzer $arrayHelperAnalyzer,
        ArrayHelperValueResolver $arrayHelperValueResolver
    ) {
        $this->arrayHelperAnalyzer = $arrayHelperAnalyzer;
        $this->arrayHelperValueResolver = $arrayHelperValueResolver;
    }

    public function getClass(): string
    {
        return BaseArrayHelper::class;
    }

    public function isStaticMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === ArrayHelperAnalyzer::METHOD_GET_VALUE;
    }

    public function getTypeFromStaticMethodCall(
        MethodReflection $methodReflection,
        StaticCall $methodCall,
        Scope $scope
    ): ?Type {
        if (!$this->arrayHelperAnalyzer->hasPlainArguments($methodCall)) {
            return null;
        }

        if (!$this->arrayHelperAnalyzer->hasBaseMethods($methodCall, $scope, self::LOOKUP_METHODS)) {
            return null;
        }

        $args = $methodCall->getArgs();

        return $this->arrayHelperValueResolver->resolve(
            $scope->getType($args[0]->value),
            $scope->getType($args[1]->value),
            isset($args[2]) ? $scope->getType($args[2]->value) : new NullType(),
            $scope,
            $args[0]->value
        );
    }
}
