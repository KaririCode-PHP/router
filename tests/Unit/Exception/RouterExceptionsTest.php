<?php

declare(strict_types=1);

namespace KaririCode\Router\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Router\Exception\CacheDirectoryUnavailableException;
use KaririCode\Router\Exception\CacheWriteFailedException;
use KaririCode\Router\Exception\DuplicateRouteException;
use KaririCode\Router\Exception\DuplicateRouteNameException;
use KaririCode\Router\Exception\DuplicateRouteParameterException;
use KaririCode\Router\Exception\InvalidCacheKeyException;
use KaririCode\Router\Exception\InvalidParameterValueException;
use KaririCode\Router\Exception\InvalidRouteConstraintException;
use KaririCode\Router\Exception\InvalidRouteDefinitionException;
use KaririCode\Router\Exception\InvalidRouteHandlerException;
use KaririCode\Router\Exception\InvalidRouteMethodException;
use KaririCode\Router\Exception\InvalidRoutePatternException;
use KaririCode\Router\Exception\MethodNotAllowedException;
use KaririCode\Router\Exception\MissingRouteParameterException;
use KaririCode\Router\Exception\RouteCacheException;
use KaririCode\Router\Exception\RouteCompilationException;
use KaririCode\Router\Exception\RouteFileException;
use KaririCode\Router\Exception\RouteFileMissingException;
use KaririCode\Router\Exception\RouteFileNotAnArrayException;
use KaririCode\Router\Exception\RouteNotFoundException;
use KaririCode\Router\Exception\RouterCode;
use KaririCode\Router\Exception\RouterException;
use KaririCode\Router\Exception\UncacheableMatcherException;
use KaririCode\Router\Exception\UncacheableRouteException;
use KaririCode\Router\Exception\UnknownParameterTypeException;
use KaririCode\Router\Exception\UnknownRouteNameException;
use KaririCode\Router\Exception\UnknownRouteParameterException;
use KaririCode\Router\Exception\UrlGenerationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(RouterCode::class)]
#[CoversClass(CacheDirectoryUnavailableException::class)]
#[CoversClass(CacheWriteFailedException::class)]
#[CoversClass(DuplicateRouteException::class)]
#[CoversClass(DuplicateRouteNameException::class)]
#[CoversClass(DuplicateRouteParameterException::class)]
#[CoversClass(InvalidCacheKeyException::class)]
#[CoversClass(InvalidParameterValueException::class)]
#[CoversClass(InvalidRouteConstraintException::class)]
#[CoversClass(InvalidRouteDefinitionException::class)]
#[CoversClass(InvalidRouteHandlerException::class)]
#[CoversClass(InvalidRouteMethodException::class)]
#[CoversClass(InvalidRoutePatternException::class)]
#[CoversClass(MethodNotAllowedException::class)]
#[CoversClass(MissingRouteParameterException::class)]
#[CoversClass(RouteFileMissingException::class)]
#[CoversClass(RouteFileNotAnArrayException::class)]
#[CoversClass(RouteNotFoundException::class)]
#[CoversClass(UncacheableMatcherException::class)]
#[CoversClass(UncacheableRouteException::class)]
#[CoversClass(UnknownParameterTypeException::class)]
#[CoversClass(UnknownRouteNameException::class)]
#[CoversClass(UnknownRouteParameterException::class)]
final class RouterExceptionsTest extends TestCase
{
    #[Test]
    public function theCodesLiveInTheRegisteredBlockUnderTheirPrefix(): void
    {
        self::assertSame('RO', RouterCode::prefix());
        self::assertSame(5000, RouterCode::block()->first);
        self::assertSame(5099, RouterCode::block()->last);

        foreach (RouterCode::cases() as $case) {
            self::assertTrue(RouterCode::block()->contains($case->value), $case->name);
        }
    }

