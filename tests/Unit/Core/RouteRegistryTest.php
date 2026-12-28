<?php

declare(strict_types=1);

namespace KaririCode\Router\Tests\Unit\Core;

use KaririCode\Router\Core\Matcher\StaticMatcher;
use KaririCode\Router\Core\RouteEntry;
use KaririCode\Router\Core\RouteGroup;
use KaririCode\Router\Core\RouteRegistry;
use KaririCode\Router\Enum\TrailingSlashPolicy;
use KaririCode\Router\Exception\MethodNotAllowedException;
use KaririCode\Router\Exception\RouteCompilationException;
use KaririCode\Router\Exception\RouteNotFoundException;
use KaririCode\Router\Exception\RouterCode;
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
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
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
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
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
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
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

    #[Test]
    public function strictKeepsTheTwoSpellingsApart(): void
    {
        $router = (new RouteRegistry())->get('/users', 'users');

        self::assertNull($router->match('GET', '/users')->redirectTo);

        $this->expectException(RouteNotFoundException::class);
        $router->match('GET', '/users/');
    }

    #[Test]
    public function normalizeDropsTrailingSlashesAndKeepsTheRoot(): void
    {
        $router = (new RouteRegistry(trailingSlash: TrailingSlashPolicy::Normalize))
            ->get('/', 'home')
            ->get('/users', 'users')
            ->get('/items/{id}', 'item');

        self::assertSame('users', $router->match('GET', '/users/')->handler());
        self::assertSame('users', $router->match('GET', 'users//')->handler());
        self::assertSame(['id' => '7'], $router->match('GET', '/items/7/')->parameters->all());
        self::assertSame('home', $router->match('GET', '/')->handler());
        self::assertSame('home', $router->match('GET', '//')->handler());
        self::assertSame('home', $router->match('GET', '')->handler());
        self::assertNull($router->match('GET', '/users/')->redirectTo);
    }

    #[Test]
    public function normalizeRejectsAPatternEndingWithASlash(): void
    {
        $router = new RouteRegistry(trailingSlash: TrailingSlashPolicy::Normalize);
        $router->get('/', 'home');
        (new RouteRegistry())->get('/users/', 'strict accepts it');

        try {
            $router->get('/users/', 'users');
            self::fail('RouteCompilationException expected');
        } catch (RouteCompilationException $e) {
            self::assertSame(RouterCode::InvalidPattern, $e->errorCode);
            self::assertSame('[RO_5000] Route pattern "/users/" is invalid: a pattern does not end with "/" when the registry normalizes trailing slashes.', $e->getMessage());
        }

        self::assertCount(1, $router->routes());
    }

    #[Test]
    public function redirectReturnsTheRouteOfTheOtherSpelling(): void
    {
        $router = (new RouteRegistry(trailingSlash: TrailingSlashPolicy::Redirect))
            ->get('/users', 'users', middleware: ['auth'])
            ->get('/docs/', 'docs')
            ->get('/items/{id}', 'item');

        $users = $router->match('GET', '/users/');
        self::assertSame('/users', $users->redirectTo);
        self::assertSame('users', $users->handler());
        self::assertSame(['auth'], $users->middleware);
        self::assertFalse($users->isFallback);
        self::assertSame('/users', $router->match('GET', '/users//')->redirectTo);
        self::assertSame('/docs/', $router->match('GET', '/docs')->redirectTo);
        self::assertSame(['id' => '7'], $router->match('GET', '/items/7/')->parameters->all());
        self::assertSame('/items/7', $router->match('GET', '/items/7/')->redirectTo);
        self::assertNull($router->match('GET', '/users')->redirectTo, 'an exact match is no redirect');
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function aRedirectNeedsTheSameMethodAndContext(): void
    {
        $router = (new RouteRegistry(trailingSlash: TrailingSlashPolicy::Redirect))
            ->get('/users', 'users')
            ->route(['GET'], '/admin', 'admin', host: 'admin.test');

        self::assertSame('/admin', $router->match('GET', '/admin/', new MatchContext('admin.test'))->redirectTo);

        foreach ([['POST', '/users/', new MatchContext()], ['GET', '/admin/', new MatchContext()], ['GET', '/', new MatchContext()]] as [$method, $path, $context]) {
            try {
                $router->match($method, $path, $context);
                self::fail('RouteNotFoundException expected for ' . $method . ' ' . $path);
            } catch (RouteNotFoundException) {
            }
        }
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function aRedirectNeverNamesAnotherHost(): void
    {
        $router = (new RouteRegistry(trailingSlash: TrailingSlashPolicy::Redirect))
            ->get('/', 'home')
            ->get('/evil.example', 'page')
            ->get('/files/{path:any}', 'file')
            ->get('/{path:any}/', 'any');

        self::assertSame('/pages/', $router->match('GET', '/pages')->redirectTo);

        foreach (['//evil.example', '///evil.example', '//evil.example/x'] as $path) {
            $this->assertMisses($router, 'GET', $path);
        }

        $router = (new RouteRegistry(trailingSlash: TrailingSlashPolicy::Redirect))->get('/', 'home')->get('/evil.example', 'page');

        foreach (['//', '//evil.example/', '///evil.example//'] as $path) {
            $this->assertMisses($router, 'GET', $path);
        }
    }

    /** A browser reads "\" as "/" and drops tabs and line breaks (WHATWG URL), so each path would name another host. */
    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function aRedirectNeverStartsWithWhatABrowserReadsAsTwoSlashes(): void
    {
        $withoutSlash = (new RouteRegistry(trailingSlash: TrailingSlashPolicy::Redirect))
            ->get('/{page}', 'page')
            ->get('/{path:regex([\s\S]+[^/])}', 'path');
        $withSlash = (new RouteRegistry(trailingSlash: TrailingSlashPolicy::Redirect))->get('/{path:regex([\s\S]+)}/', 'path');

        self::assertSame('/pages', $withoutSlash->match('GET', '/pages/')->redirectTo);
        self::assertSame('/a\\b', $withoutSlash->match('GET', '/a\\b/')->redirectTo, 'a backslash further on is part of the path');
        self::assertSame('/pages/', $withSlash->match('GET', '/pages')->redirectTo);

        foreach (['/\\', '//', '\\', '\\/', '\\\\', '/\\/', '/\\\\', '//\\', "/\t/", "/\r\n\\"] as $start) {
            $this->assertMisses($withoutSlash, 'GET', $start . 'evil.example/');
            $this->assertMisses($withSlash, 'GET', $start . 'evil.example');
        }
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function aMissingLeadingSlashIsAddedAndAnExtraOneIsKept(): void
    {
        foreach (TrailingSlashPolicy::cases() as $policy) {
            $router = (new RouteRegistry(trailingSlash: $policy))
                ->get('/', 'home')
                ->get('/books', 'books')
                ->post('/books', 'store')
                ->get('/books/{id:int}', 'book');

            self::assertSame('home', $router->match('GET', '')->handler());
            self::assertSame('books', $router->match('GET', 'books')->handler());
            self::assertSame(['id' => '1'], $router->match('GET', 'books/1')->parameters->all());

            foreach (['//books', '///books', '//books/', '//books/1', '///books/1', '/books//1'] as $path) {
                $this->assertMisses($router, 'GET', $path);
                $this->assertMisses($router, 'POST', $path);
                $this->assertMisses($router, 'DELETE', $path);
            }
        }
    }

    #[Test]
    public function aPathParameterKeepsAnExtraLeadingSlash(): void
    {
        $router = (new RouteRegistry())->get('/{path:any}', 'file');

        self::assertSame(['path' => 'a/b'], $router->match('GET', '/a/b')->parameters->all());
        self::assertSame(['path' => '/a/b'], $router->match('GET', '//a/b')->parameters->all());
    }

    #[Test]
    public function anExtraLeadingSlashReachesTheFallback(): void
    {
        $router = (new RouteRegistry())->get('/books', 'books')->fallback('NotFound');

        self::assertTrue($router->match('GET', '//books')->isFallback);
        self::assertTrue($router->match('DELETE', '//books')->isFallback, 'no route has the path, so it is no 405');
    }

    #[Test]
    public function aMethodNotAllowedComesBeforeARedirect(): void
    {
        $router = (new RouteRegistry(trailingSlash: TrailingSlashPolicy::Redirect))
            ->get('/users', 'users')
            ->post('/users/', 'store');

        $this->expectException(MethodNotAllowedException::class);
        $router->match('GET', '/users/');
    }

    #[Test]
    public function aMissReturnsTheFallbackInsteadOfThrowing(): void
    {
        $router = (new RouteRegistry())
            ->get('/users', 'users')
            ->fallback(['ErrorController', 'notFound'], ['log']);

        $result = $router->match('GET', '/missing');
        self::assertTrue($result->isFallback);
        self::assertNull($result->redirectTo);
        self::assertSame(['ErrorController', 'notFound'], $result->handler());
        self::assertSame(['log'], $result->middleware);
        self::assertSame([], $result->parameters->all());
        self::assertSame('/', $result->route->pattern);
        self::assertSame(['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], $result->route->methods, 'listed for inspection');
        self::assertTrue($router->match('UNARY', '/svc/Missing')->isFallback, 'any method of any protocol');
        self::assertTrue($router->match('GET', '/users/')->isFallback);
        self::assertFalse($router->match('GET', '/users')->isFallback);
        self::assertCount(1, $router->routes(), 'the fallback is not a registered route');

        $router->fallback('Other');
        self::assertSame('Other', $router->match('GET', '/missing')->handler(), 'a later call replaces it');
        self::assertSame([], $router->match('GET', '/missing')->middleware);

        $this->expectException(MethodNotAllowedException::class);
        $router->match('DELETE', '/users');
    }

    #[Test]
    public function aRedirectComesBeforeTheFallback(): void
    {
        $router = (new RouteRegistry(trailingSlash: TrailingSlashPolicy::Redirect))
            ->get('/users', 'users')
            ->fallback('NotFound');

        self::assertSame('/users', $router->match('GET', '/users/')->redirectTo);
        self::assertTrue($router->match('GET', '/nowhere/')->isFallback);
    }

    /** No route has the path: neither a match, nor a 405, nor a redirect. */
    private function assertMisses(RouteRegistry $router, string $method, string $path): void
    {
        try {
            $router->match($method, $path);
        } catch (RouteNotFoundException) {
            $this->addToAssertionCount(1);

            return;
        }

        self::fail('RouteNotFoundException expected for ' . $method . ' ' . $path);
    }
}
