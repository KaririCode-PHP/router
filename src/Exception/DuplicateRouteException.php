<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A second route for a method and a pattern the registry already holds.
 *
 * The method is `$method` and the pattern `$pattern`.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Configuration, code 5005 (RouterCode::DuplicateRoute).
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
 * $failure = \KaririCode\Router\Exception\DuplicateRouteException::forMethod('GET', '/users');
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::DuplicateRoute);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-001, ADR-010.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-9.1
 *
 * @api
 */
final class DuplicateRouteException extends ConfigurationException implements RouterException, RouteCompilationException
{
    /** The method of the route. */
    public private(set) string $method = '';

    /** The pattern of the route. */
    public private(set) string $pattern = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::DuplicateRoute, message: $message, previous: $previous);
    }

    public static function forMethod(string $method, string $pattern): self
    {
        $failure = new self(sprintf('A route for %s %s is already registered.', $method, self::quote($pattern)));
        $failure->method = $method;
        $failure->pattern = $pattern;

        return $failure;
    }
}
