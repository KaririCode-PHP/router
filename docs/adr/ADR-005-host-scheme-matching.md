# ADR-005: Host and Scheme Matching

## Status

Accepted — implemented in 4.2.0 (2026-12-07) with the amendments at the end. Proposed on 2026-03-01 and kept out of 4.1, which brought the 4.0 code to the Specification first (ADR-007 to ADR-009).

## Date

2026-03-01

## Context

`RouteEntry` carries `host` and `scheme` fields since V4.0.0. The `Controller` and `Route` attributes accept them. However, **no matcher evaluates these fields** — `RouteRegistry::match()` only operates on `(method, uri)`.

This means developers who set `host: 'api.example.com'` or `scheme: 'https'` get no filtering — all routes match regardless of host or scheme. The fields are dead code that creates a false sense of security.

### Use Cases

| Scenario | host | scheme |
|---|---|---|
| Multi-tenant SaaS | `{tenant}.app.com` | `https` |
| API subdomain | `api.example.com` | `https` |
| Admin panel | `admin.example.com` | `https` |
| WebSocket endpoint | `ws.example.com` | `wss` |
| Development override | `localhost` | `http` |

### Competitor Support

| Library | Host Routing | Scheme Enforcement |
|---|---|---|
| Symfony | ✅ (host requirement with params) | ✅ (schemes array) |
| Laravel | ✅ (`Route::domain()`) | ✅ (via middleware) |
| FastRoute | ❌ | ❌ |
| League\Route | ❌ | ❌ |

## Decision

### Extended Match Signature

The `Router` contract gains an optional `MatchContext` parameter:

```php
use KaririCode\Router\ValueObject\MatchContext;
use KaririCode\Router\Core\MatchResult;

interface Router
{
    public function match(string $method, string $uri, ?MatchContext $context = null): MatchResult;
}
```

```php
final readonly class MatchContext
{
    public function __construct(
        public ?string $host = null,
        public ?string $scheme = null,
        public ?int $port = null,
    ) {}
}
```

**Backward compatibility:** The parameter is optional with null default. Existing code calling `match('GET', '/path')` continues to work — host/scheme filtering is only applied when `MatchContext` is provided AND the route defines host/scheme constraints.

### Matching Semantics

```
Route has host?  Context has host?  Behavior
─────────────    ────────────────   ────────────────────────
No               No                 Match (no constraint)
No               Yes                Match (no constraint)
Yes              No                 Skip route (constraint unsatisfied)
Yes              Yes                Match only if host matches
```

Same logic for scheme. Host matching supports parameterized patterns:

```php
use KaririCode\Router\Attribute\Controller;
use KaririCode\Router\ValueObject\MatchContext;
use KaririCode\Router\Core\MatchResult;

#[Controller('/', host: '{tenant}.app.com')]
class TenantController { ... }

// Host parameters are merged into MatchResult::parameters
$result = $router->match('GET', '/dashboard', new MatchContext(host: 'acme.app.com'));
$result->parameters->get('tenant'); // 'acme'
```

### Implementation in CompositeRouteMatcher

Host/scheme filtering is a **post-match filter**, not a separate matching tier:

```
1. StaticMatcher::match(method, uri) → candidate?
   └─ if candidate has host/scheme constraint:
      └─ validate against MatchContext → accept or continue

2. RegexMatcher::match(method, uri) → candidate?
   └─ if candidate has host/scheme constraint:
      └─ validate against MatchContext → accept or continue

3. No match → check allowedMethods → 404 or 405
```

**Rationale:** Host constraints affect a small percentage of routes. Making host a first-class matching dimension (separate index) adds complexity without proportional benefit. Post-match filtering on the already-small candidate set is negligible overhead.

### Host Pattern Compilation

Host patterns compile to regex like URI patterns:

```
{tenant}.app.com     → #^(?P<tenant>[^.]+)\.app\.com$#i
api.{version}.ex.com → #^api\.(?P<version>[^.]+)\.ex\.com$#i
*.example.com        → #^[^.]+\.example\.com$#i  (wildcard shorthand)
```

Host matching is case-insensitive (RFC 4343).

## Consequences

### Positive

