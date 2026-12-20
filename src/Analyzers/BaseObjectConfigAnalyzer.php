<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Analyzers;

use MSpirkov\Yii2\PHPStan\Matchers\SkippedClassesMatcher;
use MSpirkov\Yii2\PHPStan\Rules\ErrorBuilder;
use MSpirkov\Yii2\PHPStan\Rules\Identifiers;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Type\MixedType;
use PHPStan\Type\VerbosityLevel;

/**
 * Checks a config array against the class it configures: that each option names a property the config can set and
 * that its value fits the property's type. The `skippedClasses` of `baseObjectConfigValidation` aren't checked.
 *
 * @phpstan-import-type SkippedClasses from SkippedClassesMatcher
 *
 * @internal
 */
final class BaseObjectConfigAnalyzer
{
    private const CONSTRUCT_OPTION_KEY = '__construct()';

    /**
     * The keys that `Yii::createObject()` and `Container::build()` take for themselves rather than set as properties.
     *
     * @var list<string>
     */
    private const SPECIAL_CONFIG_KEYS = [
        '__class',
        self::CONSTRUCT_OPTION_KEY,
        'class',
    ];

    private ReflectionProvider $reflectionProvider;

    private BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer;

    private SkippedClassesMatcher $skippedClassesMatcher;

    /** @var SkippedClasses */
    private array $skippedClasses;

    /**
     * @param SkippedClasses $skippedClasses
     */
    public function __construct(
        ReflectionProvider $reflectionProvider,
        BaseObjectPropertyAnalyzer $baseObjectPropertyAnalyzer,
        SkippedClassesMatcher $skippedClassesMatcher,
        array $skippedClasses
    ) {
        $this->reflectionProvider = $reflectionProvider;
        $this->baseObjectPropertyAnalyzer = $baseObjectPropertyAnalyzer;
        $this->skippedClassesMatcher = $skippedClassesMatcher;
        $this->skippedClasses = $skippedClasses;
    }

    /**
     * Splits the items into the options by name and the items with an integer key from `$firstOptionIndex` on, which
     * can't be options. The integer keys before it hold positional values, like the attributes of a `rules()` entry.
     *
     * @param array<array-key, ArrayItem> $items
     *
     * @return array{items: array<string, ArrayItem>, invalidKeys: list<ArrayItem>}
     */
    public function collectOptions(array $items, int $firstOptionIndex): array
    {
        $options = [];
        $invalidKeys = [];

        foreach ($items as $key => $item) {
            if (is_int($key)) {
                if ($key >= $firstOptionIndex) {
                    $invalidKeys[] = $item;
                }

                continue;
            }

            $options[$key] = $item;
        }

        return [
            'items' => $options,
            'invalidKeys' => $invalidKeys,
        ];
    }

    /**
     * Returns the items of the array literal by the keys PHP gives them, without the unpacked items and those whose
     * key isn't a literal.
     *
     * @return array<array-key, ArrayItem>
     */
    public function collectStaticItems(Array_ $array): array
    {
        $items = [];
        $nextIndex = 0;

        foreach ($array->items as $item) {
            if ($item->unpack) {
                continue;
            }

            // As in PHP, an item without a key takes the next integer index, and a repeated key keeps the last item
            $key = $this->getArrayItemKey($item, $nextIndex);
            if (!$key['found']) {
                continue;
            }

            $items[$key['value']] = $item;
            if (is_int($key['value']) && $key['value'] >= $nextIndex) {
                $nextIndex = $key['value'] + 1;
            }
        }

        return $items;
    }

