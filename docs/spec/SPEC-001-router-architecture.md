# SPEC-001: Router Architecture

## Version

6.0 — 2026-12-18. Gives each failure its own final class and each rule its own named constructor (ADR-010) and counts the instructions of matching (§10). 4.2 — 2026-12-07 added optional parts and expressions (ADR-004), host and scheme bindings (ADR-005) and the trailing-slash policy with the fallback route (ADR-006) to the 4.1 text of 2026-11-27, which superseded the 4.0.0 text of 2026-03-01.

## Abstract

KaririCode\Router resolves a `(method, path)` pair of plain strings, and the host and scheme a request arrived on, to the route that serves it. Static paths resolve through a hash map; paths with placeholders through a few combined PCRE expressions per method, built with branch reset and MARK verbs. Routes come from a fluent API, groups, PHP attributes or arrays; every definition is checked when it is registered. The compiled table can be cached in an OPcache file or a PSR-16 cache, and match outcomes can be observed without coupling the router to any backend.

This document specifies the model, the pattern syntax, matching, URL generation, errors and observability. Decisions and their alternatives live in the ADRs; measured quality lives in `docs/quality/QD-V433-COMPLIANCE.md`.

---

## 1. Overview

```
 protocol adapter (kariricode/http, grpc, websocket, …)
        │  RequestNormalizer → NormalizedRequest(method, path, original, MatchContext(host, scheme))
        ▼
 ObservedRouter (optional) ──▶ MatchObserver: MatchStatistics, EventDispatcherBridge (PSR-14)
        │
        ▼
 RouteRegistry ── names, duplicates, leading "/", TrailingSlashPolicy, fallback ──┐
        │ match()                                                                  │ addRoute()
        ▼                                                                          ▼
 RouteMatcher: CompositeRouteMatcher  or  CachedMatcher ──▶ RouteCacheStore
                ├─ StaticMatcher (hash map)            ├─ PhpFileStore (OPcache file)
                └─ RegexMatcher (MARK chunks)          └─ SimpleCacheStore (PSR-16)
        │
        ▼
 MatchResult(route, parameters, middleware, redirectTo, isFallback) ──▶ dispatcher: MiddlewarePipeline, handler
```

Request flow:

1. The adapter passes the method, the path without query string and, for routes bound to a host or a scheme, a `MatchContext`.
2. `RouteRegistry::match()` adds a missing leading "/" and keeps an extra one (`//users` is not `/users`); under `TrailingSlashPolicy::Normalize` it drops trailing slashes, keeping the root.
3. The matcher tries the static map, then the expressions of that method. In each tier, routes bound to a host or a scheme come first and count only when the context meets their binding.
4. On a hit, a `MatchResult` is returned. On a miss, `allowedMethods()` decides: a non-empty list throws `MethodNotAllowedException` (405). Otherwise `Redirect` tries the other trailing-slash spelling, then the fallback answers, and only then `RouteNotFoundException` (404) is thrown.

The router never calls a handler and never reads a protocol's request type (ADR-002).

---

## 2. Routes and registration

### 2.1 RouteEntry

A route is a `final readonly` value: methods, pattern, handler, and the optional name, middleware, defaults, metadata, host and scheme.

| Field | Rule |
|---|---|
| methods | non-empty; each an RFC 9110 token starting with a letter; stored uppercase, without repeats |
| pattern | compiled at construction (§3) |
| handler | a non-empty string, a `[class, method]` pair of non-empty strings, or a Closure; a definition the dispatcher resolves |
| name | unique in a registry |
| middleware | definitions the dispatcher resolves, outermost first |
| defaults | strings for parameters the path did not provide |
| metadata | free-form; only scalars, null and arrays of those can be cached |
| host | a host pattern (§3.2), compiled at construction into `$hostPattern`; binds the route |
| scheme | an RFC 3986 scheme in lowercase; binds the route |

A route with a host or a scheme is bound (`isBound()`): it matches only a request whose `MatchContext` meets both (§5.5). A parameter name used by the host and the path is rejected (5001). `withPrefix()`, `withPrependedMiddleware()`, `withNamePrefix()`, `where()` (§3.1) and `withInheritedHost()` return copies; `withInheritedHost()` fills the host and scheme a route names none of, as groups and controllers do.

### 2.2 RouteRegistry

