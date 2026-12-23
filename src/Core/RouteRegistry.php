<?php

declare(strict_types=1);

namespace KaririCode\Router\Core;

use Closure;
use KaririCode\Router\Contract\RouteMatcher;
use KaririCode\Router\Contract\Router;
use KaririCode\Router\Core\Matcher\CompositeRouteMatcher;
use KaririCode\Router\Enum\TrailingSlashPolicy;
use KaririCode\Router\Exception\DuplicateRouteException;
use KaririCode\Router\Exception\DuplicateRouteNameException;
use KaririCode\Router\Exception\InvalidRoutePatternException;
use KaririCode\Router\Exception\MethodNotAllowedException;
use KaririCode\Router\Exception\RouteCompilationException;
use KaririCode\Router\Exception\RouteNotFoundException;
use KaririCode\Router\ValueObject\MatchContext;

/**
 * The application's routing table: routes are registered here during boot,
 * through the fluent methods, groups, loaders or addRoute(), and matched
 * here on every request. Matching is delegated to a RouteMatcher
 * (CompositeRouteMatcher unless another is given, CachedMatcher for a
 * cached table); the registry keeps the list, the names and the rules a
 * route must satisfy to enter it.
 *
 * Preconditions: addRoute() rejects, with RouteCompilationException, a
 * pattern that does not start with "/", a second route for a method,
 * pattern, host and scheme already registered (hosts compared without
 * case), and a second route with a name already taken: each would make one
 * route unreachable or one name ambiguous. Routes that differ only by host
 * or scheme coexist; the request's MatchContext picks one (ADR-005). The
 * fluent get() registers HEAD with GET (RFC 9110 §9.3.2). match() adds a
 * missing leading "/" and matches the path as given, without decoding,
 * then applies the TrailingSlashPolicy: Normalize drops trailing slashes
 * first (and addRoute() rejects a pattern ending with "/"), Redirect tries
 * the other spelling after a miss. A miss returns the fallback, when one
 * is set, instead of throwing RouteNotFoundException; a 405 always throws
 * (ADR-006). The policy and the fallback are not part of a cached route
 * table: set them on every boot. An extra leading "/" is part of the path:
 * "//users" neither matches "/users" nor redirects to it.
 *
 * Thread-safety: register during boot, then only match; the registry is
 * not synchronised.
 *
 * Side effects: registration changes the registry and its matcher; match()
 * changes nothing.
 *
 * Example:
 *
 *     $router = new RouteRegistry();
 *     $router->get('/users/{id:int}', [UserController::class, 'show'], 'users.show')
 *         ->group('/admin', static function (RouteGroup $admin): void {
 *             $admin->get('/stats', [AdminController::class, 'stats'], 'stats');
 *         }, middleware: ['auth.admin'], namePrefix: 'admin.');
 *
 *     $router->host('{tenant}.app.com', static function (RouteGroup $tenant): void {
 *         $tenant->get('/dashboard', [DashboardController::class, 'show'], 'dashboard');
 *     }, scheme: 'https');
 *
 *     $router->match('GET', '/users/42')->parameters->get('id'); // '42'
 *     $router->namedRoute('admin.stats')?->pattern;                // '/admin/stats'
 *     $router->match('GET', '/dashboard', new MatchContext('acme.app.com', 'https'))->parameters->get('tenant'); // 'acme'
 *
 *     $router->fallback([ErrorController::class, 'notFound']);
 *     $router->match('GET', '/missing')->isFallback; // true
 *
 * References: ADR-001, ADR-002, ADR-005, ADR-006; SPEC-001 §2; RFC 3986
 * §4.2 (a reference that starts with "//"); RFC 9110 §9.3.2 (HEAD).
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-9.3.2
 *
 * @api
 */
final class RouteRegistry implements Router
{
    /** @var list<RouteEntry> */
    private array $routes = [];

    /** @var array<string, RouteEntry> */
    private array $named = [];

    /** @var array<string, true> "METHOD pattern host scheme" of every registered route, the host lowercase */
    private array $claimed = [];

    /** What match() returns when no route has the path; null to throw RouteNotFoundException. */
    private ?RouteEntry $fallback = null;

