<?php

declare(strict_types=1);

namespace KaririCode\Router\Tests\Unit\Core;

use KaririCode\Router\Core\RouteEntry;
use KaririCode\Router\Exception\RouteCompilationException;
use KaririCode\Router\Exception\RouterCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RouteEntry::class)]
final class RouteEntryTest extends TestCase
{
    #[Test]
    public function itKeepsEveryFieldAndCompilesThePattern(): void
    {
        $handler = static fn(): string => 'ok';
        $route = new RouteEntry(
            methods: ['get', 'HEAD', 'Get'],
            pattern: '/users/{id:int}',
            handler: $handler,
            name: 'users.show',
            middleware: ['auth'],
            defaults: ['format' => 'json'],
            metadata: ['rate' => 10],
            host: 'api.example.com',
            scheme: 'https',
        );

        self::assertSame(['GET', 'HEAD'], $route->methods);
        self::assertSame('/users/{id:int}', $route->pattern);
        self::assertSame('/users/{id:int}', $route->compiledPattern->raw);
        self::assertSame($handler, $route->handler);
        self::assertSame('users.show', $route->name);
        self::assertSame(['auth'], $route->middleware);
        self::assertSame(['format' => 'json'], $route->defaults);
        self::assertSame(['rate' => 10], $route->metadata);
        self::assertSame('api.example.com', $route->host);
        self::assertSame('https', $route->scheme);
        self::assertSame('api.example.com', $route->hostPattern?->raw);
        self::assertTrue($route->isBound());
    }

