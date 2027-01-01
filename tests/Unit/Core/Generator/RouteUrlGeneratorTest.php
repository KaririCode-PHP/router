<?php

declare(strict_types=1);

namespace KaririCode\Router\Tests\Unit\Core\Generator;

use KaririCode\Router\Core\Generator\RouteUrlGenerator;
use KaririCode\Router\Core\RouteRegistry;
use KaririCode\Router\Exception\InvalidParameterValueException;
use KaririCode\Router\Exception\RouterCode;
use KaririCode\Router\Exception\UnknownRouteNameException;
use KaririCode\Router\Exception\UrlGenerationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RouteUrlGenerator::class)]
final class RouteUrlGeneratorTest extends TestCase
{
    private RouteUrlGenerator $generator;

    protected function setUp(): void
    {
        $router = (new RouteRegistry())
            ->get('/users', 'index', 'users.index')
            ->get('/users/{id:int}', 'show', 'users.show')
            ->get('/posts/{year:int}/{slug:slug}', 'post', 'posts.show')
            ->get('/files/{path:any}', 'file', 'files.show')
            ->get('/people/{name}', 'person', 'people.show')
            ->route(['GET'], '/reports/{format}', 'report', 'reports', defaults: ['format' => 'pdf'])
            ->get('/archive[/{year:int}[/{month:int}]]', 'archive', 'archive')
            ->route(['GET'], '/feed[/{format}]', 'feed', 'feed', defaults: ['format' => 'rss'])
            ->route(['GET'], '/list[/{page:int}]', 'list', 'list', defaults: ['page' => '1'])
            ->get('/events/{day:regex(\d{4}-\d{2}-\d{2})}', 'events', 'events')
            ->get('/tags/{tag:regex([a-z]+(?:/[a-z]+)*)}', 'tags', 'tags')
            ->route(['GET'], '/dashboard/{tab}', 'dashboard', 'dashboard', host: '{tenant}.app.com');

        $this->generator = new RouteUrlGenerator($router);
    }

    #[Test]
    public function itFillsThePlaceholders(): void
    {
        self::assertSame('/users', $this->generator->generate('users.index'));
        self::assertSame('/users/42', $this->generator->generate('users.show', ['id' => 42]));
        self::assertSame('/posts/2026/hello-world', $this->generator->generate('posts.show', ['year' => '2026', 'slug' => 'hello-world']));
    }

    #[Test]
    public function aRouteDefaultFillsAMissingParameter(): void
    {
        self::assertSame('/reports/pdf', $this->generator->generate('reports'));
        self::assertSame('/reports/csv', $this->generator->generate('reports', ['format' => 'csv']));
    }

    #[Test]
    public function extraParametersAndTheQueryJoinTheQueryString(): void
    {
        self::assertSame('/users/42?tab=posts', $this->generator->generate('users.show', ['id' => 42, 'tab' => 'posts']));
        self::assertSame('/users?page=2&q=a%20b', $this->generator->generate('users.index', ['page' => 2], ['q' => 'a b']));
        self::assertSame('/users?page=3', $this->generator->generate('users.index', ['page' => 2], ['page' => '3']));
    }

    #[Test]
    public function valuesArePercentEncodedPerSegment(): void
    {
        self::assertSame('/people/Jo%C3%A3o%20Silva', $this->generator->generate('people.show', ['name' => 'João Silva']));
        self::assertSame('/files/docs/2026/report%20final.pdf', $this->generator->generate('files.show', ['path' => 'docs/2026/report final.pdf']));
    }

    #[Test]
    public function withBasePrependsTheBaseWithoutItsTrailingSlash(): void
    {
        $based = $this->generator->withBase('https://api.example.com/');

        self::assertSame('https://api.example.com/users/1', $based->generate('users.show', ['id' => 1]));
        self::assertSame('/users/1', $this->generator->generate('users.show', ['id' => 1]));
    }

