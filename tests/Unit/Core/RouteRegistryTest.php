<?php

declare(strict_types=1);

namespace KaririCode\Router\Tests\Unit\Core;

use KaririCode\Router\Core\RouteEntry;
use KaririCode\Router\Core\RouteGroup;
use KaririCode\Router\Core\RouteRegistry;
use KaririCode\Router\Exception\MethodNotAllowedException;
use KaririCode\Router\Exception\RouteCompilationException;
use KaririCode\Router\Exception\RouteNotFoundException;
use KaririCode\Router\Exception\RouterCode;
use KaririCode\Router\Matcher\StaticMatcher;
use KaririCode\Router\ValueObject\MatchContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RouteRegistry::class)]
final class RouteRegistryTest extends TestCase
{
    #[Test]
    public function fluentMethodsRegisterTheirMethods(): void
    {
        $router = (new RouteRegistry())
            ->get('/a', 'get', 'a')
            ->post('/b', 'post')
            ->put('/c', 'put')
            ->patch('/d', 'patch')
            ->delete('/e', 'delete', null, ['auth']);

        self::assertSame(
            [['GET', 'HEAD'], ['POST'], ['PUT'], ['PATCH'], ['DELETE']],
            array_map(static fn(RouteEntry $route): array => $route->methods, $router->routes()),
        );
        self::assertSame('get', $router->match('HEAD', '/a')->handler());
        self::assertSame('a', $router->match('GET', '/a')->routeName());
        self::assertSame('put', $router->match('PUT', '/c')->handler());
        self::assertSame('patch', $router->match('PATCH', '/d')->handler());
        self::assertSame(['auth'], $router->match('DELETE', '/e')->middleware);
    }

    #[Test]
    public function routeAcceptsMethodsOfAnyProtocolWithDefaultsAndMetadata(): void
    {
        $router = (new RouteRegistry())->route(['unary'], '/greeter/{name}', 'Greeter', 'greet', ['auth'], ['lang' => 'en'], ['rpc' => true]);
        $result = $router->match('UNARY', '/greeter/ana');

        self::assertSame('Greeter', $result->handler());
        self::assertSame(['lang' => 'en', 'name' => 'ana'], $result->parameters->all());
        self::assertSame(['rpc' => true], $result->route->metadata);
        self::assertSame(['auth'], $result->middleware);
        self::assertSame($result->route, $router->namedRoute('greet'));
    }

    #[Test]
    public function matchAddsTheLeadingSlash(): void
    {
        $router = (new RouteRegistry())->get('/users/{id:int}', 'h');

        self::assertSame('42', $router->match('get', 'users/42')->parameters->get('id'));
    }

    #[Test]
    public function aMissIsNotFoundWhenNoRouteHasThePath(): void
    {
        $router = (new RouteRegistry())->get('/users', 'h');

        try {
            $router->match('GET', '/missing/thing');
            self::fail('RouteNotFoundException expected');
        } catch (RouteNotFoundException $e) {
            self::assertSame(RouterCode::RouteNotFound, $e->errorCode);
            self::assertStringNotContainsString('missing', $e->getMessage());
        }
    }

    #[Test]
    public function aMissIsMethodNotAllowedWhenThePathExistsForOtherMethods(): void
    {
        $router = (new RouteRegistry())->get('/users/{id:int}', 'show')->post('/users/{id:int}', 'update');

        try {
            $router->match('DELETE', '/users/7');
            self::fail('MethodNotAllowedException expected');
        } catch (MethodNotAllowedException $e) {
            self::assertSame(['GET', 'HEAD', 'POST'], $e->allowedMethods);
        }
    }

    #[Test]
    public function groupsRegisterTheirResolvedRoutes(): void
    {
        $router = (new RouteRegistry())->group('/admin', static function (RouteGroup $group): void {
            $group->get('/stats', 'stats', 'stats', ['etag']);
        }, ['auth'], 'admin.');

        $result = $router->match('GET', '/admin/stats');

        self::assertSame('admin.stats', $result->routeName());
        self::assertSame(['auth', 'etag'], $result->middleware);
        self::assertSame('/admin/stats', $router->namedRoute('admin.stats')?->pattern);
    }