    #[Test]
    public function aRouteIsBoundByAHostOrAScheme(): void
    {
        $unbound = new RouteEntry(['GET'], '/x', 'h');
        $scheme = new RouteEntry(['GET'], '/x', 'h', scheme: 'https');
        $host = new RouteEntry(['GET'], '/x', 'h', host: '{tenant}.app.com');

        self::assertFalse($unbound->isBound());
        self::assertNull($unbound->hostPattern);
        self::assertTrue($scheme->isBound());
        self::assertNull($scheme->hostPattern);
        self::assertTrue($host->isBound());
        self::assertSame(['tenant'], $host->hostPattern?->parameterNames);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSchemes(): iterable
    {
        yield 'uppercase' => ['HTTPS'];
        yield 'empty' => [''];
        yield 'starts with a digit' => ['1http'];
        yield 'with a separator' => ['https://'];
        yield 'with a space' => ['ht tp'];
    }

    #[Test]
    #[DataProvider('invalidSchemes')]
    public function aSchemeIsALowercaseRfc3986Scheme(string $scheme): void
    {
        try {
            new RouteEntry(['GET'], '/x', 'h', scheme: $scheme);
            self::fail('RouteCompilationException expected');
        } catch (RouteCompilationException $e) {
            self::assertSame(RouterCode::InvalidConstraint, $e->errorCode);
            self::assertSame('[RO_5007] Route "/x" has an invalid constraint for "scheme": a scheme is written as RFC 3986 defines it, in lowercase, such as https.', $e->getMessage());
        }
    }

    #[Test]
    public function schemesWithDigitsAndPunctuationAreAccepted(): void
    {
        self::assertSame('svn+ssh', (new RouteEntry(['GET'], '/x', 'h', scheme: 'svn+ssh'))->scheme);
        self::assertSame('coap.ws-2', (new RouteEntry(['GET'], '/x', 'h', scheme: 'coap.ws-2'))->scheme);
    }

    #[Test]
    public function anInvalidHostIsRejected(): void
    {
        $this->expectException(RouteCompilationException::class);
        $this->expectExceptionCode(RouterCode::InvalidConstraint->value);

        new RouteEntry(['GET'], '/x', 'h', host: 'api..example.com');
    }

    #[Test]
    public function aNameUsedByTheHostAndThePathIsRejected(): void
    {
        try {
            new RouteEntry(['GET'], '/users/{id}[/{tab}]', 'h', host: '{tenant}.{tab}.example.com');
            self::fail('RouteCompilationException expected');
        } catch (RouteCompilationException $e) {
            self::assertSame(RouterCode::DuplicateParameter, $e->errorCode);
            self::assertSame('[RO_5001] Route pattern "{tenant}.{tab}.example.com/users/{id}[/{tab}]" names the parameter "tab" twice.', $e->getMessage());
        }
    }

    #[Test]
    public function withInheritedHostFillsOnlyWhatTheRouteLacks(): void
    {
        $route = new RouteEntry(['GET'], '/stats', ['Admin', 'stats'], 'stats', ['etag'], ['x' => 'y'], ['k' => 1]);

        $inherited = $route->withInheritedHost('{tenant}.app.com', 'https');
        self::assertSame('{tenant}.app.com', $inherited->host);
        self::assertSame('https', $inherited->scheme);
        self::assertSame(['tenant'], $inherited->hostPattern?->parameterNames);
        self::assertNull($route->host, 'the original is unchanged');

        $own = (new RouteEntry(['GET'], '/x', 'h', host: 'api.test'))->withInheritedHost('{tenant}.app.com', 'https');
        self::assertSame('api.test', $own->host);
        self::assertSame('https', $own->scheme);

        $both = (new RouteEntry(['GET'], '/x', 'h', host: 'api.test', scheme: 'wss'))->withInheritedHost('other.test', 'https');
        self::assertSame('api.test', $both->host);
        self::assertSame('wss', $both->scheme);

        self::assertNull($route->withInheritedHost(null)->host);
        self::assertSame(['GET'], $inherited->methods);
        self::assertSame('/stats', $inherited->pattern);
        self::assertSame(['Admin', 'stats'], $inherited->handler);
        self::assertSame('stats', $inherited->name);
        self::assertSame(['etag'], $inherited->middleware);
        self::assertSame(['x' => 'y'], $inherited->defaults);
        self::assertSame(['k' => 1], $inherited->metadata);
    }

    #[Test]
    public function repeatedMethodsCollapseIntoAList(): void
    {
        self::assertSame(['GET', 'POST'], (new RouteEntry(['GET', 'get', 'POST'], '/x', 'h'))->methods);
    }

    #[Test]
    public function methodsOfAnyProtocolAreAccepted(): void
    {
        self::assertSame(['UNARY', 'SERVER_STREAMING', 'M-SEARCH'], (new RouteEntry(['unary', 'server_streaming', 'M-SEARCH'], '/x', 'h'))->methods);
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function invalidMethods(): iterable
    {
        yield 'none' => [[]];
        yield 'empty string' => [['']];
        yield 'with a space' => [['GET POST']];
        yield 'starts with a digit' => [['1GET']];
        yield 'with a slash' => [['GET/1']];
        yield 'one bad among good' => [['GET', 'P{ST']];
    }

    /**
     * @param list<string> $methods
     */
    #[Test]
    #[DataProvider('invalidMethods')]
    public function invalidMethodsAreRejected(array $methods): void
    {
        $this->expectException(RouteCompilationException::class);
        $this->expectExceptionCode(RouterCode::InvalidMethod->value);

        new RouteEntry($methods, '/x', 'h');
    }

    /**
     * @return iterable<string, array{string|array{0: string, 1: string}}>
     */
    public static function invalidHandlers(): iterable
    {
        yield 'empty string' => [''];
        yield 'empty class' => [['', 'show']];
        yield 'empty method' => [['UserController', '']];
    }

    /**
     * @param string|array{0: string, 1: string} $handler
     */
    #[Test]
    #[DataProvider('invalidHandlers')]
    public function emptyHandlersAreRejected(string|array $handler): void
    {
        $this->expectException(RouteCompilationException::class);
        $this->expectExceptionCode(RouterCode::InvalidHandler->value);

        new RouteEntry(['GET'], '/x', $handler);
    }

    #[Test]
    public function anInvalidPatternIsRejected(): void
    {
        $this->expectException(RouteCompilationException::class);
        $this->expectExceptionCode(RouterCode::InvalidPattern->value);

        new RouteEntry(['GET'], '/x/{', 'h');
    }

    #[Test]
    public function matchUriAddsDefaultsThePathDidNotProvide(): void
    {
        $route = new RouteEntry(['GET'], '/users/{id:int}', 'h', defaults: ['format' => 'json', 'id' => '0']);

        self::assertSame(['format' => 'json', 'id' => '7'], $route->matchUri('/users/7'));
        self::assertNull($route->matchUri('/users/x'));
        self::assertSame(['format' => 'json', 'id' => '9'], $route->parametersFrom(['9']));
    }

    #[Test]
    public function acceptsMethodIgnoresCase(): void
    {
        $route = new RouteEntry(['GET', 'HEAD'], '/x', 'h');

        self::assertTrue($route->acceptsMethod('get'));
        self::assertTrue($route->acceptsMethod('HEAD'));
        self::assertFalse($route->acceptsMethod('POST'));
    }

    #[Test]
    public function withersReturnCopiesAndKeepTheOtherFields(): void
    {
        $route = new RouteEntry(['GET'], '/stats', ['Admin', 'stats'], 'stats', ['etag', 'gzip'], ['x' => 'y'], ['k' => 1], 'h.test', 'https');

        $prefixed = $route->withPrefix('/admin/');
        $wrapped = $route->withPrependedMiddleware(['auth', 'csrf']);
        $named = $route->withNamePrefix('admin.');

        self::assertSame('/admin/stats', $prefixed->pattern);
        self::assertSame('/admin/stats', $prefixed->compiledPattern->raw);
        self::assertSame(['auth', 'csrf', 'etag', 'gzip'], $wrapped->middleware);
        self::assertSame('admin.stats', $named->name);
        self::assertSame('/stats', $route->pattern);
        self::assertSame(['etag', 'gzip'], $route->middleware);
        self::assertSame('stats', $route->name);

        foreach ([$prefixed, $wrapped, $named] as $copy) {
            self::assertSame(['GET'], $copy->methods);
            self::assertSame(['Admin', 'stats'], $copy->handler);
            self::assertSame(['x' => 'y'], $copy->defaults);
            self::assertSame(['k' => 1], $copy->metadata);
            self::assertSame('h.test', $copy->host);
            self::assertSame('https', $copy->scheme);
        }

        self::assertSame('stats', $prefixed->name);
        self::assertSame(['etag', 'gzip'], $named->middleware);
        self::assertSame('/stats', $wrapped->pattern);
    }

    #[Test]
    public function anUnnamedRouteStaysUnnamed(): void
    {
        $route = new RouteEntry(['GET'], '/x', 'h');

        self::assertSame($route, $route->withNamePrefix('admin.'));
    }

    #[Test]
    public function whereConstrainsAParameterInACopy(): void
    {
        $route = new RouteEntry(['GET'], '/u/{name}', 'h', 'users.show', defaults: ['x' => '1']);
        $constrained = $route->where('name', '[a-z]{2,8}');

        self::assertNotSame($route, $constrained);
        self::assertSame('/u/{name}', $route->pattern);
        self::assertSame('/u/{name:regex([a-z]{2,8})}', $constrained->pattern);
        self::assertSame(['x' => '1', 'name' => 'ana'], $constrained->matchUri('/u/ana'));
        self::assertNull($constrained->matchUri('/u/ANA'));
        self::assertSame(['users.show', ['x' => '1']], [$constrained->name, $constrained->defaults]);
    }

    #[Test]
    public function whereChecksTheExpressionAndTheName(): void
    {
        $route = new RouteEntry(['GET'], '/u/{name}', 'h');

        try {
            $route->where('name', '(a)');
            self::fail('RouteCompilationException expected');
        } catch (RouteCompilationException $e) {
            self::assertSame(RouterCode::InvalidConstraint, $e->errorCode);
        }

        $this->expectException(RouteCompilationException::class);
        $route->where('id', '\d+');
    }

    #[Test]
    public function aDefaultFillsAnOptionalParameterTheUriLeavesOut(): void
    {
        $route = new RouteEntry(['GET'], '/users[/{format}]', 'h', defaults: ['format' => 'json']);

        self::assertSame(['format' => 'json'], $route->matchUri('/users'));
        self::assertSame(['format' => 'xml'], $route->matchUri('/users/xml'));
        self::assertSame(['format' => 'json'], $route->parametersFrom([]));
        self::assertSame(['format' => 'csv'], $route->parametersFrom(['csv']));
    }
}
