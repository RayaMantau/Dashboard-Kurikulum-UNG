# PHASE 15D — RPS MANAGEMENT & VERSIONING

**Status: COMPLETE for authorized intermediate local development.**

## Scope and approved rules

Phase 15D adds optional Rencana Pembelajaran Semester (RPS) PDFs to SIMKUR UNG course assignments, with upload, classification, replacement, removal, scoped download, repository search and automatic curriculum-update copies. The existing course assignment editor is the management entry point. RPS remains optional throughout submission, review, approval and publication, including versions with zero RPS. The existing four roles and Monev publication rules continue to govern the workflow. [Phase 15 business rules](PHASE-15-BUSINESS-RULES.md) · [Phase 14 business rules](PHASE-14-BUSINESS-RULES.md)

Public RPS requires explicit Public visibility, an active course assignment in an eligible published curriculum or archive with prior publication evidence, matching version relationships, and active Prodi and Faculty. Public downloads allow anonymous access. Internal is the initial default and remains restricted after publication. Draft, Revision, Submitted and Approved stay outside anonymous RPS access. A published RPS correction proceeds through the existing curriculum-update draft.

## Schema and assignment lifecycle

Migration **2026_12_10_045339_create_rps_documents_table** adds one table. The candidate moves from 26 migrations and 28 application tables to 27 migrations and 29 application tables. The migration starts with an empty RPS table and adds no legacy RPS data. The unique **curriculum_course_id** foreign key enforces one current RPS per assignment. The restrictive delete action forces explicit RPS handling before assignment deletion. The unique **file_path** enforces independent ownership across current records. The enum and index allow Internal and Public only. **uploaded_by** references users with null-on-delete behavior. Each row stores the sanitized original filename, MIME, exact byte count and timestamps. The version and Prodi come from the assignment's curriculum. Public course names and codes come from assignment snapshots.

Admin Prodi can manage an RPS in an editable Draft or Revision. Existing metadata, semester, SKS and curriculum version appear in the assignment editor and course list. Semester movement retains the assignment ID and its RPS. Material changes prompt a suitability review, and the prompt is advisory. The authorized assignment-delete transaction removes the current RPS row and writes its audit event before removing the assignment. The existing workflow has no curriculum deletion route. The restrictive assignment FK prevents a database cascade from erasing current RPS metadata independently of its files.

## Upload, storage and retention

Uploads accept one PDF up to **10 MiB (10,485,760 bytes)**. Laravel validates the file, extension, MIME and size. The service checks the PDF version header and trailing EOF marker, and records the validated size and MIME. These structural checks do not certify document safety. Filenames use the document service's attachment-safe normalization. RPS uses the same private **documents** disk as curriculum PDFs and its own **rps/{assignment-id}/{uuid}.pdf** namespace. The server generates every destination.

Replacement stores a fresh file before replacing the current row, and commits the replacement and audit together. Removal detaches the current document and records evidence. As a provisional retention choice, superseded and removed draft bytes remain on the private disk at their unique paths. Restricted audit records retain the metadata and paths required for reconciliation. The application supplies no route to detached bytes. Institutional retention and emergency historical withdrawal remain release decisions. No purge job is introduced.

The rollback callback covers ordinary storage and database failure, partial writes and transaction retries. It only examines the generated destination and checks for a current reference before deletion. A failed cleanup logs the operation's path in the restricted application log for reconciliation. An interrupted process can require manual reconciliation because the database and filesystem commit separately.

## Curriculum updates and recovery

The update transaction maps source assignments to destination assignments after mapping semesters. Each source RPS is copied to the corresponding destination with its own UUID path. The copy retains visibility intent and validated metadata, records the current actor, and audits source RPS, source assignment and source curriculum IDs. A destination draft stays outside public eligibility. Assignments without RPS remain without RPS. Failed RPS copies abort the update, roll back version, semester, assignment, document and audit records, and remove only generated destinations. Existing source metadata and bytes remain available through their original authorization.

