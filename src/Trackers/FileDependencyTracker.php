<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Trackers;

use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\File\FileHelper;
use PHPStan\Reflection\ClassReflection;

/**
 * Tracks the files that the analysis of a file depends on without PHPStan knowing about it, so that the result cache
 * analyses the file again when one of them changes. For another class, PHPStan does that only when a signature changes,
 * not a method body or the default value of a property.
 *
 * A cached result depends on the same files, so a class that caches what it reads still has to track them each time.
 *
 * @internal
 */
final class FileDependencyTracker
{
    private FileHelper $fileHelper;

    public function __construct(FileHelper $fileHelper)
    {
        $this->fileHelper = $fileHelper;
    }

    /**
     * Tracks a file that is read or checked for existence. It doesn't have to exist.
     */
    public function trackFile(string $file, Scope $scope): void
    {
        if ($scope instanceof DependencyTracker) {
            // The path may come from the configuration, e.g. from a relative alias, while PHPStan needs an absolute one
            $scope->trackFileDependency($this->fileHelper->absolutizePath($file));
        }
    }

    /**
     * Tracks a directory that doesn't exist, for a result that changes once it's created.
     */
    public function trackMissingDirectory(string $directory, Scope $scope): void
    {
        if ($scope instanceof DependencyTracker) {
            $scope->trackDirectoryDependency($this->fileHelper->absolutizePath($directory));
        }
    }

    /**
     * Tracks a method whose body is read.
     */
    public function trackMethod(ClassReflection $classReflection, string $methodName, Scope $scope): void
    {
        $declaringClass = $classReflection->getNativeMethod($methodName)->getDeclaringClass();
        $this->trackClasses($classReflection, $declaringClass, $scope);
    }

    /**
     * Tracks the method like `trackMethod()`, along with the methods of the parent classes that it overrides, for a
     * result that follows `parent::<method>()`.
     */
    public function trackMethodWithParents(ClassReflection $classReflection, string $methodName, Scope $scope): void
    {
        while ($classReflection !== null && $classReflection->hasNativeMethod($methodName)) {
            $this->trackMethod($classReflection, $methodName, $scope);
            $classReflection = $classReflection->getNativeMethod($methodName)->getDeclaringClass()->getParentClass();
        }
    }

    /**
     * Tracks a property whose default value is read.
     */
    public function trackProperty(ClassReflection $classReflection, string $propertyName, Scope $scope): void
    {
        $declaringClass = $classReflection->getNativeProperty($propertyName)->getDeclaringClass();
        $this->trackClasses($classReflection, $declaringClass, $scope);
    }

    /**
     * Tracks the classes whose declarations a result depends on, e.g. through the values of their constants. PHPStan
     * itself does that only while it evaluates the code that refers to them, not for a cached result.
     *
     * @param array<string> $classNames
     */
    public function trackReferencedClasses(array $classNames, Scope $scope): void
    {
        if ($scope instanceof DependencyTracker) {
            foreach ($classNames as $className) {
                $scope->trackClassDependency($className);
            }
        }
    }

    /**
     * Returns the files of the class and its parents down to the one that declares a member, since each of them may
     * override it later.
     *
     * @return array<string, string>
     */
    public function getFiles(ClassReflection $classReflection, ClassReflection $declaringClass): array
    {
        $files = [];
        foreach (array_merge([$classReflection], $classReflection->getParents()) as $class) {
            $file = $class->getFileName();
            if ($file !== null) {
                $files[$file] = $file;
            }

            if ($class->getName() === $declaringClass->getName()) {
                break;
            }
        }

        return $files;
    }

    private function trackClasses(ClassReflection $classReflection, ClassReflection $declaringClass, Scope $scope): void
    {
        foreach ($this->getFiles($classReflection, $declaringClass) as $file) {
            $this->trackFile($file, $scope);
        }
    }
}