    /**
     * Reports the options that the config can't set on the class. With `$allowSpecialKeys`, `class`, `__class` and
     * `__construct()` are accepted too.
     *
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
        $errors = [];
        $classReflection = $this->reflectionProvider->getClass($className);

        foreach ($this->filterSkippedOptions($className, $options) as $optionName => $item) {
            if ($this->isWritableOption($classReflection, $optionName, $scope, $allowSpecialKeys)) {
                continue;
            }

            $errors[] = ErrorBuilder::build(
                sprintf('Unknown option "%s" for %s %s.', $optionName, $objectLabel, $className),
                $identifier,
                $item->getStartLine()
            );
        }

        return $errors;
    }

    /**
     * Reports the options whose values don't fit the types of the properties they set.
     *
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
        $errors = [];
        $classReflection = $this->reflectionProvider->getClass($className);

        foreach ($this->filterSkippedOptions($className, $options) as $optionName => $item) {
            // `Container::build()` takes the constructor arguments from `__construct()`, so its value must be an array
            if ($allowSpecialKeys && $optionName === self::CONSTRUCT_OPTION_KEY) {
                $errors = array_merge(
                    $errors,
                    $this->validateConstructOptionType($optionLabel, $className, $item, $scope, $identifier)
                );

                continue;
            }

            if (
                ($allowSpecialKeys && in_array($optionName, self::SPECIAL_CONFIG_KEYS, true))
                || in_array($optionName, $typeCheckSkippedOptions, true)
            ) {
                continue;
            }

            $expectedType = $this->baseObjectPropertyAnalyzer->findWritableType(
                $classReflection,
                $optionName,
                $scope
            );

            if ($expectedType === null) {
                continue;
            }

            $actualType = $scope->getType($item->value);
            if ($expectedType instanceof MixedType || $actualType instanceof MixedType) {
                continue;
            }

            if (!$expectedType->accepts($actualType, true)->no()) {
                continue;
            }

            $errors[] = ErrorBuilder::build(
                sprintf(
                    '%s option "%s" for %s must be %s, %s given.',
                    $optionLabel,
                    $optionName,
                    $className,
                    $expectedType->describe(VerbosityLevel::typeOnly()),
                    $actualType->describe(VerbosityLevel::typeOnly())
                ),
                $identifier,
                $item->value->getStartLine(),
            );
        }

        return $errors;
    }

    /**
     * @param class-string $className
     * @param value-of<Identifiers::LIST> $identifier
     *
     * @return list<IdentifierRuleError>
     */
    private function validateConstructOptionType(
        string $optionLabel,
        string $className,
        ArrayItem $item,
        Scope $scope,
        string $identifier
    ): array {
        $actualType = $scope->getType($item->value);
        if ($actualType instanceof MixedType || !$actualType->isArray()->no()) {
            return [];
        }

        return [
            ErrorBuilder::build(
                sprintf(
                    '%s option "%s" for %s must be %s, %s given.',
                    $optionLabel,
                    self::CONSTRUCT_OPTION_KEY,
                    $className,
                    'array',
                    $actualType->describe(VerbosityLevel::typeOnly())
                ),
                $identifier,
                $item->value->getStartLine()
            ),
        ];
    }

    /**
     * @return array{found: false}|array{found: true, value: int|string}
     */
    private function getArrayItemKey(ArrayItem $item, int $nextIndex): array
    {
        if ($item->key === null) {
            return [
                'found' => true,
                'value' => $nextIndex,
            ];
        }

        if ($item->key instanceof Int_) {
            return [
                'found' => true,
                'value' => $item->key->value,
            ];
        }

        if ($item->key instanceof String_) {
            // PHP casts a decimal integer string key to an integer
            if (preg_match('/^(0|-?[1-9]\d*)$/', $item->key->value) === 1) {
                return [
                    'found' => true,
                    'value' => (int) $item->key->value,
                ];
            }

            return [
                'found' => true,
                'value' => $item->key->value,
            ];
        }

        return ['found' => false];
    }

    private function isWritableOption(
        ClassReflection $classReflection,
        string $propertyName,
        Scope $scope,
        bool $allowSpecialKeys
    ): bool {
        if ($allowSpecialKeys && in_array($propertyName, self::SPECIAL_CONFIG_KEYS, true)) {
            return true;
        }

        return $this->baseObjectPropertyAnalyzer->hasWritableProperty($classReflection, $propertyName, $scope);
    }

    /**
     * @param array<string, ArrayItem> $options
     *
     * @return array<string, ArrayItem>
     */
    private function filterSkippedOptions(string $className, array $options): array
    {
        return array_filter(
            $options,
            fn(string $optionName): bool => !$this->skippedClassesMatcher->isSkippedAttribute(
                $className,
                $optionName,
                $this->skippedClasses
            ),
            ARRAY_FILTER_USE_KEY
        );
    }
}
