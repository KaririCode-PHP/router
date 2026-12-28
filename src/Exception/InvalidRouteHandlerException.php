<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A route whose handler is not a non-empty string, a [class, method] pair
 * of non-empty strings or a Closure.
 *
 * The pattern is `$pattern`; the handler stays out of the message.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Configuration, code 5004 (RouterCode::InvalidHandler).
 * Its private constructor fixes the code; each named constructor states one
 * rule and builds the failure itself, so getFile() and getLine() name the
 * line that called it.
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
 * $failure = \KaririCode\Router\Exception\InvalidRouteHandlerException::forRoute('/users');
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::InvalidHandler);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-007, ADR-010.
 *
 * @see https://www.php.net/manual/en/language.types.callable.php
 *
 * @api
 */
final class InvalidRouteHandlerException extends ConfigurationException implements RouterException, RouteCompilationException
{
    /** The pattern of the route. */
    public private(set) string $pattern = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::InvalidHandler, message: $message, previous: $previous);
    }

    public static function forRoute(string $pattern): self
    {
        $failure = new self(sprintf('Route %s needs a handler: a non-empty string, a [class, method] pair of non-empty strings or a Closure.', self::quote($pattern)));
        $failure->pattern = $pattern;

        return $failure;
    }
}
