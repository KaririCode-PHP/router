# Upgrading

## From 5.x to 6.0

6.0 gives each failure its own final class, whose private constructor fixes
its code, and each rule its own named constructor (ADR-010). Codes, families
and messages keep their meaning. A `catch` of `RouteCompilationException`,
`RouteCacheException`, `RouteFileException` or `UrlGenerationException` keeps
working: they are now interfaces of `RouterException`. Code that names a 5.x
factory changes:

| 5.x | 6.0 |
|---|---|
| `RouteCompilationException::invalidPattern($pattern, $rule)` | a rule of `InvalidRoutePatternException`: `notRooted()`, `endsWithSlash()`, `optionalPartNotAtEnd()`, `unopenedBracket()`, `unclosedOptionalPart()`, `strayBrace()`, `malformedPlaceholder()` |
| `RouteCompilationException::duplicateParameter()` | `DuplicateRouteParameterException::named()` |
| `RouteCompilationException::unknownParameterType()` | `UnknownParameterTypeException::named()` |
| `RouteCompilationException::invalidMethod()` / `invalidHandler()` | `InvalidRouteMethodException::forRoute()` / `InvalidRouteHandlerException::forRoute()` |
| `RouteCompilationException::duplicateRoute()` / `duplicateRouteName()` | `DuplicateRouteException::forMethod()` / `DuplicateRouteNameException::named()` |
| `RouteCompilationException::invalidConstraint($pattern, $subject, $problem)`, `invalidHost($host, $problem)` | a rule of `InvalidRouteConstraintException`: `emptyExpression()`, `backtrackingVerb()`, `uncompilableExpression()`, `capturingGroup()`, `schemeNotLowercase()`, `hostMalformed()` |
| `RouteCompilationException::unknownParameter()` | `UnknownRouteParameterException::named()` |
| `RouteCompilationException::uncacheableRoute($pattern, $reason)` | `UncacheableRouteException::closureHandler()` or `metadataNotExportable()` |
| `RouteCompilationException::uncacheableMatcher()` / `invalidCacheKey()` | `UncacheableMatcherException::notComposite()` / `InvalidCacheKeyException::outsidePortableSet($key)` |
| `RouteNotFoundException::named()` (5021) | `UnknownRouteNameException::named()`, a `UrlGenerationException`; `catch (RouteNotFoundException)` no longer takes it |
| `UrlGenerationException::missingParameter()` / `constraintViolation()` | `MissingRouteParameterException::forRoute()` / `InvalidParameterValueException::forRoute()` |
| `RouteCacheException::directoryUnavailable()` | `CacheDirectoryUnavailableException::at()` |
| `RouteCacheException::writeFailed($location)` | `CacheWriteFailedException::toFile($path)` or `toCacheKey($key)` |
| `RouteFileException::missing()` / `notAnArray()` | `RouteFileMissingException::at()` / `RouteFileNotAnArrayException::at()` |
| `RouteFileException::invalidDefinition($position, $rule)` | a rule of `InvalidRouteDefinitionException`, with `$entry` and `$group` instead of a position sentence |
| `new` on an exception | a named constructor; the constructors are private |

Messages that changed: a route file entry reads `Route definition 3 of
group "/admin" is invalid: …` (was `entry 3 of group "/admin"`), and a PSR-16
write `The route cache under the PSR-16 key "…" could not be written.`

## From 4.x to 5.0

5.0 moves the folders of `src/` to the project structure of the
KaririCode Specification (§31). The classes keep their names and their
behaviour; only the imports change:

