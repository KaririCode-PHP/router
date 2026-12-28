<?php

declare(strict_types=1);

namespace KaririCode\Router\Tests\Unit\ValueObject;

use KaririCode\Router\ValueObject\HostPattern;
use KaririCode\Router\ValueObject\MatchContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MatchContext::class)]
final class MatchContextTest extends TestCase
{
    #[Test]
    public function theDefaultContextHasNeitherHostNorScheme(): void
    {
        $context = new MatchContext();

        self::assertNull($context->host);
        self::assertNull($context->scheme);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function hosts(): iterable
    {
        yield 'plain' => ['api.example.com', 'api.example.com'];
        yield 'uppercase' => ['API.Example.COM', 'api.example.com'];
        yield 'port' => ['api.example.com:8443', 'api.example.com'];
        yield 'empty port' => ['api.example.com:', 'api.example.com'];
        yield 'trailing dot' => ['api.example.com.', 'api.example.com'];
        yield 'trailing dot and port' => ['Api.Example.com.:443', 'api.example.com'];
        yield 'ipv4 and port' => ['127.0.0.1:8080', '127.0.0.1'];
        yield 'ipv6 literal' => ['[::1]', '[::1]'];
        yield 'ipv6 literal and port' => ['[2001:DB8::1]:8080', '[2001:db8::1]'];
        yield 'not a host, kept as given' => ['a:b:c', 'a:b:c'];
        yield 'empty' => ['', null];
        yield 'port only' => [':8080', null];
    }

    #[Test]
    #[DataProvider('hosts')]
    public function theHostIsLowercaseWithoutPortOrTrailingDot(string $given, ?string $expected): void
    {
        self::assertSame($expected, (new MatchContext($given))->host);
    }

    #[Test]
    public function theSchemeIsLowercaseAndAnEmptyOneIsAbsent(): void
    {
        self::assertSame('https', (new MatchContext(scheme: 'HTTPS'))->scheme);
        self::assertSame('wss', (new MatchContext(null, 'wss'))->scheme);
        self::assertNull((new MatchContext(scheme: ''))->scheme);
    }

    #[Test]
    public function anUnboundRouteIsMetByAnyContext(): void
    {
        self::assertSame([], (new MatchContext())->hostParameters(null, null));
        self::assertSame([], (new MatchContext('acme.app.com', 'http'))->hostParameters(null, null));
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function aSchemeIsMetOnlyByTheSameScheme(): void
    {
        self::assertSame([], (new MatchContext(scheme: 'https'))->hostParameters(null, 'https'));
        self::assertNull((new MatchContext(scheme: 'http'))->hostParameters(null, 'https'));
        self::assertNull((new MatchContext())->hostParameters(null, 'https'), 'no scheme does not meet one');
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function aHostYieldsItsParametersOrNull(): void
    {
        $tenant = new HostPattern('{tenant}.app.com');

        self::assertSame(['tenant' => 'acme'], (new MatchContext('Acme.App.com'))->hostParameters($tenant, null));
        self::assertSame(['tenant' => 'acme'], (new MatchContext('acme.app.com', 'https'))->hostParameters($tenant, 'https'));
        self::assertNull((new MatchContext('acme.app.com', 'http'))->hostParameters($tenant, 'https'), 'the scheme is checked too');
        self::assertNull((new MatchContext('acme.other.com'))->hostParameters($tenant, null));
        self::assertNull((new MatchContext())->hostParameters($tenant, null), 'no host does not meet one');
        self::assertSame([], (new MatchContext('api.example.com'))->hostParameters(new HostPattern('api.example.com'), null));
    }
}
