<?php

declare(strict_types=1);

namespace KaririCode\Router\Core\Matcher;

use KaririCode\Router\Contract\RouteMatcher;
use KaririCode\Router\Core\MatchResult;
use KaririCode\Router\Core\RouteEntry;
use KaririCode\Router\ValueObject\MatchContext;

/**
 * The first tier of CompositeRouteMatcher: routes without placeholders, in
 * a hash map from path to method to route, so a literal path such as
 * /health resolves with one array lookup however many routes exist.
 *
 * Preconditions: add() ignores routes whose pattern has placeholders;
 * RegexMatcher serves those. Routes that share a method and a path differ
 * by host or scheme (ADR-005): the first one whose binding the context
 * meets wins, those bound to a host or a scheme before the others, each
 * group in registration order. When two routes claim the same method, path
 * and binding, the first one registered keeps it, as in RegexMatcher; the
 * registry rejects such a second route before it gets here.
 *
 * Thread-safety: written during boot, read afterwards.
 *
 * Side effects: add() changes the map.
 *
 * Example:
 *
 * ```php
 * $matcher = new \KaririCode\Router\Core\Matcher\StaticMatcher();
 * $matcher->add(new \KaririCode\Router\Core\RouteEntry(['GET', 'HEAD'], '/health', 'HealthCheck'));
 * assert($matcher->match('HEAD', '/health')?->handler() === 'HealthCheck');
 * ```
 *
 * References: ADR-001 (composite matching); ADR-005 (host and scheme);
 * SPEC-001 §5.1.
 *
 * @see https://www.php.net/manual/en/language.types.array.php
 *
 * @api
 */
final class StaticMatcher implements RouteMatcher
{
    /** @var array<string, array<string, non-empty-list<RouteEntry>>> path to uppercase method to routes, bound ones first */
    private array $routes = [];

    #[\Override]
    public function match(string $method, string $uri, MatchContext $context = new MatchContext()): ?MatchResult
    {
        foreach ($this->routes[$uri][strtoupper($method)] ?? [] as $route) {
            $host = $context->hostParameters($route->hostPattern, $route->scheme);

            if ($host !== null) {
                return new MatchResult(route: $route, rawParameters: [...$route->defaults, ...$host], middleware: $route->middleware);
            }
        }

        return null;
    }

    #[\Override]
    public function add(RouteEntry $route): void
    {
        if (!$route->compiledPattern->isStatic) {
            return;
        }

        foreach ($route->methods as $method) {
            $routes = [...$this->routes[$route->pattern][$method] ?? [], $route];
            usort($routes, static fn(RouteEntry $a, RouteEntry $b): int => $b->isBound() <=> $a->isBound());
            $this->routes[$route->pattern][$method] = $routes;
        }
    }

    #[\Override]
    public function allowedMethods(string $uri, MatchContext $context = new MatchContext()): array
    {
        $allowed = [];

        foreach ($this->routes[$uri] ?? [] as $method => $routes) {
            if (array_any($routes, static fn(RouteEntry $route): bool => $context->hostParameters($route->hostPattern, $route->scheme) !== null)) {
                $allowed[] = $method;
            }
        }

        return $allowed;
    }

    /**
     * The map, for CachedMatcher to write out.
     *
     * @return array<string, array<string, non-empty-list<RouteEntry>>>
     */
    public function exportMap(): array
    {
        return $this->routes;
    }
}
