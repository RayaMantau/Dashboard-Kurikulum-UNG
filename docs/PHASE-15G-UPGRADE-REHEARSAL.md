# Phase 15G Combined Upgrade and Recovery Rehearsal

The verified old release is `v1.3.0-workflow` at `95445d5b0986de9e22e6b4b038606d321fc5432d`. It has 18 migrations and 19 application tables. The Phase 15G schema has 28 migrations and 30 application tables. The additive migration `2026_12_11_075408_add_historical_document_restrictions` follows the 27 Phase 15F migrations. It adds three nullable fields to both document registries and a withdrawal ledger. It performs no filesystem writes or synthetic history backfill.

## Combined migration inventory

The 18 original entries are retained in the backup ledger. The direct upgrade adds these ten entries in order.

1. `2026_12_07_102229_add_curriculum_version_identity`
2. `2026_12_07_195901_add_curriculum_update_metadata`
3. `2026_12_07_203855_create_monev_cycles_and_obligations`
4. `2026_12_07_210801_create_monev_reports`
5. `2026_12_08_061429_create_monev_reminder_deliveries_table`
6. `2026_12_08_074941_create_monev_verification_revocations_table`
7. `2026_12_08_074942_create_monev_reminder_reconciliations_table`
8. `2026_12_09_140034_add_visibility_to_documents_table`
9. `2026_12_10_045339_create_rps_documents_table`
10. `2026_12_11_075408_add_historical_document_restrictions`

## SQLite rehearsal

The local harness exported the exact old source with `git archive`, verified the old installed dependency inventory against its lockfile, and booted and built the old release in a disposable directory. The old application created the synthetic fixture. It covers all four roles, published and archived versions, unfinished conflicts, an inactive Faculty and Prodi, missing academic years, an Approved record with original review evidence, old reminder and read-state evidence, renamed course masters, ambiguous anchors, shared document paths, missing PDF bytes and private SK. The old schema contains no RPS table.

The SQLite snapshot contained two faculties, ten study programs, four users, 13 curricula, 16 semesters, four course masters, two assignment snapshots, 16 document rows, two reviews, two notifications and one audit entry. There were 14 private files. The lower file count reflects the synthetic missing file and two metadata rows referring to one private file.

The harness captured a matched release archive, SQLite SQL dump, private-file and asset archives, test-only configuration, migration ledger, logical database inventory and SHA-256 manifest. A second old-release directory restored and booted that set. Public and scoped internal smoke tests checked the original PDF bytes and SK denial. A separate restored copy migrated directly to the candidate and retained all old-column values, identifiers, timestamps, notification read states and private file hashes. SQLite integrity and foreign-key checks passed. Candidate checks verified the withdrawal foreign keys and uniqueness, preserved the missing Approved year and confirmed zero generated RPS or withdrawal rows.

| SQLite matched backup | SHA-256 |
| --- | --- |
| `release.tar` | `54b72b97ad690d222cf2e423380c11c7d9df2ebfdbdefa2b066eb67467dca211` |
| `database.sql` | `8e266fcc58fe21c93c57c00dfe55f91463e55db4d167d2cb9d210d5e7d676376` |
| `private.tar.gz` | `8b34471d7a9e56d209cad32e8669badce4beafc9d4634f1fa73c7438bc3ee725` |
| `assets.tar.gz` | `9fce94b4ba10d8fe22c9e508fa67b835876a8707e432a598f063e77ad812d2e5` |
| `environment.txt` | `8a11ca946ae646bb1facbdc441093eabbb5e704ac2d0a10b42083cc2aba65a20` |

A synthetic exception during reconstruction obligation creation interrupted a separate upgrade. The affected backfill left zero obligations. A fresh matched restore completed the upgrade and matched the candidate schema. A second migration invocation made no changes.

On the repeated upgrade copy, LPMPP withdrew the original synthetic public PDF and returned the original Approved version with a missing year to Revision. The public policy excluded the withdrawn PDF. The original PDF SHA-256 remained `a653176826b65df9d7b0eb0cb19489971601c1d6e5995ad3921ac0c72d5f0095`. The prior approval record and all five checked Monev evidence tables matched their pre-action snapshots.

## MySQL and MariaDB rehearsals

| Engine | Laravel driver | Restore and direct upgrade | Failure and repeat |
| --- | --- | --- | --- |
| MySQL 8.0.30 | `mysql` | Matched restore booted the old release. The direct upgrade preserved original row data and private bytes. | The injected backfill fault left no partial obligation records. The repeat restored copy migrated, matched the original academic data and backfilled schedule dates, and passed a no-op migration replay and smoke check after the isolated retry. |
| MariaDB 10.11.19 | `mysql` | Matched restore, old-release smoke and direct upgrade passed. | Injected backfill failure, restore, repeated upgrade and no-op replay passed. |
| MariaDB 10.11.19 | `mariadb` | Matched restore, old-release smoke and direct upgrade passed. | Injected backfill failure, restore, repeated upgrade and no-op replay passed. |

Each engine reached 28 migrations and 30 application tables. SQL restore comparison checked identifiers and original column values, full column metadata and table DDL. MySQL re-emitted an explicit `CHARACTER SET utf8mb4` on restored columns whose character set and collation already matched. The comparison normalized that declaration after verifying column metadata. New backfill creation timestamps can differ across independent upgrades. The repeat no-op compared row hashes within the same restored instance.

The final MySQL repeat smoke initially hit Windows paging limits. After the other processes ended, the harness reopened the verified disposable data directory on a separate loopback port, reran migration and smoke, and compared the repeated snapshot before and after. The new Phase 15G migration also passed a separate partial-DDL injection, retry, and rollback/reapply on all three engine/driver combinations using the prior Phase 15F schema.

## Recovery and cutover procedure

1. Under future release authorization, pause new writes, queues and scheduled commands. Capture the exact source/build identity and a matched database export, entire private document tree, release assets and protected configuration. Checksum the set and record who authorized and captured it.
2. Restore to a separate environment with a distinct database and storage root. Verify the old release boots and can read its expected academic records and private documents. Keep database and private file restorations tied to the same snapshot.
3. Apply the candidate migrations with the candidate source and locked dependencies. Verify the ledger, constraints, protected records and private file fingerprints. An interrupted InnoDB DDL sequence can leave committed columns, indexes or constraints. Inspect actual objects and the migration ledger before retrying. The new migration checks for existing columns, table, indexes and foreign keys. Leave affected routes closed until the final schema and policy are verified.
4. If the attempted upgrade cannot safely resume, preserve the failed instance and its logs. Restore the matched old release into a different verified target. Keep document routes closed if an older policy could expose withdrawals or other newly restricted evidence.
5. If writes occurred after the snapshot, capture them and their private-file changes before recovery. Reconcile IDs, academic decisions, withdrawals, RPS ownership and Monev records before any return to service. An older database or application can lose post-snapshot restrictions or evidence.

Evidence artifacts and harness transcripts are local under `storage/logs/phase15g`. Production was outside this rehearsal.
