<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Matchers;

use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use PHPStan\Reflection\ClassReflection;

/**
 * Matches methods against `trustedActiveQueryMethods`, the methods of any classes trusted to return an `ActiveQuery`
 * like the one that `find()` of its model returns.
 *
 * @internal
 */
final class TrustedQueryMethodMatcher
{
    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    /** @var list<array{class: string, methods: list<string>}> */
    private array $trustedMethods;

    /**
     * @param list<array{class: string, methods: list<string>}> $trustedMethods
     */
    public function __construct(
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        array $trustedMethods
    ) {
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->trustedMethods = $trustedMethods;
    }

    /**
     * Whether an entry for the class, one of its parents or interfaces lists the method, named in any case.
     */
    public function isTrustedQueryMethod(ClassReflection $classReflection, string $methodName): bool
    {
        foreach ($this->trustedMethods as $entry) {
            if (!in_array(strtolower($methodName), array_map('strtolower', $entry['methods']), true)) {
                continue;
            }

            // The class may be absent, e.g. that of an optional package from the default value
            if (!$this->expressionTypeAnalyzer->hasClass($entry['class'])) {
                continue;
            }

            if ($this->expressionTypeAnalyzer->isClassReflectionOf($classReflection, $entry['class'])) {
                return true;
            }
        }

        return false;
    }
}
