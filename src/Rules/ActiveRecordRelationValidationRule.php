<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Rules;

use MSpirkov\Yii2\PHPStan\Analyzers\ActiveRecordRelationAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\BaseObjectPropertyAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Factories\ErrorFactory;
use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use yii\db\BaseActiveRecord;

/**
 * Reports attributes in the links of `hasOne()` and `hasMany()` that don't exist: the keys on the related model, the
 * values on the current one.
 *
 * @implements Rule<MethodCall>
 *
 * @internal
 */
final class ActiveRecordRelationValidationRule implements Rule
{
    private ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer;

    private BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    private ReflectionProvider $reflectionProvider;

    public function __construct(
        ActiveRecordRelationAnalyzer $activeRecordRelationAnalyzer,
        BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver,
        ReflectionProvider $reflectionProvider
    ) {
        $this->activeRecordRelationAnalyzer = $activeRecordRelationAnalyzer;
        $this->baseObjectPropertyAnalyzer = $baseObjectPropertyAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
        $this->reflectionProvider = $reflectionProvider;
    }

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->name instanceof Identifier) {
            return [];
        }

        if (!$this->activeRecordRelationAnalyzer->isRelationMethodName($node->name->name)) {
            return [];
        }

        // With `via()` or `viaTable()`, the link values are attributes of the junction, not of this model
        if ($this->isFollowedByVia($node, $scope)) {
            return [];
        }

        $currentClassReflection = $this->expressionTypeAnalyzer->getSingleClassReflectionOf(
            $node->var,
            $scope,
            BaseActiveRecord::class
        );

        if ($currentClassReflection === null) {
            return [];
        }

        if (!isset($node->args[0], $node->args[1]) || !$node->args[0] instanceof Arg || !$node->args[1] instanceof Arg) {
            return [];
        }

        $relatedClassName = $this->expressionValueResolver->getSingleStringValue($node->args[0]->value, $scope);
        if ($relatedClassName === null) {
            return [];
        }

        if (!$this->expressionTypeAnalyzer->hasClass($relatedClassName)) {
            return [];
        }

        if (!$this->expressionTypeAnalyzer->isClassNameOf($relatedClassName, BaseActiveRecord::class)) {
            return [];
        }

        if (!$node->args[1]->value instanceof Array_) {
            return [];
        }

        return $this->validateLinkArray(
            $node->args[1]->value,
            $node->name->name,
            $this->reflectionProvider->getClass($relatedClassName),
            $currentClassReflection,
            $scope
        );
    }

    private function isFollowedByVia(MethodCall $methodCall, Scope $scope): bool
    {
        // PHPStan doesn't link a node to its parent, so the call chained after it is looked for in the source
        $endFilePos = $methodCall->getAttribute('endFilePos');
        $tail = is_int($endFilePos)
            ? (string) file_get_contents($this->getSourceFile($scope), false, null, $endFilePos + 1, 128)
            : '';

        return preg_match('/^\s*->\s*(?:viaTable|via)\s*\(/', $tail) === 1;
    }

    /**
     * Inside a trait, `Scope::getFile()` is the file of the class using it, while node positions point into the
     * trait's own file.
     */
    private function getSourceFile(Scope $scope): string
    {
        if (!$scope->isInTrait()) {
            return $scope->getFile();
        }

        return $scope->getTraitReflection()->getFileName() ?? $scope->getFile();
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function validateLinkArray(
        Array_ $link,
        string $relationMethod,
        ClassReflection $relatedClassReflection,
        ClassReflection $currentClassReflection,
        Scope $scope
    ): array {
        $errors = [];

        foreach ($link->items as $item) {
            if ($item->unpack) {
                continue;
            }

            $relatedProperty = $this->resolveLinkKey($item, $scope);
            $currentProperty = $this->resolveLinkValue($item, $scope);

            if ($relatedProperty === null || $currentProperty === null) {
                continue;
            }

            if (!$this->baseObjectPropertyAnalyzer->hasProperty($relatedClassReflection, $relatedProperty)) {
                $errors[] = $this->buildError(
                    sprintf(
                        'Unknown property "%s" for related ActiveRecord %s in %s() relation link.',
                        $relatedProperty,
                        $relatedClassReflection->getName(),
                        $relationMethod
                    ),
                    $item->key ?? $item
                );
            }

            if (!$this->baseObjectPropertyAnalyzer->hasProperty($currentClassReflection, $currentProperty)) {
                $errors[] = $this->buildError(
                    sprintf(
                        'Unknown property "%s" for current ActiveRecord %s in %s() relation link.',
                        $currentProperty,
                        $currentClassReflection->getName(),
                        $relationMethod
                    ),
                    $item->value
                );
            }
        }

        return $errors;
    }

    private function resolveLinkKey(ArrayItem $item, Scope $scope): ?string
    {
        if ($item->key === null) {
            return null;
        }

        return $this->expressionValueResolver->getSingleStringValue($item->key, $scope);
    }

    private function resolveLinkValue(ArrayItem $item, Scope $scope): ?string
    {
        return $this->expressionValueResolver->getSingleStringValue($item->value, $scope);
    }

    private function buildError(string $message, Node $node): IdentifierRuleError
    {
        return ErrorFactory::create($message, Identifiers::ACTIVE_RECORD_RELATION_VALIDATION, $node->getStartLine());
    }
}
