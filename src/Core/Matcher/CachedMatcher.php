<?php

declare(strict_types=1);

namespace KaririCode\Router\Core\Matcher;

use Closure;
use KaririCode\Router\Contract\RouteCacheStore;
use KaririCode\Router\Contract\RouteMatcher;
use KaririCode\Router\Core\MatchResult;
use KaririCode\Router\Core\RouteEntry;
use KaririCode\Router\Exception\RouteCacheException;
use KaririCode\Router\Exception\RouteCompilationException;
use KaririCode\Router\Exception\UncacheableMatcherException;
use KaririCode\Router\Exception\UncacheableRouteException;
use KaririCode\Router\ValueObject\HostPattern;
use KaririCode\Router\ValueObject\MatchContext;

/**
 * Serves matches from a compiled route table kept in a RouteCacheStore, so
 * a process that finds the table neither compiles patterns nor builds the
 * combined expressions. warm() compiles the table from a
 * CompositeRouteMatcher, typically in a deploy step; until a table exists,
 * every call goes to the inner matcher.
 *
 * The table holds the static map and the combined expressions with the
 * routes as plain arrays, plus a checksum of those routes; host and scheme
 * bindings are kept per route and applied as the live matchers apply them
 * (ADR-005), compiling a route's host only when the table reaches it. When
 * the inner
 * matcher has routes of its own, the table is used only if its checksum
 * matches them, so a table left behind by an older deploy is ignored
 * instead of serving old routes. An application that skips registering
 * routes when isCached() is true gets the full saving, but then nothing is
 * compared: clear() and warm() the table in every deploy, or the routes of
 * the earlier one stay in service.
 *
 * Preconditions: warm() needs a CompositeRouteMatcher as the inner matcher,
 * handlers that are strings or [class, method] pairs (a Closure cannot be
 * written out) and metadata of scalars, null and arrays; it throws
 * RouteCompilationException otherwise. A matched route is rebuilt from the
 * table, which compiles that one pattern again.
 *
 * Thread-safety: the store replaces the table atomically; an instance loads
 * it once and keeps it for its lifetime.
 *
 * Side effects: warm() and clear() write to the store; match() may read it
 * once.
 *
 * Example:
 *
 * ```php
 * // Use the documentation checkout's isolated in-memory route-cache fixture.
 * $store = new \KaririCode\Router\Tests\Fixture\InMemoryRouteCacheStore();
 * $matcher = new \KaririCode\Router\Core\Matcher\CachedMatcher(new \KaririCode\Router\Core\Matcher\CompositeRouteMatcher(), $store);
 * $matcher->add(new \KaririCode\Router\Core\RouteEntry(['GET'], '/health', 'HealthCheck'));
 * $matcher->warm();
 * assert($store->saves === 1);
 * assert($matcher->match('GET', '/health')?->handler() === 'HealthCheck');
 * ```
 *
 * References: ADR-003 (route caching); SPEC-001 §5.3; the cached
 * dispatchers of nikic/FastRoute and Symfony's CompiledUrlMatcher.
 *
 * @see https://www.php.net/manual/en/book.opcache.php
 *
 * @psalm-type CachedRoute = array{methods: non-empty-list<string>, pattern: string, handler: string|array{0: string, 1: string}, name: ?string, middleware: list<string>, defaults: array<string, string>, metadata: array<string, mixed>, host: ?string, scheme: ?string}
 * @psalm-type CompiledTable = array{format: int, checksum: string, static: array<string, array<string, non-empty-list<CachedRoute>>>, dynamic: array<string, list<array{regex: non-empty-string, routes: non-empty-list<CachedRoute>}>>}
 *
 * @api
 */
final class CachedMatcher implements RouteMatcher
{
    /** Version of the table layout; a table of another version is ignored. 2: routes per static path and method are a list, bound ones first (4.2). */
    private const int FORMAT = 2;

    /** @var CompiledTable|null */
    private ?array $table = null;

    private bool $loaded = false;

    public function __construct(
        private readonly RouteMatcher $inner,
        private readonly RouteCacheStore $store,
    ) {}

    #[\Override]
    public function match(string $method, string $uri, MatchContext $context = new MatchContext()): ?MatchResult
    {
        $table = $this->table();

        return $table === null ? $this->inner->match(method: $method, uri: $uri, context: $context) : self::matchTable(table: $table, method: strtoupper($method), uri: $uri, context: $context);
    }

