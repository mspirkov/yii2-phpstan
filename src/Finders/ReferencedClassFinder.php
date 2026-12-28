<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Finders;

use PhpParser\Node;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Reflection\ClassConstantReflection;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;

/**
 * Finds the classes that the code of a method refers to by name.
 *
 * @internal
 */
final class ReferencedClassFinder
{
    private MethodScopeNodeFinder $methodScopeNodeFinder;

    private ReflectionProvider $reflectionProvider;

    public function __construct(
        MethodScopeNodeFinder $methodScopeNodeFinder,
        ReflectionProvider $reflectionProvider
    ) {
        $this->methodScopeNodeFinder = $methodScopeNodeFinder;
        $this->reflectionProvider = $reflectionProvider;
    }

    /**
     * Returns the names of the classes in the nodes, along with those that the values of their constants refer to. The
     * classes don't have to exist.
     *
     * @param array<Node> $nodes
     * @param ClassReflection $classReflection the class that contains the nodes
     *
     * @return array<string, string>
     */
    public function find(array $nodes, ClassReflection $classReflection): array
    {
        $classNames = [];
        $visitedConstants = [];
        $queue = [['nodes' => $nodes, 'class' => $classReflection]];
        while ($queue !== []) {
            $code = array_shift($queue);
            foreach ($this->methodScopeNodeFinder->find($code['nodes']) as $node) {
                $className = $this->findClassName($node, $code['class']);
                if ($className === null) {
                    continue;
                }

                $classNames[$className] = $className;
                $constant = $this->findConstant($node, $className);
                if ($constant === null) {
                    continue;
                }

                // Constants may refer to each other in a circle, which is an error only at runtime
                $declaringClass = $constant->getDeclaringClass();
                $key = $declaringClass->getName() . '::' . $constant->getName();
                if (!isset($visitedConstants[$key])) {
                    $visitedConstants[$key] = true;
                    $queue[] = ['nodes' => [$constant->getValueExpr()], 'class' => $declaringClass];
                }
            }
        }

        return $classNames;
    }

    private function findClassName(Node $node, ClassReflection $classReflection): ?string
    {
        $isClassReference = $node instanceof ClassConstFetch
            || $node instanceof New_
            || $node instanceof StaticCall
            || $node instanceof StaticPropertyFetch;

        if (!$isClassReference || !$node->class instanceof Name) {
            return null;
        }

        switch ($node->class->toLowerString()) {
            case 'self':
            case 'static':
                return $classReflection->getName();
            case 'parent':
                $parentClass = $classReflection->getParentClass();

                return $parentClass === null ? null : $parentClass->getName();
            default:
                return $node->class->toString();
        }
    }

    private function findConstant(Node $node, string $className): ?ClassConstantReflection
    {
        if (!$node instanceof ClassConstFetch || !$node->name instanceof Identifier) {
            return null;
        }

        if (!$this->reflectionProvider->hasClass($className)) {
            return null;
        }

        // `Foo::class` isn't among the constants of the class
        $class = $this->reflectionProvider->getClass($className);
        $constantName = $node->name->toString();

        return $class->hasConstant($constantName) ? $class->getConstant($constantName) : null;
    }
}
