<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use ArrayAccess;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\TrinaryLogic;
use PHPStan\Type\Accessory\HasOffsetType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\Constant\ConstantArrayType;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;
use yii\helpers\BaseArrayHelper;

/**
 * Checks the calls of the `BaseArrayHelper` methods whose lookup rules the type extensions follow, separates the arrays
 * those methods look keys up in from the other values, tells what keys the arrays have, and resolves the keys that
 * `keyExists()` looks up.
 *
 * @internal
 */
final class ArrayHelperAnalyzer
{
    public const METHOD_GET_COLUMN = 'getColumn';
    public const METHOD_GET_VALUE = 'getValue';
    public const METHOD_INDEX = 'index';
    public const METHOD_IS_ASSOCIATIVE = 'isAssociative';
    public const METHOD_IS_INDEXED = 'isIndexed';
    public const METHOD_KEY_EXISTS = 'keyExists';
    public const METHOD_MAP = 'map';
    public const METHOD_MERGE = 'merge';

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    public function __construct(ExpressionTypeAnalyzer $expressionTypeAnalyzer)
    {
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
    }

    /**
     * Whether the call passes as many arguments as the method takes, without unpacking them. `getValue()`,
     * `getColumn()`, `index()` and `keyExists()` take two or three.
     */
    public function hasPlainArguments(StaticCall $methodCall, int $minCount = 2, int $maxCount = 3): bool
    {
        $args = $methodCall->getArgs();
        $count = count($args);
        if ($count < $minCount || $count > $maxCount) {
            return false;
        }

        foreach ($args as $arg) {
            if ($arg->unpack) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether every class whose methods the call calls is a subclass of `BaseArrayHelper` that keeps the methods, e.g.
     * the ones that `getValue()` calls through `static::`.
     *
     * @param list<string> $methodNames
     */
    public function hasBaseMethods(StaticCall $methodCall, Scope $scope, array $methodNames): bool
    {
        $classReflections = $this->findCalledClasses($methodCall, $scope);
        if ($classReflections === null) {
            return false;
        }

        foreach ($classReflections as $classReflection) {
            // A class in a union of class-strings may have the methods only through `@method` or `__callStatic()`
            $hasMethods = $this->expressionTypeAnalyzer->hasMethodsOf(
                $classReflection,
                BaseArrayHelper::class,
                $methodNames
            );

            if (!$hasMethods) {
                return false;
            }
        }

        return $classReflections !== [];
    }

    /**
     * Whether the call is `merge()` of `BaseArrayHelper` or of a subclass that keeps it: it merges nested arrays through
     * `static::merge()`, so an override changes the result. The parser must have resolved the names of the code.
     *
     * @phpstan-assert-if-true StaticCall $expr
     */
    public function isMergeCall(Expr $expr): bool
    {
        if (!$expr instanceof StaticCall || !$expr->class instanceof Name || !$expr->name instanceof Identifier) {
            return false;
        }

        if ($expr->name->toLowerString() !== strtolower(self::METHOD_MERGE)) {
            return false;
        }

        $classReflection = (new ObjectType($expr->class->toString()))->getClassReflection();
        if ($classReflection === null) {
            return false;
        }

        return $this->expressionTypeAnalyzer->hasMethodsOf(
            $classReflection,
            BaseArrayHelper::class,
            [self::METHOD_MERGE]
        );
    }

    /**
     * The offsets that a call of `BaseArrayHelper::keyExists()` looks up in its case-sensitive mode, one for each value
     * of an integer or string key. Returns `null` for other calls and keys.
     *
     * @return non-empty-list<ConstantIntegerType|ConstantStringType>|null
     */
    public function findKeyExistsOffsetTypes(StaticCall $methodCall, Scope $scope): ?array
    {
        if (!$this->hasPlainArguments($methodCall)) {
            return null;
        }

        if (!$this->hasBaseMethods($methodCall, $scope, [self::METHOD_KEY_EXISTS])) {
            return null;
        }

        // The case-insensitive mode compares the key with every key of the array through `strcasecmp()`, so the key it
        // finds may differ in case from the one passed: the array can't be narrowed to the passed key, and the array
        // that lacks it may still make the call return `true`. An array that has the passed key itself does make it
        // `true`, but that alone isn't worth a separate lookup. The mode also throws on `ArrayAccess`, and other values
        // that aren't arrays fail in `array_keys()`: with a `TypeError` on PHP 8, and with a warning and `false` on
        // PHP 7.4.
        $args = $methodCall->getArgs();
        if (isset($args[2]) && !$scope->getType($args[2]->value)->isTrue()->yes()) {
            return null;
        }

        $offsetTypes = [];
        foreach ($scope->getType($args[0]->value)->getConstantScalarValues() as $key) {
            if (!is_int($key) && !is_string($key)) {
                return null;
            }

            $offsetTypes[] = $this->createOffsetType($key);
        }

        return $offsetTypes === [] ? null : $offsetTypes;
    }

    /**
     * Whether `keyExists()` finds the key in a value of the type. An array has it when its type does, while an
     * `ArrayAccess` object may have any key, and other values have none.
     *
     * @param ConstantIntegerType|ConstantStringType $offsetType
     */
    public function hasKey(Type $type, Type $offsetType): TrinaryLogic
    {
        if ($this->createArrayWithKeyType($offsetType)->isSuperTypeOf($type)->yes()) {
            return TrinaryLogic::createYes();
        }

        return $this->createKeyHolderType($offsetType)->isSuperTypeOf($type)->no()
            ? TrinaryLogic::createNo()
            : TrinaryLogic::createMaybe();
    }

    /**
     * Narrows the type to the values that `keyExists()` may find the key in: the arrays that have it and `ArrayAccess`
     * objects.
     *
     * @param ConstantIntegerType|ConstantStringType $offsetType
     */
    public function narrowToKey(Type $type, Type $offsetType): Type
    {
        return TypeCombinator::intersect($type, $this->createKeyHolderType($offsetType));
    }

    /**
     * Removes the key from the arrays of the type. Other values keep their types, e.g. an `ArrayAccess` object or a
     * string, which has offsets but no keys.
     *
     * @param ConstantIntegerType|ConstantStringType $offsetType
     */
    public function narrowToMissingKey(Type $type, Type $offsetType): Type
    {
        return TypeCombinator::union(
            TypeCombinator::remove($this->keepArrays($type), new HasOffsetType($offsetType)),
            $this->removeArrays($type)
        );
    }

    /**
     * Whether the arrays of the type have an integer key.
     */
    public function hasIntegerKey(Type $arrayType): TrinaryLogic
    {
        return $this->hasKeyMatching($arrayType, static fn(Type $keyType): TrinaryLogic => $keyType->isInteger());
    }

    /**
     * Whether the arrays of the type have a string key.
     */
    public function hasStringKey(Type $arrayType): TrinaryLogic
    {
        return $this->hasKeyMatching($arrayType, static fn(Type $keyType): TrinaryLogic => $keyType->isString());
    }

    /**
     * Resolves a check of an array that returns `false` for a value that isn't an array.
     *
     * @param callable(Type): TrinaryLogic $check gets the arrays of the type
     */
    public function checkArrays(Type $type, callable $check): TrinaryLogic
    {
        if ($type->isArray()->no()) {
            return TrinaryLogic::createNo();
        }

        $result = $check($this->keepArrays($type));

        return $type->isArray()->yes() ? $result : TrinaryLogic::extremeIdentity($result, TrinaryLogic::createNo());
    }

    /**
     * The arrays of the type, without its other values. The arrays stay a single type, so what is known about the keys
     * of all of them, e.g. after `isset()`, isn't lost.
     */
    public function keepArrays(Type $type): Type
    {
        return TypeCombinator::intersect($type, $this->createAnyArrayType());
    }

    /**
     * The values of the type other than arrays.
     */
    public function removeArrays(Type $type): Type
    {
        return TypeCombinator::remove($type, $this->createAnyArrayType());
    }

    /**
     * The members of a union other than arrays.
     *
     * @return list<Type>
     */
    public function getNonArrayMemberTypes(Type $type): array
    {
        $nonArrayType = $this->removeArrays($type);

        return array_values(array_filter(
            TypeUtils::flattenTypes($nonArrayType),
            fn(Type $memberType): bool => !$this->expressionTypeAnalyzer->isNever($memberType)
        ));
    }

    /**
     * The offset of an array that a key looks up.
     *
     * @param int|string $key
     *
     * @return ConstantIntegerType|ConstantStringType
     */
    public function createOffsetType($key): Type
    {
        // An array key like '1' is cast to an integer
        $offset = array_key_first([$key => null]);

        return is_int($offset) ? new ConstantIntegerType($offset) : new ConstantStringType($offset);
    }

    /**
     * @param callable(Type): TrinaryLogic $matchKey
     */
    private function hasKeyMatching(Type $arrayType, callable $matchKey): TrinaryLogic
    {
        if ($arrayType->isIterableAtLeastOnce()->no()) {
            return TrinaryLogic::createNo();
        }

        $matches = $matchKey($arrayType->getIterableKeyType());
        if ($matches->no()) {
            return TrinaryLogic::createNo();
        }

        if ($matches->yes()) {
            return $arrayType->isIterableAtLeastOnce();
        }

        if (!$arrayType->isConstantArray()->yes()) {
            return TrinaryLogic::createMaybe();
        }

        // Keys of both types: every shape needs a required key that matches
        foreach ($arrayType->getConstantArrays() as $shape) {
            if (!$this->hasRequiredKeyMatching($shape, $matchKey)) {
                return TrinaryLogic::createMaybe();
            }
        }

        return TrinaryLogic::createYes();
    }

    /**
     * @param callable(Type): TrinaryLogic $matchKey
     */
    private function hasRequiredKeyMatching(ConstantArrayType $shape, callable $matchKey): bool
    {
        foreach ($shape->getKeyTypes() as $index => $keyType) {
            if (!$shape->isOptionalKey($index) && $matchKey($keyType)->yes()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The type of a value that `keyExists()` may find the key in: an array that has it, or an `ArrayAccess` object,
     * whose `offsetExists()` decides.
     *
     * @param ConstantIntegerType|ConstantStringType $offsetType
     */
    private function createKeyHolderType(Type $offsetType): Type
    {
        return TypeCombinator::union($this->createArrayWithKeyType($offsetType), new ObjectType(ArrayAccess::class));
    }

    /**
     * @param ConstantIntegerType|ConstantStringType $offsetType
     */
    private function createArrayWithKeyType(Type $offsetType): Type
    {
        return TypeCombinator::intersect($this->createAnyArrayType(), new HasOffsetType($offsetType));
    }

    private function createAnyArrayType(): Type
    {
        return new ArrayType(new MixedType(), new MixedType());
    }

    /**
     * The classes whose methods the call calls through late static binding, or `null` when one of them may be any
     * subclass of a class that isn't final. `self`, `parent` and `static` forward the class of the scope.
     *
     * @return list<ClassReflection>|null
     */
    private function findCalledClasses(StaticCall $methodCall, Scope $scope): ?array
    {
        $class = $methodCall->class;
        if (!$class instanceof Name) {
            $classReflections = $scope->getType($class)->getObjectTypeOrClassStringObjectType()->getObjectClassReflections();

            return $this->expressionTypeAnalyzer->areFinal($classReflections) ? $classReflections : null;
        }

        $classReflections = (new ObjectType($scope->resolveName($class)))->getObjectClassReflections();
        if (!$class->isSpecialClassName()) {
            return $classReflections;
        }

        $scopeClassReflection = $scope->getClassReflection();
        if ($scopeClassReflection === null || !$scopeClassReflection->isFinalByKeyword()) {
            return null;
        }

        $classReflections[] = $scopeClassReflection;

        return $classReflections;
    }
}
