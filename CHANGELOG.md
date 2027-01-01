# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the package uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed

- `RouteUrlGenerator` refuses a value that makes a path segment `.` or `..` (RO 5022). It
  was written as it is, and a browser resolved it, so the link led to another path.
- A host placeholder and `*` take no `/` and no control character, which no host has.

### Fixed

- A base given to the constructor of `RouteUrlGenerator` loses its trailing `/`, as with
  `withBase()`. Before, `/app/` wrote `/app//books`, and `/` wrote `//books`, which names
  another host.
- An expression that closes its own group, such as `{id:regex(a)(?:b)}`, is refused with
  `InvalidRouteConstraintException` (RO 5007). Before, defining the route gave a PHP
  warning and a `TypeError`.

### Documentation

- SECURITY.md has a section on the supply chain: the runtime dependencies, the locks and
  what CI and a release check.

## [6.1.0] — 2026-12-28

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
  An application that still needs 2.x stays on 6.0.3, the last release that accepts it; with a range such as
  `^6.0`, Composer chooses that release.

## [6.0.3] — 2026-12-28

### Security

- `RouteRegistry::match()` matches the path as given and adds a leading "/"
  only when it is missing, as its contract says. It used to collapse doubled
  leading slashes, so a route could match a path that a middleware before the
  router had read as another one. Such a path is now a miss: the fallback or a
  404, never a 405, under every `TrailingSlashPolicy` and with a cached table
  (ADR-006, second amendment). Update if a middleware decides by the path. If
  your clients send doubled leading slashes, collapse them in a middleware that
  runs before every other one.
- Without a base, `RouteUrlGenerator` never writes a path that starts with `//`,
  which a browser reads as another host. Such a path starts with `/.//`: the
  same path on this host (ADR-006, second amendment).
- `TrailingSlashPolicy::Redirect` gives no redirect to a path that a browser may
  read as the address of another host. Such a path is a miss. Update if you use
  this policy with a route that starts with a placeholder.

### Fixed

- `TrailingSlashPolicy::Redirect` gives no redirect for a path that starts
  with "//": `//users/` used to redirect to `/users`. `redirectTo` still
  always starts with a single "/", so it never names another host.
- A placeholder that crosses "/" keeps an extra leading slash: with
  `/{path:any}`, `//a/b` gives `/a/b` instead of `a/b`.

### Changed

- `kariricode/exception` 3.x is accepted beside 2.x.
- Development only: CI runs KaririCode Devkit 1.15.0, and
  `kcode test --group=fail-closed` runs the refusal tests as one group.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Documentation

- The docblock examples of the public types are complete programs that run.
- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101). *Limits* says what the cached
  route table does not serve.

## [6.0.2] — 2026-12-20

### Changed

