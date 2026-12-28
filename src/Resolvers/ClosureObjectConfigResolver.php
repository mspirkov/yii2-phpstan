<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Resolvers;

use Closure;
use MSpirkov\Yii2\PHPStan\Analyzers\ArrayHelperAnalyzer;
use MSpirkov\Yii2\PHPStan\Finders\ClosureNodeFinder;
use PhpParser\ConstExprEvaluationException;
use PhpParser\ConstExprEvaluator;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure as ClosureNode;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PHPStan\Type\ObjectType;
use ReflectionFunction;
use yii\helpers\BaseArrayHelper;

/**
 * Resolves the config of the object that a closure from the application configs creates by `new`, e.g.
 * `static fn(): Connection => new Connection($config)`. The closure is read rather than called, since a factory may
 * have side effects, but the variables it captures have their actual values.
 *
 * @internal
 */
final class ClosureObjectConfigResolver
{
    private const FUNCTION_ARRAY_MERGE = 'array_merge';

    /** @var list<string> the functions without side effects that are called to get their result */
    private const PURE_FUNCTIONS = [
        self::FUNCTION_ARRAY_MERGE,
        'array_merge_recursive',
        'array_replace',
        'array_replace_recursive',
        'getenv',
        'sprintf',
    ];

    /**
     * The position in which `Container::get()` passes the config of the object to the closure of a definition.
     */
    private const CONFIG_PARAMETER_POSITION = 2;

    private ArrayHelperAnalyzer $arrayHelperAnalyzer;

    private ClosureNodeFinder $closureNodeFinder;

    public function __construct(
        ArrayHelperAnalyzer $arrayHelperAnalyzer,
        ClosureNodeFinder $closureNodeFinder
    ) {
        $this->arrayHelperAnalyzer = $arrayHelperAnalyzer;
        $this->closureNodeFinder = $closureNodeFinder;
    }

    /**
     * Returns the config with the class of the object in `class`, or `null` when the closure doesn't only assign
     * variables and return a new object. A value that can't be told is its expression, an `Expr`.
     *
     * @param Closure(mixed ...): mixed $closure
     * @param array<mixed>|null $objectConfig the config that the container passes to the closure of a definition
     *
     * @return array<mixed>|null
     */
    public function resolve(Closure $closure, ?array $objectConfig = null): ?array
    {
        $node = $this->closureNodeFinder->find($closure);
        if ($node === null) {
            return null;
        }

        $variables = (new ReflectionFunction($closure))->getStaticVariables();
        $configParam = $node->params[self::CONFIG_PARAMETER_POSITION] ?? null;
        if ($objectConfig !== null && $configParam !== null && !$configParam->variadic) {
            $variables = $this->assign($configParam->var, $objectConfig, $variables);
        }

        return $this->resolveBody($node, $variables);
    }

    /**
     * @param ArrowFunction|ClosureNode $node
     * @param array<mixed> $variables
     *
     * @return array<mixed>|null
     */
    private function resolveBody(Expr $node, array $variables): ?array
    {
        foreach ($node->getStmts() as $stmt) {
            if ($stmt instanceof Return_) {
                return $stmt->expr instanceof New_ ? $this->resolveNew($stmt->expr, $variables) : null;
            }

            if (!$stmt instanceof Expression || !$stmt->expr instanceof Assign) {
                return null;
            }

            // An assignment to anything else, e.g. an array item, isn't followed
            $assign = $stmt->expr;
            if (!$assign->var instanceof Variable) {
                return null;
            }

            $variables = $this->assign($assign->var, $this->resolveValue($assign->expr, $variables), $variables);
        }

        return null;
    }

    /**
     * @param mixed $value
     * @param array<mixed> $variables
     *
     * @return array<mixed>
     */
    private function assign(Expr $var, $value, array $variables): array
    {
        if ($var instanceof Variable && is_string($var->name)) {
            $variables[$var->name] = $value;
        }

        return $variables;
    }

    /**
     * @param array<mixed> $variables
     *
     * @return array<mixed>|null
     */
    private function resolveNew(New_ $new, array $variables): ?array
    {
        if (!$new->class instanceof Name || $new->class->isSpecialClassName()) {
            return null;
        }

        // The config is the only parameter of the constructor of `BaseObject`
        $args = $new->getArgs();
        if (count($args) > 1) {
            return null;
        }

        $config = $args === [] ? [] : $this->resolveArgument($args[0], $variables);
        if (!is_array($config)) {
            return null;
        }

        $config['class'] = $new->class->toString();

        return $config;
    }

    /**
     * @param array<mixed> $variables
     *
     * @return mixed
     */
    private function resolveArgument(Arg $arg, array $variables)
    {
        return $arg->unpack ? $arg->value : $this->resolveValue($arg->value, $variables);
    }

    /**
     * Returns the value of the expression, or the expression itself when its value can't be told. An array may have such
     * expressions among its values.
     *
     * @param array<mixed> $variables
     *
     * @return mixed
     */
    private function resolveValue(Expr $expr, array $variables)
    {
        if ($expr instanceof Variable) {
            return is_string($expr->name) && array_key_exists($expr->name, $variables)
                ? $variables[$expr->name]
                : $expr;
        }

        if ($expr instanceof Array_) {
            return $this->resolveArray($expr, $variables);
        }

        // Unlike the other functions, it only moves the values, so it takes those that can't be told
        if ($expr instanceof FuncCall && $this->getFunctionName($expr) === self::FUNCTION_ARRAY_MERGE) {
            return $this->resolveArrayMerge($expr, $variables);
        }

        try {
            return $this->evaluate($expr, $variables);
        } catch (ConstExprEvaluationException $e) {
            return $expr;
        }
    }

