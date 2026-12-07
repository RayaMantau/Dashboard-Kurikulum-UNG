# Phase 14B — Validation

Branch `phase14b-curriculum-workspace` started clean at `907d6dd`. The owner authorized Phase 14B under the [approved business rules](PHASE-14-BUSINESS-RULES.md). The recorded pre-change baseline was 818 tests and 8,920 assertions, with separate MySQL and MariaDB concurrency evidence. The runtime in this phase used guarded synthetic data.

## Implementation and schema

- `2026_12_07_102229_add_curriculum_version_identity.php` adds positive `curricula.version_number` and unique `(study_program_id, version_number)`. Version identity is independent of both academic years. The first version is numbered 1 under the Prodi lock. Existing per-Prodi numbers are assigned in ascending curriculum ID, a stable registration sequence selected because lifetime dates and academic years do not reliably establish the creation order of every legacy row.
- Nullable `source_curriculum_id` has a restrictive foreign key to curricula. The model requires an earlier numbered source from the same Prodi and protects source, Prodi and ordinal from later Eloquent changes. Earlier-number validation prevents cyclic ancestry. Existing records keep null lineage. Keep Phase 14C writes on the model path, with the existing parent transaction and explicit source validation.
- `unfinished_slot` is virtual and evaluates to 1 for non-exempt Draft, Submitted, Revision and Approved versions. The unique `(study_program_id, unfinished_slot)` constraint allows only one reserved slot per Prodi. Other statuses have a null slot. Workflow writes use existing statuses, so submitting, requesting revision and approving keep the slot, and publication releases it atomically.
- Versions beyond the first unfinished row that existed at migration time retain a `legacy_unfinished` exemption. The lowest existing unfinished ID holds the database reservation. This reservation does not designate the workspace's preferred academic record. If the holder is published using the existing workflow, the next remaining legacy record reserves the slot without changing its status or timestamp. The database enforces the one-unfinished limit for normal data. A legacy Prodi can still have multiple original unfinished records, shown explicitly in the workspace.
- `CurriculumService` locks the actor and Prodi before creation and rechecks eligibility and records under the transaction. The route policy covers both GET and POST and derives the Prodi from the authenticated identity. The database's first-number and unfinished-slot keys provide final protection. Existing date, year, readiness, SK and workflow validation are retained. The application exposes no curriculum deletion route, and the Phase 14B design preserves that behavior.

## Workspace and preservation

| State | Result |
| --- | --- |
| Empty | Study Program identity, empty message and **Buat Kurikulum Awal**. |
| One unfinished initial version | Version, both years, ratification and status. Draft or Revision can be continued. Submitted and Approved show details with no edit action. |
| Published only | Active summary chosen by publication state. Authorized detail shows semesters, snapshot assignments and private download links. |
| Published and unfinished | Separate cards for active and proposed versions. The proposed version remains private. |
| Multiple unfinished, multiple published or unknown status | Internal warning shows what requires review. All records remain in scoped history. The workspace omits a primary choice for the conflicting group. |
| Archived only | Readable scoped history and guidance to contact University Admin. Existing history prevents another initial entry. |

History retains the existing filters and ordering, and displays version number, both years, ratification, workflow state and publication date when available. The detail and documents routes enforce the existing own-Prodi policy. Shared workflow history stays readable to users with its existing authorization. Public controllers, eligible public versions and public PDF/SK rules retain their existing behavior. Old Faculty reminders about first entry continue to link to the authorized workspace after an initial curriculum is created.

## Legacy upgrade and conflict resolution

The observed published-plus-revision production shape is documented historical evidence. The synthetic rehearsal kept the published row active and the exact revision row editable, with both IDs and their own existing relationships. Backfill does not infer source lineage or change status, years, dates, timestamps, snapshots, file paths, review, notification or audit records.

1. During a future authorized upgrade window, inventory histories and pause application writers before backfill and enforcement. Take matched backups and rehearse restore before touching live schema. The migration checks for each additive column/index, writes numbers and exemptions transactionally, and skips renumbering once the unique version index exists. InnoDB DDL can persist independently of DML, so verify schema and the exception list before resuming writers.
2. LPMPP reviews affected Prodi and exact IDs against reviews, publication audits and ratification evidence with the data owner. Keep unresolved records visible. Continue existing work only through its authorized workflow and choose any exceptional disposition under a separately approved, audited procedure. Never delete, merge, invent lineage or change lifecycle status just to satisfy a uniqueness check. Archive-only recovery needs the approved Phase 14C workflow or an explicitly reviewed baseline decision.
3. Rehearse code rollback with mutations paused, retaining additive data where compatible. The down migration removes Phase 14B metadata and constraints while preserving older data. Use that path only on a verified copy or when loss of Phase 14B identity and lineage has been assessed and authorized. Check the restored InnoDB supporting Prodi foreign-key index and the entire child inventory.

