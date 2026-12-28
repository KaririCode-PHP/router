<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A constraint a route cannot use: a custom expression of a parameter, a
 * scheme or a host pattern.
 *
 * Each named constructor states one rule; the pattern is `$pattern`, the
 * parameter `$parameter` and the host `$host`, whichever the rule concerns.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Configuration, code 5007
 * (RouterCode::InvalidConstraint). Its private constructor fixes the code;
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
 * $failure = \KaririCode\Router\Exception\InvalidRouteConstraintException::emptyExpression('/users/{id}', 'id');
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::InvalidConstraint);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-004, ADR-005, ADR-010.
 *
 * @see https://www.php.net/manual/en/reference.pcre.pattern.syntax.php
 *
 * @api
 */
final class InvalidRouteConstraintException extends ConfigurationException implements RouterException, RouteCompilationException
{
    /** The pattern of the route, when the rule concerns it. */
    public private(set) ?string $pattern = null;

    /** The parameter whose expression breaks the rule. */
    public private(set) ?string $parameter = null;

    /** The host pattern that breaks the rule, for hostMalformed(). */
    public private(set) ?string $host = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::InvalidConstraint, message: $message, previous: $previous);
    }

    public static function emptyExpression(string $pattern, string $parameter): self
    {
        $failure = new self(sprintf('Route %s has an invalid constraint for %s: the expression is empty.', self::quote($pattern), self::quote($parameter)));
        $failure->pattern = $pattern;
        $failure->parameter = $parameter;

        return $failure;
    }

    public static function backtrackingVerb(string $pattern, string $parameter): self
    {
        $failure = new self(sprintf('Route %s has an invalid constraint for %s: backtracking verbs such as (*MARK) are reserved for the matcher.', self::quote($pattern), self::quote($parameter)));
        $failure->pattern = $pattern;
        $failure->parameter = $parameter;

        return $failure;
    }

    public static function uncompilableExpression(string $pattern, string $parameter): self
    {
        $failure = new self(sprintf('Route %s has an invalid constraint for %s: PCRE cannot compile it (write a "#" as \\#).', self::quote($pattern), self::quote($parameter)));
        $failure->pattern = $pattern;
        $failure->parameter = $parameter;

        return $failure;
    }

    public static function capturingGroup(string $pattern, string $parameter): self
    {
        $failure = new self(sprintf('Route %s has an invalid constraint for %s: it has a capturing group; group with (?:...).', self::quote($pattern), self::quote($parameter)));
        $failure->pattern = $pattern;
        $failure->parameter = $parameter;

        return $failure;
    }

    public static function schemeNotLowercase(string $pattern): self
    {
        $failure = new self(sprintf('Route %s has an invalid constraint for "scheme": a scheme is written as RFC 3986 defines it, in lowercase, such as https.', self::quote($pattern)));
        $failure->pattern = $pattern;

        return $failure;
    }

    public static function hostMalformed(string $host): self
    {
        $failure = new self(sprintf('Host pattern %s is invalid: a host is labels joined by ".", each made of letters, digits, "-" and {name} placeholders, or a lone "*".', self::quote($host)));
        $failure->host = $host;

        return $failure;
    }
}