- Activates dead code — host/scheme fields become functional.
- Multi-tenant SaaS applications can route by subdomain at the router level.
- Host parameters (e.g., `{tenant}`) extracted and available in `MatchResult`.
- Scheme enforcement prevents HTTP access to HTTPS-only routes.
- Backward compatible — no breaking changes to existing API.

### Negative

- `MatchContext` adds a concept to the matching API (mitigated by being optional).
- Protocol adapters must extract host/scheme from protocol-specific objects and pass `MatchContext`.
- Post-match filtering means the router may match a route by URI then reject it by host, falling through to a less specific route — this is correct but may surprise developers used to "first match wins" semantics.

### Migration

Non-breaking. `MatchContext` is optional. Routes without host/scheme constraints behave identically.

## References

- RFC 4343 — Domain Name System Case Insensitivity Clarification
- Symfony host requirements — https://symfony.com/doc/current/routing.html#sub-domain-routing
- Laravel domain routing — https://laravel.com/docs/routing#route-group-subdomain-routing
- ARFA 1.3 — P4 (Protocol Agnosticism): host/scheme are protocol metadata, not protocol coupling

## Note (4.1)

Until this ADR is implemented, `RouteEntry::$host` and `$scheme` are carried to the dispatcher and documented as such (README, `Attribute\Controller`): no matcher reads them, so they must not be relied on for access control.

## Amendment (4.2.0)

What 4.2.0 implements differs from the decision above in these points:

1. **Fail closed, without a context too.** The matching table above holds when `match()` gets no context: the default context has neither host nor scheme, so a bound route is skipped. The sentence "filtering is only applied when MatchContext is provided" is withdrawn. Under it, an adapter that forgot the context would serve host-bound routes on every host, the false sense of security this ADR set out to remove. Routes without host or scheme behave as before. A route that set host or scheme under 4.1, where no matcher read them, now needs an adapter that passes a `MatchContext`; the CHANGELOG lists it under Changed.
2. **Signature.** `Router::match()`, `RouteMatcher::match()` and `RouteMatcher::allowedMethods()` take `MatchContext $context = new MatchContext()` rather than `?MatchContext $context = null`, so no implementation handles null. Callers are unaffected. A class outside this package that implements either contract must add the parameter; inside the KaririCode organisation only this package implements them.
3. **`MatchContext` has no port.** It holds the host and the scheme, normalised: lowercase, without port and without the trailing dot of a fully qualified name, an IPv6 literal kept in brackets, an empty string read as absent. No route constrains a port.
4. **Partitions, not a post-match filter.** A combined expression returns only its first hit, so "accept or continue" cannot run after it. StaticMatcher keeps a list per method and path, bound routes first. RegexMatcher chunks routes per binding, bound bindings in the order each was first registered, unbound ones last, and skips a chunk whose binding the context does not meet. The tiers keep their order: a static route, bound or not, beats every pattern. Within a tier, bound routes are tried before unbound ones, so a constrained route is never shadowed by an earlier unconstrained one, the registration-order caveat Laravel documents for domain routes.
5. **405 detection takes the context.** `allowedMethods()` counts only routes whose binding the context meets, so another host's routes never turn a 404 into a 405.
6. **Host patterns.** `HostPattern` accepts labels of letters, digits and "-" with `{name}` placeholders, or a lone "*"; a placeholder matches part or all of one label (`[^.]+`). There are no typed host placeholders. The expression is anchored with `\A` and `\z` and compiled with the `i` flag. An invalid host is RO 5007 (`RouteCompilationException::invalidHost()`), and so is an invalid scheme, which must be an RFC 3986 scheme in lowercase. A name used by both the host and the path is RO 5001.
7. **Registration.** `RouteRegistry::route()` and `RouteGroup::map()` take host and scheme. `RouteRegistry::host()` and `RouteGroup::host()` bind the routes a callback defines, keeping a route's own host or scheme. Route files accept `host` and `scheme` on routes and groups. The duplicate key adds the host, compared without case, and the scheme, so routes that differ only by binding coexist.
8. **Around the matchers.** `NormalizedRequest` carries a `MatchContext`, so a protocol normalizer can fill it. `ObservedRouter` forwards it. `RouteUrlGenerator` keeps host parameters out of the query string; absolute URLs built from host patterns are a 4.3 candidate. The cached table moves to format 2, which keeps host and scheme per route and ignores format-1 tables.

