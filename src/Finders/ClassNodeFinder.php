<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Finders;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\PropertyItem;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassReflection;

/**
 * Finds the declarations of the methods and properties of a class in the file that declares the class.
 *
 * @internal
 */
final class ClassNodeFinder
{
    private Parser $parser;

    public function __construct(Parser $parser)
    {
        $this->parser = $parser;
    }

    /**
     * Returns the declaration of the method in the body of the class, or `null` when it isn't there, e.g. when the
     * method is inherited or comes from a trait.
     */
    public function findMethod(ClassReflection $classReflection, string $methodName): ?ClassMethod
    {
        $classNode = $this->findClass($classReflection);

        return $classNode === null ? null : $classNode->getMethod($methodName);
    }

    /**
     * Returns the expression that the method returns when its body, found as in `findMethod()`, does nothing else.
     */
    public function findSingleReturnExpression(ClassReflection $classReflection, string $methodName): ?Expr
    {
        $method = $this->findMethod($classReflection, $methodName);
        $stmts = $method === null ? [] : $method->stmts ?? [];

        return count($stmts) === 1 && $stmts[0] instanceof Return_ ? $stmts[0]->expr : null;
    }

    /**
     * Returns the declaration of the property in the body of the class, or `null` when it isn't there, e.g. when the
     * property is inherited, promoted or comes from a trait.
     */
    public function findProperty(ClassReflection $classReflection, string $propertyName): ?PropertyItem
    {
        $classNode = $this->findClass($classReflection);

        foreach ($classNode === null ? [] : $classNode->getProperties() as $property) {
            foreach ($property->props as $item) {
                if ($item->name->toString() === $propertyName) {
                    return $item;
                }
            }
        }

        return null;
    }

    private function findClass(ClassReflection $classReflection): ?Class_
    {
        $fileName = $classReflection->getFileName();
        $classNode = (new NodeFinder())->findFirst(
            $fileName === null ? [] : $this->parser->parseFile($fileName),
            static fn(Node $node): bool => $node instanceof Class_
                && !$node->isAnonymous()
                && $node->namespacedName !== null
                && $node->namespacedName->toString() === $classReflection->getName()
        );

        return $classNode instanceof Class_ ? $classNode : null;
    }
}
