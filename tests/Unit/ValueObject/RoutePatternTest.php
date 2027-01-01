<?php

declare(strict_types=1);

namespace KaririCode\Router\Tests\Unit\ValueObject;

use KaririCode\Router\Enum\RouteParameterType;
use KaririCode\Router\Exception\InvalidRouteConstraintException;
use KaririCode\Router\Exception\RouteCompilationException;
use KaririCode\Router\Exception\RouterCode;
use KaririCode\Router\ValueObject\RoutePattern;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoutePattern::class)]
final class RoutePatternTest extends TestCase
{
    #[Test]
    public function aPatternWithoutPlaceholdersIsStatic(): void
    {
        $pattern = new RoutePattern('/health.json');

        self::assertTrue($pattern->isStatic);
        self::assertSame([], $pattern->parameterNames);
        self::assertSame([], $pattern->parameterTypes);
        self::assertSame('#\A/health\.json\z#u', $pattern->regex);
        self::assertSame('/health\.json', $pattern->fragment);
        self::assertSame([], $pattern->matchAgainst('/health.json'));
        self::assertNull($pattern->matchAgainst('/healthXjson'));
    }

    #[Test]
    public function anEmptyPatternStaysStatic(): void
    {
        $pattern = new RoutePattern('');

        self::assertTrue($pattern->isStatic);
        self::assertSame([[]], $pattern->levels);
        self::assertSame('#\A\z#u', $pattern->regex);
    }

    #[Test]
    public function placeholdersCompileToNamedAndPositionalGroups(): void
    {
        $pattern = new RoutePattern('/posts/{year:int}/{slug:slug}');

        self::assertFalse($pattern->isStatic);
        self::assertSame(['year', 'slug'], $pattern->parameterNames);
        self::assertSame(['year' => RouteParameterType::Int, 'slug' => RouteParameterType::Slug], $pattern->parameterTypes);
        self::assertSame('#\A/posts/(?P<year>[0-9]+)/(?P<slug>[a-z0-9]+(?:-[a-z0-9]+)*)\z#u', $pattern->regex);
        self::assertSame('/posts/([0-9]+)/([a-z0-9]+(?:-[a-z0-9]+)*)', $pattern->fragment);
        self::assertSame('/posts/{year:int}/{slug:slug}', $pattern->raw);
    }

    #[Test]
    public function anUntypedPlaceholderIsAString(): void
    {
        $pattern = new RoutePattern('/users/{name}');

        self::assertSame(['name' => RouteParameterType::String], $pattern->parameterTypes);
        self::assertSame(['name' => 'ana'], $pattern->matchAgainst('/users/ana'));
        self::assertNull($pattern->matchAgainst('/users/ana/posts'));
    }

