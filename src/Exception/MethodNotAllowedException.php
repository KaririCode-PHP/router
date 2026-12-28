<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\NotFoundException;

/**
 * The request path exists, but no route on it accepts the request method.
 * It carries the methods the path accepts, which an HTTP edge sends in the
 * Allow header of its 405 response; an edge that does not know this class
 * answers 404, which is still true for that method.
 *
 * The message lists the accepted methods, which come from the route
 * definitions, and never the method the client sent (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family NotFound, code 5011 (RouterCode::MethodNotAllowed). Its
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
 * $failure = \KaririCode\Router\Exception\MethodNotAllowedException::allowing(['GET']);
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::MethodNotAllowed);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-007, ADR-010.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-15.5.6
 *
 * @api
 */
final class MethodNotAllowedException extends NotFoundException implements RouterException
{
    /**
     * The uppercase methods the path accepts, in registration order.
     *
     * @var list<string>
     */
    public private(set) array $allowedMethods = [];

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::MethodNotAllowed, message: $message, previous: $previous);
    }

    /**
     * @param non-empty-list<string> $allowedMethods
     */
    public static function allowing(array $allowedMethods): self
    {
        $failure = new self(sprintf('The request path does not accept the request method; it accepts %s.', implode(', ', $allowedMethods)));
        $failure->allowedMethods = $allowedMethods;

        return $failure;
    }
}
