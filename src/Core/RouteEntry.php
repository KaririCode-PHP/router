<?php

declare(strict_types=1);

namespace KaririCode\Router\Core;

use Closure;
use KaririCode\Router\Exception\DuplicateRouteParameterException;
use KaririCode\Router\Exception\InvalidRouteConstraintException;
use KaririCode\Router\Exception\InvalidRouteHandlerException;
use KaririCode\Router\Exception\InvalidRouteMethodException;
use KaririCode\Router\Exception\RouteCompilationException;
use KaririCode\Router\ValueObject\HostPattern;
use KaririCode\Router\ValueObject\RoutePattern;

/**
 * One route: the methods and the path pattern it answers, the handler the
 * dispatcher should run, and what travels with it (name, middleware,
 * parameter defaults, free-form metadata). Methods are plain uppercase
 * strings, so any protocol can register routes: GET and POST, gRPC UNARY,
 * WebSocket SUBSCRIBE, CLI RUN.
 *
 * The handler is a definition, not a call: the router never invokes it. A
 * dispatcher resolves `'Controller::action'`, `[Controller::class,
 * 'action']` or a service id to something callable, which is why a plain
 * callable array is accepted even for instance methods. A host or a scheme
 * binds the route: it matches only a request whose MatchContext meets them,
 * and a host placeholder such as {tenant}.app.com adds a parameter
 * (ADR-005).
 *
 * Preconditions: the constructor compiles the pattern and the host, checks
 * every method against the RFC 9110 token grammar, the scheme against RFC
 * 3986 (lowercase) and the handler for emptiness, and rejects a name used
 * by both the host and the path, throwing RouteCompilationException, so an
 * entry that exists is valid.
 * The registry also requires the pattern to start with "/", which a group
 * entry gets from its prefix. Defaults fill parameters the path did not
 * provide; metadata must hold only scalars, null and arrays of those for
 * CachedMatcher to write the route out.
 *
 * Thread-safety: immutable; the with...() methods return new entries.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $route = new RouteEntry(['GET'], '/users/{id:int}', [UserController::class, 'show'], name: 'users.show');
 *     $route->methods;              // ['GET']
 *     $route->matchUri('/users/7'); // ['id' => '7']
 *     $route->withPrefix('/api')->pattern; // '/api/users/{id:int}'
 *     $route->withInheritedHost('{tenant}.app.com', 'https')->hostPattern?->parameterNames; // ['tenant']
 *
 * References: ADR-002 (protocol-agnostic design); ADR-005 (host and
 * scheme); SPEC-001 §2; RFC 9110 §5.6.2 (token) and §9.1 (methods are
 * case-sensitive; the router stores them uppercased); RFC 3986 §3.1
 * (scheme).
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-9.1
 *
 * @api
 */
