# QD-V433 — Quality Compliance Report

| Field | Value |
|---|---|
| Component | `kariricode/router` 4.2.0 |
| Specification | KaririCode Specification V4.3.3 · ARFA 1.3 Level 1 · OWASP ASVS 5.0 Level 1 |
| Date | 2026-12-07 |
| Status | **PASS**: every §29.1 gate green against kariricode/exception 2.0.0 and kariricode/contract 2.12.0 from Packagist, toolchain through KaririCode Devkit 1.3.1 (ADR-008); CI runs the same commands |

4.2.0 adds optional parts and expressions (ADR-004), host and scheme bindings (ADR-005) and the trailing-slash policy with the fallback route (ADR-006). Each ADR is accepted with an amendment. Each of the three stages passed the gates below on its own files before its commit, with no escaped mutant left in the code it added beyond the equivalents in §1.

## 1. Automated gates (§29.1)

Measured on 2026-12-07 with PHP 8.4.28 and pcov, against the runtime in `composer.lock`. The toolchain is the one `devkit.php` pins (PHPUnit 11.5.56, PHPStan 2.3.7, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5), run with the root configs; the complexity check, the secret scan and the SBOM run from kcode 1.3.1.

| Gate | Command | Result |
|---|---|---|
| Code style | `composer cs-check` | PER-CS; 0 of 81 files to fix |
| Static analysis | `composer phpstan` | level max over `src` and `tests`; 0 errors, no baseline |
| Type analysis | `composer psalm` | errorLevel 1; 0 errors, no baseline |
| Complexity | `composer complexity` | 216 methods; 5 accepted parameter-count breaches (§3); cyclomatic ≤ 10, nesting ≤ 3, cognitive ≤ 15 everywhere |
| Unit tests | `composer test-unit` | 299 tests, 1,036 assertions |
| Integration tests | `composer test-integration` | 9 tests, 30 assertions (real filesystem, end-to-end cache) |
| Conformance | `composer test-conformance` | 19 tests, 834 assertions |
| Coverage | `phpunit --coverage-text` (pcov) | classes 35/35, methods 201/201, lines 732/732 (100%) |
| Mutation | `composer mutation` | 1,094 mutants: 1,074 killed, 1 errored, 3 syntax errors, 16 escaped, none uncovered; MSI 98.5%, covered MSI 98.5% (minimum 80%) |
| Security | `composer security` | manifest valid; `composer audit` of the runtime lock and of the toolchain lock: no advisories; secret scan: clean, self-test ok |
| SBOM | `composer sbom` | CycloneDX 1.5: 2 runtime components (kariricode/contract, kariricode/exception) |

The 16 escaped mutants are equivalent or unobservable in tests:

| Where | Count | Why |
|---|---|---|
| `PhpFileStore` | 13 | expression statements whose value is discarded (`is_dir($d) \|\| mkdir(...)`, `\|\| throw`), the directory mode, the length of the random temporary name, the two `invalidate()` calls and `opcache_invalidate()` with OPcache off in the CLI, the code of the internal `ErrorException` |
| `RoutePattern::matchAgainst()` | 1 | the shortcut for static patterns returns what the expression would |
| `RegexMatcher::compiled()` | 1 | the in-memory memoisation: recompiling gives the same chunks |
| `RouteRegistry::addRoute()` | 1 | `isset()` on the claimed sentinel is true for `false` too |

4.1 also accepted two `&&` guards whose second operand could only be null when the first was; the 4.2 matchers no longer test such a value.

## 2. Production-readiness gates (§29.3)

| Gate | Status |
|---|---|
| G1 automated checks | Pass |
| G2 documentation (§17) | Pass, enforced by `SpecConformanceTest::docblocksMeetTheFiveCriteria` for all 43 types |
| G3 no P0 in manual review | Pass for the V4.0 review: its bugs are fixed and its ARCH items implemented (§4). Open: an independent review of the 4.2 additions (§5) |
| G4 `arfa` and `asvs` declared | Pass (`extra.kariricode`, with `spec` 4.3.3) |
| G5 antipatterns (§18) | Pass; accepted deviations in §3 |
| G6 security gate (§24) | Pass: audit, secret scan, E-047 messages, control characters rejected by the built-in types, custom expressions checked when defined, host and scheme bindings that fail closed. Open: ASVS requirement map, signed tags |

## 3. Accepted deviations

`SpecConformanceTest` and `tools/complexity-baseline.json` enforce this list exactly.

| Rule | Deviation | Reason |
|---|---|---|
| §13 parameters ≤ 4 | `RouteEntry::__construct` (9) | the route value object; every field is independent and set by named argument. A Parameter Object would wrap RouteEntry itself |
| §13 parameters ≤ 4 | `Attribute\Route::__construct` (7) | an attribute receives its arguments only through the constructor |
| §13 parameters ≤ 4 | `RouteRegistry::route` (9), `RouteGroup::map` (9) | named-argument builders over RouteEntry's fields, host and scheme included; `addRoute(new RouteEntry(...))` is the Parameter Object form |
| §13 parameters ≤ 4 | `MatchResult::__construct` (5) | route, parameters and middleware plus the two outcomes of ADR-006, all optional and named; the parameters arrive as an array the constructor wraps, so the exemption for all-promoted readonly constructors does not apply |
| `object` parameters | `RequestNormalizer::canNormalize()`, `normalize()`, `NormalizedRequest::__construct()` | the router cannot name a protocol's request type (ADR-002, Amendment) |
| §13 public methods ≤ 10 (soft) | `RouteCompilationException` (13), `RouteRegistry` (13), `RouteGroup` (12) | named constructors, one per failure; the HTTP shortcuts and `host()`; reported, not failing |

## 4. Code review V4.0, resolved

| Item | Resolution |
|---|---|
| BUG-001 CachedMatcher no-op | already rewritten in the tarball; 4.1 added stores, format and checksum (ADR-003, Amendment); 4.2 moves the table to format 2 with the bindings |
| BUG-002 CacheBridge dead | replaced by `Integration\SimpleCacheStore` (ADR-009) |
| BUG-003 mark disambiguation | worse than reported: no parameterized route matched; branch reset and MARK verbs (ADR-001, Amendment) |
| BUG-004 name prefix duplication | a test artefact; behaviour documented in `RouteGroup` |
| BUG-005 `{path:any}` encoded "/" | fixed in `RouteUrlGenerator`; 4.2 encodes every value segment by segment |
| ARCH-001 host and scheme unused | implemented in 4.2: bindings that fail closed (ADR-005, Amendment) |
| ARCH-002/003 optional parameters, custom constraints | implemented in 4.2 (ADR-004, Amendment) |
| ARCH-004/005 trailing slash, fallback | implemented in 4.2 (ADR-006, Amendment) |
| ARCH-006 stdClass events | `Event\RouteMatched` and `Event\RouteMissed` through PSR-14 |
| Untested bridges and cached matcher | every class has unit tests; the file store and the cache round trip have integration tests |

## 5. Open items

1. Release: tag `v4.2.0` on `main` once CI is green; from the GitHub UI the tag is unsigned (item 2). The registry row of block 5000–5099 in kariricode/exception stays released.
2. Signed tags (§32): releases are created from the GitHub UI, unsigned, for now.
3. The ASVS 5.0 requirement map.
4. An independent review of the 4.2 additions (G3): the amendments of ADR-004 to ADR-006 are the checklist.
5. Host-bound routes need the adapter to pass a `MatchContext`; kariricode/http calls `match()` with method and path only, so binding routes there waits for a release of http that passes the request's host and scheme.
