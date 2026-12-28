<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\NotFoundException;

/**
 * No route accepts the request path. It belongs to the NotFound family of
 * kariricode/contract, so an edge that knows nothing of the router still
 * answers 404.
 *
 * The message never repeats the request's method or path, which the client
 * controls and may carry personal data (E-047); the caller already holds
 * both. A route name nobody registered is UnknownRouteNameException.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family NotFound, code 5010 (RouterCode::RouteNotFound). Its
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
 * $failure = \KaririCode\Router\Exception\RouteNotFoundException::forRequest();
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::RouteNotFound);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-001, ADR-007, ADR-010.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-15.5.5
 *
 * @api
 */
final class RouteNotFoundException extends NotFoundException implements RouterException
{
    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::RouteNotFound, message: $message, previous: $previous);
    }

    public static function forRequest(): self
    {
        return new self('No route matches the request method and path.');
    }
}