final readonly class RouteEntry
{
    /** An RFC 9110 token that starts with a letter, uppercase. */
    private const string METHOD_TOKEN = "/\\A[A-Z][!#$%&'*+.^_`|~0-9A-Z-]*\\z/";

    /** An RFC 3986 scheme, in its canonical lowercase form. */
    private const string SCHEME = '/\A[a-z][a-z0-9+.-]*\z/';

    /** The pattern, compiled when the entry was built. */
    public RoutePattern $compiledPattern;

    /** The host, compiled when the entry was built; null when the route is not bound to a host. */
    public ?HostPattern $hostPattern;

    /** @var non-empty-list<string> uppercase, without repeats, in the order given */
    public array $methods;

    /**
     * @param list<string>                            $methods    Method strings of any protocol; stored uppercase
     * @param string|array{0: string, 1: string}|Closure $handler A definition the dispatcher resolves
     * @param list<string>                            $middleware Middleware definitions the dispatcher resolves, outermost first
     * @param array<string, string>                   $defaults   Values for parameters the path did not provide
     * @param array<string, mixed>                    $metadata   Free-form data for the dispatcher (rate limits, scopes)
     */
    public function __construct(
        array $methods,
        public string $pattern,
        public string|array|Closure $handler,
        public ?string $name = null,
        public array $middleware = [],
        public array $defaults = [],
        public array $metadata = [],
        public ?string $host = null,
        public ?string $scheme = null,
    ) {
        $this->compiledPattern = new RoutePattern($pattern);
        $this->hostPattern = self::hostOf(host: $host, scheme: $scheme, path: $this->compiledPattern);
        $this->methods = self::methodsOf($methods, $pattern);

        if (!self::isUsableHandler($handler)) {
            throw InvalidRouteHandlerException::forRoute($pattern);
        }
    }

    /**
     * The route's parameters for a URI its pattern matches, defaults
     * included, or null when the pattern does not match.
     *
     * @return array<string, string>|null
     */
    public function matchUri(string $uri): ?array
    {
        $parameters = $this->compiledPattern->matchAgainst($uri);

        return $parameters === null ? null : [...$this->defaults, ...$parameters];
    }

    /**
     * The route's parameters from positional captures in pattern order,
     * defaults included: what a combined expression of RegexMatcher yields.
     *
     * @param list<string> $captures
     *
     * @return array<string, string>
     */
    public function parametersFrom(array $captures): array
    {
        return [...$this->defaults, ...$this->compiledPattern->bind($captures)];
    }

    public function acceptsMethod(string $method): bool
    {
        return in_array(strtoupper($method), $this->methods, true);
    }

    /** True when the route is bound to a host or a scheme (ADR-005). */
    public function isBound(): bool
    {
        return $this->host !== null || $this->scheme !== null;
    }

    /** A copy whose pattern starts with $prefix; a trailing "/" of the prefix is dropped. */
    public function withPrefix(string $prefix): self
    {
        return $this->copy(pattern: rtrim($prefix, '/') . $this->pattern);
    }

    /**
     * A copy that runs $middleware before the route's own.
     *
     * @param list<string> $middleware
     */
    public function withPrependedMiddleware(array $middleware): self
    {
        return $this->copy(middleware: [...$middleware, ...$this->middleware]);
    }

    /** A copy whose name starts with $prefix; an unnamed route stays unnamed. */
    public function withNamePrefix(string $prefix): self
    {
        return $this->name === null ? $this : $this->copy(name: $prefix . $this->name);
    }

    /**
     * A copy whose parameter $parameter must match $expression, written into the pattern as
     * {parameter:regex(expression)} (ADR-004); the expression is checked like an inline one.
     */
    public function where(string $parameter, string $expression): self
    {
        return $this->copy(pattern: $this->compiledPattern->withConstraint($parameter, $expression));
    }

    /**
     * A copy that takes $host and $scheme where it names none: what a group
     * or a controller passes down to its routes (ADR-005).
     */
    public function withInheritedHost(?string $host, ?string $scheme = null): self
    {
        return new self(
            methods: $this->methods,
            pattern: $this->pattern,
            handler: $this->handler,
            name: $this->name,
            middleware: $this->middleware,
            defaults: $this->defaults,
            metadata: $this->metadata,
            host: $this->host ?? $host,
            scheme: $this->scheme ?? $scheme,
        );
    }

    /**
     * @param list<string>|null $middleware
     */
    private function copy(?string $pattern = null, ?array $middleware = null, ?string $name = null): self
    {
        return new self(
            methods: $this->methods,
            pattern: $pattern ?? $this->pattern,
            handler: $this->handler,
            name: $name ?? $this->name,
            middleware: $middleware ?? $this->middleware,
            defaults: $this->defaults,
            metadata: $this->metadata,
            host: $this->host,
            scheme: $this->scheme,
        );
    }

    /**
     * The compiled host, after checking the scheme and that no parameter is named by both the host and the path.
     */
    private static function hostOf(?string $host, ?string $scheme, RoutePattern $path): ?HostPattern
    {
        if ($scheme !== null && preg_match(self::SCHEME, $scheme) !== 1) {
            throw InvalidRouteConstraintException::schemeNotLowercase($path->raw);
        }

        $compiled = $host === null ? null : new HostPattern($host);
        $shared = array_values(array_intersect($compiled->parameterNames ?? [], $path->parameterNames));

        return $shared === [] ? $compiled : throw DuplicateRouteParameterException::named(($host ?? '') . $path->raw, $shared[0]);
    }

    /**
     * @param list<string> $methods
     *
     * @return non-empty-list<string>
     */
    private static function methodsOf(array $methods, string $pattern): array
    {
        $normalized = array_values(array_unique(array_map(strtoupper(...), $methods)));

        if ($normalized === [] || !array_all($normalized, static fn(string $method): bool => preg_match(self::METHOD_TOKEN, $method) === 1)) {
            throw InvalidRouteMethodException::forRoute($pattern);
        }

        return $normalized;
    }

    /**
     * @param string|array{0: string, 1: string}|Closure $handler
     */
    private static function isUsableHandler(string|array|Closure $handler): bool
    {
        return match (true) {
            $handler instanceof Closure => true,
            is_string($handler) => $handler !== '',
            default => $handler[0] !== '' && $handler[1] !== '',
        };
    }
}
