<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use Closure;
use MSpirkov\Yii2\PHPStan\Finders\ClassNodeFinder;
use MSpirkov\Yii2\PHPStan\Finders\ClosureNodeFinder;
use MSpirkov\Yii2\PHPStan\Trackers\FileDependencyTracker;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure as ClosureNode;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use ReflectionFunction;
use SplObjectStorage;

/**
 * Analyzes the handlers of `on afterOpen` in the configs of DB connections. Most of them only run SQL, e.g. to set the
 * time zone, which leaves the PDO attributes as the config sets them. The handler is read rather than called.
 *
 * @internal
 */
final class DbConnectionHandlerAnalyzer
{
    private const METHOD_SET_ATTRIBUTE = 'setattribute';

    /** @var list<string> the lowercase names of the methods that return a connection or its PDO instance */
    private const CONNECTION_GETTERS = [
        'get',
        'getdb',
        'getmaster',
        'getmasterpdo',
        'getslave',
        'getslavepdo',
    ];

    /** @var list<string> the properties that hold a connection or its PDO instance */
    private const CONNECTION_PROPERTIES = [
        'db',
        'master',
        'masterPdo',
        'pdo',
        'sender',
        'slave',
        'slavePdo',
    ];

    /** @var list<string> the lowercase names of the methods of a connection and PDO that leave the PDO attributes alone */
    private const HARMLESS_METHODS = [
        'begintransaction',
        'commit',
        'createcommand',
        'exec',
        'getattribute',
        'getdrivername',
        'getisactive',
        'getschema',
        'getserverversion',
        'gettableschema',
        'gettransaction',
        'intransaction',
        'prepare',
        'query',
        'quote',
        'quotecolumnname',
        'quotesql',
        'quotetablename',
        'quotevalue',
        'rollback',
        'sqlitecreateaggregate',
        'sqlitecreatecollation',
        'sqlitecreatefunction',
    ];

    /** The property of an event that stops its other handlers */
    private const PROPERTY_HANDLED = 'handled';

    private ClassNodeFinder $classNodeFinder;

    private ClosureNodeFinder $closureNodeFinder;

    private FileDependencyTracker $fileDependencyTracker;

    /** @var SplObjectStorage<Closure(mixed ...): mixed, bool> */
    private SplObjectStorage $closureResults;

    /** @var array<string, bool> by class and method */
    private array $methodResults = [];

    public function __construct(
        ClassNodeFinder $classNodeFinder,
        ClosureNodeFinder $closureNodeFinder,
        FileDependencyTracker $fileDependencyTracker
    ) {
        $this->classNodeFinder = $classNodeFinder;
        $this->closureNodeFinder = $closureNodeFinder;
        $this->fileDependencyTracker = $fileDependencyTracker;
        $this->closureResults = new SplObjectStorage();
    }

    /**
     * Whether the handler may change the PDO attributes of the connection, also when its code can't be found. A call
     * that doesn't get the connection is taken to leave them alone.
     *
     * @param mixed $handler a value from a config, or its expression when the config comes from a closure
     */
    public function canChangePdoAttributes($handler, Scope $scope): bool
    {
        if ($handler instanceof ArrowFunction || $handler instanceof ClosureNode) {
            return $this->canCodeChangePdoAttributes($handler);
        }

        if ($handler instanceof Closure) {
            return $this->canClosureChangePdoAttributes($handler, $scope);
        }

        $callable = is_string($handler) ? explode('::', $handler, 2) : $handler;
        if (!is_array($callable) || !is_string($callable[1] ?? null)) {
            return true;
        }

        $target = $callable[0] ?? null;
        $className = is_object($target) && !$target instanceof Expr ? get_class($target) : $target;

        return !is_string($className) || $this->canMethodChangePdoAttributes($className, $callable[1], $scope);
    }

    /**
     * @param Closure(mixed ...): mixed $closure
     */
    private function canClosureChangePdoAttributes(Closure $closure, Scope $scope): bool
    {
        // The hash of the result cache has the files of the configs, but not a class that a bootstrap file has loaded
        // before them, and its method may return the closure
        $file = (new ReflectionFunction($closure))->getFileName();
        if ($file !== false) {
            $this->fileDependencyTracker->trackFile($file, $scope);
        }

        if (!isset($this->closureResults[$closure])) {
            $node = $this->closureNodeFinder->find($closure);
            $this->closureResults[$closure] = $node === null || $this->canCodeChangePdoAttributes($node);
        }

        return $this->closureResults[$closure];
    }

