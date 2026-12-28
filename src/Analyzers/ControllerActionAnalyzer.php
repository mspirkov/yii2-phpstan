<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use MSpirkov\Yii2\PHPStan\Resolvers\ConfigMethodArrayResolver;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;

/**
 * Finds the actions of a controller: its `action<Name>()` methods and the entries of its `actions()`.
 *
 * @internal
 */
final class ControllerActionAnalyzer
{
    private ConfigMethodArrayResolver $configMethodArrayResolver;

    public function __construct(ConfigMethodArrayResolver $configMethodArrayResolver)
    {
        $this->configMethodArrayResolver = $configMethodArrayResolver;
    }

    /**
     * Checks whether the name is that of an inline action method, like `actionIndex`.
     */
    public function isActionMethodName(string $methodName): bool
    {
        return $methodName !== 'actions' && strpos($methodName, 'action') === 0;
    }

    /**
     * @return bool|null `null` when the `actions()` map can't be resolved statically, so the answer is unknown
     */
    public function hasAction(ClassReflection $controller, string $actionId, Scope $scope): ?bool
    {
        if ($this->hasInlineAction($controller, $actionId)) {
            return true;
        }

        $actionMaps = $this->configMethodArrayResolver->resolve($controller, 'actions', $scope);
        if ($actionMaps === null) {
            return null;
        }

        foreach ($actionMaps as $actions) {
            if (array_key_exists($actionId, $actions)) {
                return true;
            }
        }

        return false;
    }

    private function hasInlineAction(ClassReflection $controller, string $actionId): bool
    {
        if (preg_match('/^(?:[a-z0-9_]+-)*[a-z0-9_]+$/', $actionId) !== 1) {
            return false;
        }

        $methodName = 'action' . str_replace(' ', '', ucwords(str_replace('-', ' ', $actionId)));
        if (!$controller->hasNativeMethod($methodName)) {
            return false;
        }

        $method = $controller->getNativeMethod($methodName);

        // As in `Controller::createAction()`, the method must be public and declared in the exact case of the name
        return $method->isPublic() && $method->getName() === $methodName;
    }
}
