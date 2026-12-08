# Phase 14G — Upgrade and recovery rehearsal

Local rehearsal date **8 December 2026**. The exact source release was `v1.3.0-workflow` at `95445d5b0986de9e22e6b4b038606d321fc5432d`. The rehearsal extracted the release tree from Git into disposable applications, ran its own migrations, and built its public assets. The candidate used a copy of the Phase 14G working code. Both releases had the same Composer and npm lockfiles. The rehearsal used synthetic credentials and generated PDFs.

## Fixtures and preservation

The primary cohort contained four users across all internal roles, one Faculty, one Prodi, one Published and one Revision version, 16 semesters, four master courses, two course assignments, four document records, a review, an audit record, and two historical notifications with distinct read states. The additional Prodi covered empty, first draft, published with archives, archived-only, conflicting unfinished, missing SK, and ambiguous anchor cases. Course names changed after assignment to exercise historical snapshots. The exact legacy reminder included its old version, type and deadline. The ambiguous one carried Prodi scope with insufficient historic schedule evidence.

The completed fixture contained eight Prodi, 11 curricula, 12 private PDFs and 19 application tables. The old schema and restored schema matched logically. After upgrade, the projections of all 18 non-migration tables onto their original columns matched, including original IDs, statuses, years, timestamps, academic relationships, historical snapshots, review and audit evidence, document paths, notification payloads and read states. The primary Prodi retained exactly one Published version and the same Revision, with version numbers 1 and 2. That Prodi acquired one cycle and two obligations. Ambiguous and missing anchors stayed unresolved. Reporting, completion and reminder delivery tables started empty. The 12 private files matched by path, size and SHA-256.

## Migration inventory

The tag has 18 applied migrations and 19 application tables. The candidate has 25 applied migrations and 28 application tables. SQLite's internal `sqlite_sequence` is outside those counts. The schema and full DDL and constraints are retained with the rehearsal evidence.

| Order | Migration | Upgrade behavior and constraints |
| --- | --- | --- |
| 19 | `2026_12_07_102229_add_curriculum_version_identity.php` | Adds version number, nullable source FK, legacy unfinished flag and generated reservation. Per-Prodi version and unfinished slot are unique. Numbers follow existing ID order. Legacy conflicts preserve their workflow state. |
| 20 | `2026_12_07_195901_add_curriculum_update_metadata.php` | Adds nullable update type and reason and a default-false document copy marker. Legacy classification remains unset. |
| 21 | `2026_12_07_203855_create_monev_cycles_and_obligations.php` | Adds the cycle, obligation and linked curriculum FK, indexed for lookup. Composite Prodi/anchor FK, one active cycle per Prodi, unique opening version and unique obligation type per cycle. Backfill uses exact SK and publication evidence, with dates computed per Prodi. |
| 22 | `2026_12_07_210801_create_monev_reports.php` | Adds attempts, files, decisions and completions. Unique attempt number per obligation, file position per attempt and file path, one decision per attempt, and unique consumed decision and curriculum. Completion FK pairs the obligation and report attempt. FKs protect attempts, files, actor identities and completion references. |
| 23 | `2026_12_08_061429_create_monev_reminder_deliveries_table.php` | Adds composite obligation/event/recipient PK and unique source notification reference. Restrictive FKs bind obligation, recipient and notification. |
| 24 | `2026_12_08_074941_create_monev_verification_revocations_table.php` | Adds one revocation per decision via shared PK/FK. Records actor FK, reason and time. |
| 25 | `2026_12_08_074942_create_monev_reminder_reconciliations_table.php` | Adds composite obligation/notification PK, restrictive FKs to both and to the operator, plus decision, reason and time. |

## Matched backup and restore

