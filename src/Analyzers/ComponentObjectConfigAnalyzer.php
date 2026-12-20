<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use MSpirkov\Yii2\PHPStan\Rules\Identifiers;
use PhpParser\Node\ArrayItem;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;

/**
 * Checks the config of a component as `BaseObjectConfigAnalyzer` does, without its `on <event>` and `as <name>` keys.
 *
 * @internal
 */
final class ComponentObjectConfigAnalyzer
{
    private BaseObjectConfigAnalyzer $baseObjectConfigAnalyzer;

    public function __construct(BaseObjectConfigAnalyzer $baseObjectConfigAnalyzer)
    {
        $this->baseObjectConfigAnalyzer = $baseObjectConfigAnalyzer;
    }

    /**
     * @param class-string $className
     * @param array<string, ArrayItem> $options
     * @param value-of<Identifiers::LIST> $identifier
     *
     * @return list<IdentifierRuleError>
     */
    public function validateObjectOptionNames(
        string $className,
        array $options,
        Scope $scope,
        string $objectLabel,
        string $identifier,
        bool $allowSpecialKeys = true
    ): array {
        return $this->baseObjectConfigAnalyzer->validateObjectOptionNames(
            $className,
            $this->filterComponentConfigOptions($options),
            $scope,
            $objectLabel,
            $identifier,
            $allowSpecialKeys
        );
    }

    /**
     * @param class-string $className
     * @param array<string, ArrayItem> $options
     * @param list<string> $typeCheckSkippedOptions
     * @param value-of<Identifiers::LIST> $identifier
     *
     * @return list<IdentifierRuleError>
     */
    public function validateObjectOptionValueTypes(
        string $className,
        array $options,
        Scope $scope,
        string $optionLabel,
        array $typeCheckSkippedOptions,
        string $identifier,
        bool $allowSpecialKeys = true
    ): array {
        return $this->baseObjectConfigAnalyzer->validateObjectOptionValueTypes(
            $className,
            $this->filterComponentConfigOptions($options),
            $scope,
            $optionLabel,
            $typeCheckSkippedOptions,
            $identifier,
            $allowSpecialKeys
        );
    }

    /**
     * @param array<string, ArrayItem> $options
     *
     * @return array<string, ArrayItem>
     */
    private function filterComponentConfigOptions(array $options): array
    {
        $filteredOptions = [];
        foreach ($options as $optionName => $item) {
            if ($this->isEventOrBehaviorConfigKey($optionName)) {
                continue;
            }

            $filteredOptions[$optionName] = $item;
        }

        return $filteredOptions;
    }

    private function isEventOrBehaviorConfigKey(string $optionName): bool
    {
        // `Component::__set()` attaches an event handler for an `on <event>` key and a behavior for an `as <name>` key
        return strncmp($optionName, 'on ', 3) === 0 || strncmp($optionName, 'as ', 3) === 0;
    }
}
