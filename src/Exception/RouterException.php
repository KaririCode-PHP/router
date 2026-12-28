<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\ErrorCode;

/**
 * Every failure the router throws: catch it to handle any of them in one
 * place, then branch on `$errorCode`, a RouterCode case, or on the
 * interface of its block (RouteCompilationException, RouteCacheException,
 * RouteFileException, UrlGenerationException).
 *
 * Each failure is a final class on the kariricode/exception base of its
 * family, so an edge that knows nothing of the router still maps it
 * through the kariricode/contract family the base implements
 * (Configuration, NotFound, Validation or Runtime).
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
 * $failure = \KaririCode\Router\Exception\RouteNotFoundException::forRequest();
 * assert($failure instanceof \KaririCode\Router\Exception\RouterException);
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::RouteNotFound);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-007, ADR-010.
 *
 * @see https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1
 *
 * @since 6.0.0
 *
 * @api
 */
interface RouterException extends \Throwable
{
    /** The RouterCode case of the failure; `getCode()` is its integer. */
    public ErrorCode $errorCode { get; }
}
