<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A CachedMatcher asked to compile a matcher that is not a
 * CompositeRouteMatcher.
 *
 * Nothing varies.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Configuration, code 5041
 * (RouterCode::UncacheableMatcher). Its private constructor fixes the code;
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
 * $failure = \KaririCode\Router\Exception\UncacheableMatcherException::notComposite();
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::UncacheableMatcher);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-003, ADR-010.
 *
 * @see https://www.php.net/manual/en/book.opcache.php
 *
 * @api
 */
final class UncacheableMatcherException extends ConfigurationException implements RouterException, RouteCompilationException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::UncacheableMatcher, message: $message, previous: $previous);
    }

    public static function notComposite(): self
    {
        return new self('CachedMatcher can compile the table only from a CompositeRouteMatcher.');
    }
}
