# QD-V4110-COMPLIANCE: kariricode/router

Quality record of version 6.1.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`1a7c745ee`](https://github.com/KaririCode-PHP/router/commit/1a7c745ee264824d9e8adf5ae2b784f42e375b67),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 110 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 255 methods within the budgets, 5 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 64 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | router-match: 23,427,146 opcache (-4.96%), 18,774,884 jit (-5.51%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 363 tests, 2,839 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 100.00% (817 of 817), domain 100.00% (617 of 617); branches: 94.87% (796 of 839), domain 94.95% (658 of 693) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 98%, 1,155 mutants, 16 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 30 tests, 1,469 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 86 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 76 run, 16 illustrative | pass |

Complexity accepts 5 legacy breaches (§13.2), listed in `tools/complexity-baseline.json`:

- `RouteEntry::__construct` (parameters): RouteEntry is the route value object: methods, pattern and handler plus six optional fields, each independent and set by named argument. A Parameter Object would only wrap RouteEntry itself (Spec V4.3.3 §13; QD §3).
- `Route::__construct` (parameters): The #[Route] attribute mirrors RouteEntry's optional fields; PHP passes attribute arguments only through the constructor, by name.
- `RouteRegistry::route` (parameters): Named-argument builder over RouteEntry's fields; addRoute(new RouteEntry(...)) is the Parameter Object form of the same call.
- `RouteGroup::map` (parameters): The group form of RouteRegistry::route(), with the same fields, so a group can set defaults and metadata too.
- `MatchResult::__construct` (parameters): The result a dispatcher reads: the route, its parameters and middleware, plus the two outcomes of ADR-006 (redirect location, fallback flag), each optional and passed by name. The parameters arrive as an array that the constructor wraps in RouteParameters, so the exemption for an all-promoted readonly constructor does not apply.

## Reproduction

[CI run 52392883210](https://github.com/KaririCode-PHP/router/actions/runs/52392883210) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`1a7c745ee264824d9e8adf5ae2b784f42e375b67`. The reviewer is an AI agent (Claude) that wrote
none of the changes. Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | An earlier review accepted the documentation of 6.0.3. This review read every line that changed since then, compared the version and the required kariricode/exception ^3.0 in all documents, and corrected two texts: the changelog now says what an application does that still needs 2.x, and SPEC-001 names version 3 of the family bases instead of 2.0. |
| G3: a manual review for P0 issues | Accepted, no P0 | An earlier manual review of 6.0.3 found no critical defect, and no file under src/ has changed since then. This review found no use of the exception classes that Exception 3.0 replaced, built the exceptions of all 40 named constructors of the package with kariricode/exception 2.2.2 and 3.0.1, and caused twelve failures of registration, matching, URL generation, route files and the route cache: class, families, code and message are the same with both. |
| G4: the declared levels have evidence | Accepted | ARFA 1.3 level 1 and ASVS 5.0 level 1 are the same in composer.json, the README and SECURITY.md. An earlier review accepted the evidence for 6.0.3, and it has not changed since: the only test that changed expects the new range of kariricode/exception. |

The decision covers the commits after that revision as well: they add 2 corrections of documents in the reviewer's own words and this record,
and change nothing else.

The review did not repeat the full test suite, the static analysis or the mutation testing; the gates of this record cover them. The limits of 6.0.3 remain. A base given to the constructor of RouteUrlGenerator keeps its trailing slash, while withBase() removes it, and a custom expression that closes its own group fails with a TypeError when the route is defined. Host placeholders and the path values "." and ".." stay for the application to check.
