<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Rules;

use MSpirkov\Yii2\PHPStan\Analyzers\BaseObjectConfigAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\BaseObjectPropertyAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ComponentConfigMethodAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ModelAnalyzer;
use MSpirkov\Yii2\PHPStan\Factories\ErrorFactory;
use MSpirkov\Yii2\PHPStan\Matchers\SkippedClassesMatcher;
use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use yii\base\Model;

/**
 * Reports keys of `attributeLabels()` that are empty or aren't attributes of the model.
 *
 * @implements Rule<ClassMethod>
 *
 * @phpstan-import-type SkippedClasses from SkippedClassesMatcher
 *
 * @internal
 */
final class ModelAttributeLabelsValidationRule implements Rule
{
    private BaseObjectConfigAnalyzer $baseObjectConfigAnalyzer;

    private BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer;

    private ComponentConfigMethodAnalyzer $componentConfigMethodAnalyzer;

    private ModelAnalyzer $modelAnalyzer;

    private SkippedClassesMatcher $skippedClassesMatcher;

    /** @var SkippedClasses */
    private array $skippedClasses;

    /**
     * @param SkippedClasses $skippedClasses
     */
    public function __construct(
        BaseObjectConfigAnalyzer $baseObjectConfigAnalyzer,
        BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer,
        ComponentConfigMethodAnalyzer $componentConfigMethodAnalyzer,
        ModelAnalyzer $modelAnalyzer,
        SkippedClassesMatcher $skippedClassesMatcher,
        array $skippedClasses
    ) {
        $this->baseObjectConfigAnalyzer = $baseObjectConfigAnalyzer;
        $this->baseObjectPropertyAnalyzer = $baseObjectPropertyAnalyzer;
        $this->componentConfigMethodAnalyzer = $componentConfigMethodAnalyzer;
        $this->modelAnalyzer = $modelAnalyzer;
        $this->skippedClassesMatcher = $skippedClassesMatcher;
        $this->skippedClasses = $skippedClasses;
    }

    public function getNodeType(): string
    {
        return ClassMethod::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        return $this->componentConfigMethodAnalyzer->analyze(
            $node,
            $scope,
            'attributeLabels',
            Model::class,
            fn(Array_ $labels, Scope $scope): array => $this->validateAttributeLabels($labels, $scope)
        );
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function validateAttributeLabels(Array_ $labels, Scope $scope): array
    {
        $errors = [];

        foreach ($this->baseObjectConfigAnalyzer->collectStaticItems($labels) as $attributeName => $item) {
            if (!is_string($attributeName)) {
                continue;
            }

            if ($attributeName === '') {
                $errors[] = $this->buildError('Model attribute label contains an empty attribute name.', $item);

                continue;
            }

            $errors = array_merge($errors, $this->validateAttributeExists($attributeName, $item, $scope));
        }

        return $errors;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function validateAttributeExists(string $attributeName, Node $node, Scope $scope): array
    {
        $classReflection = $scope->getClassReflection();
        if ($this->modelAnalyzer->shouldSkipAttributeExistenceCheck($classReflection)) {
            return [];
        }

        $className = $classReflection->getName();
        if ($this->skippedClassesMatcher->isSkippedAttribute($className, $attributeName, $this->skippedClasses)) {
            return [];
        }

        if (!$this->baseObjectPropertyAnalyzer->isUnknownAttribute($classReflection, $attributeName)) {
            return [];
        }

        return [
            $this->buildError(
                sprintf('Unknown attribute "%s" for model %s.', $attributeName, $className),
                $node
            ),
        ];
    }

    private function buildError(string $message, Node $node): IdentifierRuleError
    {
        return ErrorFactory::create($message, Identifiers::MODEL_ATTRIBUTE_LABELS_VALIDATION, $node->getStartLine());
    }
}
