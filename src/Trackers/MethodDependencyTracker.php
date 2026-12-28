<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Trackers;

use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;

/**
 * Tracks the methods whose bodies the types are resolved from, so that the result cache analyses a file again when the
 * body of such a method changes. On its own PHPStan does that only for a changed signature.
 *
 * @internal
 */
final class MethodDependencyTracker
{
    /**
     * Adds the method to the dependencies of the file that is being analysed. A cached result depends on the method as
     * well, so the call must not be skipped along with reading the body.
     */
    public function track(ClassReflection $classReflection, string $methodName, Scope $scope): void
    {
        if (!$scope instanceof DependencyTracker) {
            return;
        }

        // A class between the called one and the one that declares the method may override it later
        $declaringClassName = $classReflection->getNativeMethod($methodName)->getDeclaringClass()->getName();
        foreach (array_merge([$classReflection], $classReflection->getParents()) as $class) {
            $file = $class->getFileName();
            if ($file !== null) {
                $scope->trackFileDependency($file);
            }

            if ($class->getName() === $declaringClassName) {
                return;
            }
        }
    }

    /**
     * Tracks the method like `track()`, along with the methods of the parent classes that it overrides, for a result
     * that follows `parent::<method>()`.
     */
    public function trackWithParents(ClassReflection $classReflection, string $methodName, Scope $scope): void
    {
        while ($classReflection !== null && $classReflection->hasNativeMethod($methodName)) {
            $this->track($classReflection, $methodName, $scope);
            $classReflection = $classReflection->getNativeMethod($methodName)->getDeclaringClass()->getParentClass();
        }
    }
}