    public function __construct(
        private readonly RouteMatcher $matcher = new CompositeRouteMatcher(),
        private readonly TrailingSlashPolicy $trailingSlash = TrailingSlashPolicy::Strict,
    ) {}

    /**
     * Registers a route for method strings of any protocol.
     *
     * @param list<string>                               $methods
     * @param string|array{0: string, 1: string}|Closure $handler
     * @param list<string>                               $middleware
     * @param array<string, string>                      $defaults
     * @param array<string, mixed>                       $metadata
     */
    public function route(
        array $methods,
        string $pattern,
        string|array|Closure $handler,
        ?string $name = null,
        array $middleware = [],
        array $defaults = [],
        array $metadata = [],
        ?string $host = null,
        ?string $scheme = null,
    ): self {
        $this->addRoute(new RouteEntry(methods: $methods, pattern: $pattern, handler: $handler, name: $name, middleware: $middleware, defaults: $defaults, metadata: $metadata, host: $host, scheme: $scheme));

        return $this;
    }

    /**
     * Registers GET and HEAD.
     *
     * @param string|array{0: string, 1: string}|Closure $handler
     * @param list<string>                               $middleware
     */
    public function get(string $pattern, string|array|Closure $handler, ?string $name = null, array $middleware = []): self
    {
        return $this->route(methods: ['GET', 'HEAD'], pattern: $pattern, handler: $handler, name: $name, middleware: $middleware);
    }

    /**
     * @param string|array{0: string, 1: string}|Closure $handler
     * @param list<string>                               $middleware
     */
    public function post(string $pattern, string|array|Closure $handler, ?string $name = null, array $middleware = []): self
    {
        return $this->route(methods: ['POST'], pattern: $pattern, handler: $handler, name: $name, middleware: $middleware);
    }

    /**
     * @param string|array{0: string, 1: string}|Closure $handler
     * @param list<string>                               $middleware
     */
    public function put(string $pattern, string|array|Closure $handler, ?string $name = null, array $middleware = []): self
    {
        return $this->route(methods: ['PUT'], pattern: $pattern, handler: $handler, name: $name, middleware: $middleware);
    }

    /**
     * @param string|array{0: string, 1: string}|Closure $handler
     * @param list<string>                               $middleware
     */
    public function patch(string $pattern, string|array|Closure $handler, ?string $name = null, array $middleware = []): self
    {
        return $this->route(methods: ['PATCH'], pattern: $pattern, handler: $handler, name: $name, middleware: $middleware);
    }

    /**
     * @param string|array{0: string, 1: string}|Closure $handler
     * @param list<string>                               $middleware
     */
    public function delete(string $pattern, string|array|Closure $handler, ?string $name = null, array $middleware = []): self
    {
        return $this->route(methods: ['DELETE'], pattern: $pattern, handler: $handler, name: $name, middleware: $middleware);
    }

    /**
     * Registers the routes $define adds to a group that prefixes their
     * patterns, prepends middleware and prefixes their names.
     *
     * @param callable(RouteGroup): void $define
     * @param list<string>               $middleware
     */
    public function group(string $prefix, callable $define, array $middleware = [], ?string $namePrefix = null): self
    {
        $group = new RouteGroup(prefix: $prefix, middleware: $middleware, namePrefix: $namePrefix);
        $define($group);

        foreach ($group->resolve() as $route) {
            $this->addRoute($route);
        }

        return $this;
    }

    /**
     * Registers the routes $define adds, bound to $host and, when given,
     * $scheme; a route that names its own host or scheme keeps it (ADR-005).
     *
     * @param callable(RouteGroup): void $define
     */
    public function host(string $host, callable $define, ?string $scheme = null): self
    {
        $group = new RouteGroup();
        $define($group);

        foreach ($group->resolve() as $route) {
            $this->addRoute($route->withInheritedHost($host, $scheme));
        }

        return $this;
    }

    /**
     * Sets what match() returns, flagged isFallback, when no route has the
     * path: a 404 page or an API error, without a try/catch around match().
     * The fallback answers every method and is not a registered route, so
     * routes() and allowedMethods() never show it; a later call replaces it.
     *
     * @param string|array{0: string, 1: string}|Closure $handler
     * @param list<string>                               $middleware
     */
    public function fallback(string|array|Closure $handler, array $middleware = []): self
    {
        $this->fallback = new RouteEntry(methods: ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], pattern: '/', handler: $handler, middleware: $middleware);

