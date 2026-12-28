<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

/**
 * A route table the cache could not store (5045-5046).
 *
 * Implemented by CacheDirectoryUnavailableException,
 * CacheWriteFailedException. Since 6.0.0 it is an interface: each failure
 * is its own final class (ADR-010), and a catch of this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface; no state.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * $failure = \KaririCode\Router\Exception\CacheWriteFailedException::toCacheKey('router.routes');
 * assert($failure instanceof \KaririCode\Router\Exception\RouteCacheException);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-007, ADR-010.
 *
 * @see https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1
 *
 * @api
 */
interface RouteCacheException extends RouterException {}
