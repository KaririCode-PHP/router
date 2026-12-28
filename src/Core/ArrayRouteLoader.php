<?php

declare(strict_types=1);

namespace KaririCode\Router\Core;

use Closure;
use KaririCode\Router\Exception\InvalidRouteDefinitionException;
use KaririCode\Router\Exception\RouteFileException;
use KaririCode\Router\Exception\RouteFileMissingException;
use KaririCode\Router\Exception\RouteFileNotAnArrayException;

/**
 * Builds routes from plain PHP arrays, usually a route file that returns
 * them, so routes can live in configuration instead of boot code. It
 * replaces 4.0's ConfiguratorBridge, which needed no configurator and
 * registered into a registry instead of returning routes like
 * AttributeRouteLoader does.
 *
 * An entry is a route or a group:
 *
 *     return [
 *         ['GET', '/users', [UserController::class, 'index'], 'users.index'],
 *         ['GET|POST', '/search', 'SearchAction', 'search', 'middleware' => ['throttle'], 'defaults' => ['page' => '1']],
 *         ['group' => '/admin', 'middleware' => ['auth.admin'], 'name_prefix' => 'admin.', 'routes' => [
 *             ['GET', '/stats', [AdminController::class, 'stats'], 'stats'],
 *         ]],
 *         ['group' => '', 'host' => '{tenant}.app.com', 'scheme' => 'https', 'routes' => [
 *             ['GET', '/dashboard', 'DashboardAction', 'dashboard'],
 *         ]],
 *     ];
 *
 * A route has its methods first ("GET", "GET|POST" or a list), then the
 * pattern and the handler, then an optional name; "middleware",
 * "defaults", "host" and "scheme" are optional keys. A group has "group"
 * (the prefix) and "routes", optionally "middleware", "name_prefix",
 * "host" and "scheme"; groups nest, and a route that names its own host or
 * scheme keeps it (ADR-005).
 *
 * Preconditions: entries are checked as they are read and the first entry
 * of the wrong shape throws RouteFileException with its position; the
 * routes themselves are then checked by RouteEntry. The path given to
 * loadFile() is the application's choice: the file is executed.
 *
 * Thread-safety: keeps no state; each call returns new routes.
 *
 * Side effects: loadFile() includes, and so runs, the file.
 *
 * Example:
 *
 * ```php
 * $loader = new \KaririCode\Router\Core\ArrayRouteLoader();
 * $routes = $loader->load([['GET', '/health', 'HealthCheck', 'health']]);
 * assert(count($routes) === 1 && $routes[0]->name === 'health');
 * ```
 *
 * References: SPEC-001 §2.5 (route files); ADR-002; ADR-005; ADR-009.
 *
 * @see https://www.php.net/manual/en/function.require.php
 *
 * @api
 */
