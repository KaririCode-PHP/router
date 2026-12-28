<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\ValidationException;

/**
 * A URL asked of a route without a value for one of its parameters, which
 * has no default either.
 *
 * The route is `$routeName` and the parameter `$parameter`.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Validation, code 5020 (RouterCode::MissingParameter).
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
 * $failure = \KaririCode\Router\Exception\MissingRouteParameterException::forRoute('users.show', 'id');
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::MissingParameter);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-007, ADR-010.
 *
 * @see https://www.rfc-editor.org/rfc/rfc3986#section-5.3
 *
 * @api
 */
final class MissingRouteParameterException extends ValidationException implements RouterException, UrlGenerationException
{
    /** The route the URL is for. */
    public private(set) string $routeName = '';

    /** The parameter without a value. */
    public private(set) string $parameter = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::MissingParameter, message: $message, previous: $previous);
    }

    public static function forRoute(string $routeName, string $parameter): self
    {
        $failure = new self(sprintf('Route %s needs a value for the parameter %s.', self::quote($routeName), self::quote($parameter)));
        $failure->routeName = $routeName;
        $failure->parameter = $parameter;

        return $failure;
    }
}
