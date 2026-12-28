<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

/**
 * A URL RouteUrlGenerator cannot build: an unknown route name (5021), a
 * parameter without a value (5020) or a value that breaks its type (5022).
 *
 * Implemented by InvalidParameterValueException,
 * MissingRouteParameterException, UnknownRouteNameException. Since 6.0.0 it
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
 * $failure = \KaririCode\Router\Exception\UnknownRouteNameException::named('missing');
 * assert($failure instanceof \KaririCode\Router\Exception\UrlGenerationException);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-007, ADR-010.
 *
 * @see https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1
 *
 * @api
 */
interface UrlGenerationException extends RouterException {}
