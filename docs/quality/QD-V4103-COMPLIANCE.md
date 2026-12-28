# QD-V4103-COMPLIANCE: kariricode/router

**Status: INCOMPLETE — not admitted.** Proposed 6.0.3 patch candidate,
2026-12-28. Exact predecessor revision
`26a9fad53b8b2616e0641b1d50cedd3c29e0cc71`, tree
`b6fd36d421671b2af9256661d718edfd3dc64024`, passed
[CI 52031270564](https://github.com/KaririCode-PHP/router/actions/runs/52031270564)
(all three jobs). This record also identifies the subsequent verified
local documentation/test-group changes and their limits; it does not assert
that a signed release exists.

**Standards:** normative target Specification 4.10.3, existing component
declaration 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 1. The pinned
CI DevKit 1.14.0 PHAR SHA-256 is
`02abb14ae870e1a0c11c337f031057e48ac8541bba5bc97f5600d2f0f260e86b`.
Admitted DevKit 1.14.2 PHAR SHA-256
`e327eee05cedd853e5a043468ea4ba194b322067cb03e8df3648e28e92eba637`
was used for the local follow-up on PHP 8.4.29. No declaration upgrade is
asserted from the tooling migration alone.

## Gate record (§29.1)

| Check | Command | Measured evidence | Result |
|---|---|---|---|
| Style | `kcode cs:fix --check` | predecessor CI passed; local follow-up zero fixes in 110 files | PASS |
| Static analysis | `kcode run phpstan analyse` | predecessor CI max, zero errors, no baseline | PASS predecessor |
| Type coverage | `kcode run psalm` | predecessor CI level 1, zero errors, no baseline | PASS predecessor |
| Complexity | `kcode complexity src tools/complexity-baseline.json` | CI 255 methods, five existing parameter-count entries, no new exception | PASS predecessor |
| Algorithmic cost | `kcode perf:audit` | local follow-up 64 source files, zero findings | PASS |
| Instruction counts | `kcode perf:cachegrind` | original unchanged 1% gate; predecessor PR records PHP 8.4.28 OPcache -1.5784%, JIT -3.0214% | PASS as reported by predecessor; see scope below |
| All suites | `kcode test` | local follow-up 361 tests, 2,810 assertions; predecessor CI PHP 8.4/8.5 (lowest dependencies) succeeded | PASS |
| Coverage | `kcode test --coverage-text` | PCOV: 816/816 lines, 240/240 methods, 51/51 classes | PASS lines; branch evidence pending |
| Mutation | `kcode run infection` | CI 1,149 generated, 1,129 direct kills, 16 escaped, one error, three syntax errors; 100% mutation coverage; reported MSI 98.61%, strict direct-only 98.26% | PASS threshold; anomalies retained |
| Conformance | configured test suite | predecessor and local complete suite passed; no new runtime instructions | PASS |
| Security | `kcode security:scan`, `kcode secret:scan` and `kcode test --group=fail-closed` | predecessor ordinary audits passed; local group 84 tests/286 assertions | BLOCKED: exact independent G6 |
| Specification | `kcode spec:check --repository=KaririCode-PHP/router` | 7 PASS, 1 historical declaration warning, 0 failed or incomplete | PASS checks |
| Documentation | `kcode docs:lint`, `docs:references`, `docs:examples:run` | 20 documents checked, 21 local references checked/1 skipped, no issues; 76 passed, zero failed, 16 illustrative fragments | PASS local |
| SBOM | `kcode sbom` | predecessor CI CycloneDX: 114 components, 210 edges, zero unresolved requirements | PASS predecessor |

The recorded performance baseline is unchanged: PHP 8.4.28 OPcache
24,650,440 instructions and JIT 19,870,396 instructions per steady pass.
The PR body identifies the predecessor formal performance comparison;
raw counts of that comparison have not been independently reproduced in
this follow-up. No benchmark input, baseline or tolerance was changed.
Likewise PCOV does not measure branches; 100% line and method coverage
must not be represented as branch coverage.

## Independent review and compatibility scope

The last published 6.0.2 revision is
`911b6fcda26ed8efa74e8a380480bef474abeece`. Main
`467db3894eb2ce7a023007e175ca4ae4ee5b4a2c` adds the documented path-handling
correction (ADR-006) and tests, retaining the contract and signatures.
The migration PR #13 changes engineering tooling, documentation and two
test predicates only, with no runtime-source or benchmark changes from
main. The local follow-up likewise has identical executable token streams
in all 64 existing production PHP files; comments and new test-selection
metadata do not alter runtime behavior or test assertions. The candidate
is a maintenance patch, not a new public API or a major version change.
The application remains responsible for request normalization, trusted
route files, authorization and dispatch; path and host matching alone do
not authenticate or authorize a request.

The local G2 review verifies a self-contained README starting point and one
fenced asserted example for each of the 64 `@api` types. The 16 pre-existing
application-context fragments remain explicitly illustrative. Optional PSR
reference examples execute with the real locked PSR interfaces and the
package's isolated test fixtures, not a production backend. All 76 runnable
examples passed. The current quality record is linked from the README.

The five legacy allowances in `tools/complexity-baseline.json` are solely
parameter count: `RouteEntry::__construct`, `Route::__construct`,
`RouteRegistry::route`, `RouteGroup::map`, and `MatchResult::__construct`.
Each has an existing public API or attribute/named-argument compatibility
rationale. They are not cognitive-complexity exceptions, and Parser-only
E-100 transport does not apply. No new accepted breach, threshold increase
or baseline change is claimed. The numerical mutation floor is met even
without crediting the anomalous error and syntax-error mutants. They and
surviving mutations remain independently visible, not classified as
harmless or equivalent without evidence. Full component admission and
normative dispositions are not inferred merely from the CI acceptance.

The path correction and unchanged migration source were reviewed within
the component's trust boundaries; no new P0 was identified in that scoped
review. This does not certify every downstream dispatcher or every original
algorithm. G3 review and G5 dispositions remain distinct from automated CI.

## Remaining admission controls

- Fresh exact-revision hosted CI and SBOM after the documentation follow-up.
- Complete branch coverage evidence at the normative floor, reported with
  its actual instrumentation and scope; PCOV evidence alone is insufficient.
- Exact performance proof on the historical PHP version, or independent
  archival verification of the reported predecessor result and source binding.
- Owner-approved risk-based remediation policy for this component and all
  required G6 providers, independent receipt bound to the exact candidate.
  The local named fail-closed group passed but is not a complete G6 result.
- Release version/date and signed tag only after applicable gates and
  maintainer dispositions are satisfied; no release or normative waiver is
  asserted by this record.
