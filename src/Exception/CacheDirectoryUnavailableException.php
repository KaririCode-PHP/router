<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * A route cache directory that does not exist and cannot be created.
 *
 * The directory is `$directory`; the error of the filesystem stays the
 * previous exception.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Runtime, code 5045
 * (RouterCode::CacheDirectoryUnavailable). Its private constructor fixes
 * the code; each named constructor states one rule and builds the failure
 * itself, so getFile() and getLine() name the line that called it.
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
 * $failure = \KaririCode\Router\Exception\CacheDirectoryUnavailableException::at('routes');
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::CacheDirectoryUnavailable);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-003, ADR-010.
 *
 * @see https://www.php.net/manual/en/function.mkdir.php
 *
 * @api
 */
final class CacheDirectoryUnavailableException extends RuntimeException implements RouterException, RouteCacheException
{
    /** The directory of the route cache. */
    public private(set) string $directory = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::CacheDirectoryUnavailable, message: $message, previous: $previous);
    }

    public static function at(string $directory, ?\Throwable $previous = null): self
    {
        $failure = new self(sprintf('The route cache directory %s does not exist and cannot be created.', self::quote($directory)), $previous);
        $failure->directory = $directory;

        return $failure;
    }
}