The isolated old release stopped writing before the backup. Each backup paired a release archive and identity, logical SQL dump, private and public asset archives, synthetic environment configuration, schema, migration inventory, file inventory and SHA-256 manifest. A fresh app and database were restored from the set. HTTP reads of home, public monitoring and public PDF passed. Anonymous SK returned 404. An authorized Admin Prodi read the four original Published and Revision PDFs with matching bytes. The restored application booted with the old schema. The candidate also booted after upgrade and after retry.

The SQLite backup manifest verified these entries.

| Backup entry | SHA-256 |
| --- | --- |
| Release archive | `54b72b97ad690d222cf2e423380c11c7d9df2ebfdbdefa2b066eb67467dca211` |
| Logical SQL dump | `c1c761ef90db9c2d0269c0dbe8f649f12383c095a203cef7a6b140b2f7b76759` |
| Private storage archive | `a82fd1b57aa88d991043cf0220c003a2366fd5d842b476b85d7ade1a9ef632d3` |
| Public assets archive | `b95fdf6cce57b7108676405ffa82df7cb7e768931bf03132a888130b6b73a444` |

## Upgrade results

| Environment | Exact-tag upgrade and recovery |
| --- | --- |
| SQLite | Passed matched checksums, logical restore, old boot, upgrade, history, induced backfill failure, and successful repeat upgrade. |
| MariaDB 10.11.19, Laravel MariaDB driver | Passed the same exact-tag backup, restore, upgrade, failure and repeat checks. |
| MariaDB 10.11.19, Laravel MySQL driver | Passed the same exact-tag backup, restore, upgrade, failure and repeat checks. |
| MySQL 8.0.30 | Passed exact-tag backup and restore, old boot, upgrade, induced backfill failure and repeat upgrade. MySQL's dump rendered the default column character set explicitly. Full column metadata and normalized DDL matched after restoration. |

The backup restore comparison used logical fingerprints. Physical SQLite layouts and server data directory files can differ after successful restoration. Server runs used disposable loopback databases and UTC+07:00 SQL sessions with Asia/Makassar application dates.

## Failure and recovery evidence

| Failure | Observed state and recovery |
| --- | --- |
| Reconstruction obligation write inside release backfill | Failure stopped the upgrade after 20 applied migrations. The affected cycle and obligations were absent. SQLite rolled back the failed migration. The MariaDB/InnoDB data transaction rolled back, and schema DDL survived. Restoring the matched old set to a fresh target and repeating the candidate upgrade passed. |
| Partial Phase 14E, 14F and 14G DDL | The real-engine harness stopped during foreign-key creation. Schema checks found the partial tables and re-applied missing constraints. Retry completed all 25 migrations and preserved history. |
| Cycle initialization, report file creation, publication, Reconstruction rollover and reminder delivery | Guarded integration tests and engine harnesses injected failures at obligation insertion, report storage or audit, publication audit, successor insertion and reminder notification. Failed transactions kept existing records and private files. Supported retries completed successfully. |
| Revocation notification | The corrective notification insert failed after revocation and audit writes. The transaction rolled back all three and kept the original acceptance effective. A retry recorded one revocation. |
| Staged asset synchronization | Removing a required Vite JavaScript file from the staged build caused manifest validation to fail before promotion. Restaging the file passed all nine manifest references. Synthetic hosting entry point, rewrite rules, PHP settings and handler hashes matched. |

For a future authorized release, keep writers and cron stopped while evaluating a failed cutover. Verify the applied migration ledger and constraint state against the candidate before retrying. If reverting to the old release, restore matching code, database, private files, public assets and environment together. If post-cutover writes exist, capture their database records and files and get an owner-approved recovery decision before using the older backup. [Deployment guidance](DEPLOYMENT.md)

Run evidence is stored under `storage/logs/phase14g/`, including `sqlite-rehearsal.json`, `release-*.json`, `existing-*.log`, `assets-rehearsal.log` and the local rehearsal root pointers. The rehearsal used a single local writer-free backup window per engine. Production backup duration, restore privileges, write suspension and hosting cutover await operator verification.