When copying fails, check the reported academic version and the restricted write and cleanup logs. Reconcile the source record, size and owner-bound storage path against an authorized backup. Restore verified bytes to the original owned path under the approved recovery procedure, then retry the update. Reconcile only the failed operation's logged destinations against current RPS and audit references. Preserve referenced or ambiguous files for investigation. For a pending MySQL or MariaDB migration with an empty candidate table and expected columns, rerun the migration to finish missing constraints and indexes. A populated or unexpected pending table needs explicit recovery before retry. The schema rollback is suitable for pre-content disposable rehearsals. Backups and restores after RPS use must coordinate both storage and database.

## Authorization and delivery

| Actor | RPS access | RPS editing |
| --- | --- | --- |
| Anonymous | Public RPS on eligible Published or previously published Archived versions | None |
| Admin Prodi | Academic versions in assigned Prodi | Own editable versions with active account, Prodi and Faculty |
| Kaprodi | Own-Prodi Submitted, Published and Archived versions | None |
| Admin Fakultas | Published and Archived versions in active authorized Faculty and Prodi | None |
| Admin Universitas / LPMPP | University-wide versions under existing internal access, including prepublication inspection | None |

Management rechecks the live account, organization, workflow state, assignment and current RPS inside its transaction. Writers take the shared account lock before the Study Program mutex. The curriculum, assignment and RPS locks follow the program lock. Submission, publication and cloning serialize against the existing program lock. A replaced record's ID stops identifying the current file.

Downloads verify the nested curriculum, assignment and RPS identity, the applicable visibility or session scope, the ownership path, storage presence and file size. The existing document attachment streamer supplies PDF content type, attachment disposition, **private, no-store** and **nosniff**. Authorized HEAD has headers and an empty body. Range requests receive a full authorized attachment with **Accept-Ranges: none** and HTTP 200. Denied requests return no PDF bytes. Public and internal routes share their policy predicates with the corresponding repositories.

## Catalog, repositories and academic workflow

Mata Kuliah search and public curriculum and semester details display **Unduh RPS** for eligible bytes and a neutral unavailable state otherwise. Public entries disclose no private filenames or storage paths. The public repository supports RPS type, Faculty, Prodi, year and current or historical filters. Search includes snapshot course codes and names. Ordinary PDFs and generic locked SK use the existing visibility rules. Monev evidence remains in its own authorized report workflows.

The internal repository includes the RPS type and search within the download scope. The review and LPMPP publication pages show authorized RPS next to course context. Publishing applies the existing readiness and Monev verification rules. Regular and Minor cycle dates and Reconstruction rollover stay governed by Phase 14. The Reconstruction regression includes retained source RPS metadata and a historical download after rollover.

The repository combines authorized document rows in one SQL projection before search, count and pagination. Stable type and ID tie-breaks avoid collisions across the two tables. The catalog eager-loads eligible RPS in one bounded relationship query using the assignment snapshot. Availability probes inspect file metadata on the visible page. If external storage loses an otherwise authorized file, its existing repository metadata count remains, the row shows an unavailable state, and a direct download returns 404. Private and unpublished RPS are excluded before public counts. PDF bytes are read on downloads and copies.

The isolated SQLite fixture used 11 queries for the course catalog, four for filtered public repository, five for a cold filtered internal repository request, and nine on the homepage. Public repository and homepage match the corresponding Phase 15C measurements. The RPS regression compares one matching RPS with 13 and verifies that SQL query counts stay flat. MySQL also used four queries for the public repository.

## Validation and development integrity