    /**
     * Every named constructor of every failure (ADR-010), with arguments that
     * differ from one another, so a datum written to the wrong property, or
     * not written, fails its case.
     *
     * @return iterable<string, array{\Closure(): RouterException, RouterCode, class-string, string, array<string, mixed>, bool}>
     */
    public static function failures(): iterable
    {
        yield 'InvalidRoutePatternException::notRooted' => [
            static fn(): RouterException => InvalidRoutePatternException::notRooted(pattern: '/users/{id}'),
            RouterCode::InvalidPattern,
            Configuration::class,
            '[RO_5000] Route pattern "/users/{id}" is invalid: a registered pattern starts with "/".',
            ['pattern' => '/users/{id}'],
            false,
        ];
        yield 'InvalidRoutePatternException::endsWithSlash' => [
            static fn(): RouterException => InvalidRoutePatternException::endsWithSlash(pattern: '/users/{id}'),
            RouterCode::InvalidPattern,
            Configuration::class,
            '[RO_5000] Route pattern "/users/{id}" is invalid: a pattern does not end with "/" when the registry normalizes trailing slashes.',
            ['pattern' => '/users/{id}'],
            false,
        ];
        yield 'InvalidRoutePatternException::optionalPartNotAtEnd' => [
            static fn(): RouterException => InvalidRoutePatternException::optionalPartNotAtEnd(pattern: '/users/{id}'),
            RouterCode::InvalidPattern,
            Configuration::class,
            '[RO_5000] Route pattern "/users/{id}" is invalid: optional parts sit at the end and nest, as in /archive[/{year}[/{month}]].',
            ['pattern' => '/users/{id}'],
            false,
        ];
        yield 'InvalidRoutePatternException::unopenedBracket' => [
            static fn(): RouterException => InvalidRoutePatternException::unopenedBracket(pattern: '/users/{id}'),
            RouterCode::InvalidPattern,
            Configuration::class,
            '[RO_5000] Route pattern "/users/{id}" is invalid: a "]" has no "[" to close.',
            ['pattern' => '/users/{id}'],
            false,
        ];
        yield 'InvalidRoutePatternException::unclosedOptionalPart' => [
            static fn(): RouterException => InvalidRoutePatternException::unclosedOptionalPart(pattern: '/users/{id}'),
            RouterCode::InvalidPattern,
            Configuration::class,
            '[RO_5000] Route pattern "/users/{id}" is invalid: every "[" closes with a "]" and an optional part holds text or a placeholder.',
            ['pattern' => '/users/{id}'],
            false,
        ];
        yield 'InvalidRoutePatternException::strayBrace' => [
            static fn(): RouterException => InvalidRoutePatternException::strayBrace(pattern: '/users/{id}'),
            RouterCode::InvalidPattern,
            Configuration::class,
            '[RO_5000] Route pattern "/users/{id}" is invalid: a brace is not part of a {name}, {name:type} or {name:regex(...)} placeholder.',
            ['pattern' => '/users/{id}'],
            false,
        ];
        yield 'InvalidRoutePatternException::malformedPlaceholder' => [
            static fn(): RouterException => InvalidRoutePatternException::malformedPlaceholder(pattern: '/users/{id}'),
            RouterCode::InvalidPattern,
            Configuration::class,
            '[RO_5000] Route pattern "/users/{id}" is invalid: a placeholder must read {name}, {name:type} or {name:regex(...)}, and a name starts with a letter or "_".',
            ['pattern' => '/users/{id}'],
            false,
        ];
        yield 'DuplicateRouteParameterException::named' => [
            static fn(): RouterException => DuplicateRouteParameterException::named(pattern: '/users/{id}', parameter: 'id'),
            RouterCode::DuplicateParameter,
            Configuration::class,
            '[RO_5001] Route pattern "/users/{id}" names the parameter "id" twice.',
            ['pattern' => '/users/{id}', 'parameter' => 'id'],
            false,
        ];
        yield 'UnknownParameterTypeException::named' => [
            static fn(): RouterException => UnknownParameterTypeException::named(pattern: '/users/{id}', type: 'date'),
            RouterCode::UnknownParameterType,
            Configuration::class,
            '[RO_5002] Route pattern "/users/{id}" uses "date", which is not one of int, string, slug, uuid, any or regex(...).',
            ['pattern' => '/users/{id}', 'type' => 'date'],
            false,
        ];
        yield 'InvalidRouteMethodException::forRoute' => [
            static fn(): RouterException => InvalidRouteMethodException::forRoute(pattern: '/users/{id}'),
            RouterCode::InvalidMethod,
            Configuration::class,
            '[RO_5003] Route "/users/{id}" needs one or more methods, each an RFC 9110 token.',
            ['pattern' => '/users/{id}'],
            false,
        ];
        yield 'InvalidRouteHandlerException::forRoute' => [
            static fn(): RouterException => InvalidRouteHandlerException::forRoute(pattern: '/users/{id}'),
            RouterCode::InvalidHandler,
            Configuration::class,
            '[RO_5004] Route "/users/{id}" needs a handler: a non-empty string, a [class, method] pair of non-empty strings or a Closure.',
            ['pattern' => '/users/{id}'],
            false,
        ];
        yield 'DuplicateRouteException::forMethod' => [
            static fn(): RouterException => DuplicateRouteException::forMethod(method: 'GET', pattern: '/users/{id}'),
            RouterCode::DuplicateRoute,
            Configuration::class,
            '[RO_5005] A route for GET "/users/{id}" is already registered.',
            ['method' => 'GET', 'pattern' => '/users/{id}'],
            false,
        ];
        yield 'DuplicateRouteNameException::named' => [
            static fn(): RouterException => DuplicateRouteNameException::named(name: 'users.show'),
            RouterCode::DuplicateRouteName,
            Configuration::class,
            '[RO_5006] A route named "users.show" is already registered.',
            ['name' => 'users.show'],
            false,
        ];
        yield 'InvalidRouteConstraintException::emptyExpression' => [
            static fn(): RouterException => InvalidRouteConstraintException::emptyExpression(pattern: '/users/{id}', parameter: 'id'),
            RouterCode::InvalidConstraint,
            Configuration::class,
            '[RO_5007] Route "/users/{id}" has an invalid constraint for "id": the expression is empty.',
            ['pattern' => '/users/{id}', 'parameter' => 'id'],
            false,
        ];
        yield 'InvalidRouteConstraintException::backtrackingVerb' => [
            static fn(): RouterException => InvalidRouteConstraintException::backtrackingVerb(pattern: '/users/{id}', parameter: 'id'),
            RouterCode::InvalidConstraint,
            Configuration::class,
            '[RO_5007] Route "/users/{id}" has an invalid constraint for "id": backtracking verbs such as (*MARK) are reserved for the matcher.',
            ['pattern' => '/users/{id}', 'parameter' => 'id'],
            false,
        ];
        yield 'InvalidRouteConstraintException::uncompilableExpression' => [
            static fn(): RouterException => InvalidRouteConstraintException::uncompilableExpression(pattern: '/users/{id}', parameter: 'id'),
            RouterCode::InvalidConstraint,
            Configuration::class,
            '[RO_5007] Route "/users/{id}" has an invalid constraint for "id": PCRE cannot compile it (write a "#" as \\#).',
            ['pattern' => '/users/{id}', 'parameter' => 'id'],
            false,
        ];
        yield 'InvalidRouteConstraintException::capturingGroup' => [
            static fn(): RouterException => InvalidRouteConstraintException::capturingGroup(pattern: '/users/{id}', parameter: 'id'),
            RouterCode::InvalidConstraint,
            Configuration::class,
            '[RO_5007] Route "/users/{id}" has an invalid constraint for "id": it has a capturing group; group with (?:...).',
            ['pattern' => '/users/{id}', 'parameter' => 'id'],
            false,
        ];
        yield 'InvalidRouteConstraintException::schemeNotLowercase' => [
            static fn(): RouterException => InvalidRouteConstraintException::schemeNotLowercase(pattern: '/users/{id}'),
            RouterCode::InvalidConstraint,
            Configuration::class,
            '[RO_5007] Route "/users/{id}" has an invalid constraint for "scheme": a scheme is written as RFC 3986 defines it, in lowercase, such as https.',
            ['pattern' => '/users/{id}'],
            false,
        ];
        yield 'InvalidRouteConstraintException::hostMalformed' => [
            static fn(): RouterException => InvalidRouteConstraintException::hostMalformed(host: 'api..test'),
            RouterCode::InvalidConstraint,
            Configuration::class,
            '[RO_5007] Host pattern "api..test" is invalid: a host is labels joined by ".", each made of letters, digits, "-" and {name} placeholders, or a lone "*".',
            ['host' => 'api..test'],
            false,
        ];
        yield 'UnknownRouteParameterException::named' => [
            static fn(): RouterException => UnknownRouteParameterException::named(pattern: '/users/{id}', parameter: 'id'),
            RouterCode::UnknownParameter,
            Configuration::class,
            '[RO_5008] Route pattern "/users/{id}" has no parameter "id".',
            ['pattern' => '/users/{id}', 'parameter' => 'id'],
            false,
        ];
        yield 'RouteNotFoundException::forRequest' => [
            static fn(): RouterException => RouteNotFoundException::forRequest(),
            RouterCode::RouteNotFound,
            NotFound::class,
            '[RO_5010] No route matches the request method and path.',
            [],
            false,
        ];
        yield 'MethodNotAllowedException::allowing' => [
            static fn(): RouterException => MethodNotAllowedException::allowing(allowedMethods: ['GET', 'HEAD']),
            RouterCode::MethodNotAllowed,
            NotFound::class,
            '[RO_5011] The request path does not accept the request method; it accepts GET, HEAD.',
            ['allowedMethods' => ['GET', 'HEAD']],
            false,
        ];
        yield 'MissingRouteParameterException::forRoute' => [
            static fn(): RouterException => MissingRouteParameterException::forRoute(routeName: 'users.show', parameter: 'id'),
            RouterCode::MissingParameter,
            Validation::class,
            '[RO_5020] Route "users.show" needs a value for the parameter "id".',
            ['routeName' => 'users.show', 'parameter' => 'id'],
            false,
        ];
        yield 'UnknownRouteNameException::named' => [
            static fn(): RouterException => UnknownRouteNameException::named(name: 'users.show'),
            RouterCode::UnknownRouteName,
            NotFound::class,
            '[RO_5021] No route is named "users.show".',
            ['name' => 'users.show'],
            false,
        ];
        yield 'InvalidParameterValueException::leadsToAnotherPath' => [
            static fn(): RouterException => InvalidParameterValueException::leadsToAnotherPath(routeName: 'files.show', parameter: 'path'),
            RouterCode::ConstraintViolation,
            Validation::class,
            '[RO_5022] The value for the parameter "path" of route "files.show" makes a path segment "." or "..", which a browser resolves to another path.',
            ['routeName' => 'files.show', 'parameter' => 'path'],
            false,
        ];
        yield 'InvalidParameterValueException::forRoute' => [
            static fn(): RouterException => InvalidParameterValueException::forRoute(routeName: 'users.show', parameter: 'id'),
            RouterCode::ConstraintViolation,
            Validation::class,
            '[RO_5022] The value for the parameter "id" of route "users.show" breaks its type.',
            ['routeName' => 'users.show', 'parameter' => 'id'],
            false,
        ];
        yield 'UncacheableRouteException::closureHandler' => [
            static fn(): RouterException => UncacheableRouteException::closureHandler(pattern: '/users/{id}'),
            RouterCode::UncacheableRoute,
            Configuration::class,
            '[RO_5040] Route "/users/{id}" cannot be written to the route cache: a Closure handler cannot be written out; use a string or a [class, method] pair.',
            ['pattern' => '/users/{id}'],
            false,
        ];
        yield 'UncacheableRouteException::metadataNotExportable' => [
            static fn(): RouterException => UncacheableRouteException::metadataNotExportable(pattern: '/users/{id}'),
            RouterCode::UncacheableRoute,
            Configuration::class,
            '[RO_5040] Route "/users/{id}" cannot be written to the route cache: its metadata holds a value other than a scalar, null or an array of those.',
            ['pattern' => '/users/{id}'],
            false,
        ];
        yield 'UncacheableMatcherException::notComposite' => [
            static fn(): RouterException => UncacheableMatcherException::notComposite(),
            RouterCode::UncacheableMatcher,
            Configuration::class,
            '[RO_5041] CachedMatcher can compile the table only from a CompositeRouteMatcher.',
            [],
            false,
        ];
        yield 'InvalidCacheKeyException::outsidePortableSet' => [
            static fn(): RouterException => InvalidCacheKeyException::outsidePortableSet(key: 'routes:v1'),
            RouterCode::InvalidCacheKey,
            Configuration::class,
            '[RO_5042] A route cache key needs 1 to 64 characters from A-Z, a-z, 0-9, "_" and ".", the set every PSR-16 cache accepts.',
            ['key' => 'routes:v1'],
            false,
        ];
        yield 'CacheDirectoryUnavailableException::at' => [
            static fn(): RouterException => CacheDirectoryUnavailableException::at(directory: '/var/cache/routes', previous: new \RuntimeException('cause')),
            RouterCode::CacheDirectoryUnavailable,
            Runtime::class,
            '[RO_5045] The route cache directory "/var/cache/routes" does not exist and cannot be created.',
            ['directory' => '/var/cache/routes'],
            true,
        ];
        yield 'CacheWriteFailedException::toFile' => [
            static fn(): RouterException => CacheWriteFailedException::toFile(path: '/app/routes.php', previous: new \RuntimeException('cause')),
            RouterCode::CacheWriteFailed,
            Runtime::class,
            '[RO_5046] The route cache at "/app/routes.php" could not be written.',
            ['path' => '/app/routes.php'],
            true,
        ];
        yield 'CacheWriteFailedException::toCacheKey' => [
            static fn(): RouterException => CacheWriteFailedException::toCacheKey(cacheKey: 'kariricode.router.table'),
            RouterCode::CacheWriteFailed,
            Runtime::class,
            '[RO_5046] The route cache under the PSR-16 key "kariricode.router.table" could not be written.',
            ['cacheKey' => 'kariricode.router.table'],
            false,
        ];
        yield 'RouteFileMissingException::at' => [
            static fn(): RouterException => RouteFileMissingException::at(path: '/app/routes.php'),
            RouterCode::RouteFileMissing,
            Configuration::class,
            '[RO_5050] Route file "/app/routes.php" does not exist.',
            ['path' => '/app/routes.php'],
            false,
        ];
        yield 'RouteFileNotAnArrayException::at' => [
            static fn(): RouterException => RouteFileNotAnArrayException::at(path: '/app/routes.php'),
            RouterCode::RouteFileInvalid,
            Configuration::class,
            '[RO_5051] Route file "/app/routes.php" must return an array of route definitions.',
            ['path' => '/app/routes.php'],
            false,
        ];
        yield 'InvalidRouteDefinitionException::entryNotAnArray' => [
            static fn(): RouterException => InvalidRouteDefinitionException::entryNotAnArray(entry: 2, group: '/admin'),
            RouterCode::InvalidRouteDefinition,
            Configuration::class,
            '[RO_5052] Route definition 2 of group "/admin" is invalid: an entry is an array.',
            ['entry' => 2, 'group' => '/admin'],
            false,
        ];
        yield 'InvalidRouteDefinitionException::malformedGroup' => [
            static fn(): RouterException => InvalidRouteDefinitionException::malformedGroup(entry: 2, group: '/admin'),
            RouterCode::InvalidRouteDefinition,
            Configuration::class,
            '[RO_5052] Route definition 2 of group "/admin" is invalid: a group has a string "group", a "routes" array and an optional string "name_prefix".',
            ['entry' => 2, 'group' => '/admin'],
            false,
        ];
        yield 'InvalidRouteDefinitionException::malformedRoute' => [
            static fn(): RouterException => InvalidRouteDefinitionException::malformedRoute(entry: 2, group: '/admin'),
            RouterCode::InvalidRouteDefinition,
            Configuration::class,
            '[RO_5052] Route definition 2 of group "/admin" is invalid: a route is [methods, pattern, handler, name?] with a string pattern, a string, [class, method] or Closure handler and an optional string name.',
            ['entry' => 2, 'group' => '/admin'],
            false,
        ];
        yield 'InvalidRouteDefinitionException::keyNotAString' => [
            static fn(): RouterException => InvalidRouteDefinitionException::keyNotAString(entry: 2, group: '/admin', key: 'middleware'),
            RouterCode::InvalidRouteDefinition,
            Configuration::class,
            '[RO_5052] Route definition 2 of group "/admin" is invalid: "middleware" is a string.',
            ['entry' => 2, 'group' => '/admin', 'key' => 'middleware'],
            false,
        ];
        yield 'InvalidRouteDefinitionException::keyNotAListOfStrings' => [
            static fn(): RouterException => InvalidRouteDefinitionException::keyNotAListOfStrings(entry: 2, group: '/admin', key: 'middleware'),
            RouterCode::InvalidRouteDefinition,
            Configuration::class,
            '[RO_5052] Route definition 2 of group "/admin" is invalid: "middleware" is a list of strings.',
            ['entry' => 2, 'group' => '/admin', 'key' => 'middleware'],
            false,
        ];
        yield 'InvalidRouteDefinitionException::defaultsNotStrings' => [
            static fn(): RouterException => InvalidRouteDefinitionException::defaultsNotStrings(entry: 2, group: '/admin'),
            RouterCode::InvalidRouteDefinition,
            Configuration::class,
            '[RO_5052] Route definition 2 of group "/admin" is invalid: "defaults" maps parameter names to strings.',
            ['entry' => 2, 'group' => '/admin', 'key' => 'defaults'],
            false,
        ];
    }

