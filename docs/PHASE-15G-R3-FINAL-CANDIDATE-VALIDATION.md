# Phase 15G-R3 final candidate validation

**Status: COMPLETE WITH DOCUMENTED LIMITATION.** Phase 15E, Phase 15G-R2 and Phase 15G are also **COMPLETE WITH DOCUMENTED LIMITATION** for local candidate validation. The candidate is ready for a separately authorized Phase 14H handoff. The proposed future release name is `v1.4.0-monev-rps`.

## R2 and candidate identity

Independent Windows inspection found no `SIMKUR-Mobile-QA-R2-8095` firewall rule and no listener on TCP 8095. Domain, Private and Public firewall profiles were enabled. The owner reported 14/14 passes on Samsung Galaxy A56, Android 16, Chrome 159.0.8154.58. Screenshots and browser logs were not supplied. Desktop Chrome and Firefox retain their prior rendering evidence. Genuine iOS Safari remains **NOT TESTED — DEVICE UNAVAILABLE** under the owner-approved deferral. The native viewer and Open PDF and Download PDF actions remain in use. [R2 acceptance record](PHASE-15G-R2-MOBILE-ACCEPTANCE.md)

Branch `phase15g-integration-security-regression` is at `0a08283f4ec5d851084e5f598354ad04633f6773`, the Phase 15F commit. At the start of R3 the candidate had 28 tracked modifications, 12 untracked candidate files and no staged changes. The inventory and hashes are in `storage/logs/phase15g-r3/candidate-inventory.json`. The changes cover public and internal document governance, PDF and RPS access and retention, Approved year correction, the additive historical document migration, views and routes, focused regression tests, amended documentation and two dependency lockfiles. The changed-path and limited credential-pattern inspection found no environment files, credentials, SQLite files, PDFs, screenshots, QA backups, logs, dependency directories, or runtime artifacts among the candidate changes.

| Lockfile | SHA-256 at R3 entry |
| --- | --- |
| Composer | `3e761bd69b2819331e8b851f54671957f2ea6d9f52322c71217f6a0c0e047abc` |
| npm | `391de52f233f344974f10b633ccb8ba07e9a9f8d5dff0a196cb3f6f7bd5c3f56` |

The owner authorized a Pint-only update. The final Composer lock SHA-256 is `2da7897f32a095e4de8c69a47b34e89dc92bde33ec2dd8970b3c3992ff1b71ab`. All other lock entries and `composer.json` match the entry candidate. The installed versions match the final lock. The npm lock is unchanged.

## New development baseline

The owner reported backing up the database, `storage/app` and `.env`, verifying matching SQLite backup bytes and local SQLite configuration, applying the historical document restrictions migration and clearing application caches. No earlier R3 runtime check preceded this owner upgrade. The new private baseline manifest records the full schema, migration ledger, SHA-256 for each migration source, every table fingerprint and the path, size and SHA-256 for every protected file. It is stored in `storage/logs/phase15g-r3/development-baseline.json`.

| Check | Read-only result before R3 |
| --- | --- |
| Physical SQLite SHA-256 | `f751c17931c7332b5a85a1552af3c9ea00b5d9290cc0536fad1b0d27937ef51c` |
| Schema SHA-256 | `22d3b0f552cd0efa57437589d5ad7c72523c23d3aba4dc20332cee3841854a45` |
| Inventory | 28 executed migrations, zero pending or missing migration sources, 30 application tables, one SQLite internal table |
| SQLite consistency | `integrity_check` returned `ok`; zero foreign-key violations |
| Private document inventory | 35 files, SHA-256 `d0b859c5c6de6ce2dc096fbd8565ba8326f194d1b0a5871bdc6c9481cf9632ae` |
| Other private inventory | 6 files, SHA-256 `ebe4047e81b4e5ad47b4981907312e698545af56a9a84f76a2e89b4e47819363` |
| Quarantine inventory | 2 files, SHA-256 `821ce48a54a2267e0180323e1b8fbdc6b83fa36af2422dca6e48062475558b0c` |

The fingerprint of existing academic rows and the pre-migration document columns matched the previous baseline. The new withdrawal ledger was empty. The previous 54 audit rows matched byte for byte under the row fingerprint, with one login and one logout appended. The login timestamp matched the corresponding account's recorded last login. The `users` fingerprint changed with its count still at 17. The `sessions` count rose from one to two. All private file paths, sizes and hashes matched the earlier baseline. The new manifest includes both the owner upgrade and development activity already present at capture.

After all R3 checks, immutable read-only verification matched the new manifest for the physical SQLite file, full schema, every table and every protected file. The migration inventory remained 28 and the application table count remained 30, plus the SQLite internal table. All QA listeners were closed. The final summary is `storage/logs/phase15g-r3/integrity-after.json`.

## Regression and security

The serial full PHPUnit run passed **942 tests and 11,594 assertions**, matching R1, with zero failures, errors, warnings, skips or incomplete tests. The initial run recorded the same totals with a Windows paging message on stderr. The clean serial run produced no stderr output. The focused security suite passed **205 tests and 2,897 assertions**. Tests used the established testing environment and SQLite in-memory guard.