The registry implements `Contract\Router`. `route()` registers methods of any protocol, with host and scheme; `get()` (GET and HEAD), `post()`, `put()`, `patch()` and `delete()` are HTTP shortcuts; `group()` collects a `RouteGroup`; `host()` collects one whose routes are bound to a host and, optionally, a scheme; `addRoute()` takes a ready entry. `addRoute()` rejects a pattern that does not start with "/", a pattern ending with "/" under `Normalize`, a second route for a method, pattern, host and scheme already taken (hosts compared without case), and a name already taken (ADR-007). Routes that differ only by binding coexist. A rejected route changes nothing. `namedRoute()` is the nullable lookup URL generation uses.

The constructor takes the matcher and the `TrailingSlashPolicy` (§5.6). `fallback(handler, middleware)` sets the route returned for a miss. Neither the policy nor the fallback is part of a cached table: an application sets them on every boot.

### 2.3 Groups

`RouteGroup` prefixes patterns, prepends middleware and prefixes names. Groups nest; the inner group applies first, so 'stats' in group 'admin.' inside group 'api.' is 'api.admin.stats', with the outer middleware first. An empty pattern stands for the prefix. `RouteGroup::host()` binds the routes of a nested group; a route that names its own host or scheme keeps it, and the outer prefix, middleware and name prefix still apply.

### 2.4 Attributes

`#[Controller(prefix, middleware, namePrefix, host, scheme)]` on a class and `#[Route(pattern, method, name, middleware, defaults, host, scheme)]` on public methods. `AttributeRouteLoader` returns one entry per `#[Route]` (the attribute repeats), with `[class, method]` as handler. A route without pattern uses "/" plus the method name; the prefix and pattern are joined as written, minus a trailing "/" of the prefix. A route's own host and scheme win over the controller's.

### 2.5 Route files

`ArrayRouteLoader::loadFile()` executes a PHP file that returns an array; `load()` takes the array. A route is `[methods, pattern, handler, name?]` with optional `middleware`, `defaults`, `host` and `scheme` keys; methods may be "GET|POST" or a list. A group is `['group' => prefix, 'routes' => [...]]` with optional `middleware`, `name_prefix`, `host` and `scheme`. The first entry of the wrong shape throws `InvalidRouteDefinitionException` (a `RouteFileException`) with its entry and its group.

### 2.6 Types

src/ holds 64 types; the conformance suite checks the count.

| Namespace | Types |
|---|---|
| Attribute | Controller, Route |
| Contract | MatchObserver, Middleware, RequestNormalizer, RouteCacheStore, RouteMatcher, Router, UrlGenerator |
| Core | ArrayRouteLoader, AttributeRouteLoader, MatchResult, MatchStatistics, NormalizedRequest, ObservedRouter, RouteEntry, RouteGroup, RouteRegistry |
| Core\Cache | PhpFileStore |
| Core\Generator | RouteUrlGenerator |
| Core\Matcher | CachedMatcher, CompositeRouteMatcher, RegexMatcher, StaticMatcher |
| Core\Middleware | MiddlewarePipeline |
| Enum | HttpMethod (deprecated), RouteParameterType, TrailingSlashPolicy |
| Event | RouteMatched, RouteMissed |
| Exception | RouterCode; the interfaces RouterException, RouteCompilationException, RouteCacheException, RouteFileException, UrlGenerationException; the 22 failures of §7 |
| Integration | EventDispatcherBridge (PSR-14), SimpleCacheStore (PSR-16) |
| ValueObject | HostPattern, MatchContext, RouteParameters, RoutePattern |

---

## 3. Pattern syntax

Literal text matches itself. A placeholder is `{name}`, `{name:type}` or `{name:regex(expression)}`; the name matches `[A-Za-z_][A-Za-z0-9_]*` and appears once per pattern.

| Type | Fragment | Matches |
|---|---|---|
| string (default) | `[^/\x00-\x1F\x7F]+` | one segment |
| int, integer | `[0-9]+` | decimal digits |
| slug | `[a-z0-9]+(?:-[a-z0-9]+)*` | lowercase words joined by "-" |
| uuid | `[0-9a-fA-F]{8}-…-[0-9a-fA-F]{12}` | 8-4-4-4-12 hexadecimal, any case (RFC 9562 §4) |
| any | `[^\x00-\x1F\x7F]+` | the rest of the path, "/" included |

- No type matches a control character: RFC 3986 paths carry them percent-encoded.
- Patterns match the raw path, without percent-decoding.
- Anything else fails at construction with `RouteCompilationException`: a brace outside a placeholder (5000), a malformed placeholder (5000), a repeated name (5001), an unknown type such as `{id:\d+}` or `{id:integr}` (5002), a rejected expression (5007), a misplaced bracket (5000).

`RoutePattern` compiles each pattern twice: `$regex`, anchored with `\A` and `\z` and one named group per parameter, matches the pattern alone; `$fragment`, with positional groups and no anchors, is what RegexMatcher joins. It also keeps `$levels`, the pattern split into its required part and each optional part, for URL generation.

