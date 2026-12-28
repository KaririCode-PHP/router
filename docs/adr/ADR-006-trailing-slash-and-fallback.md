# ADR-006: Trailing Slash Normalization and Fallback Routes

## Status

Accepted — implemented in 4.2.0 (2026-12-07) with the amendments at the end. Proposed on 2026-03-01 and kept out of 4.1, which brought the 4.0 code to the Specification first (ADR-007 to ADR-009).

## Date

2026-03-01

## Context

### Trailing Slash Ambiguity

`/users` and `/users/` are distinct URIs per RFC 3986. However, most web applications treat them as equivalent. Current behavior: they are different routes. A `GET /users` registration does not match `GET /users/`. This causes silent 404s that are difficult to debug.

| Library | Default Behavior | Configurable |
|---|---|---|
| Symfony | Redirect `/users` → `/users/` (configurable per route) | ✅ |
| Laravel | Treats as different routes; middleware can normalize | ✅ |
| FastRoute | Treats as different routes | ❌ |
| **KaririCode V4.0** | Treats as different routes | ❌ |

### Missing Fallback Route

When no route matches, `RouteNotFoundException` is thrown. There is no mechanism to register a default handler (404 page, API error response) without wrapping the `match()` call in a try/catch. Laravel's `Route::fallback()` and Symfony's default route provide this.

## Decision

### Trailing Slash Policy

Add a configurable `TrailingSlashPolicy` to `RouteRegistry`:

```php
enum TrailingSlashPolicy
{
    case Strict;     // /users ≠ /users/ (current behavior, default)
    case Normalize;  // Strip trailing slash before matching (/users/ → /users)
    case Redirect;   // Return a redirect result for mismatched trailing slash
}
```

```php
use KaririCode\Router\Core\RouteRegistry;
use KaririCode\Router\Enum\TrailingSlashPolicy;

$router = new RouteRegistry(
    trailingSlash: TrailingSlashPolicy::Normalize,
);
```

**Normalize** strips the trailing slash from the incoming URI (except root `/`) before passing to the matcher. This is the recommended setting for APIs.

**Redirect** returns a special `MatchResult` flagged with `isRedirect: true` and the corrected URI. The protocol adapter is responsible for issuing the actual redirect (301 for GET/HEAD, 308 for other methods per RFC 7538).

### Fallback Route

Add `RouteRegistry::fallback()`:

```php
$router->fallback(function (array $context): mixed {
    return ['error' => 'Not Found', 'code' => 404];
});

// Or with a class handler
$router->fallback([NotFoundController::class, 'handle']);
```

**Semantics:** If `match()` would throw `RouteNotFoundException`, it instead returns a `MatchResult` with the fallback handler and empty parameters. The fallback does NOT trigger for `MethodNotAllowedException` (405) — that remains an exception because the URI exists.

**Implementation:** The fallback route is stored as a `?RouteEntry` on `RouteRegistry`. It is never registered in the matchers (it should not appear in `routes()` or affect `allowedMethods()`).

## Consequences

### Positive

- Eliminates the most common "silent 404" debugging headache.
- Configurable per-router — APIs can use `Normalize`, web apps can use `Redirect`.
- Fallback provides clean error handling without try/catch boilerplate.
- `Strict` mode (default) preserves backward compatibility.

### Negative

- `Normalize` mode means `/users/` and `/users` are indistinguishable — if an API intentionally uses both with different semantics, it must use `Strict`.
- `Redirect` mode adds a round-trip for mismatched requests — acceptable for web browsers but suboptimal for API clients.
- Fallback route changes the `match()` return type semantics — callers must check `$result->route->isFallback` (or similar flag) to distinguish real matches from fallbacks.

### Migration

Non-breaking. Default is `Strict` (current behavior). Fallback is opt-in.

## References