The business-rule review covered all 39 approved entries. Phase 14 coverage includes cycle dates, publication and verification dependencies, Minor and Reconstruction completion, report retention and limits, role scope, revocation, restricted historical cases and reminder reconciliation. Phase 15 coverage includes RPS assignment ownership and optionality, repository and SK rules, version cloning, navigation and year validation, viewer delivery and limits, withdrawal, historical classification, draft RPS retention, legacy year correction and missing-file handling. The native viewer remains appropriate under BR-15-18 given the tested evidence. [Phase 14 rules](PHASE-14-BUSINESS-RULES.md) · [Phase 15 rules](PHASE-15-BUSINESS-RULES.md)

The initial full Composer audit reported one medium advisory, `PKSA-dsy9-9bhh-pkx6`, covering development-only Laravel Pint `1.32.1`. The owner approved the update to the first fixed release, `1.32.2`. The solver and installed package verification found one development package update with no additions or removals. The update used `php <verified-composer-phar> --no-plugins update laravel/pint:1.32.2 --minimal-changes --prefer-dist --no-scripts --no-interaction`. [Laravel Pint advisory](https://github.com/laravel/pint/security/advisories/GHSA-x3fj-vxgr-g763)

The final strict Composer validation and both platform checks passed on PHP 8.3.25 with Laravel 13.46.0. The final locked production and full Composer audits and npm audit each returned zero advisories. On the patched install, Pint 1.32.2 passed and the affected release and isolation regression passed **26 tests and 109 assertions**. The full and focused application regression ran before the formatter-only update. All application dependencies and source files remained identical through the update.

## Reused upgrade and contention evidence

The exact previous release remains `v1.3.0-workflow` at `95445d5b0986de9e22e6b4b038606d321fc5432d`. R3 compared the candidate with R1's four rehearsal snapshots. Application code, config, migrations, routes, views, assets under source control and the entry lockfiles matched. The only snapshot omissions were two `.gitignore` placeholders. The only final lock difference is the development Pint formatter, which is outside the runtime and migration paths. Relevant Android snapshot source also matched. Its standalone QA document root omitted hosting entry points.

R1's matched backup, restored old-release boot, direct upgrade, historical data and private file preservation, injected failure, recovery, repeat and no-op migration evidence therefore still applies on SQLite, MySQL 8.0.30 and MariaDB 10.11.19 through both Laravel drivers. Partial DDL recovery and actual InnoDB contention are also R1 evidence. Each SQL configuration observed 18 lock-wait scenarios plus a post-commit read check and 28 legacy scenarios with two waiters each. R3 verified the supporting reports and did not rerun that engine matrix. [R1 validation](PHASE-15G-R1-SECURITY-REMEDIATION.md) · [Upgrade rehearsal](PHASE-15G-UPGRADE-REHEARSAL.md)

## Build, browser and scheduler

Vite 8.3.8 built successfully with its existing optional Fontaine message. The production build had no hot file or localhost Vite dependency. An isolated `public_html` staging rehearsal validated both manifests and nine hashed assets, rejected deliberate file omission, then promoted the complete build and checked the required static files. Synthetic customized `index.php`, `.htaccess`, `.user.ini` and PHP handler hashes were preserved. Laravel Pint and Git whitespace checks passed.

Guarded HTTP passed the three-menu Beranda, its six-column Faculty and Study Program result, Mata Kuliah, Repositori Dokumen and locked SK metadata. It also passed current and historical curriculum and RPS streaming, exact 10 MiB delivery, content authorization and HEAD and Range behavior, cross-scope restrictions, CSRF, private no-store, stale and expired sessions, historical classification, withdrawals and Approved-year correction.

Fresh guarded desktop Chrome passed at 360, 1024 and 1440 pixels. It rendered the current curriculum PDF, 10 MiB RPS and historical RPS. It also passed logout and protected-page denial for all four roles, Semester navigation, mandatory Tahun Berlaku, historical classification, withdrawal and return to Revision. Screenshots contain synthetic data and stay in the ignored evidence directory.

Guarded console inspection registered `curriculum:send-monev-reminders` at `0 8 * * *`. Source inspection confirmed `Asia/Makassar` and overlap prevention. The isolated test suites cover persisted cycle dates, recipient scope and deduplication. Actual production scheduled-run evidence remains for Phase 14H.

## Phase 14H handoff

Under separate authorization, verify actual production source and database identity, effective cPanel web PHP and extensions, production Composer and MariaDB, proxy and upload limits, upload temporary storage, available quota and backup capacity. Inventory historical classifications, missing files and restricted academic cases. Stage release-owned assets with hosting entry points intact. Verify a matched production backup and recovery, the logout symptom, role smoke tests and an actual scheduled run. Retain the genuine iPhone Safari test as a future compatibility task. [Deployment guide](DEPLOYMENT.md) · [Release checklist](RELEASE-CHECKLIST.md)
