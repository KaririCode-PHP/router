<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A route file that does not return an array of route definitions.
 *
 * The path is `$path`.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Configuration, code 5051 (RouterCode::RouteFileInvalid).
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
 * $failure = \KaririCode\Router\Exception\RouteFileNotAnArrayException::at('routes.php');
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::RouteFileInvalid);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-007, ADR-010.
 *
 * @see https://www.php.net/manual/en/function.require.php
 *
 * @api
 */
final class RouteFileNotAnArrayException extends ConfigurationException implements RouterException, RouteFileException
{
    /** The route file. */
    public private(set) string $path = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::RouteFileInvalid, message: $message, previous: $previous);
    }

    public static function at(string $path): self
    {
        $failure = new self(sprintf('Route file %s must return an array of route definitions.', self::quote($path)));
        $failure->path = $path;

        return $failure;
    }
}