final readonly class ArrayRouteLoader
{
    /**
     * @throws RouteFileException when the file is missing, returns no array or holds an invalid entry
     *
     * @return list<RouteEntry>
     */
    public function loadFile(string $path): array
    {
        if (!is_file($path)) {
            throw RouteFileMissingException::at($path);
        }

        return $this->loadReturned(require $path, $path);
    }

    /**
     * @param array<array-key, mixed> $definitions
     *
     * @throws RouteFileException when an entry has the wrong shape
     *
     * @return list<RouteEntry>
     */
    public function load(array $definitions): array
    {
        return self::entries(definitions: $definitions, group: null);
    }

    /**
     * @return list<RouteEntry>
     */
    private function loadReturned(mixed $definitions, string $path): array
    {
        return is_array($definitions) ? $this->load($definitions) : throw RouteFileNotAnArrayException::at($path);
    }

    /**
     * @param array<array-key, mixed> $definitions
     * @param ?string                  $group the prefix of the group that holds the entries, or null at the root
     *
     * @return list<RouteEntry>
     */
    private static function entries(array $definitions, ?string $group): array
    {
        $routes = [];

        foreach (array_values($definitions) as $index => $definition) {
            $entry = $index + 1;

            if (!is_array($definition)) {
                throw InvalidRouteDefinitionException::entryNotAnArray($entry, $group);
            }

            array_push($routes, ...(array_key_exists('group', $definition)
                ? self::group(definition: $definition, entry: $entry, group: $group)
                : [self::route(definition: $definition, entry: $entry, group: $group)]));
        }

        return $routes;
    }

    /**
     * @param array<array-key, mixed> $definition
     *
     * @return list<RouteEntry>
     */
    private static function group(array $definition, int $entry, ?string $group): array
    {
        $prefix = $definition['group'];
        $routes = $definition['routes'] ?? null;
        $namePrefix = $definition['name_prefix'] ?? null;

        if (!is_string($prefix) || !is_array($routes) || ($namePrefix !== null && !is_string($namePrefix))) {
            throw InvalidRouteDefinitionException::malformedGroup($entry, $group);
        }

        $middleware = self::strings(value: $definition['middleware'] ?? [], entry: $entry, group: $group, key: 'middleware');
        [$host, $scheme] = self::binding(definition: $definition, entry: $entry, group: $group);

        return array_map(
            static function (RouteEntry $route) use ($prefix, $middleware, $namePrefix, $host, $scheme): RouteEntry {
                $route = $route->withPrefix($prefix)->withPrependedMiddleware($middleware)->withInheritedHost($host, $scheme);

                return $namePrefix === null ? $route : $route->withNamePrefix($namePrefix);
            },
            self::entries(definitions: $routes, group: $prefix),
        );
    }

    /**
     * @param array<array-key, mixed> $definition
     */
    private static function route(array $definition, int $entry, ?string $group): RouteEntry
    {
        [$pattern, $handler, $name] = self::routeFields(definition: $definition, entry: $entry, group: $group);
        [$host, $scheme] = self::binding(definition: $definition, entry: $entry, group: $group);

        return new RouteEntry(
            methods: self::methods(methods: $definition[0] ?? null, entry: $entry, group: $group),
            pattern: $pattern,
            handler: $handler,
            name: $name,
            middleware: self::strings(value: $definition['middleware'] ?? [], entry: $entry, group: $group, key: 'middleware'),
            defaults: self::stringMap(value: $definition['defaults'] ?? [], entry: $entry, group: $group),
            host: $host,
            scheme: $scheme,
        );
    }

    /**
     * The optional "host" and "scheme" of a route or a group.
     *
     * @param array<array-key, mixed> $definition
     *
     * @return array{?string, ?string}
     */
    private static function binding(array $definition, int $entry, ?string $group): array
    {
        return [
            self::text(value: $definition['host'] ?? null, entry: $entry, group: $group, key: 'host'),
            self::text(value: $definition['scheme'] ?? null, entry: $entry, group: $group, key: 'scheme'),
        ];
    }

    private static function text(mixed $value, int $entry, ?string $group, string $key): ?string
    {
        return $value === null || is_string($value) ? $value : throw InvalidRouteDefinitionException::keyNotAString(entry: $entry, group: $group, key: $key);
    }

    /**
     * @param array<array-key, mixed> $definition
     *
     * @return array{string, string|array{0: string, 1: string}|Closure, ?string}
     */
    private static function routeFields(array $definition, int $entry, ?string $group): array
    {
        return self::fields(pattern: $definition[1] ?? null, handler: $definition[2] ?? null, name: $definition[3] ?? null)
            ?? throw InvalidRouteDefinitionException::malformedRoute($entry, $group);
    }

    /**
     * @return array{string, string|array{0: string, 1: string}|Closure, ?string}|null
     */
    private static function fields(mixed $pattern, mixed $handler, mixed $name): ?array
    {
        return is_string($pattern) && self::isHandler($handler) && ($name === null || is_string($name)) ? [$pattern, $handler, $name] : null;
    }

    /**
     * @return list<string>
     */
    private static function methods(mixed $methods, int $entry, ?string $group): array
    {
        return is_string($methods) ? explode('|', $methods) : self::strings(value: $methods, entry: $entry, group: $group, key: 'methods');
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value, int $entry, ?string $group, string $key): array
    {
        if (!is_array($value) || !array_is_list($value) || !array_all($value, static fn(mixed $item): bool => is_string($item))) {
            throw InvalidRouteDefinitionException::keyNotAListOfStrings(entry: $entry, group: $group, key: $key);
        }

        /** @var list<string> $value array_all() with a callback narrows no element type for PHPStan or Psalm (E-077). */
        return $value;
    }

    /**
     * @return array<string, string>
     */
    private static function stringMap(mixed $value, int $entry, ?string $group): array
    {
        if (!is_array($value) || !array_all($value, static fn(mixed $item, int|string $key): bool => is_string($key) && is_string($item))) {
            throw InvalidRouteDefinitionException::defaultsNotStrings($entry, $group);
        }

        /** @var array<string, string> $value array_all() with a callback narrows neither keys nor values for PHPStan or Psalm (E-077). */
        return $value;
    }

    /**
     * @phpstan-assert-if-true string|array{0: string, 1: string}|Closure $handler
     *
     * @psalm-assert-if-true string|array{0: string, 1: string}|Closure $handler
     */
    private static function isHandler(mixed $handler): bool
    {
        return is_string($handler)
            || $handler instanceof Closure
            || (is_array($handler) && array_is_list($handler) && count($handler) === 2 && is_string($handler[0]) && is_string($handler[1]));
    }
}
