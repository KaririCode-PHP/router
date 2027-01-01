<?php

declare(strict_types=1);

namespace KaririCode\Router\Core\Generator;

use KaririCode\Router\Contract\UrlGenerator;
use KaririCode\Router\Core\RouteEntry;
use KaririCode\Router\Core\RouteRegistry;
use KaririCode\Router\Exception\InvalidParameterValueException;
use KaririCode\Router\Exception\MissingRouteParameterException;
use KaririCode\Router\Exception\UnknownRouteNameException;

/**
 * Builds the path of a named route from the routes of a RouteRegistry, so
 * links and redirects follow the route definitions.
 *
 * Each placeholder takes its value from $parameters, else from the route's
 * defaults; the value must fit the placeholder's type or expression and is
 * percent-encoded segment by segment, so an {x:any} value keeps its "/"
 * separators and '/docs/2026/report.pdf' stays readable instead of becoming
 * docs%2F2026 (code review BUG-005). An optional part is written when one
 * of its parameters, or of a part nested in it, is given with a value other
 * than its default; the parts around it are written too, and a parameter
 * they need comes from $parameters or the defaults. Parameters the route
 * names in neither its path nor its host join the query string, then
 * $query, encoded per RFC 3986; host parameters are left to withBase(),
 * since the path does not carry them (ADR-005).
 *
 * A browser reads a leading "//" as another host. Without a base, a path
 * that would start that way is written "/.//…" instead: the browser drops
 * the "/." and stays on this host (ADR-006, amendment 6.0.3).
 *
 * Preconditions: the route is registered under that name. withBase()
 * prepends a scheme and host, or a base path, without its trailing "/".
 *
 * Thread-safety: immutable; withBase() returns a new generator.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * $router = new \KaririCode\Router\Core\RouteRegistry();
 * $router->get('/users/{id:int}', 'User', 'users.show');
 * $generator = new \KaririCode\Router\Core\Generator\RouteUrlGenerator($router);
 * assert($generator->generate('users.show', ['id' => 42], ['tab' => 'x']) === '/users/42?tab=x');
 * ```
 *
 * References: RFC 3986 §2.1, §3.3, §4.2 and §5.2.4; SPEC-001 §6; ADR-004
 * (optional parts); ADR-005 (host parameters); ADR-006 (leading slashes).
 *
 * @see https://www.rfc-editor.org/rfc/rfc3986#section-2.1
 *
 * @api
 */
final readonly class RouteUrlGenerator implements UrlGenerator
{
    private string $baseUri;

    /** @param string $baseUri prepended to every path, without its trailing "/" */
    public function __construct(
        private RouteRegistry $registry,
        string $baseUri = '',
    ) {
        $this->baseUri = rtrim($baseUri, '/');
    }

    /** A generator that prepends $baseUri, without its trailing "/". */
    public function withBase(string $baseUri): self
    {
        return new self($this->registry, $baseUri);
    }

    #[\Override]
    public function generate(string $routeName, array $parameters = [], array $query = []): string
    {
        $route = $this->registry->namedRoute($routeName) ?? throw UnknownRouteNameException::named($routeName);
        $levels = array_slice($route->compiledPattern->levels, 0, self::levelsToWrite($route, $parameters));

        $path = '';
        $writers = [];
        foreach ($levels as $tokens) {
            foreach ($tokens as [$kind, $text]) {
                if ($kind === 'literal') {
                    $path .= $text;

                    continue;
                }

                $first = substr_count($path, '/');
                $path .= self::segment(route: $route, routeName: $routeName, name: $text, parameters: $parameters);
                $writers += array_fill_keys(range($first, substr_count($path, '/')), $text);
            }
        }

        self::requireOnePath(routeName: $routeName, path: $path, writers: $writers);

        $named = [...$route->compiledPattern->parameterNames, ...($route->hostPattern->parameterNames ?? [])];
        $extra = array_diff_key($parameters, array_flip($named));
        $queryString = http_build_query([...$extra, ...$query], '', '&', PHP_QUERY_RFC3986);

        $base = $this->baseUri === '' && str_starts_with($path, '//') ? '/.' : $this->baseUri;

        return $base . $path . ($queryString === '' ? '' : '?' . $queryString);
    }

    /**
     * How many levels of the pattern to write: the required one, plus every optional part down to the deepest
     * that holds a parameter given with a value other than its default.
     *
     * @param array<string, int|string> $parameters
     */
    private static function levelsToWrite(RouteEntry $route, array $parameters): int
    {
        $write = 1;

        foreach ($route->compiledPattern->levels as $depth => $tokens) {
            foreach ($tokens as [$kind, $text]) {
                $given = $kind === 'parameter' && array_key_exists($text, $parameters)
                    && (string) $parameters[$text] !== ($route->defaults[$text] ?? '');
                $write = $given ? max($write, $depth + 1) : $write;
            }
        }

        return $write;
    }

    /**
     * A browser resolves a segment "." or "..", so a value that makes one leads the link to another path.
     *
     * @param array<int, string> $writers the parameter that wrote in each segment of the path
     */
    private static function requireOnePath(string $routeName, string $path, array $writers): void
    {
        if (!str_contains($path, '/.')) {
            return;
        }

        foreach (explode('/', $path) as $place => $segment) {
            if (isset($writers[$place]) && ($segment === '.' || $segment === '..')) {
                throw InvalidParameterValueException::leadsToAnotherPath($routeName, $writers[$place]);
            }
        }
    }

    /**
     * @param array<string, int|string> $parameters
     */
    private static function segment(RouteEntry $route, string $routeName, string $name, array $parameters): string
    {
        $value = (string) ($parameters[$name] ?? $route->defaults[$name] ?? throw MissingRouteParameterException::forRoute($routeName, $name));
        $pattern = $route->compiledPattern->parameterPatterns[$name];

        if (preg_match('#\A(?:' . $pattern . ')\z#u', $value) !== 1) {
            throw InvalidParameterValueException::forRoute($routeName, $name);
        }

        return implode('/', array_map(rawurlencode(...), explode('/', $value)));
    }
}
