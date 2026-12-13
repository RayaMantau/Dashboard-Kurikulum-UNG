# Phase 15G-R1 Composer security remediation

**R1 status: COMPLETE.**

Phase 15E and Phase 15G remain **PARTIAL** pending genuine Android Chrome and iOS Safari PDF acceptance. This report records the targeted Composer change and local verification on December 12, 2026 WITA.

## Audit and dependency changes

The December 11 baseline reported 20 production advisories and 22 across the full lock. The December 12 registry recheck returned the same counts. The full result includes the 20 production findings plus two additional findings in the development-only Laravel MCP client. Installed versions matched their lock entries before and after the update.

| Package | Before | After | Scope and rationale |
| --- | --- | --- | --- |
| `laravel/framework` | 13.44.1 | 13.46.0 | Direct production dependency. Routing, proxy headers, validation, redirects, Vite tag attributes and query handling apply across the application. |
| `guzzlehttp/guzzle` | 8.2.0 | 8.6.4 | Production transitive dependency via Laravel. Also required by Boost in development. Advisories concern client request and response handling, URI parsing and proxies. |
| `league/commonmark` | 2.10.3 | 2.10.9 | Production transitive dependency via Laravel. Advisories concern Markdown parser resource exhaustion and delimiter handling. |
| `nesbot/carbon` | 3.14.0 | 3.15.2 | Production transitive dependency via Laravel. Date parsing and formatting are relevant to Monev schedules and reporting. |
| `laravel/mcp` | 1.0.1 | 1.2.1 | Development transitive dependency via Laravel Boost. Advisories concern client redirect trust and OAuth discovery. |
| `guzzlehttp/promises` | 3.0.2 | 3.2.0 | Production transitive dependency required by Guzzle 8.6.4. |
| `guzzlehttp/psr7` | 3.1.0 | 3.6.1 | Production transitive dependency required by Guzzle 8.6.4. |
| `symfony/polyfill-time` | — | 1.42.0 | Production transitive dependency required by Carbon 3.15.2. |

`composer.json` and the npm manifests were preserved. Composer changed seven locked versions, added one required polyfill and refreshed generated lock metadata. Laravel remains on major 13 and Boost remains on its existing version. The production lock adds no required extension and the PHP requirement remains `^8.3`. The audited `composer.lock` SHA-256 is `3e761bd69b2819331e8b851f54671957f2ea6d9f52322c71217f6a0c0e047abc`.

| Check | Before | After |
| --- | ---: | ---: |
| Composer locked production advisory count | 20 | 0 |
| Composer locked full advisory count | 22 | 0 |
| npm advisory count | 0 in Phase 15G | 0 after the R1 build recheck |

Both post-update Composer audits returned exit code zero with empty advisory, abandoned, filter and cooldown results. PHP 8.3.25 passed the installed production and full platform checks. SQLite, MySQL and MariaDB are exercised by separate runtime tests. The cPanel operator must verify the effective production PHP SAPI, extensions, driver, Composer executable, asset publication and hosting limits under separate authorization.

## Executed Composer commands

The workspace-local Composer 2.11.4 PHAR matched the publisher's SHA-256. Advisory blocking remained enabled. Plugins and project scripts were disabled for the dependency update. Guarded package discovery ran against the synthetic QA workspace. [Composer downloads](https://getcomposer.org/download/)

```powershell
$composer = 'storage/logs/phase15g-r1/composer.phar'
php $composer --no-plugins validate --strict --no-interaction
php $composer --no-plugins check-platform-reqs --no-dev --no-interaction
php $composer --no-plugins check-platform-reqs --no-interaction
php $composer --no-plugins audit --locked --no-dev --format=json --no-interaction
php $composer --no-plugins audit --locked --format=json --no-interaction
php $composer --no-plugins update 'laravel/framework:13.46.0' 'guzzlehttp/guzzle:8.6.4' 'guzzlehttp/promises:3.2.0' 'guzzlehttp/psr7:3.6.1' 'league/commonmark:2.10.9' 'nesbot/carbon:3.15.2' 'laravel/mcp:1.2.1' 'symfony/polyfill-time:1.42.0' --dry-run --minimal-changes --no-scripts --no-interaction
php $composer --no-plugins update 'laravel/framework:13.46.0' 'guzzlehttp/guzzle:8.6.4' 'guzzlehttp/promises:3.2.0' 'guzzlehttp/psr7:3.6.1' 'league/commonmark:2.10.9' 'nesbot/carbon:3.15.2' 'laravel/mcp:1.2.1' 'symfony/polyfill-time:1.42.0' --minimal-changes --prefer-dist --no-scripts --no-interaction
```

## Advisory inventory

The affected ranges and severities below are from the revalidated Composer feed. The selected fixed version was audited after installation.

