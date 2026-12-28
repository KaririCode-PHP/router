<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * A route table the cache refused to store: a file that could not be
 * written, or a PSR-16 key the cache refused.
 *
 * Each named constructor states where the write went: the file `$path` or
 * the PSR-16 key `$cacheKey`; the error behind it stays the previous
 * exception.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Runtime, code 5046 (RouterCode::CacheWriteFailed). Its
 * private constructor fixes the code; each named constructor states one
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
 * $failure = \KaririCode\Router\Exception\CacheWriteFailedException::toCacheKey('router.routes');
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::CacheWriteFailed);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-003, ADR-009, ADR-010.
 *
 * @see https://www.php-fig.org/psr/psr-16/
 *
 * @api
 */
final class CacheWriteFailedException extends RuntimeException implements RouterException, RouteCacheException
{
    /** The file of the route cache, for toFile(). */
    public private(set) ?string $path = null;

    /** The PSR-16 key, for toCacheKey(). */
    public private(set) ?string $cacheKey = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::CacheWriteFailed, message: $message, previous: $previous);
    }

    public static function toFile(string $path, ?\Throwable $previous = null): self
    {
        $failure = new self(sprintf('The route cache at %s could not be written.', self::quote($path)), $previous);
        $failure->path = $path;

        return $failure;
    }

    public static function toCacheKey(string $cacheKey): self
    {
        $failure = new self(sprintf('The route cache under the PSR-16 key %s could not be written.', self::quote($cacheKey)));
        $failure->cacheKey = $cacheKey;

        return $failure;
    }
}
