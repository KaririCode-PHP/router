<?php

declare(strict_types=1);

namespace KaririCode\Router\Contract;

use KaririCode\Router\Core\MatchResult;
use KaririCode\Router\Core\RouteEntry;
use KaririCode\Router\Exception\MethodNotAllowedException;
use KaririCode\Router\Exception\RouteNotFoundException;
use KaririCode\Router\ValueObject\MatchContext;

/**
 * Resolves a (method, path) pair to the route that serves it. Both are
 * plain strings, so an adapter for any protocol can call it without the
 * router knowing the protocol's request type (ARFA 1.3 P4).
 *
 * Preconditions: match() expects the path only, without query string;
 * implementations add a missing leading "/" and keep an extra one, so
 * "//users" is not "/users". A miss throws, because the
 * caller asked for a route it needs (get semantics); RouteMatcher::match()
 * is the nullable form. $context carries the request's host and scheme: a
 * route bound to either matches only when the context meets it, and the
 * default context, with neither, meets only unbound routes (ADR-005). An
 * implementation may answer a miss with a fallback result instead of
 * throwing, or a near miss with a redirect result (MatchResult::$isFallback
 * and $redirectTo, ADR-006).
 *
 * Thread-safety: an implementation is built during boot and then only
 * read; registering routes while requests are matched is not supported.
 *
 * Side effects: addRoute() changes the router's state; match() and
 * routes() do not.
 *
 * Example:
 *
 * ```php
 * $router = new \KaririCode\Router\Core\RouteRegistry();
 * $router->addRoute(new \KaririCode\Router\Core\RouteEntry(['GET'], '/health', 'HealthCheck'));
 * assert($router->match('GET', '/health')->handler() === 'HealthCheck');
 * ```
 *
 * References: ADR-002; ADR-005 (host and scheme); ADR-006 (trailing slash
 * and fallback); KaririCode Spec V4.3.3 §8.1 and errata E-036 (get throws,
 * find returns null); RFC 3986 §3.3.
 *
 * @see https://www.rfc-editor.org/rfc/rfc3986#section-3.3
 *
 * @api
 */
interface Router
{
    /**
     * @throws RouteNotFoundException    when no route has the path
     * @throws MethodNotAllowedException when the path exists for other methods only
     */
    public function match(string $method, string $uri, MatchContext $context = new MatchContext()): MatchResult;

    public function addRoute(RouteEntry $route): void;

    /**
     * @return list<RouteEntry> in registration order
     */
    public function routes(): array;
}
