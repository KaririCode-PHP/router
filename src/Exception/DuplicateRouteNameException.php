<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A second route with a name the registry already holds.
 *
 * The name is `$name`.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Configuration, code 5006
 * (RouterCode::DuplicateRouteName). Its private constructor fixes the code;
 * each named constructor states one rule and builds the failure itself, so
 * getFile() and getLine() name the line that called it.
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
 * $failure = \KaririCode\Router\Exception\DuplicateRouteNameException::named('users.show');
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::DuplicateRouteName);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-001, ADR-010.
 *
 * @see https://www.rfc-editor.org/rfc/rfc3986#section-5.3
 *
 * @api
 */
final class DuplicateRouteNameException extends ConfigurationException implements RouterException, RouteCompilationException
{
    /** The name of the route. */
    public private(set) string $name = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::DuplicateRouteName, message: $message, previous: $previous);
    }

    public static function named(string $name): self
    {
        $failure = new self(sprintf('A route named %s is already registered.', self::quote($name)));
        $failure->name = $name;

        return $failure;
    }
}