    #[\Override]
    public function add(RouteEntry $route): void
    {
        $this->inner->add($route);
        $this->forget();
    }

    #[\Override]
    public function allowedMethods(string $uri, MatchContext $context = new MatchContext()): array
    {
        $table = $this->table();

        return $table === null ? $this->inner->allowedMethods($uri, $context) : self::allowedFromTable(table: $table, uri: $uri, context: $context);
    }

    /**
     * Compiles the inner matcher's routes and saves the table.
     *
     * @throws RouteCompilationException when a route or the matcher cannot be written out
     * @throws RouteCacheException       when the store refuses the table
     */
    public function warm(): void
    {
        if (!$this->inner instanceof CompositeRouteMatcher) {
            throw UncacheableMatcherException::notComposite();
        }

        $this->store->save(self::compile($this->inner));
        $this->forget();
    }

    /**
     * Removes the stored table; matches go to the inner matcher again.
     *
     * @throws RouteCacheException when the store refuses the removal
     */
    public function clear(): void
    {
        $this->store->clear();
        $this->forget();
    }

    /** True when a table of this version, fresh for the inner routes, is stored. */
    public function isCached(): bool
    {
        return $this->table() !== null;
    }

    /**
     * @return CompiledTable|null
     */
    private function table(): ?array
    {
        if (!$this->loaded) {
            $this->loaded = true;
            $this->table = $this->freshTable($this->store->load());
        }

        return $this->table;
    }

    private function forget(): void
    {
        $this->loaded = false;
        $this->table = null;
    }

