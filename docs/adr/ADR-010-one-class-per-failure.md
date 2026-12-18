# ADR-010: One final class per failure, one named constructor per rule

## Status

Accepted — 6.0. Amends ADR-007: the families, the codes and the block stay.

## Date

2026-12-18

## Context

ADR-007 left six final classes, each serving several codes:
`RouteCompilationException` alone built twelve failures, from an invalid
pattern (5000) to a cache key PSR-16 would refuse (5042), and
`RouteNotFoundException` served both an unmatched request (5010) and an
unknown route name (5021). Three named constructors took the text of
their message: `invalidPattern($pattern, $rule)`,
`invalidDefinition($position, $rule)` and `uncacheableRoute($pattern,
$reason)`, plus `invalidConstraint()` and `invalidHost()` with a
`$problem`; the callers wrote seven rules of the pattern syntax, four of a
custom expression and six of a route file as text. `writeFailed()` took a
location that a caller built as `'PSR-16 key ' . $key`, and the position of
a route file entry was a sentence (`entry 3 of group "/admin"`).

KaririCode Specification 4.8.1 §8.4 asks for one final class per failure
whose private constructor fixes its code (E-073), and one named
constructor per rule with no parameter that carries the text of the
message (E-074); a message never repeats a value a client sent (E-047).

## Decision

- Each `RouterCode` case has one final class: 22 classes, on the same
  families and codes. A class whose failure has one rule has one named
  constructor (`DuplicateRouteNameException::named()`); a failure with
  several rules has one named constructor per rule, in a fixed text:
  `InvalidRoutePatternException::notRooted()`, `strayBrace()`,
  `malformedPlaceholder()`; `InvalidRouteConstraintException::capturingGroup()`,
  `hostMalformed()`; `InvalidRouteDefinitionException::malformedRoute()`.
- What varies is typed data on the failure, written in the named
  constructor through `public private(set)` properties: `$pattern`,
  `$parameter`, `$routeName`, `$entry` and `$group` of a route file entry,
  `$path` or `$cacheKey` of a refused write, `$allowedMethods`.
- A named constructor runs `new self` itself, so the failure names the
  line that called it; messages are built with `sprintf()` and
  `quote()`, never by interpolation.
- The names of ADR-007 that a `catch` uses stay, as interfaces:
  `RouteCompilationException` (5000–5008, 5040–5042), `RouteCacheException`
  (5045–5046), `RouteFileException` (5050–5052) and `UrlGenerationException`
  (5020–5022, now with the unknown route name, which only URL generation
  raises). They extend `RouterException`, which every failure implements and
  which declares `$errorCode`. `RouteNotFoundException` (5010) and
  `MethodNotAllowedException` (5011) stay classes.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep `invalidPattern($pattern, $rule)` and fix the texts in constants | the caller still chooses the text, and a test cannot tell a rule from free text |
| One class per rule | the code names the failure; the rules of one failure share its code, its data and its catch |
| Keep `RouteNotFoundException::named()` for 5021 | a class fixes one code; the unknown name is a failure of URL generation, not of matching |

## Consequences

- `catch (RouteCompilationException $e)` and the other block names keep
  working; `new`, `extends` and the named constructors of 5.x do not. The
  upgrade guide maps each one.
- `catch (RouteNotFoundException)` no longer takes an unknown route name:
  catch `UnknownRouteNameException`, `UrlGenerationException` or the
  NotFound family.
- The message of an invalid route file entry reads `Route definition 3 of
  group "/admin" is invalid: …`, and its position is `$entry` and `$group`.

## References

- KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074.
- ADR-007 (families, codes and block).
