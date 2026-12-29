<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\InitializerExprContext;
use PHPStan\Type\ObjectType;
use yii\BaseYii;
use yii\db\ActiveQuery;

/**
 * Resolves the expressions that create an `ActiveQuery` of the user's class without setting up its rows.
 *
 * @internal
 */
final class QueryCreationResolver
{
    private const HOOK_SET = 'set';
    private const METHOD_CREATE_OBJECT = 'createobject';

    /** @var list<string> the methods in which a query class may set up every query it creates */
    private const INITIALIZATION_METHODS = ['__construct', 'init'];

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    public function __construct(
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver
    ) {
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
    }

    /**
     * Returns the class of the query that `new PostQuery(static::class)` or
     * `Yii::createObject(PostQuery::class, [static::class])` creates, or `null` for any other expression, also when the
     * config or the query class itself may set up the query.
     *
     * @param ClassReflection $declaringClass the class with the expression
     */
    public function resolve(Expr $expr, ClassReflection $declaringClass): ?ClassReflection
    {
        $creation = $this->resolveCreation($expr, $declaringClass);
        $queryClass = $creation === null ? null : (new ObjectType($creation['className']))->getClassReflection();
        if ($creation === null || $queryClass === null) {
            return null;
        }

        $config = $creation['config'];
        if ($config !== null && !$this->isPlainConfig($config, $queryClass, $declaringClass)) {
            return null;
        }

        $hasYiiInitialization = $this->expressionTypeAnalyzer->hasMethodsOf(
            $queryClass,
            ActiveQuery::class,
            self::INITIALIZATION_METHODS
        );

        return $hasYiiInitialization ? $queryClass : null;
    }

    /**
     * Whether the config surely sets only the properties that the query class itself adds to `ActiveQuery`.
     */
    private function isPlainConfig(Expr $config, ClassReflection $queryClass, ClassReflection $declaringClass): bool
    {
        if (!$config instanceof Array_) {
            return false;
        }

        $context = InitializerExprContext::fromClassReflection($declaringClass);
        foreach ($config->items as $item) {
            if ($item->unpack || $item->key === null) {
                return false;
            }

            $name = $this->expressionValueResolver->getSingleInitializerStringValue($item->key, $context);
            if ($name === null || !$this->isOwnProperty($name, $queryClass)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether Yii sets the property of the query directly and `ActiveQuery` has none of that name. The query class may
     * declare a property like `$select` again, which Yii still reads.
     */
    private function isOwnProperty(string $name, ClassReflection $queryClass): bool
    {
        $yiiClass = $queryClass->getAncestorWithClassName(ActiveQuery::class);
        if ($yiiClass === null || $yiiClass->hasNativeProperty($name) || !$queryClass->hasNativeProperty($name)) {
            return false;
        }

        $property = $queryClass->getNativeProperty($name);

        // The hook may change the query as a setter does
        return $property->isPublic() && !$property->isStatic() && !$property->hasHook(self::HOOK_SET);
    }

    /**
     * Returns the class and the config of the created query, or `null` when the expression doesn't create one or has
     * unpacked arguments, which may include a config.
     *
     * @return array{className: string, config: Expr|null}|null
     */
    private function resolveCreation(Expr $expr, ClassReflection $declaringClass): ?array
    {
        if ($expr instanceof New_ && $expr->class instanceof Name) {
            $args = [];
            foreach ($expr->args as $arg) {
                $args[] = $arg instanceof Arg && !$arg->unpack ? ['name' => $arg->name, 'value' => $arg->value] : null;
            }

            $params = $this->resolveConstructorParams($args);

            return $params === null
                ? null
                : ['className' => $expr->class->toString(), 'config' => $params['config']];
        }

        if (!$expr instanceof StaticCall || !$expr->class instanceof Name || !$expr->name instanceof Identifier) {
            return null;
        }

        $isYii = $this->expressionTypeAnalyzer->isClassNameOf($expr->class->toString(), BaseYii::class);
        if (!$isYii || $expr->name->toLowerString() !== self::METHOD_CREATE_OBJECT) {
            return null;
        }

        $classArg = $expr->args[0] ?? null;
        $paramsArg = $expr->args[1] ?? null;
        if (!$classArg instanceof Arg || !$paramsArg instanceof Arg || $paramsArg->unpack) {
            return null;
        }

        if (!$paramsArg->value instanceof Array_) {
            return null;
        }

        $args = [];
        foreach ($paramsArg->value->items as $item) {
            $args[] = $item->unpack ? null : ['name' => $item->key, 'value' => $item->value];
        }

        $params = $this->resolveConstructorParams($args);
        $className = $this->expressionValueResolver->getSingleInitializerStringValue(
            $classArg->value,
            InitializerExprContext::fromClassReflection($declaringClass)
        );

        return $params === null || $className === null
            ? null
            : ['className' => $className, 'config' => $params['config']];
    }

    /**
     * Returns the config among the parameters for the constructor of a query, the model and the config, or `null` when
     * they are any others.
     *
     * @param list<array{name: Node|null, value: Expr}|null> $args `null` for unpacked ones
     *
     * @return array{config: Expr|null}|null
     */
    private function resolveConstructorParams(array $args): ?array
    {
        if ($args === [] || count($args) > 2 || in_array(null, $args, true)) {
            return null;
        }

        if (!isset($args[1])) {
            return ['config' => null];
        }

        // The names may put the config before the model
        return $args[0]['name'] === null && $args[1]['name'] === null ? ['config' => $args[1]['value']] : null;
    }
}
