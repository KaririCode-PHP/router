# KaririCode Router

[![CI](https://github.com/KaririCode-PHP/router/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/router/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/router)](https://packagist.org/packages/kariricode/router)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.0)

Protocol-agnostic routing with typed parameters, URL generation and an OPcache-friendly compiled route table.

An application has to decide which code answers a request, and that decision
soon collects path parameters, groups, tenant hosts, redirects and links that
must follow the routes. This library keeps those rules in one table: you define
the routes, it tells you which one a method and a path belong to, and it builds
the URLs back from the same definitions. Use it for a REST API with versioned
groups, a multi-tenant site with one host per customer, a gateway that routes
gRPC calls, or the front controller of an application without a framework.

It needs no framework and no running service. It finds the route; your
application, or a KaririCode protocol package, reads the request and runs the
handler.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Defining routes](#defining-routes)
- [Pattern syntax](#pattern-syntax)
- [Hosts and schemes](#hosts-and-schemes)
- [Trailing slashes and the fallback route](#trailing-slashes-and-the-fallback-route)
- [URL generation](#url-generation)
- [Caching the compiled table](#caching-the-compiled-table)
- [Observing matches](#observing-matches)
- [Middleware](#middleware)
- [Limits](#limits)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

You register routes at boot, then ask for a match with two strings, a method and
a path. The answer holds the handler definition, the parameters, the middleware
names and the route's name; the router never calls the handler. A mistake in a
route fails when the route is defined, not on a request.

Because the method is any string, `GET` is not special: a gRPC operation
(`UNARY`), a WebSocket event (`SUBSCRIBE`) or a console command (`RUN`) is
routed by the same table.

| You want to | Use | See |
|---|---|---|
| route a REST API under `/api/v1` with shared middleware | groups | [Groups](#groups) |
| keep each route next to its controller method | `#[Route]` and `#[Controller]` | [Attributes](#attributes) |
| keep routes in configuration | route files | [Route files](#route-files) |
| reject `/users/abc` before the handler runs | typed placeholders | [Pattern syntax](#pattern-syntax) |
| give each customer a host such as `acme.app.com` | host patterns | [Hosts and schemes](#hosts-and-schemes) |
| send visitors of `/users/` to `/users` | a trailing-slash policy | [Trailing slashes](#trailing-slashes-and-the-fallback-route) |
| write links that follow the route definitions | the URL generator | [URL generation](#url-generation) |
| avoid compiling the whole route table on every PHP-FPM request | the cached table | [Caching](#caching-the-compiled-table) |
| measure matches, 404s and 405s | an observed router | [Observing matches](#observing-matches) |

**Boundaries.** Your application resolves the handler and the middleware from
their definitions, runs them, sends redirects and turns a miss into a 404 or
405. Reading the native request is the work of an adapter: the KaririCode
packages [http](https://github.com/KaririCode-PHP/http),
[grpc](https://github.com/KaririCode-PHP/grpc),
[websocket](https://github.com/KaririCode-PHP/websocket),
[sse](https://github.com/KaririCode-PHP/sse),
[graphql](https://github.com/KaririCode-PHP/graphql) and
[console](https://github.com/KaririCode-PHP/console) each ship one, and the
router depends on none of them.

## Features

**Defining routes**

- **Four ways to register.** A fluent API, nested groups that share a prefix,
  middleware and a name prefix, PHP attributes, and arrays or files that return
  them. All of them fill the same table. [Defining routes](#defining-routes)
- **Typed parameters.** Integer, slug, UUID, one segment, the rest of the path or
  your own regular expression. A value that does not fit is a miss.
  [Pattern syntax](#pattern-syntax)
- **Optional parts and defaults.** `/archive[/{year:int}[/{month:int}]]` serves
  three URLs with one route. [Pattern syntax](#pattern-syntax)
- **Route data.** Each route may carry middleware names and free metadata for
  your dispatcher. [Fluent API](#fluent-api-and-any-protocol)
- **Early checks.** A malformed pattern, a duplicate route or a name used twice
  throws at definition, with its own class and code. [Errors](#errors)

**Matching**

- **Static and dynamic paths.** Fixed paths are one hash lookup; paths with
  placeholders are joined into combined PCRE expressions per method
  ([ADR-001](docs/adr/ADR-001-composite-matching-strategy.md)). A fixed path
  wins over a pattern. Another strategy implements `RouteMatcher`.
- **Hosts and schemes.** A route may be bound to a host, with parameters in it,
  and to a scheme. A request without that context never reaches a bound route.
  [Hosts and schemes](#hosts-and-schemes)
- **Trailing slashes.** Two different paths (the default), normalized, or a
  redirect target. [Policies](#trailing-slashes-and-the-fallback-route)
- **404, 405 and fallback.** A miss throws, and a wrong method throws with the
  allowed methods; a fallback route can replace the 404.
  [Fallback](#trailing-slashes-and-the-fallback-route)
- **Any protocol.** Methods are plain strings, and an adapter implements
  `RequestNormalizer` to read its native request.
  [ADR-002](docs/adr/ADR-002-protocol-agnostic-design.md)

**Around the match**

- **URL generation.** Paths from a route name, with encoded values, a query
  string and an optional base URL. A value that breaks the parameter's type is
  refused. [URL generation](#url-generation)
- **Cached route table.** Stored in a PHP file, which OPcache keeps in shared
  memory, or in a PSR-16 cache; another store implements `RouteCacheStore`.
  [Caching](#caching-the-compiled-table)
- **Observation.** In-memory counters and average duration, PSR-14 events, or
  your own `MatchObserver`. [Observing matches](#observing-matches)
- **Middleware pipeline.** An optional runner that wraps a handler in middleware
  over a context array, for any protocol. [Middleware](#middleware)

| Integration | Optional package |
|---|---|
| PSR-14 events for matches and misses | `psr/event-dispatcher` and a dispatcher |
| PSR-16 storage of the compiled table | `psr/simple-cache` and a cache |

## Requirements

- PHP 8.4 or later.
- [`kariricode/exception`](https://github.com/KaririCode-PHP/exception) ^3.0,
  which brings `kariricode/contract`. Composer installs both.
- Optional: `psr/event-dispatcher` for PSR-14 events and `psr/simple-cache` for a
  route table in a PSR-16 cache, each with an implementation of your choice.

## Installation

```bash
composer require kariricode/router
```

## Usage

After installing the package in a Composer project, save this example as
`routes.php` at the project root and run `php -d zend.assertions=1 -d assert.exception=1 routes.php`.
The handlers are plain names; no HTTP server or controller is needed to resolve
a route.

```php
<?php

declare(strict_types=1);

use KaririCode\Router\Core\Generator\RouteUrlGenerator;
use KaririCode\Router\Core\RouteRegistry;

require_once 'vendor/autoload.php';

$router = new RouteRegistry();
$router->get('/users', 'UserIndex', 'users.index')
    ->get('/users/{id:int}', 'UserShow', 'users.show')
    ->post('/users', 'UserStore', 'users.store');

$result = $router->match('GET', '/users/42');
assert($result->handler() === 'UserShow');
assert($result->parameters->getInt('id') === 42);
assert($result->routeName() === 'users.show');

$url = (new RouteUrlGenerator($router))->generate('users.show', ['id' => 42]);
assert($url === '/users/42');
echo $url . PHP_EOL;
```

Expected output: `/users/42`.

The handler is a definition: the router never calls it. Your dispatcher resolves `'Controller::action'`, `[Controller::class, 'action']`, a service id or a Closure.

## Defining routes

### Fluent API and any protocol

```php
$router->get('/health', 'HealthCheck');                 // GET and HEAD
$router->put('/users/{id:int}', 'UserUpdate', 'users.update', middleware: ['auth']);
$router->route(['UNARY'], '/greeter.Greeter/{method}', 'GrpcGateway', 'grpc');
$router->route(['GET'], '/reports/{format}', 'Reports', 'reports', defaults: ['format' => 'pdf'], metadata: ['cache' => 60]);
```

### Groups

```php
use KaririCode\Router\Core\RouteGroup;

$router->group('/api/v1', static function (RouteGroup $api): void {
    $api->get('/users', 'UserIndex', 'users');

    $api->group('/admin', static function (RouteGroup $admin): void {
        $admin->get('/stats', 'AdminStats', 'stats');   // GET /api/v1/admin/stats, named api.admin.stats
    }, middleware: ['auth.admin'], namePrefix: 'admin.');
}, middleware: ['auth.api'], namePrefix: 'api.');
```

Middleware runs outer group first, then inner group, then the route's own.

### Attributes

```php
use KaririCode\Router\Attribute\Controller;
use KaririCode\Router\Attribute\Route;
use KaririCode\Router\Core\AttributeRouteLoader;

#[Controller('/api/v1/posts', middleware: ['auth'], namePrefix: 'posts.')]
final class PostController
{
    #[Route('/{id:int}', method: ['GET', 'HEAD'], name: 'show')]
    public function show(): void {}

    #[Route('/', method: 'POST', name: 'store')]
    public function store(): void {}
}

foreach ((new AttributeRouteLoader())->loadFromClass(PostController::class) as $route) {
    $router->addRoute($route);
}
```

The prefix and the pattern are joined as written: `#[Route('/')]` under `/api/v1/posts` is `/api/v1/posts/`.

### Route files

```php
// config/routes.php
return [
    ['GET', '/health', 'HealthCheck', 'health'],
    ['GET|POST', '/search', 'Search', 'search', 'middleware' => ['throttle'], 'defaults' => ['page' => '1']],
    ['group' => '/admin', 'middleware' => ['auth'], 'name_prefix' => 'admin.', 'routes' => [
        ['GET', '/stats', 'AdminStats', 'stats'],
    ]],
    ['group' => '', 'host' => '{tenant}.app.com', 'scheme' => 'https', 'routes' => [
        ['GET', '/dashboard', 'Dashboard', 'dashboard'],
    ]],
];
```

```php
// illustrative — needs the setup of your application
use KaririCode\Router\Core\ArrayRouteLoader;

foreach ((new ArrayRouteLoader())->loadFile(__DIR__ . '/config/routes.php') as $route) {
    $router->addRoute($route);
}
```

## Pattern syntax

| Placeholder | Matches |
|---|---|
| `{name}` | one path segment (no "/", no control characters) |
| `{id:int}` | decimal digits (`integer` is an alias) |
| `{slug:slug}` | lowercase words joined by "-" |
| `{id:uuid}` | 8-4-4-4-12 hexadecimal, any case |
| `{path:any}` | the rest of the path, "/" included |
| `{day:regex(\d{4}-\d{2}-\d{2})}` | your own PCRE expression |

Square brackets mark optional parts at the end of a pattern, and they nest:

```php
use KaririCode\Router\Core\RouteEntry;

$router->get('/articles/{id:int}[/{slug:slug}]', 'Article');      // /articles/42 and /articles/42/hello-world
$router->get('/archive[/{year:int}[/{month:int}]]', 'Archive');   // /archive, /archive/2026, /archive/2026/12
$router->route(['GET'], '/feed[/{format}]', 'Feed', defaults: ['format' => 'rss']);
$router->addRoute((new RouteEntry(['GET'], '/u/{name}', 'Profile'))->where('name', '[a-z][a-z0-9_]{2,30}'));
```

An optional parameter the path leaves out takes its default. An expression must compile, may not capture (group with `(?:...)`) and may not use backtracking verbs such as `(*MARK)`, which the matcher reserves.

Patterns match the raw path, without percent-decoding: `match()` adds a leading "/" only when it is missing, so `//users` does not match `/users`. A mistake fails when the route is defined, never on a request: `{id:\d+}`, `{user-id}`, a stray brace, a repeated name, a capturing expression, an optional part in the middle, a pattern without a leading "/", a second route for the same method, pattern, host and scheme, or a second route with the same name all throw `RouteCompilationException`.

A static route beats a pattern that also matches its path, whatever the order: `/users/new` wins over `/users/{id}`. Among patterns of one method, the first registered wins.

## Hosts and schemes

A route bound to a host or a scheme matches only when the request arrived on them. Pass both in a `MatchContext`; a host placeholder joins the parameters.

```php
// illustrative — $request comes from your application or an earlier example
use KaririCode\Router\Core\RouteGroup;
use KaririCode\Router\ValueObject\MatchContext;

$router->host('{tenant}.app.com', static function (RouteGroup $tenant): void {
    $tenant->get('/dashboard', 'Dashboard', 'dashboard');
}, scheme: 'https');
$router->route(['GET'], '/status', 'Status', host: 'status.example.com');

$uri = $request->getUri(); // PSR-7, in the HTTP adapter
$result = $router->match('GET', '/dashboard', new MatchContext($uri->getHost(), $uri->getScheme()));
$result->parameters->get('tenant'); // 'acme' for https://acme.app.com/dashboard
```

- A host pattern is labels joined by "."; `{name}` matches part or all of one label, "*" one label without capturing. Matching ignores case (RFC 4343).
- `MatchContext` lowercases the host and drops the port and a trailing dot.
- A bound route needs a context that meets its binding: `match()` without one serves only unbound routes, so a forgotten context fails closed.
- Within the static tier and within the pattern tier, bound routes are tried before unbound ones, and routes that differ only by binding can share a path.
- `#[Controller(host: ..., scheme: ...)]`, `#[Route(host: ..., scheme: ...)]` and route files bind routes too; a route's own host or scheme wins over its group's.

## Trailing slashes and the fallback route

```php
use KaririCode\Router\Core\RouteRegistry;
use KaririCode\Router\Enum\TrailingSlashPolicy;

$router = new RouteRegistry(trailingSlash: TrailingSlashPolicy::Redirect);
$router->get('/users', 'UserIndex');
$router->fallback([ErrorController::class, 'notFound']);

$router->match('GET', '/users/')->redirectTo; // '/users': redirect there with 301 or 308
$router->match('GET', '/missing')->isFallback; // true: run it, answer 404
```

| Policy | `/users/` against a route `/users` |
|---|---|
| `Strict` (default) | no match: RFC 3986 makes them two paths |
| `Normalize` | match: trailing slashes are dropped first; patterns may not end with "/" |
| `Redirect` | a result with `redirectTo` set to `/users`, for your adapter to redirect |

The fallback answers any miss that is not a 405, after the redirect; `MethodNotAllowedException` still throws for a path that exists for other methods. Check `redirectTo` and `isFallback` before dispatching. A path that starts with `//` or `/\`, which a browser reads as another host, is never redirected.

## URL generation

```php
// illustrative — needs the setup of your application
use KaririCode\Router\Core\Generator\RouteUrlGenerator;

$generator = new RouteUrlGenerator($router);
$generator->generate('users.show', ['id' => 42, 'tab' => 'posts']);   // '/users/42?tab=posts'
$generator->generate('files.show', ['path' => 'docs/2026/report final.pdf']);
// '/files/docs/2026/report%20final.pdf'
$generator->withBase('https://api.example.com')->generate('users.index', [], ['page' => '2']);
// 'https://api.example.com/users?page=2'
$generator->generate('archive', ['year' => 2026]); // '/archive/2026' for /archive[/{year:int}[/{month:int}]]
```

Optional parts are written down to the deepest one holding a parameter given with a value other than its default. Host parameters never go to the query string: put the host in `withBase()`. Without a base, a path never starts with `//`, which a browser reads as another host: it starts with `/.//`, the same path on this host. A value that makes a segment `.` or `..` is refused (RO 5022), since a browser resolves it to another path.

## Caching the compiled table

```php
// illustrative — reads files or directories of your application
use KaririCode\Router\Core\Cache\PhpFileStore;
use KaririCode\Router\Core\Matcher\CachedMatcher;
use KaririCode\Router\Core\Matcher\CompositeRouteMatcher;
use KaririCode\Router\Core\RouteRegistry;

$matcher = new CachedMatcher(new CompositeRouteMatcher(), new PhpFileStore(__DIR__ . '/var/cache/routes.php'));
$router = new RouteRegistry($matcher);

if (!$matcher->isCached()) {
    require __DIR__ . '/config/routes.php'; // registers on $router
    $matcher->warm();                        // usually a deploy step
}
```

With OPcache on, the table file is read from shared memory. `Integration\SimpleCacheStore` keeps the same table in any PSR-16 cache (`composer require psr/simple-cache` plus an implementation). A table in an older format is ignored, and so is a table written for other routes when the router has routes of its own to compare. The example above registers none once a table exists: run `clear()` and `warm()` in every deploy, and register the routes on every boot if you generate URLs ([Limits](#limits)). Closure handlers cannot be cached. The trailing-slash policy and the fallback are not part of the table: set them on every boot.

## Observing matches

```php
// illustrative — needs the setup of your application
use KaririCode\Router\Core\MatchStatistics;
use KaririCode\Router\Core\ObservedRouter;
use KaririCode\Router\Integration\EventDispatcherBridge;

$statistics = new MatchStatistics();
$observed = new ObservedRouter($router, $statistics);
$observed->match('GET', '/users/42');
$statistics->averageDurationNs();

$evented = new ObservedRouter($router, new EventDispatcherBridge($psr14Dispatcher)); // RouteMatched, RouteMissed events
```

For a match, observers get the result and the duration; for a miss, the method, a failure without the path, and the duration. The result of a match holds the parameters, which are parts of the path and may be personal data: redact them before you log or export them. A fallback result is reported as a miss.

## Middleware

```php
// illustrative — $middlewareInstances comes from your application or an earlier example
use KaririCode\Router\Core\Middleware\MiddlewarePipeline;

$response = (new MiddlewarePipeline())->execute($middlewareInstances, $handler, $context);
```

`Contract\Middleware` works on a context array, so the same middleware serves every protocol. PSR-15 middleware stays in kariricode/http.

## Limits

- Routes with closure handlers, metadata holding objects or other unserializable values cannot be cached: `warm()` fails with `UncacheableRouteException` (a `RouteCompilationException`) ([ADR-003](docs/adr/ADR-003-opcache-route-caching.md)).
- The cached table serves matches, not names. An application that skips registering its routes when `isCached()` is true gets an empty `routes()`, and URL generation fails with `UnknownRouteNameException`. Such an application also keeps serving the table of an earlier deploy until it is cleared or warmed again, because there are no routes to compare it with ([ADR-003](docs/adr/ADR-003-opcache-route-caching.md)).
- Parameters are not percent-decoded: decode a value once, where you expect encoded data ([SECURITY.md](SECURITY.md#asvs-50-requirement-map)).
- A host or scheme binding chooses a route; it does not authorize the request. The router does not check how costly your own regular expressions are ([SECURITY.md](SECURITY.md#scope)).
- `MatchStatistics` counts in the memory of one process, so under PHP-FPM it covers one request. Send events or use your own observer to keep totals ([ADR-009](docs/adr/ADR-009-observers-and-psr-integration.md)).
- `where()` exists on `RouteEntry` only: the registry's fluent methods return the registry, so `$router->get(...)->where(...)` does not work ([ADR-004](docs/adr/ADR-004-optional-params-custom-constraints.md), amendment 4.2.0).
- Several `{name:any}` placeholders in one pattern make a long path costly to match, and a path that reaches PCRE's limit counts as a miss: one per pattern is enough for most routes.
- A host placeholder takes any character except `.`, `/` and the control characters, and the `any` type of a path takes every value a request sends, `..` included: check a tenant or a file name before you use it.
- A constraint expression may hold no capturing group and no backtracking verb `(*...)` (RO 5007) ([ADR-004](docs/adr/ADR-004-optional-params-custom-constraints.md)).
- The router matches a method and a path from any protocol, but it does not serve requests: the HTTP, gRPC, WebSocket and SSE packages normalize their requests for it ([ADR-002](docs/adr/ADR-002-protocol-agnostic-design.md)).

## Errors

Every failure is one final class on a family base of kariricode/exception, so an edge can map it without knowing the router; its private constructor fixes its code and each named constructor states one rule (ADR-010). Codes are in block 5000–5099 of the ecosystem registry, prefix RO; messages never repeat the client's method, path or values, and what varies is typed data on the failure (`$pattern`, `$parameter`, `$routeName`, `$allowedMethods`, …). `RouterException` takes every failure; `RouteCompilationException`, `RouteCacheException`, `RouteFileException` and `UrlGenerationException` take the failures of their block.

```php
// illustrative — $router and $responses come from your application
use KaririCode\Router\Exception\MethodNotAllowedException;
use KaririCode\Router\Exception\RouteNotFoundException;

try {
    $result = $router->match($method, $path);
} catch (MethodNotAllowedException $e) {
    return $responses->methodNotAllowed(allow: implode(', ', $e->allowedMethods));
} catch (RouteNotFoundException) {
    return $responses->notFound();
}
```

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

## Conformance

This revision declares KaririCode Specification 4.11.0, ARFA 1.3 level 1 and ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

The records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 1 |
| Error codes | RO 5000–5099 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 64 public types tagged `@api` are covered: within 6.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.11.0 §32.3). Message texts, performance and cache or serialized formats are not part of the promise.

## Development

The tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`), which installs the versions that `devkit.php` pins and runs them with the configs at the root of this repository. Install once the `kcode` release that [ci.yml](.github/workflows/ci.yml) pins by version and SHA-256, then:

```bash
composer install   # runtime: kariricode/exception, kariricode/contract
kcode init         # toolchain into .kcode/
composer check     # style, PHPStan max, Psalm 1, complexity, the three suites, mutation
composer security  # audit of the runtime and the toolchain, secret scan
```

| Command | Gate |
|---|---|
| `composer test` | unit, integration and conformance suites |
| `composer test-conformance` | KaririCode Spec V4.11.0 §29.2 rules |
| `composer phpstan` / `composer psalm` | level max / errorLevel 1 |
| `composer complexity` | Spec §13 budgets |
| `composer mutation` | Infection, MSI ≥ 80% |
| `composer perf-cachegrind` | instruction counts of the lane router-match within 1% of the baseline (§13.4; needs Valgrind) |
| `composer cs-check` / `composer cs-fix` | PER Coding Style |
| `composer sbom` | CycloneDX 1.5 SBOM |

## Documentation

- [SPEC-001: router architecture](docs/spec/SPEC-001-router-architecture.md)
- [QD-V4103-COMPLIANCE: kariricode/router](docs/quality/QD-V4103-COMPLIANCE.md)
- [QD-V480-COMPLIANCE: kariricode/router](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/router](docs/quality/QD-V460-COMPLIANCE.md)
- [Quality report against Spec V4.3.3](docs/quality/QD-V433-COMPLIANCE.md)
- [Compatibility record with kariricode/exception 2.x and 3.x](docs/quality/QD-EXCEPTION-3-COMPATIBILITY.md): historical: the checks with `kariricode/exception` 2.x and 3.x, before 6.1.0 required 3.x
- Reviews of the 4.0 code: [code review](docs/review/CODE-REVIEW-V4.0.md), [protocol gap analysis](docs/review/PROTOCOL-GAP-ANALYSIS-V4.0.md)
- ADRs: [001 composite matching](docs/adr/ADR-001-composite-matching-strategy.md), [002 protocol-agnostic design](docs/adr/ADR-002-protocol-agnostic-design.md), [003 route cache](docs/adr/ADR-003-opcache-route-caching.md), [004 optional parts and expressions](docs/adr/ADR-004-optional-params-custom-constraints.md), [005 host and scheme](docs/adr/ADR-005-host-scheme-matching.md), [006 trailing slash and fallback](docs/adr/ADR-006-trailing-slash-and-fallback.md), [007 exceptions and codes](docs/adr/ADR-007-exception-families-and-code-block.md), [008 toolchain](docs/adr/ADR-008-toolchain-through-kcode.md), [009 observers and PSR integration](docs/adr/ADR-009-observers-and-psr-integration.md), [010 one class per failure](docs/adr/ADR-010-one-class-per-failure.md)
- [Upgrading to 6.0, to 5.0, from 4.1 and from the 4.0 code](UPGRADE.md)

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/router/issues); pull requests
must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