Evidence is under ignored **storage/logs/phase15d/**. The previous Phase 15C baseline was 896 PHPUnit tests and 10,260 assertions. Early test runs identified a master-course query on RPS read paths, fixture expectations, and the previous migration-count assertion. The final runs use assignment snapshots on reads and assert the additive schema count. The existing PHPUnit conventions were used because the testing-best-practices skill was unavailable.

| Validation | Outcome |
| --- | --- |
| Focused PHPUnit | 285 tests and 4,214 assertions passed. The filter covered RPS, assignment and clone workflows, publication, Monev, Phase 15B public views, Phase 15C documents and repositories, migration and QA isolation. |
| Full PHPUnit | 914 tests and 10,564 assertions passed. Zero failures, errors, warnings, skips or incomplete tests. This adds 18 tests and 304 assertions to the Phase 15C baseline. |
| SQLite schema and recovery | 26 migrations / 28 tables to 27 / 29. Isolated upgrade, injected failure, recovery, rollback and replay passed. |
| MySQL 8.0.30 with Laravel mysql | Isolated upgrade, partial DDL recovery, rollback and replay passed. InnoDB reported a Study Program lock wait in all six contention cases. Injected upload and clone deadlocks both retried without duplicate rows or bytes. |
| MariaDB 10.11.19 with Laravel mariadb and mysql | Both drivers passed upgrade, injected partial DDL failure and recovery, rollback, replay, six observed InnoDB lock waits, and injected upload and clone deadlock retries. Both used four queries for the public repository projection. |
| Chromium | Guarded full journeys passed at 360, 1024 and 1440 px. Each width covered keyboard access, editable uploads and errors, visibility and replacement, review, publication, scoped listing and downloads, archive access, isolated cloning, and publishing an RPS-free curriculum. The first journey run finished 360 px and hit its time limit during the 1024 px clone segment. The final run started from a fresh fixture. |
| Build and formatting | Vite production build, Laravel Pint and Git whitespace checks passed. Vite reported the existing optional Fontaine fallback advisory. |

The six contention cases were two uploads on one assignment, replacement versus submission, replacement versus publication, replacement versus cloning, removal versus cloning, and assignment deletion versus upload. Tests observed each contender waiting on the Study Program row, then verified that the losing request preserved the winning workflow and introduced no unexpected RPS row or bytes. The harness initially inherited a rejected cache override, reused a program with an unfinished version, and hit process or port timeouts. A persistent MariaDB worker removed repeated startup failures. The final dual-driver pass scoped table counts to its candidate schema after discovering that the MySQL driver's default enumeration included both disposable schemata.

The normal database is **database/database.sqlite**. Read-only immutable SQLite inspection recorded physical SHA-256 **cc2157a57092c80a756d2270168dd8b681acbb652a0a8b3d6f628222fffbdccd**, the schema and 19 table fingerprints. The same baseline recorded 35 private document hashes, six other private file hashes and two quarantine hashes. The after-run physical hash, schema, all 19 table fingerprints and all 43 private and quarantine file hashes matched. SQLite integrity and foreign key checks passed before and after. PHPUnit uses uncached SQLite in memory. Browser and console QA use guarded disposable copies and isolated storage, sessions, cache and logs. Engine rehearsals verify the loopback port, disposable data directory, database identity and engine version before running.

The working tree on **phase15d-rps-management-versioning** contains 36 modified tracked files and 13 new files. The changes cover the additive schema, model, validation, services, routes, existing Blade surfaces, tests and documentation. This report accompanies updates to the PRD, User Flow, Permissions, Database, Sitemap, UI Spec, Technical Spec, Development Plan, Deployment, Release Checklist and Phase 15 Implementation Plan.

## Phase 15E and release

Phase 15D is a local intermediate candidate. Production access, migrations, deployment and combined-release approval remain outside this authorization. Phase 14H remains deferred. Recheck the carried-forward npm advisory in Phase 15G and confirm the effective cPanel, PHP and web-server upload limits before release. Phase 15E requires separate authorization before work on protected inline viewing and Range begins. Reuse the same version and visibility policy for attachment and future inline delivery, and verify authorization parity, accessible fallback and mobile behavior before introducing a viewer.