### 3.1 Expressions and optional parts

`{day:regex(\d{4}-\d{2}-\d{2})}` constrains a parameter with an expression of the application's own. The expression may hold escaped braces and its own brackets. It must compile under PCRE with the `u` flag, hold no capturing group (group with `(?:...)`), and hold no backtracking verb such as `(*MARK)`, which the matcher reserves; anything else fails with 5007. `RouteEntry::where(name, expression)` writes such an expression into a copy of the route; a name the pattern lacks fails with 5008.

Square brackets mark an optional suffix: `/articles/{id:int}[/{slug}]`, nested as `/archive[/{year:int}[/{month:int}]]`. Optional parts sit at the end of the pattern, hold something, and nest rather than follow each other. An optional part compiles to `(?:...)?`. A parameter it leaves out is absent from the match, so the route's default applies. A pattern with an optional part is not static. The empty pattern stays static, as in 4.1.

### 3.2 Host patterns

`HostPattern` compiles a route's host: labels joined by ".", each made of letters, digits, "-" and `{name}` placeholders, or a lone "*". A placeholder matches part or all of one label, any character but `.`, `/` and the control characters; "*" matches one label without capturing. Matching ignores case (RFC 4343). `{tenant}.app.com` matches `acme.app.com` with `tenant = acme`, never `a.b.app.com`. An empty label, a port, a scheme or any other character fails with 5007, a repeated name with 5001.

---

## 4. Match result and parameters

`MatchResult` holds the route, a `RouteParameters` bag and the middleware list. Parameters are the path's values and the host's values merged over the route's defaults, as strings. `getInt()` converts a decimal integer that fits `PHP_INT_MAX` and returns the default otherwise. `all()` hands the map on, for request attributes.

Two results are not plain matches (ADR-006). `$redirectTo` set means only the other trailing-slash spelling matched: the adapter redirects there, keeping the query string, and runs no handler. `$isFallback` set means no route has the path and the route is the registry's fallback: the dispatcher runs it and answers as for a 404.

---

## 5. Matching

### 5.1 StaticMatcher

Routes without placeholders, in `path → method → routes`. One array lookup per request, then the first route whose binding the context meets: bound routes first, each group in registration order. Among routes with the same binding, the first registered keeps the method and path.

### 5.2 RegexMatcher

Routes with placeholders, grouped by method and by binding (host and scheme), in chunks of 30. A chunk is:

```
#\A(?|/users/([0-9]+)(*MARK:0)|/posts/([^/\x00-\x1F\x7F]+)/([^/\x00-\x1F\x7F]+)(*MARK:1))\z#u
```

Branch reset numbers the groups of each alternative from 1; `$matches['MARK']` is the index of the route that matched; captures map to the route's parameter names by position. A chunk never mixes bindings, so it is skipped as a whole when the context does not meet its binding. Within a method, bound chunks come first, binding by binding in the order each was first registered, then the unbound ones; within a binding, the first route registered wins. Compilation is lazy and repeats after `add()`. An invalid UTF-8 path never matches (the `u` modifier rejects it). This replaces the 4.0 empty-group mark, which never found a route (ADR-001, Amendment).

### 5.3 CachedMatcher

`warm()` compiles a `CompositeRouteMatcher` into a table: format version (2 since 4.2), SHA-256 checksum of the routes, the static map and the chunks, with routes as arrays that keep host and scheme. A `RouteCacheStore` keeps it: `PhpFileStore` (atomic rename, OPcache invalidation) or `SimpleCacheStore` (PSR-16, key checked at construction). A process that finds a table of this format serves every match from it, applying bindings as the live matchers do and rebuilding only the matched route; a bound route's host compiles only when the table reaches it. If the inner matcher has routes, the table must match their checksum, so a stale table is ignored; a table of format 1 is ignored too. Closure handlers, object metadata or another inner matcher fail at `warm()` (ADR-003, Amendment).

### 5.4 405 detection

`allowedMethods(path, context)` lists every method for which some route matches the path and the context meets its binding, static and pattern tiers joined, without repeats. Another host's routes therefore never turn a 404 into a 405. `RouteRegistry` turns a non-empty list into `MethodNotAllowedException::allowing()`.

### 5.5 Host and scheme

