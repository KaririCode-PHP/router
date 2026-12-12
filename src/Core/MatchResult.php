<?php

declare(strict_types=1);

namespace KaririCode\Router\Core;

use Closure;
use KaririCode\Router\ValueObject\RouteParameters;

/**
 * What a successful match hands the dispatcher: the route, the parameters
 * taken from the path with the route's defaults, and the middleware to run
 * around the handler, outermost first.
 *
 * Two results are not plain matches (ADR-006). With $redirectTo set, the
 * path matched only in its other trailing-slash spelling: answer with a
 * redirect to $redirectTo and do not run the handler. With $isFallback
 * set, no route has the path and the route is the registry's fallback:
 * run it, and answer as a 404 would.
 *
 * Preconditions: built by a matcher or the registry; $middleware is the
 * route's own list, group middleware already prepended when the route was
 * registered.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $result = $router->match('GET', '/users/42');
 *     if ($result->redirectTo !== null) {
 *         return $redirect->to($result->redirectTo);
 *     }
 *     $handler = $resolver->resolve($result->handler());
 *     $response = $pipeline->execute($middleware, $handler, ['id' => $result->parameters->getInt('id')]);
 *
 * References: SPEC-001 §4 (match result); ADR-001; ADR-006 (redirect and
 * fallback results).
 *
 * @see https://www.rfc-editor.org/rfc/rfc3986#section-3.3
 *
 * @api
 */
final readonly class MatchResult
{
    public RouteParameters $parameters;

    /**
     * @param array<string, string> $rawParameters
     * @param list<string>          $middleware
     * @param ?string               $redirectTo    The path to redirect to, when only the other trailing-slash spelling matched
     * @param bool                  $isFallback    True when no route has the path and $route is the registry's fallback
     */
    public function __construct(
        public RouteEntry $route,
        array $rawParameters = [],
        public array $middleware = [],
        public ?string $redirectTo = null,
        public bool $isFallback = false,
    ) {
        $this->parameters = new RouteParameters($rawParameters);
    }

    /**
     * @return string|array{0: string, 1: string}|Closure
     */
    public function handler(): string|array|Closure
    {
        return $this->route->handler;
    }

    public function routeName(): ?string
    {
        return $this->route->name;
    }
}
