<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

/**
 * A route the registry or the route cache refuses: its pattern, methods,
 * handler, constraints or name break a rule, or the cache cannot hold it
 * (5000-5008, 5040-5042). Every class of the block implements it, so one
 * catch takes them all at boot.
 *
 * Implemented by DuplicateRouteException, DuplicateRouteNameException,
 * DuplicateRouteParameterException, InvalidCacheKeyException,
 * InvalidRouteConstraintException, InvalidRouteHandlerException,
 * InvalidRouteMethodException, InvalidRoutePatternException,
 * UncacheableMatcherException, UncacheableRouteException,
 * UnknownParameterTypeException, UnknownRouteParameterException. Since
 * 6.0.0 it is an interface: each failure is its own final class (ADR-010),
 * and a catch of this name keeps working.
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
 * $failure = \KaririCode\Router\Exception\InvalidRouteMethodException::forRoute('/health');
 * assert($failure instanceof \KaririCode\Router\Exception\RouteCompilationException);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-007, ADR-010.
 *
 * @see https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1
 *
 * @api
 */
interface RouteCompilationException extends RouterException {}