| 4.x | 5.0 |
|---|---|
| `KaririCode\Router\Cache\` | `KaririCode\Router\Core\Cache\` |
| `KaririCode\Router\Generator\` | `KaririCode\Router\Core\Generator\` |
| `KaririCode\Router\Matcher\` | `KaririCode\Router\Core\Matcher\` |
| `KaririCode\Router\Middleware\` | `KaririCode\Router\Core\Middleware\` |

## From 4.1 to 4.2

4.2 adds features; code that calls the router needs no change. Four things can need one:

| What | Change |
|---|---|
| A class of yours implements `Contract\Router` or `Contract\RouteMatcher` | add `MatchContext $context = new MatchContext()` to `match()`, and to `allowedMethods()` of a matcher (ADR-005) |
| A route sets `host` or `scheme` (in 4.1 they were carried, not matched) | the route now matches only when the adapter passes a `MatchContext` that meets them; `match()` without one serves only unbound routes |
| `CachedMatcher` with a table written by 4.1 | the table (format 1) is ignored until `warm()` runs again |
| Code that reads `StaticMatcher::exportMap()` or `RegexMatcher::exportRoutes()` | both return lists per method and binding |

New error codes: RO 5007 (an invalid expression, host or scheme) and RO 5008 (`where()` on a parameter the pattern lacks).

## From the 4.0 code

4.0 was never released; this note is for code written against the 4.0 tarball or its README, such as the 4.0 versions of kariricode/http, sse and websocket, which require router ^4.1.

### Exceptions

| 4.0 | 4.1 |
|---|---|
| `new RouteNotFoundException($method, $uri)` | `RouteNotFoundException::forRequest()` |
| `new MethodNotAllowedException($method, $uri, $allowed)` | `MethodNotAllowedException::allowing($allowed)`; `$e->allowedMethods` is unchanged |
| `UrlGenerationException::unknownRoute($name)` | `RouteNotFoundException::named($name)` (NotFound family) |
| `RouterException` | gone; catch a kariricode/contract family (`NotFound`, `Validation`, `Configuration`, `Runtime`) or the concrete class |
| codes 5100–5159 | 5000–5099, prefix RO (ADR-007 lists every code) |

Messages no longer contain the method, path or values the client sent.

### Classes

| 4.0 | 4.1 |
|---|---|
| `Integration\ConfiguratorBridge::loadInto($registry, $definitions)` | `foreach ((new Core\ArrayRouteLoader())->load($definitions) as $route) { $registry->addRoute($route); }` |
| `Integration\ConfiguratorBridge::loadFile($registry, $path)` | `Core\ArrayRouteLoader::loadFile($path)`, same loop |
| `Integration\CacheBridge` | `CachedMatcher` with `Integration\SimpleCacheStore` (PSR-16) or `Cache\PhpFileStore` |
| `new CachedMatcher($inner, $path)` | `new CachedMatcher($inner, new PhpFileStore($path))` |
| `Integration\EventDispatcherBridge::routeMatched($result, $ms)` | `new ObservedRouter($router, new EventDispatcherBridge($psr14))`: events are dispatched for you |
| `Integration\ObservabilityBridge` | `Core\MatchStatistics` (an observer for `ObservedRouter`); `snapshot()` became the `matches`, `notFound`, `methodNotAllowed` and `totalDurationNs` properties and `averageDurationNs()` |
| `CompositeRouteMatcher::getStaticMatcher()`, `getRegexMatcher()` | the `staticMatcher` and `regexMatcher` properties |
| `RouteParameterType::fromString()` (unknown types became String) | `RouteParameterType::tryFromString()` returns null; unknown types fail at registration |
| `RoutePattern::reverseUri()` | `RouteUrlGenerator::generate()` |
| `HttpMethod::fromString()`, `label()` | `HttpMethod::from()`, `->value`; the enum is deprecated |
| `RouteGroup` constructor `host`, `scheme` | removed: nothing could set them |
| `#[Route]` on a class | removed: the loader never read it; use `#[Controller]` |

### Behaviour

- Invalid definitions throw `RouteCompilationException` at registration: malformed or repeated placeholders, unknown types, invalid methods, empty handlers, patterns without a leading "/", a second route for the same method and pattern, a second route with the same name.
- The `string` and `any` types no longer match control characters, and a trailing newline is no longer a match.
- A static route's defaults now reach `MatchResult::$parameters`.
- A 405 lists the methods of both tiers.
- An `{x:any}` value keeps its "/" in generated URLs.
