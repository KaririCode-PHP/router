<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A route pattern the registry cannot compile: it breaks a rule of the
 * pattern syntax or of the registry.
 *
 * Each named constructor states one rule; the pattern is `$pattern`, an
 * identifier the application wrote.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Configuration, code 5000 (RouterCode::InvalidPattern).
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
 * $failure = \KaririCode\Router\Exception\InvalidRoutePatternException::notRooted('users');
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::InvalidPattern);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-004, ADR-010.
 *
 * @see https://www.php.net/manual/en/reference.pcre.pattern.syntax.php
 *
 * @api
 */
final class InvalidRoutePatternException extends ConfigurationException implements RouterException, RouteCompilationException
{
    /** The pattern that breaks the rule. */
    public private(set) string $pattern = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::InvalidPattern, message: $message, previous: $previous);
    }

    public static function notRooted(string $pattern): self
    {
        $failure = new self(sprintf('Route pattern %s is invalid: a registered pattern starts with "/".', self::quote($pattern)));
        $failure->pattern = $pattern;

        return $failure;
    }

    public static function endsWithSlash(string $pattern): self
    {
        $failure = new self(sprintf('Route pattern %s is invalid: a pattern does not end with "/" when the registry normalizes trailing slashes.', self::quote($pattern)));
        $failure->pattern = $pattern;

        return $failure;
    }

    public static function optionalPartNotAtEnd(string $pattern): self
    {
        $failure = new self(sprintf('Route pattern %s is invalid: optional parts sit at the end and nest, as in /archive[/{year}[/{month}]].', self::quote($pattern)));
        $failure->pattern = $pattern;

        return $failure;
    }

    public static function unopenedBracket(string $pattern): self
    {
        $failure = new self(sprintf('Route pattern %s is invalid: a "]" has no "[" to close.', self::quote($pattern)));
        $failure->pattern = $pattern;

        return $failure;
    }

    public static function unclosedOptionalPart(string $pattern): self
    {
        $failure = new self(sprintf('Route pattern %s is invalid: every "[" closes with a "]" and an optional part holds text or a placeholder.', self::quote($pattern)));
        $failure->pattern = $pattern;

        return $failure;
    }

    public static function strayBrace(string $pattern): self
    {
        $failure = new self(sprintf('Route pattern %s is invalid: a brace is not part of a {name}, {name:type} or {name:regex(...)} placeholder.', self::quote($pattern)));
        $failure->pattern = $pattern;

        return $failure;
    }

    public static function malformedPlaceholder(string $pattern): self
    {
        $failure = new self(sprintf('Route pattern %s is invalid: a placeholder must read {name}, {name:type} or {name:regex(...)}, and a name starts with a letter or "_".', self::quote($pattern)));
        $failure->pattern = $pattern;

        return $failure;
    }
}
