<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Extensions;

use MSpirkov\Yii2\PHPStan\Analyzers\ArrayHelperAnalyzer;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Analyser\SpecifiedTypes;
use PHPStan\Analyser\TypeSpecifier;
use PHPStan\Analyser\TypeSpecifierAwareExtension;
use PHPStan\Analyser\TypeSpecifierContext;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\StaticMethodTypeSpecifyingExtension;
use yii\helpers\BaseArrayHelper;

/**
 * Narrows the value that `BaseArrayHelper::keyExists()` checks, like `array_key_exists()`: an array has the key after a
 * call that returns `true`, and doesn't have it after one that returns `false`.
 *
 * @internal
 */
final class ArrayHelperKeyExistsTypeSpecifyingExtension implements StaticMethodTypeSpecifyingExtension, TypeSpecifierAwareExtension
{
    private ArrayHelperAnalyzer $arrayHelperAnalyzer;

    private TypeSpecifier $typeSpecifier;

    public function __construct(ArrayHelperAnalyzer $arrayHelperAnalyzer)
    {
        $this->arrayHelperAnalyzer = $arrayHelperAnalyzer;
    }

    public function setTypeSpecifier(TypeSpecifier $typeSpecifier): void
    {
        $this->typeSpecifier = $typeSpecifier;
    }

    public function getClass(): string
    {
        return BaseArrayHelper::class;
    }

    public function isStaticMethodSupported(
        MethodReflection $staticMethodReflection,
        StaticCall $node,
        TypeSpecifierContext $context
    ): bool {
        return $staticMethodReflection->getName() === ArrayHelperAnalyzer::METHOD_KEY_EXISTS && !$context->null();
    }

    public function specifyTypes(
        MethodReflection $staticMethodReflection,
        StaticCall $node,
        Scope $scope,
        TypeSpecifierContext $context
    ): SpecifiedTypes {
        // With a union of keys, the call doesn't tell which of them an array has or lacks
        $offsetTypes = $this->arrayHelperAnalyzer->findKeyExistsOffsetTypes($node, $scope);
        if ($offsetTypes === null || count($offsetTypes) !== 1) {
            return new SpecifiedTypes();
        }

        $arrayExpr = $node->getArgs()[1]->value;
        $arrayType = $scope->getType($arrayExpr);
        $type = $context->true()
            ? $this->arrayHelperAnalyzer->narrowToKey($arrayType, $offsetTypes[0])
            : $this->arrayHelperAnalyzer->narrowToMissingKey($arrayType, $offsetTypes[0]);

        // Overwritten rather than intersected with the type before the call, which would keep an optional key that is
        // removed. PHPStan then reads whether the call is always `true` or `false` from its return type rather than
        // from the narrowing, which keeps an `ArrayAccess` object whatever `offsetExists()` returns.
        return $this->typeSpecifier
            ->create($arrayExpr, $type, TypeSpecifierContext::createTruthy(), $scope)
            ->setAlwaysOverwriteTypes();
    }
}
