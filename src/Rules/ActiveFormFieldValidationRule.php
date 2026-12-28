<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Rules;

use MSpirkov\Yii2\PHPStan\Analyzers\BaseObjectPropertyAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ExpressionTypeAnalyzer;
use MSpirkov\Yii2\PHPStan\Analyzers\ModelAnalyzer;
use MSpirkov\Yii2\PHPStan\Factories\ErrorFactory;
use MSpirkov\Yii2\PHPStan\Resolvers\ExpressionValueResolver;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use yii\widgets\ActiveForm;

/**
 * Reports an attribute in `ActiveForm::field()` that the model can't both read and write.
 *
 * @implements Rule<MethodCall>
 *
 * @internal
 */
final class ActiveFormFieldValidationRule implements Rule
{
    private BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer;

    private ExpressionTypeAnalyzer $expressionTypeAnalyzer;

    private ExpressionValueResolver $expressionValueResolver;

    private ModelAnalyzer $modelAnalyzer;

    public function __construct(
        BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer,
        ExpressionTypeAnalyzer $expressionTypeAnalyzer,
        ExpressionValueResolver $expressionValueResolver,
        ModelAnalyzer $modelAnalyzer
    ) {
        $this->baseObjectPropertyAnalyzer = $baseObjectPropertyAnalyzer;
        $this->expressionTypeAnalyzer = $expressionTypeAnalyzer;
        $this->expressionValueResolver = $expressionValueResolver;
        $this->modelAnalyzer = $modelAnalyzer;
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
        if (!$node->name instanceof Identifier || strtolower($node->name->name) !== 'field') {
            return [];
        }

        if (!$this->expressionTypeAnalyzer->isObjectOf($node->var, $scope, ActiveForm::class)) {
            return [];
        }

        if (!isset($node->args[0], $node->args[1]) || !$node->args[0] instanceof Arg || !$node->args[1] instanceof Arg) {
            return [];
        }

        $modelClassReflection = $this->modelAnalyzer->resolveModelClassForAttributeChecks($node->args[0]->value, $scope);

        if ($modelClassReflection === null) {
            return [];
        }

        $attributeExpression = $this->expressionValueResolver->getSingleStringValue($node->args[1]->value, $scope);
        if ($attributeExpression === null) {
            return [];
        }

        $attributeName = $this->modelAnalyzer->getAttributeName($attributeExpression);

        // The field renders the attribute's value, and `Model::load()` assigns the submitted one back to it
        if ($this->baseObjectPropertyAnalyzer->hasReadableAndWritableProperty($modelClassReflection, $attributeName, $scope)) {
            return [];
        }

        return [
            ErrorFactory::create(
                sprintf(
                    'Attribute "%s" is not readable and writable or does not exist on model %s.',
                    $attributeName,
                    $modelClassReflection->getName()
                ),
                Identifiers::ACTIVE_FORM_FIELD_VALIDATION,
                $node->getStartLine()
            ),
        ];
    }
}