`MatchContext(host, scheme)` stores the host lowercase, without port and without the trailing dot of a fully qualified name (an IPv6 literal keeps its brackets), and the scheme lowercase; an empty string counts as absent. `hostParameters(hostPattern, scheme)` returns the host's parameters when the context meets both, `[]` for a route bound to neither, and null otherwise. `Router::match()` and `RouteMatcher::match()` default to a context with neither host nor scheme, which meets only unbound routes: a route bound to a host is never served by an adapter that does not pass one (fail closed). Bindings filter within each tier and never reorder the tiers, so a static unbound route still beats a pattern bound to the host (ADR-005, Amendment).

### 5.6 Trailing slash and fallback

`TrailingSlashPolicy` is set on the registry. `Strict`, the default, keeps `/users` and `/users/` apart, as RFC 3986 does. `Normalize` drops trailing slashes before matching and keeps the root; `addRoute()` then rejects patterns ending with "/". `Redirect` handles a miss with no 405: when the other spelling matches for the same method and context, that route is returned with `$redirectTo` set to it; a path that a browser would read as another host is never redirected: one that starts with `//` or `/\`, or with a tab or a line break between the two characters (RFC 3986 §4.2, WHATWG URL). The adapter answers 301, or 308 to keep the method and body (RFC 9110 §15.4.2, §15.4.9). After that, a fallback set with `fallback()` answers the miss; a 405 always throws (ADR-006, Amendment).

---

## 6. URL generation

`RouteUrlGenerator::generate(name, parameters, query)`:

1. finds the route by name, or throws `UnknownRouteNameException::named()` (5021);
2. writes the required part of the pattern and each optional part down to the deepest one holding a parameter given with a value other than its default;
3. replaces each placeholder it writes with the parameter, else the route default, else throws `MissingRouteParameterException` (5020);
4. checks the value against the placeholder's type or expression (`InvalidParameterValueException`, 5022) and percent-encodes it segment by segment, so a value that may hold "/" keeps it; a value that makes a segment `.` or `..` is refused too, because a browser resolves it to another path;
5. appends the parameters the route names in neither its path nor its host, then `query`, as an RFC 3986 query string;
6. prepends the base, from the constructor or `withBase()`, without its trailing `/`; host parameters are the base's concern. Without a base, a path that would start with `//` starts with `/.//`: a browser reads the first as another host, and resolves the second to the same path on this one (RFC 3986 §4.2 and §5.2.4; ADR-006, amendment 6.0.3).

---

## 7. Errors

Every failure is one final class on a family base of kariricode/exception 3.x: its private constructor fixes a `RouterCode` of block 5000–5099 (prefix RO), and each named constructor states one rule in a fixed text and builds the failure itself, so it reports the line that called it (ADR-007, ADR-010). A message names the rule and identifiers the application chose, never client data; what varies is typed data on the failure. `RouterException` takes every failure; the interfaces of the blocks take theirs.

| Code | Class | Block | Family | Named constructors |
|---|---|---|---|---|
| 5000 | `InvalidRoutePatternException` | `RouteCompilationException` | Configuration | `notRooted()`, `endsWithSlash()`, `optionalPartNotAtEnd()`, `unopenedBracket()`, `unclosedOptionalPart()`, `strayBrace()`, `malformedPlaceholder()` |
| 5001 | `DuplicateRouteParameterException` | `RouteCompilationException` | Configuration | `named()` |
| 5002 | `UnknownParameterTypeException` | `RouteCompilationException` | Configuration | `named()` |
| 5003 | `InvalidRouteMethodException` | `RouteCompilationException` | Configuration | `forRoute()` |
| 5004 | `InvalidRouteHandlerException` | `RouteCompilationException` | Configuration | `forRoute()` |
| 5005 | `DuplicateRouteException` | `RouteCompilationException` | Configuration | `forMethod()` |
| 5006 | `DuplicateRouteNameException` | `RouteCompilationException` | Configuration | `named()` |
| 5007 | `InvalidRouteConstraintException` | `RouteCompilationException` | Configuration | `emptyExpression()`, `backtrackingVerb()`, `uncompilableExpression()`, `capturingGroup()`, `schemeNotLowercase()`, `hostMalformed()` |
| 5008 | `UnknownRouteParameterException` | `RouteCompilationException` | Configuration | `named()` |
| 5010 | `RouteNotFoundException` | — | NotFound | `forRequest()` |
| 5011 | `MethodNotAllowedException` | — | NotFound | `allowing()` |
| 5020 | `MissingRouteParameterException` | `UrlGenerationException` | Validation | `forRoute()` |
| 5021 | `UnknownRouteNameException` | `UrlGenerationException` | NotFound | `named()` |
| 5022 | `InvalidParameterValueException` | `UrlGenerationException` | Validation | `forRoute()`, `leadsToAnotherPath()` |
| 5040 | `UncacheableRouteException` | `RouteCompilationException` | Configuration | `closureHandler()`, `metadataNotExportable()` |
| 5041 | `UncacheableMatcherException` | `RouteCompilationException` | Configuration | `notComposite()` |
| 5042 | `InvalidCacheKeyException` | `RouteCompilationException` | Configuration | `outsidePortableSet()` |
| 5045 | `CacheDirectoryUnavailableException` | `RouteCacheException` | Runtime | `at()` |
| 5046 | `CacheWriteFailedException` | `RouteCacheException` | Runtime | `toFile()`, `toCacheKey()` |
| 5050 | `RouteFileMissingException` | `RouteFileException` | Configuration | `at()` |
| 5051 | `RouteFileNotAnArrayException` | `RouteFileException` | Configuration | `at()` |
| 5052 | `InvalidRouteDefinitionException` | `RouteFileException` | Configuration | `entryNotAnArray()`, `malformedGroup()`, `malformedRoute()`, `keyNotAString()`, `keyNotAListOfStrings()`, `defaultsNotStrings()` |

