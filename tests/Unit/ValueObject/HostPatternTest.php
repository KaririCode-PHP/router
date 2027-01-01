<?php

declare(strict_types=1);

namespace KaririCode\Router\Tests\Unit\ValueObject;

use KaririCode\Router\Exception\RouteCompilationException;
use KaririCode\Router\Exception\RouterCode;
use KaririCode\Router\ValueObject\HostPattern;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(HostPattern::class)]
final class HostPatternTest extends TestCase
{
    #[Test]
    public function aLiteralHostMatchesItselfWithoutCase(): void
    {
        $host = new HostPattern('api.example.com');

        self::assertSame('api.example.com', $host->raw);
        self::assertSame('#\A' . preg_quote('api.example.com', '#') . '\z#i', $host->regex);
        self::assertSame([], $host->parameterNames);
        self::assertSame([], $host->matchAgainst('api.example.com'));
        self::assertSame([], $host->matchAgainst('API.Example.com'));
        self::assertNull($host->matchAgainst('apiXexample.com'), 'the dot is literal');
        self::assertNull($host->matchAgainst('www.api.example.com'));
        self::assertNull($host->matchAgainst("api.example.com\n"));
    }

    #[Test]
    public function aPlaceholderCapturesOneLabel(): void
    {
        $host = new HostPattern('{tenant}.app.com');

        self::assertSame(['tenant'], $host->parameterNames);
        self::assertSame('#\A(?P<tenant>[^.\/\x00-\x1F\x7F]+)\.app\.com\z#i', $host->regex);
        self::assertSame(['tenant' => 'acme'], $host->matchAgainst('acme.app.com'));
        self::assertNull($host->matchAgainst('a.b.app.com'));
        self::assertNull($host->matchAgainst('.app.com'));
    }

    #[Test]
    public function placeholdersMaySitInsideALabelAndRepeatAcrossLabels(): void
    {
        $host = new HostPattern('api-{version}.{region}.example.com');

        self::assertSame(['version', 'region'], $host->parameterNames);
        self::assertSame(['version' => 'v2', 'region' => 'eu'], $host->matchAgainst('api-v2.eu.example.com'));
        self::assertNull($host->matchAgainst('web-v2.eu.example.com'));
    }

    #[Test]
    public function aWildcardMatchesOneLabelWithoutCapturing(): void
    {
        $host = new HostPattern('*.example.com');

        self::assertSame([], $host->parameterNames);
        self::assertSame([], $host->matchAgainst('www.example.com'));
        self::assertNull($host->matchAgainst('a.b.example.com'));
        self::assertNull($host->matchAgainst('example.com'));
    }

    #[Test]
    public function aSingleLabelAndUppercaseLettersAreAccepted(): void
    {
        self::assertSame([], (new HostPattern('localhost'))->matchAgainst('localhost'));
        self::assertSame([], (new HostPattern('Admin.Example.com'))->matchAgainst('admin.example.com'));
        self::assertSame(['Tenant_1' => 'x'], (new HostPattern('{Tenant_1}.a'))->matchAgainst('x.a'));
    }

    /**
     * @return iterable<string, array{string, RouterCode}>
     */
    public static function invalidHosts(): iterable
    {
        yield 'empty' => ['', RouterCode::InvalidConstraint];
        yield 'leading dot' => ['.example.com', RouterCode::InvalidConstraint];
        yield 'trailing dot' => ['example.com.', RouterCode::InvalidConstraint];
        yield 'empty label' => ['api..example.com', RouterCode::InvalidConstraint];
        yield 'port' => ['example.com:8080', RouterCode::InvalidConstraint];
        yield 'scheme' => ['https://example.com', RouterCode::InvalidConstraint];
        yield 'path' => ['example.com/x', RouterCode::InvalidConstraint];
        yield 'wildcard inside a label' => ['api*.example.com', RouterCode::InvalidConstraint];
        yield 'typed placeholder' => ['{tenant:int}.app.com', RouterCode::InvalidConstraint];
        yield 'stray brace' => ['{tenant.app.com', RouterCode::InvalidConstraint];
        yield 'name starting with a digit' => ['{1x}.app.com', RouterCode::InvalidConstraint];
        yield 'ipv6 literal' => ['[::1]', RouterCode::InvalidConstraint];
        yield 'repeated name' => ['{a}.{a}.com', RouterCode::DuplicateParameter];
    }

    #[Test]
    #[DataProvider('invalidHosts')]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function anInvalidHostFailsWhenTheRouteIsDefined(string $raw, RouterCode $code): void
    {
        try {
            new HostPattern($raw);
            self::fail('RouteCompilationException expected');
        } catch (RouteCompilationException $e) {
            self::assertSame($code, $e->errorCode);
            self::assertStringContainsString(json_encode($raw, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $e->getMessage());
        }
    }

    #[Test]
    public function theShapeRuleIsInTheMessage(): void
    {
        $this->expectExceptionMessage('Host pattern "api..example.com" is invalid: a host is labels joined by ".", each made of letters, digits, "-" and {name} placeholders, or a lone "*".');

        new HostPattern('api..example.com');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aPlaceholderTakesNoSlashAndNoControlCharacter(): void
    {
        $tenant = new HostPattern('{tenant}.app.com');
        $any = new HostPattern('*.app.com');

        foreach (["a/b.app.com", "a\nb.app.com", "a\x00.app.com", "\x7F.app.com", "a\tb.app.com", '../x.app.com'] as $host) {
            self::assertNull($tenant->matchAgainst($host));
            self::assertNull($any->matchAgainst($host));
        }

        self::assertSame(['tenant' => 'ação-1_x'], $tenant->matchAgainst('ação-1_x.app.com'));
        self::assertSame([], $any->matchAgainst('a b.app.com'));
    }
}
