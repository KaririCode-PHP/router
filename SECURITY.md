# Security Policy

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Supported versions

| Version | Supported |
|---|---|
| 6.x | yes |
| < 6.0 | no |

## Reporting a vulnerability

Report it privately through GitHub's
[security advisories](https://github.com/KaririCode-PHP/router/security/advisories/new),
or by e-mail to [security@kariricode.org](mailto:security@kariricode.org). Please do not open a public
issue.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Scope

In scope:

- a path that matches a route it should not, or a route that a crafted path
  can make unreachable (for example through the compiled PCRE expressions);
- control characters, a trailing newline or invalid UTF-8 reaching a handler
  through a built-in parameter type;
- a route bound to a host or a scheme that matches without a `MatchContext`
  meeting its binding, or another host's routes turning a 404 into a 405
  (ADR-005);
- a `redirectTo` that names another host: it is always a path with a single
  leading "/" (ADR-006). A path that starts with `//`, with `/\`, which a
  browser reads as `//`, or with a tab or a line break between the two
  characters is never redirected;
- a generated path that names another host: without a base, one that would
  start with `//` starts with `/.//` (ADR-006);
- client data (method, path, parameter values) appearing in an exception
  message, or the path in what `MatchObserver` receives for a miss;
- a way to make `CachedMatcher`, when it has routes of its own to compare,
  serve a table built for other routes, or
  `PhpFileStore` include a file it did not write.

Out of scope, by design:

- the expressions in `{name:regex(...)}` and `where()`: they come from the
  application's route definitions; the router rejects capturing groups and
  backtracking verbs, but an expression that backtracks badly is the
  application's to avoid;
- the path given to `PhpFileStore` or `ArrayRouteLoader::loadFile()`: both
  execute PHP from it, and it must come from the application, never from a
  request;
- handlers and middleware: the router returns their definitions and never
  runs them; host and scheme bindings choose a route, they do not authorize
  the request.

## Supply chain

- The runtime dependency is `kariricode/exception` (the bases of the exceptions), which
  brings `kariricode/contract`. The application installs `psr/event-dispatcher` and
  `psr/simple-cache` for events and for a route table in a cache
  ([Requirements](README.md#requirements)).
- `composer.lock` and `devkit.lock` are committed. `composer security` audits the
  runtime and the toolchain, scans the tree for secrets and runs the fail-closed tests.
- `composer sbom` writes a CycloneDX 1.5 document; CI keeps it as a build artifact.
- CI checks the SHA-256 of KaririCode DevKit before it runs, pins every action by its
  full commit SHA and runs the dependency review on pull requests.
- Each release is a signed tag (Specification 4.11.0 §32.2).

## ASVS 5.0 requirement map

The target is level 1 (`extra.kariricode.asvs`). ASVS verifies
applications, so each row names what the router does toward a requirement
and what stays with the application. Requirement texts:
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the router does | Left to the application | Evidence |
|---|---|---|---|---|
| V1.1.1 decode once | 2 | matches the raw path and hands parameters on undecoded | decode a parameter once, where encoded data is expected | `RouteParameters` |
| V1.2.2 encode URL parts | 1 | `RouteUrlGenerator` percent-encodes every value segment by segment and the query per RFC 3986, refuses a value that makes a segment `.` or `..`, and, without a base, never writes a path that starts with `//` | pass a trusted scheme and host to `withBase()` | `RouteUrlGeneratorTest` |
| V1.2.9 escape regex metacharacters | 2 | literal text of path and host patterns goes through `preg_quote()` before it is compiled | — | `RoutePatternTest::literalTextIsEscaped`, `HostPatternTest` |
| V2.2.1 positive input validation | 1 | built-in types and checked expressions are allowlists: a segment that does not fit is a 404 before any handler runs; no type accepts control characters, and invalid UTF-8 never matches | validate every value against the business rules | `RouteParameterTypeTest`, `RoutePatternTest` |
| V5.3.2 trusted file paths | 1 | — | give `PhpFileStore` and `ArrayRouteLoader::loadFile()` paths of its own, never from a request | — |
| V15.3.5 strict types | 2 | `strict_types` everywhere; parameters stay strings; `getInt()` converts only decimal integers that fit | — | `RouteParametersTest::getIntConvertsOnlyDecimalIntegers` |
| V16.2.5 sensitive data in logs | 2 | for a miss, observers and events receive the method and a failure without the path; for a match they receive the result, whose parameters and `redirectTo` come from the path | redact the parameters and `redirectTo` of a match before logging or exporting them | `ObservedRouterTest` |
| V16.5.1 generic error messages | 2 | 404 and 405 messages carry no client data; definition errors name routes and patterns, quoted safely | map the exceptions to responses without their messages for clients | `RouterExceptionsTest::identifiersAreQuotedSafely` |

## Fail-closed verification

Run `kcode test --group=fail-closed` to execute the existing rejection,
route-binding, redirect, cache-integrity and exception-message controls.
The group selects the existing assertions; it does not alter their behaviour.
It is one of the checks of a release, not a substitute for the dependency
audits, the secret scan and the static analysis.