| Range | Stage | Exceptions |
|---|---|---|
| 5000–5008 | route definitions: pattern, methods, handler, duplicates, constraints | the `RouteCompilationException` classes (Configuration) |
| 5010–5011 | matching | `RouteNotFoundException`, `MethodNotAllowedException` (NotFound) |
| 5020–5022 | URL generation | the `UrlGenerationException` classes: `MissingRouteParameterException` and `InvalidParameterValueException` (Validation), `UnknownRouteNameException` (NotFound) |
| 5040–5042 | cache table and key | the `RouteCompilationException` classes (Configuration) |
| 5045–5046 | cache storage | the `RouteCacheException` classes (Runtime) |
| 5050–5052 | route files | the `RouteFileException` classes (Configuration) |

---

## 8. Observability

`ObservedRouter` decorates a `Router`: it times `match()` on `hrtime()` and calls `MatchObserver::routeMatched()` or `routeMissed()` before returning or rethrowing. A fallback result is returned and reported as a miss with `RouteNotFoundException`; a redirect result is a match. Observers receive the method and the result or failure, never the path (Spec V4.3.3 §23.7). `MatchStatistics` counts in memory; `EventDispatcherBridge` dispatches `RouteMatched` and `RouteMissed` to a PSR-14 dispatcher (ADR-009).

---

## 9. Middleware

`Contract\Middleware::handle(array $context, callable $next)` works on the adapter's context array, not on PSR-7. `MiddlewarePipeline::execute()` runs the list onion-style, first entry outermost; a layer short-circuits by returning without calling `$next`. Resolving the definitions in `MatchResult::$middleware` to instances is the dispatcher's job.

---

## 10. Complexity

| Operation | Cost |
|---|---|
| static match | O(1) lookup, then one binding check per route sharing the method and path |
| pattern match | O(n / 30) `preg_match` calls for n patterns of the method, plus one binding check per chunk |
| 405 detection | one pass over the chunks of each method |
| registration | O(1) amortised; compiles the pattern and the host; invalidates the chunks |
| chunk compilation | O(n), lazy, once per process (or never, with a cached table) |
| URL generation | O(p) for p placeholders |

The lane `router-match` (`tools/quality/lane-match.php`) counts what a request costs: 1,000 requests per pass against 120 routes (40 static, 60 with int, slug and uuid parameters, 20 in a group), one in ten for a path no route has and one in twenty for a method the path refuses. On PHP 8.4.28 a steady pass costs 24,650,440 instructions with OPcache and 19,870,396 with the JIT; `composer perf-cachegrind` checks both within 1% of `tools/quality/devkit-instructions.json` (Specification 4.8.1 §13.4).

---

## 11. ARFA 1.3

| Principle | How |
|---|---|
| P1 Immutable state | RouteEntry, RoutePattern, HostPattern, MatchContext, RouteParameters, MatchResult, the events and the exceptions' data are readonly; withers copy |
| P2 Flow composition | static → patterns → 405 → redirect → fallback → 404; MiddlewarePipeline |
| P3 Adaptive optimisation | compiled table in OPcache or PSR-16; lazy compilation |
| P4 Protocol agnosticism | string methods and paths; host and scheme as plain strings in MatchContext; normalizers live in protocol packages |
| P5 Continuous observability | ObservedRouter with MatchObserver; PSR-14 events |

---

## 12. Roadmap

- 4.2: this specification.
- 4.3 candidates: absolute URLs for bound routes in `RouteUrlGenerator`, a DI provider for kariricode/dependency-injection.
- 5.0: `Enum\HttpMethod` removed.
