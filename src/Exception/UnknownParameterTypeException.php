<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A placeholder whose type is not one of int, string, slug, uuid, any or
 * regex(...).
 *
 * The pattern is `$pattern` and the type `$type`.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Configuration, code 5002
 * (RouterCode::UnknownParameterType). Its private constructor fixes the
 * code; each named constructor states one rule and builds the failure
 * itself, so getFile() and getLine() name the line that called it.
 *
 * Preconditions: built only by its named constructors; a message names
 * identifiers the application chose and never a value a client sent
 * (E-047).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * $failure = \KaririCode\Router\Exception\UnknownParameterTypeException::named('/users/{id}', 'number');
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::UnknownParameterType);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-004, ADR-010.
 *
 * @see https://www.php.net/manual/en/reference.pcre.pattern.syntax.php
 *
 * @api
 */
final class UnknownParameterTypeException extends ConfigurationException implements RouterException, RouteCompilationException
{
    /** The pattern of the placeholder. */
    public private(set) string $pattern = '';

    /** The type the placeholder names. */
    public private(set) string $type = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::UnknownParameterType, message: $message, previous: $previous);
    }

    public static function named(string $pattern, string $type): self
    {
        $failure = new self(sprintf('Route pattern %s uses %s, which is not one of int, string, slug, uuid, any or regex(...).', self::quote($pattern), self::quote($type)));
        $failure->pattern = $pattern;
        $failure->type = $type;

        return $failure;
    }
}