    #[Test]
    public function anUnknownNameIsNotFound(): void
    {
        $this->expectException(UnknownRouteNameException::class);
        $this->expectExceptionCode(RouterCode::UnknownRouteName->value);
        $this->expectExceptionMessage('No route is named "users.edit".');

        $this->generator->generate('users.edit');
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function aMissingParameterFails(): void
    {
        $this->expectException(UrlGenerationException::class);
        $this->expectExceptionCode(RouterCode::MissingParameter->value);
        $this->expectExceptionMessage('Route "posts.show" needs a value for the parameter "slug".');

        $this->generator->generate('posts.show', ['year' => 2026]);
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function aValueThatBreaksItsTypeFailsWithoutEchoingIt(): void
    {
        try {
            $this->generator->generate('users.show', ['id' => 'secret-value']);
            self::fail('UrlGenerationException expected');
        } catch (UrlGenerationException $e) {
            self::assertSame(RouterCode::ConstraintViolation, $e->errorCode);
            self::assertStringNotContainsString('secret-value', $e->getMessage());
        }

        $this->expectException(UrlGenerationException::class);
        $this->generator->generate('people.show', ['name' => 'a/b']);
    }

    #[Test]
    public function optionalPartsAreWrittenDownToTheDeepestGivenParameter(): void
    {
        self::assertSame('/archive', $this->generator->generate('archive'));
        self::assertSame('/archive/2026', $this->generator->generate('archive', ['year' => 2026]));
        self::assertSame('/archive/2026/3', $this->generator->generate('archive', ['year' => 2026, 'month' => 3]));
        self::assertSame('/archive?page=2', $this->generator->generate('archive', ['page' => 2]));
    }

    #[Test]
    public function aNestedPartNeedsThePartsAroundIt(): void
    {
        try {
            $this->generator->generate('archive', ['month' => 3]);
            self::fail('UrlGenerationException expected');
        } catch (UrlGenerationException $e) {
            self::assertSame(RouterCode::MissingParameter, $e->errorCode);
            self::assertStringContainsString('"year"', $e->getMessage());
        }
    }

    #[Test]
    public function anOptionalPartAtItsDefaultIsLeftOut(): void
    {
        self::assertSame('/feed', $this->generator->generate('feed'));
        self::assertSame('/feed', $this->generator->generate('feed', ['format' => 'rss']));
        self::assertSame('/feed/atom', $this->generator->generate('feed', ['format' => 'atom']));
        self::assertSame('/list', $this->generator->generate('list', ['page' => 1]));
        self::assertSame('/list/2', $this->generator->generate('list', ['page' => 2]));
    }

    #[Test]
    public function anExpressionChecksTheValueAndKeepsItsSlashes(): void
    {
        self::assertSame('/events/2026-12-07', $this->generator->generate('events', ['day' => '2026-12-07']));
        self::assertSame('/tags/php/routing', $this->generator->generate('tags', ['tag' => 'php/routing']));

        $this->expectException(UrlGenerationException::class);
        $this->generator->generate('events', ['day' => '07/12/2026']);
    }

    #[Test]
    public function hostParametersStayOutOfTheQuery(): void
    {
        self::assertSame('/dashboard/billing?page=2', $this->generator->generate('dashboard', ['tenant' => 'acme', 'tab' => 'billing', 'page' => 2]));
        self::assertSame('https://acme.app.com/dashboard/billing', $this->generator->withBase('https://acme.app.com/')->generate('dashboard', ['tenant' => 'acme', 'tab' => 'billing']));
    }

    #[Group('fail-closed')]
    #[Test]
    public function aPathNeverNamesAnotherHost(): void
    {
        $router = (new RouteRegistry())->get('/{page:any}', 'page', 'page');
        $generator = new RouteUrlGenerator($router);
        $given = $router->match('GET', '//shop.example/login')->parameters->all();

        self::assertSame('/.//shop.example/login', $generator->generate('page', $given));
        self::assertSame('/.//shop.example/login?tab=1', $generator->generate('page', $given, ['tab' => '1']));
        self::assertSame('/.//shop.example/login', $generator->withBase('/')->generate('page', $given));
        self::assertSame('/app//shop.example/login', $generator->withBase('/app')->generate('page', $given));
        self::assertSame('https://app.example//shop.example/login', $generator->withBase('https://app.example')->generate('page', $given));
        self::assertSame('/shop.example/login', $generator->generate('page', ['page' => 'shop.example/login']));
    }

    #[Test]
    public function aBaseLosesItsTrailingSlashHoweverItIsGiven(): void
    {
        $router = new RouteRegistry();
        $router->get('/books', 'BookIndex', 'books');

        foreach (['/app/' => '/app/books', '/app' => '/app/books', '/' => '/books', 'https://api.example.com/' => 'https://api.example.com/books', '' => '/books'] as $base => $url) {
            self::assertSame($url, (new RouteUrlGenerator($router, $base))->generate('books'), 'given to the constructor');
            self::assertSame($url, (new RouteUrlGenerator($router))->withBase($base)->generate('books'), 'given to withBase()');
        }
    }

    /** @return iterable<string, array{string, array<string, string>, string}> */
    public static function valuesThatLeadToAnotherPath(): iterable
    {
        yield 'the parent' => ['/users/{id}/orders', ['id' => '..'], 'id'];
        yield 'the segment itself' => ['/users/{id}', ['id' => '.'], 'id'];
        yield 'a parent inside a path' => ['/files/{path:any}', ['path' => 'docs/../../admin'], 'path'];
        yield 'a parent at the end of a path' => ['/files/{path:any}', ['path' => 'docs/..'], 'path'];
        yield 'two values of one segment' => ['/files/{a:regex(\.)}{b}', ['a' => '.', 'b' => '.'], 'a'];
        yield 'a value behind a literal dot' => ['/files/.{name}', ['name' => '.'], 'name'];
    }

    /** @param array<string, string> $parameters */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('valuesThatLeadToAnotherPath')]
    public function aValueThatLeadsToAnotherPathIsRefused(string $pattern, array $parameters, string $name): void
    {
        $router = new RouteRegistry();
        $router->get($pattern, 'Handler', 'route');

        try {
            (new RouteUrlGenerator($router))->generate('route', $parameters);
            self::fail('the link leads to another path');
        } catch (InvalidParameterValueException $refused) {
            self::assertSame([5022, 'route', $name], [$refused->getCode(), $refused->routeName, $refused->parameter]);
            self::assertStringContainsString('resolves to another path', $refused->getMessage());
        }
    }

    #[Test]
    public function dotsThatMakeNoSegmentAreKept(): void
    {
        $router = new RouteRegistry();
        $router->get('/files/{name}', 'File', 'file');
        $router->get('/v{version}/{name}.json', 'Versioned', 'versioned');

        $generator = new RouteUrlGenerator($router);

        self::assertSame('/files/...', $generator->generate('file', ['name' => '...']));
        self::assertSame('/files/.env', $generator->generate('file', ['name' => '.env']));
        self::assertSame('/v./...json', $generator->generate('versioned', ['version' => '.', 'name' => '..']));
        self::assertSame('/files/a?dir=..', $generator->generate('file', ['name' => 'a', 'dir' => '..']));
    }
}