    #[Test]
    public function routesAndNamesAreKeptInRegistrationOrder(): void
    {
        $router = (new RouteRegistry())->get('/b', 'b', 'b')->get('/a', 'a');

        self::assertSame(['/b', '/a'], array_map(static fn(RouteEntry $route): string => $route->pattern, $router->routes()));
        self::assertNull($router->namedRoute('a'));
        self::assertSame('/b', $router->namedRoute('b')?->pattern);
    }

    #[Test]
    public function aRegisteredPatternMustStartWithASlash(): void
    {
        $this->expectException(RouteCompilationException::class);
        $this->expectExceptionCode(RouterCode::InvalidPattern->value);

        (new RouteRegistry())->get('users', 'h');
    }

    #[Test]
    public function aSecondRouteForTheSameMethodAndPatternIsRejected(): void
    {
        $router = (new RouteRegistry())->get('/users/{id}', 'show');

        try {
            $router->route(['HEAD'], '/users/{id}', 'other');
            self::fail('RouteCompilationException expected');
        } catch (RouteCompilationException $e) {
            self::assertSame(RouterCode::DuplicateRoute, $e->errorCode);
            self::assertStringContainsString('HEAD "/users/{id}"', $e->getMessage());
        }

        $router->post('/users/{id}', 'update');
        self::assertCount(2, $router->routes(), 'another method on the same pattern is fine');
    }

    #[Test]
    public function aRejectedRouteLeavesTheRegistryUnchanged(): void
    {
        $router = (new RouteRegistry())->get('/a', 'a', 'name');

        try {
            $router->get('/b', 'b', 'name');
        } catch (RouteCompilationException $e) {
            self::assertSame(RouterCode::DuplicateRouteName, $e->errorCode);
        }

        try {
            $router->route(['POST', 'GET'], '/a', 'again');
        } catch (RouteCompilationException $e) {
            self::assertSame(RouterCode::DuplicateRoute, $e->errorCode);
        }

        self::assertCount(1, $router->routes());
        self::assertSame('a', $router->namedRoute('name')?->handler);

        $this->expectException(RouteNotFoundException::class);
        $router->match('GET', '/b');
    }

    #[Test]
    public function aRouteRejectedForItsMethodsDoesNotClaimTheOthers(): void
    {
        $router = (new RouteRegistry())->get('/a', 'a');

        try {
            $router->route(['POST', 'GET'], '/a', 'again');
        } catch (RouteCompilationException) {
        }

        $router->post('/a', 'post');
        self::assertSame('post', $router->match('POST', '/a')->handler());
    }

    #[Test]
    public function aCustomMatcherReceivesTheRoutes(): void
    {
        $matcher = new StaticMatcher();
        $router = new RouteRegistry($matcher);
        $router->get('/health', 'HealthCheck');

        self::assertSame('HealthCheck', $matcher->match('GET', '/health')?->handler());
    }

    #[Test]
    public function optionalPartsAndExpressionsMatchThroughTheJoinedExpressions(): void
    {
        $router = (new RouteRegistry())
            ->route(['GET'], '/archive[/{year:int}[/{month:int}]]', 'archive', defaults: ['month' => '1'])
            ->get('/events/{day:regex(\d{4}-\d{2}-\d{2})}', 'events')
            ->get('/users/{id:int}[/{tab}]', 'user');

        self::assertSame(['month' => '1'], $router->match('GET', '/archive')->parameters->all());
        self::assertSame(['month' => '1', 'year' => '2026'], $router->match('GET', '/archive/2026')->parameters->all());
        self::assertSame(['month' => '3', 'year' => '2026'], $router->match('GET', '/archive/2026/3')->parameters->all());
        self::assertSame('events', $router->match('GET', '/events/2026-12-07')->handler());
        self::assertSame(['id' => '7'], $router->match('GET', '/users/7')->parameters->all());
        self::assertSame(['id' => '7', 'tab' => 'posts'], $router->match('GET', '/users/7/posts')->parameters->all());

        $this->expectException(RouteNotFoundException::class);
        $router->match('GET', '/events/2026-12-7');
    }

    #[Test]
    public function routeBindsAHostAndAScheme(): void
    {
        $router = (new RouteRegistry())->route(['GET'], '/dashboard', 'tenant', 'dashboard', host: '{tenant}.app.com', scheme: 'https');

        $result = $router->match('GET', '/dashboard', new MatchContext('Acme.App.com:443', 'HTTPS'));
        self::assertSame(['tenant' => 'acme'], $result->parameters->all());
        $route = $router->namedRoute('dashboard');
        self::assertNotNull($route);
        self::assertSame('{tenant}.app.com', $route->host);
        self::assertSame('https', $route->scheme);

        $this->expectException(RouteNotFoundException::class);
        $router->match('GET', '/dashboard');
    }

