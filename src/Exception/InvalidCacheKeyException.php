<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A PSR-16 key for the route table outside the characters every PSR-16
 * cache accepts.
 *
 * The key is `$key`, never part of the message.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Configuration, code 5042 (RouterCode::InvalidCacheKey).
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
 * $failure = \KaririCode\Router\Exception\InvalidCacheKeyException::outsidePortableSet('routes:v1');
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::InvalidCacheKey);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-003, ADR-009, ADR-010.
 *
 * @see https://www.php-fig.org/psr/psr-16/
 *
 * @api
 */
final class InvalidCacheKeyException extends ConfigurationException implements RouterException, RouteCompilationException
{
    /** The key that was refused. */
    public private(set) string $key = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::InvalidCacheKey, message: $message, previous: $previous);
    }

    public static function outsidePortableSet(string $key): self
    {
        $failure = new self('A route cache key needs 1 to 64 characters from A-Z, a-z, 0-9, "_" and ".", the set every PSR-16 cache accepts.');
        $failure->key = $key;

        return $failure;
    }
}
