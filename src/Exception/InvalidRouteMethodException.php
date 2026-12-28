<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A route without methods, or with a method that is not an RFC 9110 token.
 *
 * The pattern is `$pattern`; the methods stay out of the message.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Configuration, code 5003 (RouterCode::InvalidMethod).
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
 * $failure = \KaririCode\Router\Exception\InvalidRouteMethodException::forRoute('/users');
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::InvalidMethod);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-007, ADR-010.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-9.1
 *
 * @api
 */
final class InvalidRouteMethodException extends ConfigurationException implements RouterException, RouteCompilationException
{
    /** The pattern of the route. */
    public private(set) string $pattern = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::InvalidMethod, message: $message, previous: $previous);
    }

    public static function forRoute(string $pattern): self
    {
        $failure = new self(sprintf('Route %s needs one or more methods, each an RFC 9110 token.', self::quote($pattern)));
        $failure->pattern = $pattern;

        return $failure;
    }
}