    /**
     * @param array<array-key, mixed>|null $data
     *
     * @return CompiledTable|null
     */
    private function freshTable(?array $data): ?array
    {
        if ($data === null || !self::hasTableLayout($data)) {
            return null;
        }

        if ($this->inner instanceof CompositeRouteMatcher && self::hasRoutes($this->inner) && self::checksumOrNull($this->inner) !== $data['checksum']) {
            return null;
        }

        /** @var CompiledTable $data hasTableLayout() checks the shape at run time; neither analyser carries that check into the array type (E-077). */
        return $data;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function hasTableLayout(array $data): bool
    {
        return ($data['format'] ?? null) === self::FORMAT
            && is_string($data['checksum'] ?? null)
            && is_array($data['static'] ?? null)
            && is_array($data['dynamic'] ?? null);
    }

    private static function hasRoutes(CompositeRouteMatcher $composite): bool
    {
        return $composite->staticMatcher->exportMap() !== [] || $composite->regexMatcher->exportRoutes() !== [];
    }

    /**
     * @return CompiledTable
     */
    private static function compile(CompositeRouteMatcher $composite): array
    {
        $static = [];
        $dynamic = [];

        foreach ($composite->staticMatcher->exportMap() as $uri => $methods) {
            foreach ($methods as $method => $routes) {
                $static[$uri][$method] = array_map(self::export(...), $routes);
            }
        }

        foreach ($composite->regexMatcher->exportCompiled() as $method => $chunks) {
            foreach ($chunks as $chunk) {
                $dynamic[$method][] = ['regex' => $chunk['regex'], 'routes' => array_map(self::export(...), $chunk['routes'])];
            }
        }

        return ['format' => self::FORMAT, 'checksum' => self::checksum($composite), 'static' => $static, 'dynamic' => $dynamic];
    }

    /**
     * A digest of every route as the table writes it, in matching order; a written route carries its methods,
     * host and scheme, so the lists need no keys.
     *
     * @throws RouteCompilationException when a route cannot be written out
     */
    private static function checksum(CompositeRouteMatcher $composite): string
    {
        $routes = [];

        foreach ($composite->staticMatcher->exportMap() as $methods) {
            foreach ($methods as $entries) {
                $routes[] = array_map(self::export(...), $entries);
            }
        }

        foreach ($composite->regexMatcher->exportRoutes() as $bindings) {
            foreach ($bindings as $entries) {
                $routes[] = array_map(self::export(...), $entries);
            }
        }

        return hash('sha256', serialize($routes));
    }

    /** The checksum, or null when a route cannot be written out, which no table can match. */
    private static function checksumOrNull(CompositeRouteMatcher $composite): ?string
    {
        try {
            return self::checksum($composite);
        } catch (RouteCompilationException) {
            return null;
        }
    }

    /**
     * @return CachedRoute
     *
     * @throws RouteCompilationException when the route cannot be written out
     */
    private static function export(RouteEntry $route): array
    {
        $handler = $route->handler;

        if ($handler instanceof Closure) {
            throw UncacheableRouteException::closureHandler($route->pattern);
        }

        if (!self::isExportable($route->metadata)) {
            throw UncacheableRouteException::metadataNotExportable($route->pattern);
        }

        return [
            'methods' => $route->methods,
            'pattern' => $route->pattern,
            'handler' => $handler,
            'name' => $route->name,
            'middleware' => $route->middleware,
            'defaults' => $route->defaults,
            'metadata' => $route->metadata,
            'host' => $route->host,
            'scheme' => $route->scheme,
        ];
    }

    private static function isExportable(mixed $value): bool
    {
        return is_array($value)
            ? array_all($value, static fn(mixed $item): bool => self::isExportable($item))
            : $value === null || is_scalar($value);
    }

    /**
     * @param CompiledTable $table
     */
    private static function matchTable(array $table, string $method, string $uri, MatchContext $context): ?MatchResult
    {
        return self::matchStatic($table['static'][$uri][$method] ?? [], $context)
            ?? self::matchDynamic(chunks: $table['dynamic'][$method] ?? [], uri: $uri, context: $context);
    }

    /**
     * @param list<CachedRoute> $candidates
     */
    private static function matchStatic(array $candidates, MatchContext $context): ?MatchResult
    {
        foreach ($candidates as $data) {
            $host = self::hostParameters($data, $context);

            if ($host !== null) {
                $route = self::restore($data);

                return new MatchResult(route: $route, rawParameters: [...$route->defaults, ...$host], middleware: $route->middleware);
            }
        }

        return null;
    }

    /**
     * @param list<array{regex: non-empty-string, routes: non-empty-list<CachedRoute>}> $chunks
     */
    private static function matchDynamic(array $chunks, string $uri, MatchContext $context): ?MatchResult
    {
        foreach ($chunks as $chunk) {
            $host = self::hostParameters($chunk['routes'][0], $context);
            $hit = $host === null ? null : RegexMatcher::locate($chunk['regex'], $uri);

            if ($host !== null && $hit !== null) {
                $route = self::restore($chunk['routes'][$hit[0]]);

                return new MatchResult(route: $route, rawParameters: [...$route->parametersFrom($hit[1]), ...$host], middleware: $route->middleware);
            }
        }

        return null;
    }

    /**
     * @param CompiledTable $table
     *
     * @return list<string>
     */
    private static function allowedFromTable(array $table, string $uri, MatchContext $context): array
    {
        $allowed = [];

        foreach ($table['static'][$uri] ?? [] as $method => $routes) {
            if (array_any($routes, static fn(array $data): bool => self::hostParameters($data, $context) !== null)) {
                $allowed[] = $method;
            }
        }

        foreach ($table['dynamic'] as $method => $chunks) {
            if (array_any($chunks, static fn(array $chunk): bool => self::hostParameters($chunk['routes'][0], $context) !== null && RegexMatcher::locate($chunk['regex'], $uri) !== null)) {
                $allowed[] = $method;
            }
        }

        return array_values(array_unique($allowed));
    }

    /**
     * What MatchContext::hostParameters() gives for a route of the table; its host compiles only when it has one.
     *
     * @param CachedRoute $data
     *
     * @return array<string, string>|null
     */
    private static function hostParameters(array $data, MatchContext $context): ?array
    {
        return $context->hostParameters($data['host'] === null ? null : new HostPattern($data['host']), $data['scheme']);
    }

    /**
     * @param CachedRoute $data
     */
    private static function restore(array $data): RouteEntry
    {
        return new RouteEntry(
            methods: $data['methods'],
            pattern: $data['pattern'],
            handler: $data['handler'],
            name: $data['name'],
            middleware: $data['middleware'],
            defaults: $data['defaults'],
            metadata: $data['metadata'],
            host: $data['host'],
            scheme: $data['scheme'],
        );
    }
}