    private function canMethodChangePdoAttributes(string $className, string $methodName, Scope $scope): bool
    {
        $classReflection = (new ObjectType($className))->getClassReflection();
        if ($classReflection === null || !$classReflection->hasNativeMethod($methodName)) {
            return true;
        }

        $this->fileDependencyTracker->trackMethod($classReflection, $methodName, $scope);

        $key = $classReflection->getName() . '::' . strtolower($methodName);
        if (!isset($this->methodResults[$key])) {
            $declaringClass = $classReflection->getNativeMethod($methodName)->getDeclaringClass();
            $method = $this->classNodeFinder->findMethod($declaringClass, $methodName);
            $this->methodResults[$key] = $method === null || $this->canCodeChangePdoAttributes($method);
        }

        return $this->methodResults[$key];
    }

    /**
     * @param ArrowFunction|ClassMethod|ClosureNode $handler
     */
    private function canCodeChangePdoAttributes(FunctionLike $handler): bool
    {
        // An abstract method has no body
        if ($handler->getStmts() === null) {
            return true;
        }

        $nodes = (new NodeFinder())->find([$handler], static fn(): bool => true);
        $safeVariables = $this->findSafeVariables($handler, $nodes);
        foreach ($nodes as $node) {
            // The included code has all variables
            if ($node instanceof Eval_ || $node instanceof Include_) {
                return true;
            }

            if ($node instanceof CallLike && $this->canCallChangePdoAttributes($node, $safeVariables)) {
                return true;
            }

            $isAssignment = $node instanceof Assign || $node instanceof AssignOp || $node instanceof AssignRef;
            if ($isAssignment && $this->canAssignmentChangePdoAttributes($node->var, $node->expr, $safeVariables)) {
                return true;
            }

            if ($node instanceof AssignRef && $this->isConnectionProperty($node->expr, $safeVariables)) {
                return true;
            }

            if ($node instanceof Foreach_ && $this->canForeachChangePdoAttributes($node, $safeVariables)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the names of the variables that surely don't hold a connection: those of `catch`, those that only get
     * other values, and the parameters of the closures inside the handler, since a call that gets the connection is not
     * harmless anyway. The parameters of the handler itself, the variables it captures and those set in any other way may
     * hold one.
     *
     * @param ArrowFunction|ClassMethod|ClosureNode $handler
     * @param array<Node> $nodes
     *
     * @return array<string, true>
     */
    private function findSafeVariables(FunctionLike $handler, array $nodes): array
    {
        $safeVariables = [];
        $assignments = [];
        foreach ($nodes as $node) {
            if ($node instanceof Catch_ && $node->var !== null && is_string($node->var->name)) {
                $safeVariables[$node->var->name] = true;
            }

            if ($node instanceof Param && $node->var instanceof Variable && is_string($node->var->name)) {
                $safeVariables[$node->var->name] = true;
            }

            $isAssignment = $node instanceof Assign || $node instanceof AssignOp || $node instanceof AssignRef;
            if (!$isAssignment && !$node instanceof Foreach_) {
                continue;
            }

            foreach ($this->getTargets($isAssignment ? $node->var : $node->valueVar) as $target) {
                if ($target instanceof Variable && is_string($target->name)) {
                    $safeVariables[$target->name] = true;
                    $assignments[] = ['name' => $target->name, 'expr' => $node->expr];
                }
            }
        }

        $uses = $handler instanceof ClosureNode ? $handler->uses : [];
        foreach (array_merge($handler->getParams(), $uses) as $input) {
            if ($input->var instanceof Variable && is_string($input->var->name)) {
                unset($safeVariables[$input->var->name]);
            }
        }

        // A variable that turns out to hold a connection may pass it on to those checked before it
        do {
            $count = count($safeVariables);
            foreach ($assignments as $assignment) {
                if ($this->canHoldConnection($assignment['expr'], $safeVariables)) {
                    unset($safeVariables[$assignment['name']]);
                }
            }
        } while (count($safeVariables) < $count);

        return $safeVariables;
    }

    /**
     * Whether the call may change the attributes itself or passes the connection to code that may do it.
     *
     * @param array<string, true> $safeVariables
     */
    private function canCallChangePdoAttributes(CallLike $call, array $safeVariables): bool
    {
        $methodName = $this->getMethodName($call);
        if ($methodName === self::METHOD_SET_ATTRIBUTE) {
            return true;
        }

        $isMethodCall = $call instanceof MethodCall || $call instanceof NullsafeMethodCall;
        if ($isMethodCall && $this->canHoldConnection($call->var, $safeVariables)) {
            return !in_array($methodName, array_merge(self::HARMLESS_METHODS, self::CONNECTION_GETTERS), true);
        }

        // A callable like `[$event->sender->pdo, 'setAttribute']`
        if ($call instanceof FuncCall && $this->canHoldConnection($call->name, $safeVariables)) {
            return true;
        }

        foreach ($call->getRawArgs() as $arg) {
            if ($arg instanceof Arg && $this->canHoldConnection($arg->value, $safeVariables)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the assignment sets a property of the connection, which it opens again with, or stores the connection
     * where other code may find it.
     *
     * @param array<string, true> $safeVariables
     */
    private function canAssignmentChangePdoAttributes(Expr $target, Expr $value, array $safeVariables): bool
    {
        foreach ($this->getTargets($target) as $singleTarget) {
            // The variables themselves are followed
            if ($singleTarget instanceof Variable) {
                continue;
            }

            if ($this->canHoldConnection($value, $safeVariables)) {
                return true;
            }

            if ($this->isConnectionProperty($singleTarget, $safeVariables)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the loop assigns its values like `canAssignmentChangePdoAttributes()`, or iterates over a property of the
     * connection by reference, which lets it change the property.
     *
     * @param array<string, true> $safeVariables
     */
    private function canForeachChangePdoAttributes(Foreach_ $foreach, array $safeVariables): bool
    {
        if ($foreach->byRef && $this->isConnectionProperty($foreach->expr, $safeVariables)) {
            return true;
        }

        return $this->canAssignmentChangePdoAttributes($foreach->valueVar, $foreach->expr, $safeVariables);
    }

    /**
     * Returns what an assignment sets: the target itself, or each of the targets that it destructures the value into.
     *
     * @return list<Expr>
     */
    private function getTargets(Expr $target): array
    {
        if (!$target instanceof List_) {
            return [$target];
        }

        $targets = [];
        foreach ($target->items as $item) {
            // `[, $db]` skips an item
            if ($item !== null) {
                $targets = array_merge($targets, $this->getTargets($item->value));
            }
        }

        return $targets;
    }

    /**
     * Whether the expression is a property of the connection, or an item of one, whose change may affect the attributes.
     *
     * @param array<string, true> $safeVariables
     */
    private function isConnectionProperty(Expr $expr, array $safeVariables): bool
    {
        while ($expr instanceof ArrayDimFetch) {
            $expr = $expr->var;
        }

        if (!$expr instanceof PropertyFetch || !$this->canHoldConnection($expr->var, $safeVariables)) {
            return false;
        }

        return !$expr->name instanceof Identifier || $expr->name->toString() !== self::PROPERTY_HANDLED;
    }

    /**
     * Whether the value of the node may be or contain the connection, its PDO instance or the event with them.
     *
     * @param array<string, true> $safeVariables
     */
    private function canHoldConnection(Node $node, array $safeVariables): bool
    {
        if ($node instanceof Variable) {
            return !is_string($node->name) || !isset($safeVariables[$node->name]);
        }

        if ($node instanceof PropertyFetch || $node instanceof NullsafePropertyFetch) {
            return !$node->name instanceof Identifier
                || in_array($node->name->toString(), self::CONNECTION_PROPERTIES, true);
        }

        // The arguments of a call are checked with the call itself
        if ($node instanceof CallLike) {
            return in_array($this->getMethodName($node), self::CONNECTION_GETTERS, true);
        }

        // The body of a closure is checked with the rest of the code
        if ($node instanceof ArrowFunction || $node instanceof ClosureNode) {
            return false;
        }

        foreach (get_object_vars($node) as $value) {
            foreach (is_array($value) ? $value : [$value] as $child) {
                if ($child instanceof Node && $this->canHoldConnection($child, $safeVariables)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Returns the lowercase name of the method, or `null` for a dynamic name or another kind of call.
     */
    private function getMethodName(CallLike $call): ?string
    {
        $isMethodCall = $call instanceof MethodCall
            || $call instanceof NullsafeMethodCall
            || $call instanceof StaticCall;

        return $isMethodCall && $call->name instanceof Identifier ? $call->name->toLowerString() : null;
    }
}