- Clarify supported versions and private vulnerability reporting; no runtime changes.
  See the [published release](https://github.com/KaririCode-PHP/router/releases/tag/v6.0.2).

## [6.0.1] — 2026-12-18

### Fixed

- The `@throws` of `Contract\UrlGenerator::generate()` named
  `RouteNotFoundException` for a route name nobody registered; since 6.0.0
  that failure is `UnknownRouteNameException` (5021), a
  `UrlGenerationException`, as the generator throws it.
- SPEC-001 §7: the table of code ranges lost its header row in 6.0.0 and
  still named `RouteNotFoundException::named()` for 5021; it names the
  classes of each range again.

## [6.0.0] — 2026-12-18

Conformance with KaririCode Specification 4.8.1: one final class per
failure, one named constructor per rule, typed data instead of text, and an
instruction lane for matching (ADR-010). [UPGRADE.md](UPGRADE.md) maps every
5.x factory.

### Changed

- **Breaking:** each `RouterCode` case has its own final class, whose
  private constructor fixes the code: 22 classes and 40 named constructors
  replace the six classes of ADR-007. `RouteCompilationException`,
  `RouteCacheException`, `RouteFileException` and `UrlGenerationException`
  become interfaces of the new `RouterException`, so a `catch` of them
  keeps working; `RouteNotFoundException` (5010) and
  `MethodNotAllowedException` (5011) stay classes.
- **Breaking:** no named constructor takes the text of its message: the
  seven rules of the pattern syntax, the four of a custom expression and
  the six of a route file entry have their own named constructors, and the
  position of an entry is `$entry` and `$group`.
- **Breaking:** an unknown route name (5021) is `UnknownRouteNameException`,
  a `UrlGenerationException`, no longer a `RouteNotFoundException`.
- Every failure keeps what varies as typed data (`$pattern`, `$parameter`,
  `$routeName`, `$path`, `$cacheKey`, `$key`, …).
- The three inline type overrides of `src/` name the tool limitation they
  work around (E-077).
- Tests carry `#[Test]` and no `test` prefix (§19.8); `ExceptionShapeTest`
  and `TestNamesTest` check §8.4 and §19.8.

### Added

- The lane `router-match` and `composer perf-cachegrind`: 1,000 requests
  per pass against 120 routes, 24,650,440 instructions with OPcache and
  19,870,396 with the JIT on PHP 8.4.28, against the baseline in
  `tools/quality/devkit-instructions.json` (§13.4).
- Devkit 1.9.0 in CI, pinned by its SHA-256.


## [5.0.0] — 2026-12-16

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.
[UPGRADE.md](UPGRADE.md) maps them.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\Router\Cache\` | `KaririCode\Router\Core\Cache\` |
  | `KaririCode\Router\Generator\` | `KaririCode\Router\Core\Generator\` |
  | `KaririCode\Router\Matcher\` | `KaririCode\Router\Core\Matcher\` |
  | `KaririCode\Router\Middleware\` | `KaririCode\Router\Core\Middleware\` |

- The tests mirror the new folders.
- Every method call, static call and `new` with three or more arguments
  in `src/` names them (§30): 60 calls.
- The lock moves to kariricode/contract 2.16.0 and kariricode/exception
  2.1.9.
- **Breaking for implementations:** a class that implements an interface
  of the package keeps the parameter names the interface declares. The
  package calls `RouteMatcher::match()`, `Router::match()` and
  `MatchObserver::routeMissed()` with named arguments (§30), and PHP binds
  a named argument by the name the implementation gives.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [4.2.1] — 2026-12-16

Declares KaririCode Specification 4.6.0. Nothing in the public API is
added, removed or renamed.

### Changed

- `composer.json` declares KaririCode Specification 4.6.0
  (`extra.kariricode.spec`), and `docs/quality/QD-V460-COMPLIANCE.md`
  records the gates it asks for.
- Every public type carries one tier of Specification §32.3 (`@api` or
  `@internal`); the README gains the Compatibility and Limits sections.
- The PHP examples of the README run in CI (`kcode docs:examples:run`).
- CI runs KaririCode Devkit 1.8.0 with the Specification 4.6 gates
  (`spec:check`, `perf:audit`), installs kcode with a verified checksum
  and pins every action by commit SHA.
- The README follows the KaririCode layout, with one license line.

## [4.2.0] — 2026-12-07

The three ADRs 4.1 deferred: optional parts and expressions (ADR-004), host and scheme bindings (ADR-005), and the trailing-slash policy with the fallback route (ADR-006). Each ADR is accepted with an amendment that records what changed from the proposal. [UPGRADE.md](UPGRADE.md) lists the four cases that can need a change.

### Added

- Optional parts at the end of a pattern, nested as `/archive[/{year:int}[/{month:int}]]`; a parameter the path leaves out takes its default, and `RouteUrlGenerator` writes an optional part only when one of its parameters differs from its default (ADR-004).
- Expressions in placeholders, `{day:regex(\d{4}-\d{2}-\d{2})}`, checked when the route is defined: they must compile and hold no capturing group and no backtracking verb. `RouteEntry::where()` writes one into a copy of the route. `RoutePattern` exposes `levels`, `parameterPatterns` and `optionalParameters`.
- Host and scheme bindings (ADR-005): `ValueObject\MatchContext` carries the request's host and scheme, normalised; `ValueObject\HostPattern` compiles hosts such as `{tenant}.app.com` and `*.example.com`; a host placeholder joins the parameters. `RouteRegistry::host()` and `RouteGroup::host()` bind the routes a callback defines; `route()` and `RouteGroup::map()` take `host` and `scheme`; route files accept `host` and `scheme` on routes and groups. `RouteEntry` gains `$hostPattern`, `isBound()` and `withInheritedHost()`; `NormalizedRequest` gains `$context`.
- `Enum\TrailingSlashPolicy` (`Strict`, `Normalize`, `Redirect`) on the `RouteRegistry` constructor, and `RouteRegistry::fallback()`; `MatchResult` gains `$redirectTo` and `$isFallback` (ADR-006).
- Codes RO 5007 `InvalidConstraint` (expressions, hosts, schemes; `RouteCompilationException::invalidConstraint()` and `invalidHost()`) and RO 5008 `UnknownParameter` (`where()` on a name the pattern lacks).

### Changed

- `Contract\Router::match()`, `Contract\RouteMatcher::match()` and `allowedMethods()` take `MatchContext $context = new MatchContext()`. Callers are unaffected; a class outside this package that implements either contract must add the parameter.
- `RouteEntry::$host` and `$scheme` are matched: a bound route matches only when the context meets its binding, and `match()` without a context serves only unbound routes. A 4.1 route that set host or scheme, which 4.1 documented as not matched, now needs an adapter that passes a `MatchContext`.
- Within each tier, bound routes are tried before unbound ones; the static tier still comes first. `allowedMethods()` ignores routes whose binding the context does not meet, so another host's routes no longer turn a 404 into a 405.
- The duplicate check adds the host, compared without case, and the scheme: routes that differ only by binding coexist.
- `CachedMatcher` writes table format 2, which keeps the bindings; format-1 tables are ignored, so warm the cache again after upgrading. `StaticMatcher::exportMap()` and `RegexMatcher::exportRoutes()` return lists per method and binding.
- Every generated value is percent-encoded segment by segment, so an expression that admits "/" keeps it, as `any` does.
- `ObservedRouter` forwards the context and reports a fallback result as a miss.
- `tools/complexity-baseline.json` accepts `MatchResult::__construct` (five optional, named parameters).

## [4.1.0] — 2026-11-27

The version kariricode/http, sse and websocket require. 4.0.0 below was never tagged; the code imported from it did not load (a `callable` property) and its regex tier never matched a route, so this release is a rework more than an increment. [UPGRADE.md](UPGRADE.md) maps every change of API.

### Added

- Protocol-agnostic core of V4.1: methods are plain strings everywhere (`RouteRegistry::route()`, `RouteGroup::map()`, `#[Route(method: 'SUBSCRIBE')]`); `Contract\RequestNormalizer` and `Core\NormalizedRequest` for protocol packages (ADR-002).
- Exceptions on the kariricode/exception 2.0 family bases, with `Exception\RouterCode` in block 5000–5099, prefix RO (ADR-007): `RouteFileException` and `RouteCacheException` join the four existing classes; `RouteNotFoundException::named()` covers unknown route names.
- Definitions fail when they are defined: malformed placeholders, repeated parameter names, unknown types, invalid or empty methods, empty handlers, patterns without a leading "/", a second route for the same method and pattern, and a second route with the same name.
- `Contract\RouteCacheStore` with `Cache\PhpFileStore` (atomic OPcache file) and `Integration\SimpleCacheStore` (PSR-16) for `CachedMatcher`; the table carries a format version and a checksum, and a table built for other routes is ignored (ADR-003, ADR-009).
- `Contract\MatchObserver`, `Core\ObservedRouter` and `Core\MatchStatistics`; `Integration\EventDispatcherBridge` dispatches `Event\RouteMatched` and `Event\RouteMissed` to a PSR-14 dispatcher (ADR-009).
- `Core\ArrayRouteLoader`, which checks every entry of a route array or file and reports the position of the first bad one.
- `RouteGroup::options()`, `any()`, and defaults and metadata in `RouteGroup::map()`; `RouteEntry::withNamePrefix()` and `parametersFrom()`.
- Quality toolchain through KaririCode Devkit with the root configs (ADR-008): PHPStan max, Psalm 1, PER-CS, §13 budgets, unit, integration and conformance suites, Infection, secret scan, SBOM, and CI on PHP 8.4 and 8.5.
- ADR-007, ADR-008, ADR-009; amendments to ADR-001, ADR-002 and ADR-003; SPEC-001 rewritten for 4.1; quality report `docs/quality/QD-V433-COMPLIANCE.md`.

### Changed

- RegexMatcher builds each chunk as a branch-reset group with MARK verbs and positional captures, 30 routes per chunk (ADR-001, Amendment).
- Error codes moved from 5100–5159 to 5000–5099 by a constant −100, keeping the layout; distinct failures now have distinct codes. Messages no longer contain the client's method, path or values.
- Expressions are anchored with `\A` and `\z`; the `string` and `any` types reject control characters; `uuid` accepts both letter cases.
- `CompositeRouteMatcher::allowedMethods()` joins the static and pattern tiers.
- `RouteUrlGenerator` is immutable; `withBase()` returns a new generator.
- `RouteParameters::getInt()` returns the default for values that are not decimal integers or do not fit an int.
- Requires PHP ^8.4 and kariricode/exception ^2.0; PSR-14 and PSR-16 are suggestions for the two classes in `src/Integration`.

### Fixed

- `RouteEntry` could not be loaded: it declared a `callable` property, which PHP forbids. The handler is now `string|array|Closure`.
- No parameterized route ever matched: the regex tier skipped the empty mark group it looked for (code review BUG-003), and two routes with the same parameter name in one chunk made PCRE reject the expression.
- `CacheBridge` cached nothing (BUG-002); replaced by `SimpleCacheStore`.
- `{path:any}` values lost their "/" separators in generated URLs (BUG-005).
- A static route's defaults never reached the match result.
- A trailing newline matched a route.
- BUG-004 of the review was a test that named its route `admin.stats` inside a group prefixed `admin.`; the behaviour was right and is now documented.

### Removed

- `RouterException`, `Integration\CacheBridge`, `Integration\ConfiguratorBridge` (now `Core\ArrayRouteLoader`), `Integration\ObservabilityBridge` (now `Core\MatchStatistics`).
- `CompositeRouteMatcher::getStaticMatcher()` and `getRegexMatcher()` (public readonly properties instead), `RoutePattern::reverseUri()`, `RouteParameterType::fromString()` (now `tryFromString()`), `HttpMethod::fromString()` and `label()`.
- The unused `host` and `scheme` parameters of the `RouteGroup` constructor, and `#[Route]` on classes, which the loader never read.

### Deprecated

- `Enum\HttpMethod`: pass method strings. Removed in 5.0.

## [4.0.0] - 2026-03-01

### Changed — Breaking
- Minimum PHP version: 8.4 (was 8.3)
- Architecture: ARFA 1.3 compliance (was 1.2)
- Specification: Quality Directive V4.0 (was V3.2)
- All value objects are `final readonly class` (was mutable)
- Enums are pure (was backed)
- Contracts accept raw strings instead of PSR-7 objects (protocol agnostic)

### Added
- Two-tier CompositeRouteMatcher (StaticMatcher + RegexMatcher)
- Typed parameter constraints: `{id:int}`, `{slug:slug}`, `{uuid:uuid}`, `{path:any}`
- PHP 8.4 `#[Route]` and `#[Controller]` attributes
- AttributeRouteLoader for reflection-based route discovery
- RouteUrlGenerator with constraint validation
- MiddlewarePipeline (protocol-agnostic onion model)
- RouteGroup with nested prefix/middleware/name inheritance
- CachedMatcher with OPcache file-backed caching
- Integration bridges: Cache, EventDispatcher, Configurator, Observability
- Comprehensive exception hierarchy with allocated error code range 5100–5159
- ADR documentation (3 records)
- SPEC-001 architecture specification

### Removed
- PSR-7 coupling from core contracts
- Backed enum values
- `toArray()` / `fromArray()` antipatterns
- Traditional getter methods (replaced by readonly properties)

### Fixed
- Group prefix concatenation now normalizes trailing slashes
- HEAD method auto-registered alongside GET
- URI normalization ensures leading slash