| Package | Advisory | Severity | Affected versions | Audited fixed version |
| --- | --- | --- | --- | --- |
| `guzzlehttp/guzzle` | [PKSA-3vmw-783p-b41f](https://github.com/guzzle/guzzle/security/advisories/GHSA-q8xj-qg45-4pvq) | low | `<7.17.4\|>=8.0.0,<8.6.4` | 8.6.4 |
| `guzzlehttp/guzzle` | [PKSA-qbjw-g7cw-56zd](https://github.com/guzzle/guzzle/security/advisories/GHSA-fhrc-5gm6-wm85) | low | `>=7.3.0,<7.17.1\|>=8.0.0,<8.6.1` | 8.6.4 |
| `guzzlehttp/guzzle` | [PKSA-kv5x-nfzp-zykx](https://github.com/guzzle/guzzle/security/advisories/GHSA-2g6w-c7gx-fxj8) | medium | `>=8.0.0,<8.5.5` | 8.6.4 |
| `guzzlehttp/guzzle` | [PKSA-3rbx-zm6m-g9fw](https://github.com/guzzle/guzzle/security/advisories/GHSA-q8h8-pjjq-cq2h) | medium | `<7.16.5\|>=8.0.0,<8.5.4` | 8.6.4 |
| `guzzlehttp/guzzle` | [PKSA-w3q2-571g-f8mk](https://github.com/guzzle/guzzle/security/advisories/GHSA-gqx6-m769-3x35) | low | `<7.16.3\|>=8.0.0,<8.5.2` | 8.6.4 |
| `laravel/framework` | [PKSA-t3j2-z489-s8s7](https://github.com/laravel/framework/security/advisories/GHSA-4829-mfp9-g3rr) | medium | `>=13.0.0,<13.46.0\|<12.77.0` | 13.46.0 |
| `laravel/framework` | [PKSA-3hwq-8887-7jyg](https://github.com/laravel/framework/security/advisories/GHSA-mgcq-m6gm-6rf9) | medium | `<12.76.0\|>=13.0.0,<13.46.0` | 13.46.0 |
| `laravel/framework` | [PKSA-5dj2-fd25-jhbd](https://github.com/laravel/framework/security/advisories/GHSA-95r9-r7qm-3h5q) | medium | `<12.76.0\|>=13.0.0,<13.46.0` | 13.46.0 |
| `laravel/framework` | [PKSA-wc5q-4dzj-9kcd](https://github.com/laravel/framework/security/advisories/GHSA-584h-q53v-xhgf) | medium | `<12.76.0\|>=13.0.0,<13.46.0` | 13.46.0 |
| `laravel/framework` | [PKSA-xdzw-wz88-g4fr](https://github.com/laravel/framework/security/advisories/GHSA-ghf7-h74p-xxrm) | medium | `<12.76.0\|>=13.0.0,<13.46.0` | 13.46.0 |
| `laravel/framework` | [PKSA-h3t8-9js4-fnmt](https://github.com/laravel/framework/security/advisories/GHSA-fm9p-5jp3-v552) | medium | `<12.76.0\|>=13.0.0,<13.46.0` | 13.46.0 |
| `laravel/framework` | [PKSA-d6ry-5qks-bts3](https://github.com/laravel/framework/security/advisories/GHSA-hr84-34m6-4g4j) | medium | `>13.19.0,<13.45.0` | 13.46.0 |
| `laravel/framework` | [PKSA-8xww-thk8-8pd2](https://github.com/laravel/framework/security/advisories/GHSA-c7rh-m4h3-jw44) | medium | `<12.75.0\|>=13.0.0,<13.45.0` | 13.46.0 |
| `laravel/framework` | [PKSA-72qz-99bg-gc1h](https://github.com/laravel/framework/security/advisories/GHSA-jrc9-gpx2-4p3r) | medium | `<12.75.0\|>=13.0.0,<13.45.0` | 13.46.0 |
| `laravel/framework` | [PKSA-9k58-88tz-n56v](https://github.com/laravel/framework/security/advisories/GHSA-w89r-9vfr-qfrm) | medium | `<12.75.0\|>=13.0.0,<13.45.0` | 13.46.0 |
| `laravel/mcp` | [PKSA-dy2g-9q4m-kp74](https://github.com/laravel/mcp/security/advisories/GHSA-xm6v-m5jf-fqcc) | medium | `<1.2.1` | 1.2.1 |
| `laravel/mcp` | [PKSA-88pq-9bwm-q4nh](https://github.com/laravel/mcp/security/advisories/GHSA-m25c-38v7-94p8) | medium | `>=1.0.0-beta.1,<1.1.0\|>=0.8.0,<0.9.7` | 1.2.1 |
| `league/commonmark` | [PKSA-2bmm-q557-5vc9](https://github.com/thephpleague/commonmark/security/advisories/GHSA-jj45-w5cj-2hc8) | medium | `<=2.10.8` | 2.10.9 |
| `league/commonmark` | [PKSA-m1cp-gj4q-vmzp](https://github.com/thephpleague/commonmark/security/advisories/GHSA-h4px-59g8-q37c) | low | `>=2.6.0,<2.10.8` | 2.10.9 |
| `league/commonmark` | [PKSA-r8hh-2rbv-9n38](https://github.com/thephpleague/commonmark/security/advisories/GHSA-8q9g-2c37-97xp) | medium | `>=2.0.0,<2.10.8` | 2.10.9 |
| `nesbot/carbon` | [PKSA-f7y1-63y2-26n7](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-2v85-79j8-g549) | medium | `>=2.0.0,<=3.15.1` | 3.15.2 |
| `nesbot/carbon` | [PKSA-4m8w-st5d-6d84](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-5m4p-gmwq-gpww) | medium | `>=1.25.0,<=3.15.1` | 3.15.2 |

## Local validation

- The focused suite passed 410 tests and 5,124 assertions, covering existing isolation checks, authentication, authorization, documents, PDF delivery, governance, curriculum workflows, Semester and Monev.
- Full PHPUnit passed 942 tests and 11,594 assertions with zero failures, errors, warnings, skips or incomplete tests. This matches the pre-update baseline.
- Guarded HTTP passed scoped delivery for all four roles, public and historical PDFs and RPS, private caching, same-origin framing, HEAD and Range behavior, logout, stale cookies and expired sessions. Historical governance requests also passed CSRF checks, access restrictions and year correction.
- Guarded Chrome passed at desktop widths of 360, 1024 and 1440 pixels, including in-page curriculum and RPS rendering, four-role logout, Semester navigation, historical classification, withdrawal and year correction. The screenshots include a rendered 10 MiB synthetic RPS.
- Disposable SQLite passed exact old-release boot, matched restore, direct upgrade, injected migration failure recovery and no-op replay. The candidate retained 28 migrations and 30 application tables.
- MySQL 8.0.30 and MariaDB 10.11.19 with both Laravel drivers passed 18 observed lock-wait scenarios for governance, RPS and academic workflow. Each configuration also passed a fresh post-commit public selection check, injected partial DDL and migration replay checks.
- Each SQL configuration also passed the 28 legacy contention scenarios with two simultaneous waiters per scenario. This covered report submission, verification, revocation and publication, cycle rollover, reminder dispatch, reconciliation and academic mutations.
- The combined SQL rehearsal passed on MySQL 8.0.30 using `mysql` and MariaDB 10.11.19 using both `mariadb` and `mysql`. The matched backup paired the database dump, private files, source and assets from `v1.3.0-workflow` (`95445d5b0986de9e22e6b4b038606d321fc5432d`). Each restore passed old-release smoke checks. The candidate preserved existing row and file fingerprints, matched its schema on an independent restore after injected failure and passed no-op replay. Each SQL candidate had 28 executed migrations and 30 application tables. The SQLite and SQL candidate, failure and repeat copies all matched the audited Composer lock byte for byte.
- Vite 8.3.8 built successfully with the existing optional Fontaine message. Pint and the Git whitespace check passed.

## Development integrity

Read-only checks before and after runtime matched the owner's December 11 post-upgrade baseline. Normal SQLite has 27 executed migrations, 29 application tables and one SQLite internal table. `PRAGMA integrity_check` returned `ok`, and the foreign-key check returned zero violations. The checks matched the schema, every existing table's row count and fingerprint, and every protected file's path, size and SHA-256. The full inventory is in `storage/logs/development-baseline-2026-12-11.json`. The R1 verification summaries are `integrity-before.json` and `integrity-after.json` under `storage/logs/phase15g-r1`.

| Fingerprint | Count | SHA-256 |
| --- | ---: | --- |
| Physical `database/database.sqlite` | 409,600 bytes | `84a71a8b8ed0774a605a2131d225abdf5b46fba437fba8e333491b596e2df937` |
| SQLite schema | 29 application tables and 1 internal table | `0fdd7be7fc00b234865b96b40fd326cd2e319a92623c285a3dc370881dd61cc6` |
| `migrations` table | 27 rows | `f7ac77430c0971ea6ea28d775a6620e1297df4ed4591d91c050666ad58e925e0` |
| Private documents | 35 PDFs | `d0b859c5c6de6ce2dc096fbd8565ba8326f194d1b0a5871bdc6c9481cf9632ae` |
| Other private storage | 6 files | `ebe4047e81b4e5ad47b4981907312e698545af56a9a84f76a2e89b4e47819363` |
| Quarantine | 2 PDFs | `821ce48a54a2267e0180323e1b8fbdc6b83fa36af2422dca6e48062475558b0c` |

Automated tests, guarded HTTP, desktop Chrome and console checks used disposable databases and synthetic private storage. A remaining disposable MySQL listener was identified by its loopback port and QA data directory, then shut down gracefully. All R1 QA listeners were closed at final verification.

The working tree retains the earlier uncommitted Phase 15G work. R1 evidence is under `storage/logs/phase15g-r1`. Advisory results apply to the audited lock and registry snapshot. Recheck at release time. Phase 15G-R2 should gather genuine target-device PDF evidence using guarded synthetic fixtures, including in-page rendering, scrolling and open/download fallbacks. Phase 14H and production verification remain separately authorized.
