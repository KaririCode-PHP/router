<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

/**
 * A route file or a route definition array ArrayRouteLoader cannot read
 * (5050-5052).
 *
 * Implemented by InvalidRouteDefinitionException,
 * RouteFileMissingException, RouteFileNotAnArrayException. Since 6.0.0 it
 * is an interface: each failure is its own final class (ADR-010), and a
 * catch of this name keeps working.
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
 * $failure = \KaririCode\Router\Exception\RouteFileMissingException::at('routes.php');
 * assert($failure instanceof \KaririCode\Router\Exception\RouteFileException);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-007, ADR-010.
 *
 * @see https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1
 *
 * @api
 */
interface RouteFileException extends RouterException {}