    #[Test]
    public function hostBindsTheRoutesItDefinesUnlessTheyNameTheirOwn(): void
    {
        $router = (new RouteRegistry())->host('{tenant}.app.com', static function (RouteGroup $tenant): void {
            $tenant->get('/dashboard', 'dashboard', 'dashboard')
                ->map(['GET'], '/status', 'status', 'status', host: 'status.app.com')
                ->group('/admin', static function (RouteGroup $admin): void {
                    $admin->get('/users', 'users', 'users');
                }, namePrefix: 'admin.');
        }, scheme: 'https');

        self::assertSame(['dashboard', 'status', 'admin.users'], array_map(static fn(RouteEntry $route): ?string => $route->name, $router->routes()));
        self::assertSame(['{tenant}.app.com', 'status.app.com', '{tenant}.app.com'], array_map(static fn(RouteEntry $route): ?string => $route->host, $router->routes()));
        self::assertSame(['https', 'https', 'https'], array_map(static fn(RouteEntry $route): ?string => $route->scheme, $router->routes()));
        self::assertSame(['tenant' => 'acme'], $router->match('GET', '/admin/users', new MatchContext('acme.app.com', 'https'))->parameters->all());
        self::assertSame('status', $router->match('GET', '/status', new MatchContext('status.app.com', 'https'))->handler());
    }

    #[Test]
    public function routesThatDifferOnlyByBindingCoexist(): void
    {
        $router = (new RouteRegistry())
            ->get('/users', 'anywhere')
            ->route(['GET'], '/users', 'api', host: 'api.test')
            ->route(['GET'], '/users', 'api.secure', host: 'api.test', scheme: 'https')
            ->route(['GET'], '/users', 'secure', scheme: 'https');

        self::assertCount(4, $router->routes());
        self::assertSame('api', $router->match('GET', '/users', new MatchContext('api.test', 'http'))->handler());
        self::assertSame('api', $router->match('GET', '/users', new MatchContext('api.test', 'https'))->handler(), 'bound routes keep their registration order');
        self::assertSame('secure', $router->match('GET', '/users', new MatchContext('www.test', 'https'))->handler());
        self::assertSame('anywhere', $router->match('GET', '/users')->handler());
    }

    #[Test]
    public function aSecondRouteWithTheSameBindingIsRejectedWhateverTheHostCase(): void
    {
        $router = (new RouteRegistry())->route(['GET'], '/users', 'api', host: 'api.test', scheme: 'https');

        try {
            $router->route(['GET'], '/users', 'again', host: 'API.Test', scheme: 'https');
            self::fail('RouteCompilationException expected');
        } catch (RouteCompilationException $e) {
            self::assertSame(RouterCode::DuplicateRoute, $e->errorCode);
        }

        $router->route(['GET'], '/users', 'insecure', host: 'api.test');
        self::assertCount(2, $router->routes());
    }

    #[Test]
    public function anotherHostsRoutesNeverTurnANotFoundIntoAMethodNotAllowed(): void
    {
        $router = (new RouteRegistry())
            ->route(['POST'], '/users/{id:int}', 'admin', host: 'admin.test')
            ->get('/users/{id:int}', 'show');

        try {
            $router->match('DELETE', '/users/7', new MatchContext('www.test'));
            self::fail('MethodNotAllowedException expected');
        } catch (MethodNotAllowedException $e) {
            self::assertSame(['GET', 'HEAD'], $e->allowedMethods);
        }

        try {
            $router->match('DELETE', '/users/7', new MatchContext('admin.test'));
            self::fail('MethodNotAllowedException expected');
        } catch (MethodNotAllowedException $e) {
            self::assertSame(['POST', 'GET', 'HEAD'], $e->allowedMethods);
        }

        $router = (new RouteRegistry())->route(['POST'], '/admin', 'admin', host: 'admin.test');
        $this->expectException(RouteNotFoundException::class);
        $router->match('GET', '/admin', new MatchContext('www.test'));
    }
}
