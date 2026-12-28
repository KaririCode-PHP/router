# Exception 3 compatibility evidence

Historical record. From 6.1.0 on, the package requires `kariricode/exception` ^3.0 only.

Scope: dependency compatibility only, based on
`4832767dd7ee92fd9d3ef97f377604240ac48c72`.
The production source, benchmark workload, instruction baseline and
tolerance remain unchanged. The conformance assertion reflects the new
declared dependency range.

DevKit 1.14.2, PHAR SHA-256
`e327eee05cedd853e5a043468ea4ba194b322067cb03e8df3648e28e92eba637`.
PHP 8.4.29 for tests; PHP 8.4.28 and Valgrind 3.24.0 for formal performance.

| Check | Locked Contract 2.16.0 / Exception 2.1.9 | Released Contract 2.17.3 / Exception 3.0.0 |
|---|---:|---:|
| PHPUnit, no skips | 361 tests / 2,810 assertions | 361 tests / 2,810 assertions |
| PHPStan (max) | Pass | Pass |
| Psalm (level 1) | Pass | Pass |
| Runtime dependency audit | No advisories | No advisories |
| OPcache instruction lane | 23,432,966 (-4.94%) | 23,427,166 (-4.96%) |
| JIT instruction lane | 18,776,320 (-5.51%) | 18,782,120 (-5.48%) |

Original baselines: 24,650,440 OPcache and 19,870,396 JIT. Both lanes
pass in both resolutions (1% tolerance, zero garbage collections).
The newer resolution also passes all 84 existing fail-closed tests with
286 assertions. Its released source revisions are
`164b0efea7bbc49ad2a3996403176c5dca50af55` (Contract) and
`23537b11467fea7427a03f821bc7e99fbe394862` (Exception).
The committed lock keeps the original packages to exercise the older
resolution. CI and full candidate admission remain separate controls.
