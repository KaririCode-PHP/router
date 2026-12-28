<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A constraint, through where(), on a parameter the route pattern does not
 * have.
 *
 * The pattern is `$pattern` and the parameter `$parameter`.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Configuration, code 5008 (RouterCode::UnknownParameter).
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
 * $failure = \KaririCode\Router\Exception\UnknownRouteParameterException::named('/users/{id}', 'slug');
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::UnknownParameter);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-004, ADR-010.
 *
 * @see https://www.php.net/manual/en/reference.pcre.pattern.syntax.php
 *
 * @api
 */
final class UnknownRouteParameterException extends ConfigurationException implements RouterException, RouteCompilationException
{
    /** The pattern of the route. */
    public private(set) string $pattern = '';

    /** The parameter the pattern does not have. */
    public private(set) string $parameter = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::UnknownParameter, message: $message, previous: $previous);
    }

    public static function named(string $pattern, string $parameter): self
    {
        $failure = new self(sprintf('Route pattern %s has no parameter %s.', self::quote($pattern), self::quote($parameter)));
        $failure->pattern = $pattern;
        $failure->parameter = $parameter;

        return $failure;
    }
}