Fixtures preserve scenario coverage. Normal fixtures obey database constraints. Tests exercising coexisting legacy unfinished rows opt in to the same grandfathering representation. The guarded demo seeder keeps its original scenario mix on newly created synthetic Prodi and uses normal slots, with the pending publication moved to a different Prodi.

## Verification evidence

| Check | Result |
| --- | --- |
| Targeted 14B and SQLite upgrade tests | 16 tests / 105 assertions passed, including rejection of invalid identity, duplicate slots, incomplete backfill recovery, upgrade and rollback. |
| Full isolated PHPUnit regression | PASS. 833 tests and 9,031 assertions, up 15 tests and 111 assertions from the recorded 818 / 8,920 baseline. Includes curriculum management and workflow, publication, all authorization roles, Faculty monitoring and reminders, notifications, automatic Monev and public regressions. |
| MySQL 8.0.30 | PASS. Two actors used independent connections, with three simultaneous initial-creation lock waits, one successful creation, one domain rejection and one decree. Both unique keys rejected duplicates. Existing publication, manual reminders and automatic Monev contention, upgrade and rollback/retry passed. |
| MariaDB 10.11.19 | PASS with both the native MariaDB and Laravel MySQL drivers. Two simultaneous initial-creation lock waits, one successful creation and one rejection. Fresh 19 migrations, legacy upgrade, full disposable reset, duplicate-key and FK checks, plus publication, reminder, notification and timezone regressions passed. |
| Laravel Pint and whitespace | PASS for dirty PHP and new PHP files. Git whitespace and new-document checks passed. |
| Browser and assets | PASS on guarded Chromium. Active and revision workspace rendered at 360, 1024 and 1440 px without page-level overflow. The empty workspace opened initial entry, an actual multipart form request with a synthetic SK redirected to version 1, and duplicate GET and POST returned 403. The disposable database and disk contained exactly one draft and one matching private PDF for the browser run. Production uses existing static assets, so no frontend build was required. |

The harness kept server identity and random disposable database guards. The MariaDB binary was downloaded into ignored QA storage and verified against its published SHA-256. Test operations used separate loopback InnoDB data and private paths. [Package verification reference](https://community.chocolatey.org/packages/mariadb.portable/10.11.19)

## Development integrity

Before runtime work, the normal SQLite file `database/database.sqlite` hashed to `cc2157a57092c80a756d2270168dd8b681acbb652a0a8b3d6f628222fffbdccd`. A read-only SQLite session checked the schema, 19 tables and FK integrity without an operational WAL. Inventory recorded 35 private documents, six other private files and two quarantined files. The existing PHPUnit SQLite in-memory check, absence of default config cache, guarded browser configuration and engine harness protections were preserved. After runtime QA, the physical SHA-256, all 19 table fingerprints, schema, private inventories, all private file hashes and both quarantine hashes matched. SQLite integrity and foreign-key checks passed before and after. The dedicated MySQL, MariaDB and browser servers were stopped.

Evidence paths are under ignored storage. The full suite output and before/after fingerprint manifests are in `storage/logs/phase14b-integrity/`. The standalone engine results are in the isolated harness database directories. Browser visual and upload checks were completed in separate guarded runs after a Chromium startup failure and automation timeouts in earlier attempts.

## Release boundary and Phase 14C prerequisites

Phase 14B is an intermediate implementation. Wait for the dedicated update workflow and authorized release gates before any production rollout. Phase 14C must lock Prodi and source when creating an update, allocate the next ordinal, check actual legacy siblings, preserve lineage and assign new child IDs and independent document paths. Add the ordinary-update reason and new ratification evidence per approved rules. Cycle, report, verification, file attachments, publication prerequisites and reminder changes follow later phases. Production role smoke and actual scheduler execution for the existing release remain pending in the supplied baseline.
