<?php

declare(strict_types=1);

namespace KaririCode\Router\Core;

use KaririCode\Router\Contract\MatchObserver;
use KaririCode\Router\Contract\Router;
use KaririCode\Router\Exception\MethodNotAllowedException;
use KaririCode\Router\Exception\RouteNotFoundException;
use KaririCode\Router\ValueObject\MatchContext;

/**
 * A Router that times every match on the monotonic clock and reports the
 * outcome to a MatchObserver, then returns the result or rethrows the miss
 * unchanged. Observability is opt-in: a plain RouteRegistry pays nothing
 * for it.
 *
 * Preconditions: wrap the router after its routes are registered, or
 * register through either object: addRoute() is forwarded. A fallback
 * result is returned and reported as a miss with RouteNotFoundException,
 * since no route had the path (ADR-006); a redirect result is a match.
 *
 * Thread-safety: keeps no state of its own.
 *
 * Side effects: one observer notification per match.
 *
 * Example:
 *
 * ```php
 * $registry = new \KaririCode\Router\Core\RouteRegistry();
 * $registry->get('/health', 'HealthCheck');
 * $observer = new \KaririCode\Router\Core\MatchStatistics();
 * $router = new \KaririCode\Router\Core\ObservedRouter($registry, $observer);
 * assert($router->match('GET', '/health')->handler() === 'HealthCheck');
 * assert($observer->matches === 1);
 * ```
 *
 * References: ARFA 1.3 P5 (continuous observability); ADR-006; ADR-009;
 * GoF Decorator.
 *
 * @see https://www.php.net/manual/en/function.hrtime.php
 *
 * @api
 */
final readonly class ObservedRouter implements Router
{
    public function __construct(
        private Router $router,
        private MatchObserver $observer,
    ) {}

    #[\Override]
    public function match(string $method, string $uri, MatchContext $context = new MatchContext()): MatchResult
    {
        $started = self::now();

        try {
            $result = $this->router->match(method: $method, uri: $uri, context: $context);
        } catch (RouteNotFoundException|MethodNotAllowedException $failure) {
            $this->observer->routeMissed(method: $method, failure: $failure, durationNs: self::since($started));

            throw $failure;
        }

        if ($result->isFallback) {
            $this->observer->routeMissed(method: $method, failure: RouteNotFoundException::forRequest(), durationNs: self::since($started));

            return $result;
        }

        $this->observer->routeMatched($result, self::since($started));

        return $result;
    }

    #[\Override]
    public function addRoute(RouteEntry $route): void
    {
        $this->router->addRoute($route);
    }

    #[\Override]
    public function routes(): array
    {
        return $this->router->routes();
    }

    /** Monotonic nanoseconds; hrtime() is a float only where an int would overflow. */
    private static function now(): int
    {
        return (int) hrtime(true);
    }

    private static function since(int $started): int
    {
        return self::now() - $started;
    }
}
