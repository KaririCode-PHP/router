<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A route CachedMatcher cannot write into the compiled table.
 *
 * Each named constructor states one rule; the pattern is `$pattern`.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Configuration, code 5040 (RouterCode::UncacheableRoute).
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
 * $failure = \KaririCode\Router\Exception\UncacheableRouteException::closureHandler('/users');
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::UncacheableRoute);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-003, ADR-010.
 *
 * @see https://www.php.net/manual/en/function.var-export.php
 *
 * @api
 */
final class UncacheableRouteException extends ConfigurationException implements RouterException, RouteCompilationException
{
    /** The pattern of the route. */
    public private(set) string $pattern = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::UncacheableRoute, message: $message, previous: $previous);
    }

    public static function closureHandler(string $pattern): self
    {
        $failure = new self(sprintf('Route %s cannot be written to the route cache: a Closure handler cannot be written out; use a string or a [class, method] pair.', self::quote($pattern)));
        $failure->pattern = $pattern;

        return $failure;
    }

    public static function metadataNotExportable(string $pattern): self
    {
        $failure = new self(sprintf('Route %s cannot be written to the route cache: its metadata holds a value other than a scalar, null or an array of those.', self::quote($pattern)));
        $failure->pattern = $pattern;

        return $failure;
    }
}
