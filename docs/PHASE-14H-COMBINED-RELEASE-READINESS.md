# Phase 14H.1 — Combined release readiness

13 December 2026 · SIMKUR UNG · Local preparation COMPLETE · **Production NO-GO**

## Candidate freeze

`phase14h-combined-release-readiness` at `e9bf908abc51857a13724ad1cf82af9052b3a103` started clean including untracked status. This handoff changes documentation only, outside that SHA. Proposed `v1.4.0-monev-rps` has no local tag. Historical base `v1.3.0-workflow` resolves locally to `95445d5b0986de9e22e6b4b038606d321fc5432d`. No live observation, release approval or production action is implied.

[R3](PHASE-15G-R3-FINAL-CANDIDATE-VALIDATION.md) tested work on `0a08283f4ec5d851084e5f598354ad04633f6773`, now the parent. The 41 paths in the final private R3 inventory match the parent-to-HEAD delta exactly. That inventory records paths and lock hashes, not a hash of every test. Compared 278 tracked paths across app, bootstrap, config, migrations, public, resources, routes, artisan, Vite config, package manifests and npm lock against each of four R1 candidate copies. All matched byte for byte except the absent bootstrap/cache/.gitignore placeholder. R3 documents the sole later Composer change, development Pint 1.32.1 to 1.32.2. Both final hashes match.

```text
2da7897f32a095e4de8c69a47b34e89dc92bde33ec2dd8970b3c3992ff1b71ab  composer.lock
391de52f233f344974f10b633ccb8ba07e9a9f8d5dff0a196cb3f6f7bd5c3f56  package-lock.json
```

For a later docs commit compare `git diff --name-status e9bf908abc51857a13724ad1cf82af9052b3a103 HEAD` and review every path plus `git status --porcelain=v1`. Pin any new tag target separately. Runtime, dependency, test harness, policy or fixture drift requires affected regression/security and rule review. Repeat upgrade, restore and contention for DB, transaction or migration changes. Rebuild, checksum and repeat relevant device, viewer and staging tests for frontend or delivery changes. Reconsider device deferral on candidate change. Hosting differences require independent verification.

## Proposed release notes for v1.4.0-monev-rps

- Per-Prodi version numbers allow repeated academic years. A single Kurikulum workspace selects the relevant version. Update drafts clone academic structure, assignment snapshots and eligible files while preserving history. Ordinary changes require a reason and keep Monev timing. Tahun Berlaku is mandatory independently of Tahun Perbaikan. Semester navigation follows the selected version.
- Ratification anchors Minor and Reconstruction at two and four years. Admin Prodi can submit reports early or late. Preserve every attempt, verification and completion. LPMPP may revoke unused acceptance with a reason, requiring a new attempt. Verified no-change Minor can complete alone. Changed Minor needs new SK and publication. Linked publication needs verification, and Reconstruction publication also needs completed Minor. Reconstruction starts the next cycle. Deduplicate reminders per obligation, event and recipient. Hold ambiguous historical mappings for LPMPP reconciliation.
- Beranda adds Faculty and Study Program filters and a six-column curriculum table. Mata Kuliah and Repositori Dokumen expose eligible records. Public and scoped internal repositories respect classification, publication and history. SK stays locked publicly and Monev files stay private. Optional version-specific RPS clones independently by assignment. Removed and replaced committed draft bytes stay private.
- Native PDF viewer, Buka PDF and Unduh PDF share access checks. Logout returns to Beranda and protected pages revalidate access. LPMPP can withdraw public access urgently, resolve eligible ambiguous historical classifications or return eligible Approved legacy records for year correction with reasons and audit. Retain prior decisions and restrictions. Missing files show unavailable until exact recovery or reviewed replacement.

All [BR-14-01 through 19](PHASE-14-BUSINESS-RULES.md) and [BR-15-01 through 20](PHASE-15-BUSINESS-RULES.md) remain normative, including the restrictions and exceptions in those registers. No policy or dependency changes.

## Evidence boundary

Fresh local checks on PHP 8.3.25, root PHP `^8.3`, Laravel 13.46.0, Pint 1.32.2. Strict validation and both locked platform checks passed. Registry queries returned zero advisories for each audit. Repeat immediately before release. Hold new findings for severity, affected path, exposure, fix and approval before any dependency changes.

```bash
composer show --direct
composer validate --strict
composer check-platform-reqs --lock --no-dev
composer check-platform-reqs --lock
composer audit --locked --no-dev
composer audit --locked
npm audit
```

