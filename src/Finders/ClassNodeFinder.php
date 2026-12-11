<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Finders;

use PhpParser\Node;
use PhpParser\Node\PropertyItem;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassReflection;

final class ClassNodeFinder
{
    private Parser $parser;

    public function __construct(Parser $parser)
    {
        $this->parser = $parser;
    }

    public function findMethod(ClassReflection $classReflection, string $methodName): ?ClassMethod
    {
        $classNode = $this->findClass($classReflection);

        return $classNode === null ? null : $classNode->getMethod($methodName);
    }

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
