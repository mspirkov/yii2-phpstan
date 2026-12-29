<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\MagicConst\Dir;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\InitializerExprContext;
use PHPStan\Reflection\InitializerExprTypeResolver;
use PHPStan\Type\Constant\ConstantStringType;

/**
 * Resolves expressions to the constant values they have, in a scope or as initializer expressions like property
 * defaults.
 *
 * @internal
 */
final class ExpressionValueResolver
{
    private InitializerExprTypeResolver $initializerExprTypeResolver;

    public function __construct(InitializerExprTypeResolver $initializerExprTypeResolver)
    {
        $this->initializerExprTypeResolver = $initializerExprTypeResolver;
    }

    public function getConstantBoolean(Expr $expr, Scope $scope): ?bool
    {
        $type = $scope->getType($expr);

        if ($type->isTrue()->yes()) {
            return true;
        }

        if ($type->isFalse()->yes()) {
            return false;
        }

        return null;
    }

    public function getSingleIntValue(Expr $expr, Scope $scope): ?int
    {
        $values = $scope->getType($expr)->getConstantScalarValues();
        if (count($values) !== 1 || !is_int($values[0])) {
            return null;
        }

        return $values[0];
    }

    public function getSingleStringValue(Expr $expr, Scope $scope): ?string
    {
        if ($expr instanceof String_) {
            return $expr->value;
        }

        $constantStrings = $scope->getType($expr)->getConstantStrings();
        if (count($constantStrings) !== 1) {
            return null;
        }

        return $constantStrings[0]->getValue();
    }

    /**
     * Returns the string that an initializer expression, e.g. a property default, has in the context, or `null` when
     * it may be another value.
     */
    public function getSingleInitializerStringValue(Expr $expr, InitializerExprContext $context): ?string
    {
        // PHPStan types `__DIR__` as a constant string only with `usePathConstantsAsConstantString`, so it's resolved
        // here, also in a concatenation
        if ($expr instanceof Dir) {
            $file = $context->getFile();

            return $file === null ? null : dirname($file);
        }

        if ($expr instanceof Concat) {
            $left = $this->getSingleInitializerStringValue($expr->left, $context);
            $right = $this->getSingleInitializerStringValue($expr->right, $context);

            return $left === null || $right === null ? null : $left . $right;
        }

        $constantStrings = $this->initializerExprTypeResolver->getType($expr, $context)->getConstantStrings();
        if (count($constantStrings) !== 1) {
            return null;
        }

        return $constantStrings[0]->getValue();
    }

    /**
     * Returns each constant string the expression may be, or none when it may also be another value.
     *
     * @return list<string>
     */
    public function getStringValues(Expr $expr, Scope $scope): array
    {
        return array_map(
            static fn(ConstantStringType $type): string => $type->getValue(),
            $scope->getType($expr)->getConstantStrings()
        );
    }

    /**
     * Returns the value that the array literal has by the string key, or `null` when the key isn't found or the
     * expression isn't an array literal.
     */
    public function findArrayItemValue(Expr $arrayExpr, string $key, Scope $scope): ?Expr
    {
        $value = null;
        foreach ($arrayExpr instanceof Array_ ? $arrayExpr->items : [] as $item) {
            if ($item->key === null) {
                continue;
            }

            // As in PHP, a repeated key keeps the last item
            if ($this->getSingleStringValue($item->key, $scope) === $key) {
                $value = $item->value;
            }
        }

        return $value;
    }

    /**
     * Returns whether the function called has the name, which is given in lowercase.
     */
    public function isFunctionCallNamed(FuncCall $funcCall, string $name): bool
    {
        return $funcCall->name instanceof Name && strtolower($funcCall->name->toString()) === $name;
    }

    /**
     * Returns whether the expression is the `null` constant itself, not just an expression of the type `null`.
     */
    public function isNullExpression(Expr $expr): bool
    {
        return $this->isConstantNamed($expr, 'null');
    }

    /**
     * Returns whether the expression is the `false` constant itself, not just an expression of the type `false`.
     */
    public function isFalseExpression(Expr $expr): bool
    {
        return $this->isConstantNamed($expr, 'false');
    }

    /**
     * Returns whether the expression is the `$this` variable itself, not just an expression of its type.
     */
    public function isThisExpression(Expr $expr): bool
    {
        return $this->isVariableNamed($expr, 'this');
    }

    /**
     * Returns whether the node, e.g. the class of a static call, is the `parent` keyword.
     */
    public function isParentKeyword(Node $node): bool
    {
        return $node instanceof Name && $node->toLowerString() === 'parent';
    }

    public function isVariableNamed(Expr $expr, string $name): bool
    {
        return $expr instanceof Variable && $expr->name === $name;
    }

    private function isConstantNamed(Expr $expr, string $name): bool
    {
        return $expr instanceof ConstFetch && strtolower($expr->name->toString()) === $name;
    }
}