        return $this;
    }

    /**
     * @throws RouteCompilationException when the pattern does not start with "/" or, under Normalize, ends with it,
     *                                   or the route or its name is taken
     */
    #[\Override]
    public function addRoute(RouteEntry $route): void
    {
        $this->admit($route);
        $this->matcher->add($route);
        $this->routes[] = $route;

        foreach ($route->methods as $method) {
            $this->claimed[self::claim($method, $route)] = true;
        }

        if ($route->name !== null) {
            $this->named[$route->name] = $route;
        }
    }

    #[\Override]
    public function match(string $method, string $uri, MatchContext $context = new MatchContext()): MatchResult
    {
        $path = $this->pathOf($uri);
        $result = $this->matcher->match(method: $method, uri: $path, context: $context);

        if ($result !== null) {
            return $result;
        }

        $allowed = $this->matcher->allowedMethods($path, $context);

        if ($allowed !== []) {
            throw MethodNotAllowedException::allowing($allowed);
        }

        return $this->redirect(method: $method, path: $path, context: $context)
            ?? $this->fallbackResult()
            ?? throw RouteNotFoundException::forRequest();
    }

    #[\Override]
    public function routes(): array
    {
        return $this->routes;
    }

    /** The route registered under $name, or null: the find() form for URL generation. */
    public function namedRoute(string $name): ?RouteEntry
    {
        return $this->named[$name] ?? null;
    }

    /**
     * @throws RouteCompilationException when the route breaks a rule of the registry
     */
    private function admit(RouteEntry $route): void
    {
        if (!str_starts_with($route->pattern, '/')) {
            throw InvalidRoutePatternException::notRooted($route->pattern);
        }

        if ($this->trailingSlash === TrailingSlashPolicy::Normalize && $route->pattern !== '/' && str_ends_with($route->pattern, '/')) {
            throw InvalidRoutePatternException::endsWithSlash($route->pattern);
        }

        foreach ($route->methods as $method) {
            if (isset($this->claimed[self::claim($method, $route)])) {
                throw DuplicateRouteException::forMethod($method, $route->pattern);
            }
        }

        if ($route->name !== null && isset($this->named[$route->name])) {
            throw DuplicateRouteNameException::named($route->name);
        }
    }

    /**
     * The path to match: a leading "/" added only when it is missing and, under Normalize, trailing slashes
     * dropped (the root stays "/"). An extra leading "/" stays: whoever reads the request's path sees it too.
     */
    private function pathOf(string $uri): string
    {
        $path = str_starts_with($uri, '/') ? $uri : '/' . $uri;

        if ($this->trailingSlash !== TrailingSlashPolicy::Normalize) {
            return $path;
        }

        $trimmed = rtrim($path, '/');

        return $trimmed === '' ? '/' : $trimmed;
    }

    /**
     * Under Redirect, the route the other trailing-slash spelling of $path matches, with that spelling to redirect
     * to; none for a path that starts with "//", which a browser would read as another host (RFC 3986 §4.2).
     */
    private function redirect(string $method, string $path, MatchContext $context): ?MatchResult
    {
        if ($this->trailingSlash !== TrailingSlashPolicy::Redirect || $path === '/' || str_starts_with($path, '//')) {
            return null;
        }

        $target = str_ends_with($path, '/') ? rtrim($path, '/') : $path . '/';
        $result = $this->matcher->match(method: $method, uri: $target, context: $context);

        return $result === null ? null : new MatchResult(route: $result->route, rawParameters: $result->parameters->all(), middleware: $result->middleware, redirectTo: $target);
    }

    private function fallbackResult(): ?MatchResult
    {
        return $this->fallback === null ? null : new MatchResult(route: $this->fallback, rawParameters: [], middleware: $this->fallback->middleware, isFallback: true);
    }

    /** The key that makes a method, pattern, host and scheme one route: hosts compare without case (RFC 4343). */
    private static function claim(string $method, RouteEntry $route): string
    {
        return sprintf('%s %s %s %s', $method, $route->pattern, strtolower($route->host ?? ''), $route->scheme ?? '');
    }
}
