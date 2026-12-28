<?php

declare(strict_types=1);

namespace MSpirkov\Yii2\PHPStan\Factories;

use MSpirkov\Yii2\PHPStan\Rules\Identifiers;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @internal
 */
final class ErrorFactory
{
    /**
     * @param value-of<Identifiers::LIST> $identifier
     */
    public static function create(
        string $message,
        string $identifier,
        ?int $line = null,
        ?string $tip = null
    ): IdentifierRuleError {
        $builder = RuleErrorBuilder::message($message)->identifier($identifier);

        if ($line !== null) {
            $builder = $builder->line($line);
        }

        if ($tip !== null) {
            $builder = $builder->tip($tip);
        }

        return $builder->build();
    }
}
