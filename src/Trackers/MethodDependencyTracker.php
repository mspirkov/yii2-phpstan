<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Trackers;

use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;

/**
 * Keeps what the methods whose bodies are read depend on, by the key under which the result of the reading is cached, so
 * that each file that uses the result depends on the same files and classes. A method also depends on what the methods that
 * its body calls do.
 *
 * @internal
 */
final class MethodDependencyTracker
{
    private FileDependencyTracker $fileDependencyTracker;

    /** @var array<string, array<string, string>> */
    private array $files = [];

    /** @var array<string, array<string, string>> */
    private array $referencedClasses = [];

    public function __construct(FileDependencyTracker $fileDependencyTracker)
    {
        $this->fileDependencyTracker = $fileDependencyTracker;
    }

    /**
     * Starts the dependencies of a method: the files that declare it for the called class.
     */
    public function addMethod(string $key, ClassReflection $calledClass, ClassReflection $declaringClass): void
    {
        $this->files[$key] = $this->fileDependencyTracker->getFiles($calledClass, $declaringClass);
        $this->referencedClasses[$key] = [];
    }

    /**
     * Adds the classes that the body of the method refers to.
     *
     * @param array<string, string> $classNames
     */
    public function addReferencedClasses(string $key, array $classNames): void
    {
        $this->referencedClasses[$key] = array_merge($this->referencedClasses[$key], $classNames);
    }

    /**
     * Tracks what the method was read from, or passes it on to the method whose body calls it.
     *
     * @param string|null $callerKey the key of the method whose body calls this one, `null` for a call in the analysed code
     */
    public function track(string $key, ?string $callerKey, Scope $scope): void
    {
        if ($callerKey === null) {
            foreach ($this->files[$key] as $file) {
                $this->fileDependencyTracker->trackFile($file, $scope);
            }

            $this->fileDependencyTracker->trackReferencedClasses($this->referencedClasses[$key], $scope);

            return;
        }

        $this->files[$callerKey] = array_merge($this->files[$callerKey], $this->files[$key]);
        $this->referencedClasses[$callerKey] = array_merge(
            $this->referencedClasses[$callerKey],
            $this->referencedClasses[$key]
        );
    }
}
