<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Rules;

use MSpirkov\Yii2\PHPStan\Analyzers\YiiAppAnalyzer;
use MSpirkov\Yii2\PHPStan\Factories\ErrorFactory;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Unset_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;

/**
 * Reports changes to the properties of a `yii\base\Application` expression, their array elements included, and calls of
 * `setComponents()` on it.
 *
 * @implements Rule<Node>
 *
 * @internal
 */
final class NoYiiAppPropertyMutationRule implements Rule
{
    /** @var list<string> */
    private const MUTATING_METHODS = [
        'setcomponents',
    ];

    private YiiAppAnalyzer $yiiAppAnalyzer;

    public function __construct(YiiAppAnalyzer $yiiAppAnalyzer)
    {
        $this->yiiAppAnalyzer = $yiiAppAnalyzer;
    }

    public function getNodeType(): string
    {
        return Node::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if ($node instanceof Assign || $node instanceof AssignOp) {
            return $this->processMutationTarget($node->var, $scope);
        }

        if ($node instanceof AssignRef) {
            // A property taken by reference, on the right, can be modified through the reference
            return array_merge(
                $this->processMutationTarget($node->var, $scope),
                $this->processMutationTarget($node->expr, $scope)
            );
        }

        if (
            $node instanceof PreInc
            || $node instanceof PostInc
            || $node instanceof PreDec
            || $node instanceof PostDec
        ) {
            return $this->processMutationTarget($node->var, $scope);
        }

        if ($node instanceof Unset_) {
            $errors = [];

            foreach ($node->vars as $var) {
                $errors = array_merge($errors, $this->processMutationTarget($var, $scope));
            }

            return $errors;
        }

        if ($node instanceof MethodCall) {
            return $this->processMethodCall($node, $scope);
        }

        return [];
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function processMutationTarget(Node $target, Scope $scope): array
    {
        $propertyFetch = $this->findYiiAppPropertyFetch($target, $scope);

        if (!$propertyFetch instanceof PropertyFetch) {
            return [];
        }

        if (!$propertyFetch->name instanceof Identifier) {
            return [
                ErrorFactory::create(
                    'Modification of dynamic Yii application property is forbidden.',
                    Identifiers::NO_YII_APP_PROPERTY_MUTATION
                ),
            ];
        }

        return [
            ErrorFactory::create(
                sprintf('Modification of Yii application property "%s" is forbidden.', $propertyFetch->name->name),
                Identifiers::NO_YII_APP_PROPERTY_MUTATION
            ),
        ];
    }

    /**
     * Returns the application property the target is or is an array element of, or `null` when there's none.
     */
    private function findYiiAppPropertyFetch(Node $target, Scope $scope): ?PropertyFetch
    {
        while ($target instanceof ArrayDimFetch) {
            $target = $target->var;
        }

        if (!$target instanceof PropertyFetch) {
            return null;
        }

        if (!$this->yiiAppAnalyzer->isPropertyFetch($target->var, $scope)) {
            return null;
        }

        return $target;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function processMethodCall(MethodCall $methodCall, Scope $scope): array
    {
        if (!$this->yiiAppAnalyzer->isPropertyFetch($methodCall->var, $scope)) {
            return [];
        }

        if (!$methodCall->name instanceof Identifier) {
            return [];
        }

        if (!in_array(strtolower($methodCall->name->name), self::MUTATING_METHODS, true)) {
            return [];
        }

        return [
            ErrorFactory::create(
                sprintf(
                    'Call to Yii application method "%s()" is forbidden because it modifies application properties.',
                    $methodCall->name->name
                ),
                Identifiers::NO_YII_APP_PROPERTY_MUTATION
            ),
        ];
    }
}