    #[Test]
    public function matchingReturnsTheParametersInPatternOrder(): void
    {
        $pattern = new RoutePattern('/posts/{year:int}/{slug:slug}');

        self::assertSame(['year' => '2026', 'slug' => 'hello-world'], $pattern->matchAgainst('/posts/2026/hello-world'));
        self::assertNull($pattern->matchAgainst('/posts/26a/hello'));
        self::assertNull($pattern->matchAgainst('/posts/2026/Hello'));
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function aTrailingNewlineIsNotAMatch(): void
    {
        self::assertNull((new RoutePattern('/users/{id:int}'))->matchAgainst("/users/42\n"));
        self::assertNull((new RoutePattern('/users'))->matchAgainst("/users\n"));
    }

    #[Test]
    public function literalTextIsEscaped(): void
    {
        $pattern = new RoutePattern('/a.b+c#d/{x}');

        self::assertSame(['x' => 'y'], $pattern->matchAgainst('/a.b+c#d/y'));
        self::assertNull($pattern->matchAgainst('/aXbbc#d/y'));
    }

    #[Test]
    public function anyCrossesSlashesAndUuidAcceptsBothCases(): void
    {
        self::assertSame(['path' => 'a/b/c.txt'], (new RoutePattern('/files/{path:any}'))->matchAgainst('/files/a/b/c.txt'));
        self::assertSame(
            ['id' => '550E8400-e29b-41d4-A716-446655440000'],
            (new RoutePattern('/items/{id:uuid}'))->matchAgainst('/items/550E8400-e29b-41d4-A716-446655440000'),
        );
    }

    #[Test]
    public function bindPairsCapturesWithNames(): void
    {
        $pattern = new RoutePattern('/{a}/{b}');

        self::assertSame(['a' => 'x', 'b' => 'y'], $pattern->bind(['x', 'y']));
        self::assertSame(['a' => 'x', 'b' => ''], $pattern->bind(['x']));
    }

    #[Test]
    public function anOptionalPartMatchesWithAndWithoutIt(): void
    {
        $pattern = new RoutePattern('/articles/{id:int}[/{slug:slug}]');

        self::assertFalse($pattern->isStatic);
        self::assertSame(['id', 'slug'], $pattern->parameterNames);
        self::assertSame(['slug'], $pattern->optionalParameters);
        self::assertSame('#\A/articles/(?P<id>[0-9]+)(?:/(?P<slug>[a-z0-9]+(?:-[a-z0-9]+)*))?\z#u', $pattern->regex);
        self::assertSame('/articles/([0-9]+)(?:/([a-z0-9]+(?:-[a-z0-9]+)*))?', $pattern->fragment);
        self::assertSame(['id' => '42', 'slug' => 'hello'], $pattern->matchAgainst('/articles/42/hello'));
        self::assertSame(['id' => '42'], $pattern->matchAgainst('/articles/42'));
        self::assertNull($pattern->matchAgainst('/articles/42/'));
        self::assertNull($pattern->matchAgainst('/articles'));
    }

    #[Test]
    public function optionalPartsNest(): void
    {
        $pattern = new RoutePattern('/archive[/{year:int}[/{month:int}]]');

        self::assertSame(['year', 'month'], $pattern->optionalParameters);
        self::assertSame(
            [[['literal', '/archive']], [['literal', '/'], ['parameter', 'year']], [['literal', '/'], ['parameter', 'month']]],
            $pattern->levels,
        );
        self::assertSame([], $pattern->matchAgainst('/archive'));
        self::assertSame(['year' => '2026'], $pattern->matchAgainst('/archive/2026'));
        self::assertSame(['year' => '2026', 'month' => '03'], $pattern->matchAgainst('/archive/2026/03'));
        self::assertNull($pattern->matchAgainst('/archive//03'));
        self::assertNull((new RoutePattern('/a[/b[/c]]'))->matchAgainst('/a/c'), 'a nested part needs the part around it');
    }

    #[Test]
    public function anOptionalLiteralMakesThePatternDynamic(): void
    {
        $pattern = new RoutePattern('/docs[/index.html]');

        self::assertFalse($pattern->isStatic);
        self::assertSame([], $pattern->parameterNames);
        self::assertSame([], $pattern->matchAgainst('/docs'));
        self::assertSame([], $pattern->matchAgainst('/docs/index.html'));
        self::assertNull($pattern->matchAgainst('/docs/indexXhtml'));
    }

    #[Test]
    public function anExpressionConstrainsItsParameter(): void
    {
        $pattern = new RoutePattern('/events/{day:regex(\d{4}-\d{2}-\d{2})}/{hash:regex([0-9a-f]{8})}');

        self::assertSame([], $pattern->parameterTypes);
        self::assertSame(['day' => '\d{4}-\d{2}-\d{2}', 'hash' => '[0-9a-f]{8}'], $pattern->parameterPatterns);
        self::assertSame(['day' => '2026-12-07', 'hash' => 'deadbeef'], $pattern->matchAgainst('/events/2026-12-07/deadbeef'));
        self::assertNull($pattern->matchAgainst('/events/2026-1-07/deadbeef'));
        self::assertNull($pattern->matchAgainst('/events/2026-12-07/DEADBEEF'));
    }

    #[Test]
    public function anExpressionKeepsEscapedBracesAndItsOwnBrackets(): void
    {
        $pattern = new RoutePattern('/t/{tag:regex(\{[a-z]+\})}[/{page:int}]');

        self::assertSame(['tag' => '{abc}'], $pattern->matchAgainst('/t/{abc}'));
        self::assertSame(['tag' => '{abc}', 'page' => '2'], $pattern->matchAgainst('/t/{abc}/2'));
        self::assertSame(['page' => RouteParameterType::Int], $pattern->parameterTypes);
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function aBrokenExpressionLeavesNoPhpErrorBehind(): void
    {
        error_clear_last();

        try {
            new RoutePattern('/x/{id:regex([)}');
            self::fail('RouteCompilationException expected');
        } catch (RouteCompilationException $e) {
            self::assertSame(RouterCode::InvalidConstraint, $e->errorCode);
        }

        self::assertNull(error_get_last());
    }

    #[Test]
    public function withConstraintRewritesThePlaceholder(): void
    {
        $pattern = new RoutePattern('/u/{name}/{id:int}');

        self::assertSame('/u/{name:regex([a-z]{2,8})}/{id:int}', $pattern->withConstraint('name', '[a-z]{2,8}'));
        self::assertSame('/u/{name}/{id:regex(\d{1,3})}', $pattern->withConstraint('id', '\d{1,3}'));

        $this->expectException(RouteCompilationException::class);
        $this->expectExceptionMessage('Route pattern "/u/{name}/{id:int}" has no parameter "slug".');
        $pattern->withConstraint('slug', '[a-z]+');
    }

    #[Test]
    public function bindLeavesOutAnOptionalParameterWithoutACapture(): void
    {
        $pattern = new RoutePattern('/{a}[/{b}]');

        self::assertSame(['a' => 'x', 'b' => 'y'], $pattern->bind(['x', 'y']));
        self::assertSame(['a' => 'x'], $pattern->bind(['x']));
        self::assertSame(['a' => 'x'], $pattern->bind(['x', '']));
        self::assertSame(['a' => ''], $pattern->bind([]));
    }

    #[Test]
    public function aPlaceholderNameMayStartWithAnUnderscore(): void
    {
        self::assertSame(['_locale' => 'pt'], (new RoutePattern('/{_locale}'))->matchAgainst('/pt'));
    }

    /**
     * @return iterable<string, array{string, RouterCode, string}>
     */
    public static function invalidPatterns(): iterable
    {
        yield 'unclosed placeholder' => ['/users/{id', RouterCode::InvalidPattern, 'a brace is not part of'];
        yield 'stray closing brace' => ['/users/id}', RouterCode::InvalidPattern, 'a brace is not part of'];
        yield 'raw regex with braces' => ['/x/{id:\d{3}}', RouterCode::UnknownParameterType, 'which is not one of'];
        yield 'unbalanced brace in an expression' => ['/x/{id:regex(\d{3)}', RouterCode::InvalidPattern, 'a brace is not part of'];
        yield 'required text after an optional part' => ['/a[/{b}]/c', RouterCode::InvalidPattern, 'optional parts sit at the end and nest'];
        yield 'optional parts side by side' => ['/a[/{b}][/{c}]', RouterCode::InvalidPattern, 'optional parts sit at the end and nest'];
        yield 'empty optional part' => ['/a[]', RouterCode::InvalidPattern, 'an optional part holds text or a placeholder'];
        yield 'optional part opening another at once' => ['/a[[/{b}]]', RouterCode::InvalidPattern, 'an optional part holds text or a placeholder'];
        yield 'unclosed optional part' => ['/a[/{b}', RouterCode::InvalidPattern, 'every "[" closes with a "]"'];
        yield 'closing bracket without an opening one' => ['/a]', RouterCode::InvalidPattern, 'a "]" has no "[" to close'];
        yield 'one closing bracket too many' => ['/a[/{b}]]', RouterCode::InvalidPattern, 'a "]" has no "[" to close'];
        yield 'empty expression' => ['/x/{d:regex()}', RouterCode::InvalidConstraint, 'the expression is empty'];
        yield 'capturing group' => ['/x/{d:regex((\d+)-x)}', RouterCode::InvalidConstraint, 'it has a capturing group'];
        yield 'named group' => ['/x/{d:regex((?P<n>\d+))}', RouterCode::InvalidConstraint, 'it has a capturing group'];
        yield 'expression PCRE rejects' => ['/x/{d:regex([a-)}', RouterCode::InvalidConstraint, 'PCRE cannot compile it'];
        yield 'unescaped delimiter' => ['/x/{d:regex(a#b)}', RouterCode::InvalidConstraint, 'PCRE cannot compile it'];
        yield 'backtracking verb' => ['/x/{d:regex((*MARK:9)a)}', RouterCode::InvalidConstraint, 'backtracking verbs'];
        yield 'name starts with a digit' => ['/x/{1st}', RouterCode::InvalidPattern, 'a placeholder must read'];
        yield 'name with a hyphen' => ['/x/{user-id}', RouterCode::InvalidPattern, 'a placeholder must read'];
        yield 'empty placeholder' => ['/x/{}', RouterCode::InvalidPattern, 'a placeholder must read'];
        yield 'duplicate name' => ['/x/{id}/y/{id:int}', RouterCode::DuplicateParameter, 'names the parameter "id" twice'];
        yield 'unknown type' => ['/x/{id:integr}', RouterCode::UnknownParameterType, '"integr", which is not one of'];
        yield 'raw regex' => ['/x/{id:\d+}', RouterCode::UnknownParameterType, 'which is not one of'];
        yield 'empty type' => ['/x/{id:}', RouterCode::UnknownParameterType, 'uses "", which'];
    }

    #[Test]
    #[DataProvider('invalidPatterns')]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function anInvalidPatternFailsWhenTheRouteIsDefined(string $raw, RouterCode $code, string $message): void
    {
        try {
            new RoutePattern($raw);
            self::fail('RouteCompilationException expected');
        } catch (RouteCompilationException $e) {
            self::assertSame($code, $e->errorCode);
            self::assertStringContainsString($message, $e->getMessage());
            self::assertStringContainsString(json_encode($raw, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $e->getMessage());
        }
    }

    #[Test]
    public function anExpressionThatClosesItsGroupIsRefusedWithoutAPhpError(): void
    {
        foreach (['/{id:regex(a)(?:b)}', '/{id:regex(a)|(?:b)}'] as $raw) {
            try {
                new RoutePattern($raw);
                self::fail($raw . ' was accepted');
            } catch (InvalidRouteConstraintException $refused) {
                self::assertSame([RouterCode::InvalidConstraint->value, 'id'], [$refused->getCode(), $refused->parameter]);
                self::assertStringContainsString('PCRE cannot compile it', $refused->getMessage());
            }
        }

        self::assertSame(['id' => 'ab'], (new RoutePattern('/{id:regex(a(?:b))}'))->matchAgainst('/ab'));
    }
}