- RFC 3986 §3.3 — Path component: trailing slash significance
- RFC 7538 — HTTP 308 Permanent Redirect, obsoleted by RFC 9110
- RFC 9110 §15.4.2 (301) and §15.4.9 (308) — https://www.rfc-editor.org/rfc/rfc9110#section-15.4.9
- Symfony trailing slash — https://symfony.com/doc/current/routing.html#redirecting-urls-with-a-trailing-slash

## Amendment (4.2.0)

What 4.2.0 implements differs from the decision above in these points:

1. **Normalize.** Every trailing slash is dropped (`/users//` matches `/users`); the root stays "/". `addRoute()` rejects a pattern that ends with "/", other than the root, because no normalised path can reach it (RO 5000).
2. **Redirect.** The redirect result is a `MatchResult` whose `$redirectTo` holds the other spelling; there is no separate `isRedirect` flag. The router tries the other spelling only after a miss that is not a 405, for the same method and the same `MatchContext`, and returns the route it finds, with its parameters and middleware, so the adapter can still inspect it. The adapter keeps the query string and picks the status: 301, or 308 to keep the method and body. RFC 9110 §15.4.9 now defines 308 and obsoletes RFC 7538.
3. **Fallback.** `fallback(handler, middleware = [])` takes middleware too. The flag is `MatchResult::$isFallback`, not a field of the route. The fallback is a `RouteEntry` with pattern "/" and the seven HTTP methods, listed for inspection only: it answers any method of any protocol. It is tried after the redirect, never registered in a matcher, never listed by `routes()` or `allowedMethods()`, and a later call replaces it. `ObservedRouter` reports a fallback as a miss with `RouteNotFoundException`, so `MatchStatistics` counts it as not found.
4. **Caching.** Neither the policy nor the fallback is part of the cached route table: an application that skips registration when `CachedMatcher::isCached()` is true still sets both on every boot.
5. **Complexity.** `MatchResult::__construct` now takes five optional, named parameters; `tools/complexity-baseline.json` accepts the breach with its reason.

## Amendment (6.0.3): the leading slash

Up to 6.0.2, `RouteRegistry::match()` dropped every leading "/" and wrote one back, so `//books` and `///books/1` matched `/books` and `/books/{id:int}`. The contract said otherwise: `match()` "adds a missing leading "/" and matches the path as given". A middleware that runs before the router and decides by the request's path sees `//books`, does not recognise it and lets it through, and the router then served the guarded route.

1. **The path as given.** `match()` adds a leading "/" only when the path has none. An extra one is part of the path (RFC 3986 §3.3), under the three policies and with or without a cached table. The 405 follows the same path: `//books` is a 404, or the fallback, even when `/books` exists for other methods.
2. **Normalize** still drops trailing slashes only: `//books/` is matched as `//books`. A path made only of slashes is the root.
3. **Redirect** gives no redirect for a path that starts with "//", with `/\`, or with a tab or a line break between the two characters: a browser reads all of them as "//" (WHATWG URL). Its other spelling starts with "//" too, and in a `Location` that names another host (RFC 3986 §4.2). Collapsing the slashes would keep the target safe, but the policy corrects the trailing slash, not the leading one. `$redirectTo` still always starts with a single "/".
4. **A placeholder that crosses "/"** keeps the extra slash: with `/{path:any}`, `//a/b` gives `/a/b`, no longer `a/b`.
5. **URL generation.** Such a value, given back to `RouteUrlGenerator`, would write a path that starts with "//". Without a base the generator writes `/.//a/b` instead: a browser drops the `/.` and asks this host for `//a/b` (RFC 3986 §5.2.4), which matches the same route with the same parameters. Refusing the value would break the link of a page that was served.

**A fix, not a breaking change.** The documented contract does not change; the code did not follow it, with a security consequence. It goes in a patch release. An application whose clients send doubled leading slashes now answers 404 to them; it can collapse them in a middleware placed before every other one, so that all of them and the router read the same path.
