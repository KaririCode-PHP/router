<?php

declare(strict_types=1);

namespace KaririCode\Router\Tests\Unit\Core\Matcher;

use KaririCode\Router\Core\Matcher\StaticMatcher;
use KaririCode\Router\Core\RouteEntry;
use KaririCode\Router\ValueObject\MatchContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(StaticMatcher::class)]
final class StaticMatcherTest extends TestCase
{
    #[Test]
    public function itMatchesLiteralPathsPerMethod(): void
    {
        $matcher = new StaticMatcher();
        $route = new RouteEntry(['GET', 'HEAD'], '/health', 'HealthCheck', middleware: ['m'], defaults: ['format' => 'json']);
        $matcher->add($route);

        $result = $matcher->match('head', '/health');

        self::assertSame($route, $result?->route);
        self::assertSame(['format' => 'json'], $result->parameters->all());
        self::assertSame(['m'], $result->middleware);
        self::assertNull($matcher->match('POST', '/health'));
        self::assertNull($matcher->match('GET', '/health/'));
    }

    #[Test]
    public function patternsWithPlaceholdersAreLeftToRegexMatcher(): void
    {
        $matcher = new StaticMatcher();
        $matcher->add(new RouteEntry(['GET'], '/users/{id}', 'h'));

        self::assertNull($matcher->match('GET', '/users/{id}'));
        self::assertSame([], $matcher->exportMap());
    }

    #[Test]
    public function theFirstRouteForAMethodAndPathWins(): void
    {
        $matcher = new StaticMatcher();
        $first = new RouteEntry(['GET'], '/x', 'first');
        $matcher->add($first);
        $matcher->add(new RouteEntry(['GET', 'POST'], '/x', 'second'));

        self::assertSame('first', $matcher->match('GET', '/x')?->handler());
        self::assertSame('second', $matcher->match('POST', '/x')?->handler());
        self::assertSame(['GET', 'POST'], $matcher->allowedMethods('/x'));
        self::assertSame([], $matcher->allowedMethods('/y'));
        self::assertSame($first, $matcher->exportMap()['/x']['GET'][0]);
        self::assertCount(2, $matcher->exportMap()['/x']['GET']);
        self::assertSame('second', $matcher->exportMap()['/x']['POST'][0]->handler);
    }

    #[Test]
    public function aBoundRouteNeedsAContextThatMeetsIt(): void
    {
        $matcher = new StaticMatcher();
        $matcher->add(new RouteEntry(['GET'], '/dashboard', 'tenant', defaults: ['tenant' => 'www', 'tab' => 'home'], host: '{tenant}.app.com', scheme: 'https'));

        $result = $matcher->match('GET', '/dashboard', new MatchContext('acme.app.com', 'https'));
        self::assertSame('tenant', $result?->handler());
        self::assertSame(['tenant' => 'acme', 'tab' => 'home'], $result->parameters->all(), 'the host overrides the default');
        self::assertNull($matcher->match('GET', '/dashboard'));
        self::assertNull($matcher->match('GET', '/dashboard', new MatchContext('acme.app.com', 'http')));
        self::assertSame([], $matcher->allowedMethods('/dashboard'));
        self::assertSame(['GET'], $matcher->allowedMethods('/dashboard', new MatchContext('acme.app.com', 'https')));
    }

    #[Test]
    public function boundRoutesComeBeforeUnboundOnesWhateverTheOrder(): void
    {
        $matcher = new StaticMatcher();
        $matcher->add(new RouteEntry(['GET'], '/x', 'anywhere'));
        $matcher->add(new RouteEntry(['GET'], '/x', 'api', host: 'api.test'));
        $matcher->add(new RouteEntry(['GET'], '/x', 'secure', scheme: 'https'));
        $matcher->add(new RouteEntry(['POST'], '/x', 'admin', host: 'admin.test'));

        self::assertSame('api', $matcher->match('GET', '/x', new MatchContext('api.test', 'https'))?->handler(), 'bound routes keep their order');
        self::assertSame('secure', $matcher->match('GET', '/x', new MatchContext('www.test', 'https'))?->handler());
        self::assertSame('anywhere', $matcher->match('GET', '/x', new MatchContext('www.test', 'http'))?->handler());
        self::assertSame('anywhere', $matcher->match('GET', '/x')?->handler());
        self::assertSame(['api', 'secure', 'anywhere'], array_map(static fn(RouteEntry $route): mixed => $route->handler, $matcher->exportMap()['/x']['GET']));
        self::assertSame(['GET'], $matcher->allowedMethods('/x'), 'another host does not add POST');
        self::assertSame(['GET', 'POST'], $matcher->allowedMethods('/x', new MatchContext('admin.test')));
    }
}