Historical only, confirmed from saved summaries and reports. R3 serial PHPUnit 942 tests / 11,594 assertions with no failures, errors, warnings, skips or incomplete tests. Focused security 205 / 2,897. Both preceded the formatter-only patch. Post-patch subset 26 / 109 and Pint passed. [14G](PHASE-14G-UPGRADE-REHEARSAL.md), [combined rehearsal](PHASE-15G-UPGRADE-REHEARSAL.md) and [R1](PHASE-15G-R1-SECURITY-REMEDIATION.md) cover synthetic old boot, matched restore, direct upgrade, old-column and file preservation, backfill fault, fresh restore, retry and no-op on SQLite, MySQL 8.0.30 and MariaDB 10.11.19 (mysql and mariadb drivers). SQL engines also exercised partial DDL and real contention (18 waits plus post-commit read and 28 legacy scenarios with two waiters per configuration). This supports reuse, never proof of live data compatibility.

Development before/after checks use R3's immutable SQLite read and query-only comparison without writing reports. Physical SHA-256 `f751c17931c7332b5a85a1552af3c9ea00b5d9290cc0536fad1b0d27937ef51c`, schema `22d3b0f552cd0efa57437589d5ad7c72523c23d3aba4dc20332cee3841854a45`, all table fingerprints, 28 migration sources and ledger, 30 application tables plus sqlite_sequence, integrity OK and zero FK violations. All paths, sizes and bytes match the [R3 fingerprint register](PHASE-15G-R3-FINAL-CANDIDATE-VALIDATION.md#new-development-baseline) for 35 document PDFs, six other private files and two quarantine PDFs.

## Local runbook checks

The four saved Composer locks differ from the final 78 production and 38 development packages only in development Pint. The Android site comparison matched the same runtime selection except for omitted artisan, bootstrap/cache/.gitignore, public/.htaccess, public/index.php and public/robots.txt. The device evidence covers the isolated site only.

Checked Bash block syntax, PHP inspection snippet syntax, the cron filter on synthetic lines, the 28 ledger names and all 21 listed SHA-256 values. Checked legacy and candidate query columns on the respective saved immutable SQLite rehearsal databases with dialect adaptations for regular expressions and concatenation. MariaDB metadata, dump, import, permissions and web behavior require host validation. No production shell, production SQL or deployment sequence was executed.

## Ledger in order

Compare names as well as counts. First 18 unchanged from the tag (19 base tables including migrations). The last ten are conditional on confirming that exact base.

```text
0001_01_01_000000_create_users_table
0001_01_01_000001_create_cache_table
0001_01_01_000002_create_jobs_table
2026_09_26_230332_create_faculties_table
2026_09_26_230346_create_study_programs_table
2026_09_26_230359_add_role_scope_to_users_table
2026_09_26_230416_create_curricula_table
2026_09_26_230428_create_semesters_table
2026_09_26_230443_create_courses_table
2026_09_26_230501_create_curriculum_courses_table
2026_09_26_230510_create_documents_table
2026_09_26_230524_create_curriculum_reviews_table
2026_09_26_230537_create_notifications_table
2026_09_26_230546_create_audit_logs_table
2026_09_28_225725_add_course_snapshot_fields_to_curriculum_courses_table
2026_09_28_225726_require_course_snapshot_fields_on_curriculum_courses_table
2026_11_11_060201_add_monitoring_fields_to_curricula_table
2026_11_17_134305_add_document_type_to_documents_table
2026_12_07_102229_add_curriculum_version_identity
2026_12_07_195901_add_curriculum_update_metadata
2026_12_07_203855_create_monev_cycles_and_obligations
2026_12_07_210801_create_monev_reports
2026_12_08_061429_create_monev_reminder_deliveries_table
2026_12_08_074941_create_monev_verification_revocations_table
2026_12_08_074942_create_monev_reminder_reconciliations_table
2026_12_09_140034_add_visibility_to_documents_table
2026_12_10_045339_create_rps_documents_table
2026_12_11_075408_add_historical_document_restrictions
```

| Entry | Effect |
| --- | --- |
| 19 | Number by ascending ID per Prodi, nullable source, unique version and generated unfinished slot. Flag additional pending versions as legacy. |
| 20 | Nullable update type and reason, document copy flag. |
| 21 | Cycles, obligations and curriculum link. Backfill only an unambiguous SK-backed anchor. |
| 22 | Report attempts, files, verifications and completions with evidence constraints. |
| 23 | Unique reminder deliveries linked to notifications. |
| 24 | Verification revocations retaining original decisions. |
| 25 | Historical reminder reconciliations. |
| 26 | Nullable visibility and path index. Internal SK and narrowly eligible legacy_public backfill. |
| 27 | RPS registry unique per assignment and path. |
| 28 | Nullable content hash, source and root on both registries plus withdrawal ledger. No invented lineage or file writes. |

## Frozen public inventory

Vite 8.3.8 build from R3. Both manifests resolve nine assets including six fonts. All 19 files compared to R3 staging. No `public/hot`, Vite client or localhost dependency. Empty JS entry (comment-only source) and empty tracked favicon match staging. Preserve a hosting-owned favicon if separately identified and approve that exception before staging. Copy this exact block as `assets.sha256` outside the web root. Paths start inside public.