    /**
     * @param \Closure(): RouterException $build
     * @param class-string                $family
     * @param array<string, mixed>        $data
     */
    #[Test]
    #[DataProvider('failures')]
    public function eachNamedConstructorBuildsItsCodeFamilyMessageAndData(\Closure $build, RouterCode $code, string $family, string $message, array $data, bool $keepsACause): void
    {
        $failure = $build();

        self::assertInstanceOf($family, $failure);
        self::assertSame($code, $failure->errorCode);
        self::assertSame($code->value, $failure->getCode());
        self::assertSame($message, $failure->getMessage());

        foreach ($data as $property => $value) {
            self::assertSame($value, $failure->{$property}, $property);
        }

        self::assertSame($keepsACause, $failure->getPrevious() instanceof RuntimeException);
    }

    #[Test]
    public function everyNamedConstructorHasACase(): void
    {
        $named = [];

        foreach (glob(__DIR__ . '/../../../src/Exception/*Exception.php') ?: [] as $file) {
            $name = 'KaririCode\\Router\\Exception\\' . basename($file, '.php');

            if (!class_exists($name)) {
                continue; // the block names are interfaces
            }

            $class = new \ReflectionClass($name);

            foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC | \ReflectionMethod::IS_STATIC) as $method) {
                if ($method->getDeclaringClass()->getName() === $class->getName()) {
                    $named[] = $class->getShortName() . '::' . $method->getName();
                }
            }
        }

        $cases = array_keys(iterator_to_array(self::failures()));
        sort($named);
        sort($cases);

        self::assertSame($named, $cases);
    }

    #[Test]
    public function eachBlockKeepsTheNameItsCatchUses(): void
    {
        self::assertInstanceOf(RouteCompilationException::class, InvalidRoutePatternException::notRooted('users'));
        self::assertInstanceOf(RouteCompilationException::class, UncacheableMatcherException::notComposite());
        self::assertInstanceOf(RouteCacheException::class, CacheWriteFailedException::toCacheKey('k'));
        self::assertInstanceOf(RouteFileException::class, InvalidRouteDefinitionException::malformedRoute(1, null));
        self::assertInstanceOf(UrlGenerationException::class, UnknownRouteNameException::named('a'));
        self::assertInstanceOf(UrlGenerationException::class, InvalidParameterValueException::forRoute('a', 'b'));
        self::assertNotContains(UrlGenerationException::class, class_implements(RouteNotFoundException::class), 'an unmatched request is not a failure of URL generation');
    }

    #[Test]
    public function aDefinitionAtTheRootNamesTheRoot(): void
    {
        self::assertSame(
            '[RO_5052] Route definition 3 of the root is invalid: an entry is an array.',
            InvalidRouteDefinitionException::entryNotAnArray(3, null)->getMessage(),
        );
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\Group('fail-closed')]
    public function identifiersAreQuotedSafely(): void
    {
        self::assertSame('[RO_5021] No route is named "a\nb".', UnknownRouteNameException::named("a\nb")->getMessage());
    }
}
