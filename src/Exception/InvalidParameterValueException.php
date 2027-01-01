<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A URL asked of a route with a value that breaks the type of its
 * parameter.
 *
 * The route is `$routeName` and the parameter `$parameter`; the value,
 * which often comes from user data, stays out of the message and the
 * failure (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Validation, code 5022 (RouterCode::ConstraintViolation).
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
 * $failure = \KaririCode\Router\Exception\InvalidParameterValueException::forRoute('users.show', 'id');
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::ConstraintViolation);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-007, ADR-010.
 *
 * @see https://www.rfc-editor.org/rfc/rfc3986#section-5.3
 *
 * @api
 */
final class InvalidParameterValueException extends ValidationException implements RouterException, UrlGenerationException
{
    /** The route the URL is for. */
    public private(set) string $routeName = '';

    /** The parameter whose value breaks its type. */
    public private(set) string $parameter = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::ConstraintViolation, message: $message, previous: $previous);
    }

    public static function forRoute(string $routeName, string $parameter): self
    {
        $failure = new self(sprintf('The value for the parameter %s of route %s breaks its type.', self::quote($parameter), self::quote($routeName)));
        $failure->routeName = $routeName;
        $failure->parameter = $parameter;

        return $failure;
    }

    public static function leadsToAnotherPath(string $routeName, string $parameter): self
    {
        $failure = new self(sprintf('The value for the parameter %s of route %s makes a path segment "." or "..", which a browser resolves to another path.', self::quote($parameter), self::quote($routeName)));
        $failure->routeName = $routeName;
        $failure->parameter = $parameter;

        return $failure;
    }
}