```text
e8b5b9e6c40519523ff572c6ce0b95edde41fd10d5e82d8440ae27b399566bb1  brand.css
e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855  favicon.ico
6a39da180d486581660ddd28503f342eb14fed13b6de3ad485679bea3f619b62  internal.css
8af067e2e56607c39f6e56329f2bd83e52acdd261737477ca8be40a1f36fd84a  internal.js
bcb3f8e79bbad8435c93cb7fb6bcb1d0e5ade7d77554a41c31df762c20e305c3  public.css
7d8af8bc2de8fb16f6cfa965b7f46fb35f3891f64f203cc4ba7e1c4f14eee73c  public.js
e5c4b84484ee4216e9373be99380320c25dd94805f99f0a805846f087636553f  robots.txt
66edf17c93351fe01158be7414a441a762f106417c74351881876b405b8b10ca  build/fonts-manifest.json
2a146d11a38715d332fae5a4bea1f759f2a0c042896ed429cd745b37bb1a9f6e  build/manifest.json
e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855  build/assets/app-BvRk9kiK.js
28671a61e856ebb120292aba8f69766de1062779fd32180e9dbcd1ca6b965a0b  build/assets/app-lrOgyKD_.css
3846a9bb60bfad92960eadcccaf0b4e129d74b11d48791506c8d1a827a385cc8  build/assets/fonts-C9MNnjVw.css
797bd3eaa70edbd4757650ab44dad75fbfbfdf18bacedb4b71022c04621d30ad  build/assets/instrument-sans-400-normal-D1W7dsQl.woff
9a91efaa3599a6ef01b2f49e9ec670e3a2f39baeef09c73198f1052cf3bb0850  build/assets/instrument-sans-400-normal-DRC__1Mx.woff2
9d3547da16d950d12a677c772a3ff9b69846e60e7dcd1b5efd540993f7286532  build/assets/instrument-sans-500-normal-Dk9ku72i.woff2
bd6a8dc8b0dc0cced0c32d3eda93f0e0e82c58ddefea8b53b3307b0c48da3089  build/assets/instrument-sans-500-normal-Z6ESRlEs.woff
efb770916eda95a0e31d80cccde9651d4e8617010b21220e9f227c4820d675da  build/assets/instrument-sans-600-normal-B7fBEWYG.woff2
9b4ce1f2b26be7cb087fd87d6f99a202136292ec820af75bd38ab9e53895cf28  build/assets/instrument-sans-600-normal-B9e8oLYv.woff
69d6ffa730fc3ea5833bc7690c070516023d901ffd5c88e98552fd8837b60a61  images/ung-logo.png
```

## Decision record

| Gate | Status and required evidence |
| --- | --- |
| Candidate, tree, locks, audits, build | Local verified. Recheck approved SHA, clean or reviewed delta, fresh audits and authenticated artifact at release. |
| Regression, rules, upgrade, recovery, concurrency | Historical accepted for matching implementation only. |
| Mobile | [Owner-reported physical Android Chrome 14/14](PHASE-15G-R2-MOBILE-ACCEPTANCE.md), no screenshots. Desktop Chrome and Firefox rendered PDFs. Genuine iOS Safari **NOT TESTED — DEVICE UNAVAILABLE**, owner-approved non-blocking deferral for this candidate. Native rendering varies. Keep Open PDF and Download PDF. No PDF.js. |
| Host and legacy data | Pending [14H.2 inspection](PRODUCTION-PREFLIGHT-RUNBOOK.md). Require CLI/web parity for requirements, effective upload chain, quota, permissions, scheduler inventory, exception owners and LPMPP disposition. Live logout unverified. |
| Approval | Blocked pending separate inspection permission, owner-approved source/tag, maintenance window, named operator, recovery lead, smoke accounts, downtime budget and explicit Phase 16 authorization including migrations. |
| Final snapshot | Pending writer freeze, matched checksums, off-host protection and [isolated restore proof](PRODUCTION-RECOVERY-RUNBOOK.md). Stop before source update on failure. |
| Cutover | Pending [deployment gates](PRODUCTION-DEPLOYMENT-RUNBOOK.md), schema/data comparison, both asset roots, hosting fingerprints, caches, permissions and recovery decision. |
| Reopen and close | Require restricted smoke before general traffic, one restored scheduler, role/logout checks, follow-up natural run evidence and owner sign-off. |

PDF validation does not scan for malware. Already downloaded copies cannot be revoked remotely. Ambiguous history requires institutional decisions. Record operator, WITA timestamp, evidence reference, exception owner and decision per gate. Missing mandatory evidence keeps that transition closed.