    /**
     * @param array<mixed> $variables
     *
     * @return array<mixed>|Expr
     */
    private function resolveArray(Array_ $expr, array $variables)
    {
        $array = [];
        foreach ($expr->items as $item) {
            $value = $this->resolveValue($item->value, $variables);
            if ($item->unpack) {
                if (!is_array($value)) {
                    return $expr;
                }

                // Renumbers integer keys, as a spread does
                $array = array_merge($array, $value);

                continue;
            }

            if ($item->key === null) {
                $array[] = $value;

                continue;
            }

            $key = $this->resolveValue($item->key, $variables);
            if (!is_int($key) && !is_string($key)) {
                return $expr;
            }

            $array[$key] = $value;
        }

        return $array;
    }

    /**
     * @param array<mixed> $variables
     *
     * @return array<mixed>|Expr
     */
    private function resolveArrayMerge(FuncCall $call, array $variables)
    {
        $arrays = [];
        foreach ($call->args as $arg) {
            $array = $arg instanceof Arg ? $this->resolveArgument($arg, $variables) : null;
            if (!is_array($array)) {
                return $call;
            }

            $arrays[] = $array;
        }

        return array_merge(...$arrays);
    }

    /**
     * Returns the value of an expression that is known completely, and throws `ConstExprEvaluationException` otherwise.
     *
     * @param array<mixed> $variables
     *
     * @return mixed
     */
    private function evaluate(Expr $expr, array $variables)
    {
        $evaluator = new ConstExprEvaluator(fn(Expr $part) => $this->evaluatePart($part, $variables));

        return $evaluator->evaluateSilently($expr);
    }

    /**
     * Evaluates a part of an expression that `ConstExprEvaluator` doesn't know, and throws like `evaluate()`.
     *
     * @param array<mixed> $variables
     *
     * @return mixed
     */
    private function evaluatePart(Expr $expr, array $variables)
    {
        if ($expr instanceof Variable) {
            $value = $this->resolveValue($expr, $variables);
            if (!$this->hasExpression($value)) {
                return $value;
            }
        }

        if ($expr instanceof ConstFetch && defined($expr->name->toString())) {
            return constant($expr->name->toString());
        }

        if ($expr instanceof ClassConstFetch) {
            return $this->evaluateClassConstant($expr);
        }

        if ($expr instanceof InterpolatedString) {
            return $this->evaluateInterpolatedString($expr, $variables);
        }

        if ($this->arrayHelperAnalyzer->isMergeCall($expr)) {
            $values = $this->evaluateArguments($expr, $variables);
            $arrays = array_filter($values, 'is_array');
            if ($arrays === $values) {
                return BaseArrayHelper::merge(...$arrays);
            }
        }

        $function = $expr instanceof FuncCall ? $this->getFunctionName($expr) : null;
        if ($expr instanceof FuncCall && in_array($function, self::PURE_FUNCTIONS, true)) {
            return $function(...$this->evaluateArguments($expr, $variables));
        }

        throw new ConstExprEvaluationException('The value of the expression is unknown.');
    }

    /**
     * @param array<mixed> $variables
     */
    private function evaluateInterpolatedString(InterpolatedString $expr, array $variables): string
    {
        $string = '';
        foreach ($expr->parts as $part) {
            $value = $part instanceof InterpolatedStringPart ? $part->value : $this->evaluate($part, $variables);
            if (!is_scalar($value)) {
                throw new ConstExprEvaluationException('The value in the string is unknown.');
            }

            $string .= $value;
        }

        return $string;
    }

    /**
     * @param FuncCall|StaticCall $call
     * @param array<mixed> $variables
     *
     * @return list<mixed>
     */
    private function evaluateArguments(CallLike $call, array $variables): array
    {
        $values = [];
        foreach ($call->getRawArgs() as $arg) {
            if (!$arg instanceof Arg || $arg->unpack || $arg->name !== null) {
                throw new ConstExprEvaluationException('The arguments of the call are unknown.');
            }

            $values[] = $this->evaluate($arg->value, $variables);
        }

        return $values;
    }

    /**
     * @return mixed
     */
    private function evaluateClassConstant(ClassConstFetch $expr)
    {
        if ($expr->class instanceof Name && !$expr->class->isSpecialClassName() && $expr->name instanceof Identifier) {
            $className = $expr->class->toString();
            $constantName = $expr->name->toString();
            if ($expr->name->toLowerString() === 'class') {
                return $className;
            }

            // The result cache doesn't know that the result depends on a class of the user. The constants of `PDO` come
            // from the reflection, since PHPStan may run without the extension
            $class = (new ObjectType($className))->getClassReflection();
            if ($class !== null && $class->isBuiltin() && $class->hasConstant($constantName)) {
                $values = $class->getConstant($constantName)->getValueType()->getConstantScalarValues();
                if (count($values) === 1) {
                    return $values[0];
                }
            }
        }

        throw new ConstExprEvaluationException('The value of the class constant is unknown.');
    }

    private function getFunctionName(FuncCall $call): ?string
    {
        return $call->name instanceof Name ? $call->name->toLowerString() : null;
    }

    /**
     * Whether the value is or contains an expression whose value can't be told.
     *
     * @param mixed $value
     */
    private function hasExpression($value): bool
    {
        if (!is_array($value)) {
            return $value instanceof Expr;
        }

        foreach ($value as $item) {
            if ($this->hasExpression($item)) {
                return true;
            }
        }

        return false;
    }
}
