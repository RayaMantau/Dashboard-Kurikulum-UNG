# Phase 14C — Automatic Versioning & Academic Workflow

Branch `phase14c-automatic-curriculum-versioning` started with a clean working tree. The Phase 14B comparison baseline is 833 tests and 9,031 assertions. All runtime validation uses synthetic fixtures and isolated database and storage paths.

## Eligibility, metadata and workspace

- Active Admin Prodi may start an update from the sole published curriculum of their assigned Prodi when the program has no unfinished version or legacy conflict. The confirmation page shows the exact source, its version, both academic years, its status, and the counts of semesters, assignments and curriculum PDFs. GET is read-only. The POST uses the same curriculum ID and the session CSRF/origin protection. Cancel returns to the workspace.
- Existing Draft and Revision versions remain editable by Admin Prodi. Submitted and Approved versions remain available for read-only inspection. An empty Prodi uses initial entry. An archived-only Prodi retains history and LPMPP guidance while awaiting an approved recovery policy. Multiple published or unfinished versions and unknown legacy statuses retain Phase 14B review guidance and block creation.
- The additive migration adds nullable `curricula.update_type` and `curricula.update_reason`, plus `documents.copied_for_update` with default false. Update types are Regular, Monev Minor, and Reconstruction. Each update requires a trimmed reason of at most 10,000 characters. Initial and legacy versions retain null classification and reason. Existing lineage is preserved.
- Workspace, internal detail, Kaprodi review, publication inspection and lifecycle history expose the appropriate update metadata within existing authorization. Public active and archived cards show version numbers alongside the years. Update reasons, unfinished versions and private SK retain their existing visibility boundaries.

## Transaction, lineage and cloning

1. Reload and lock the actor and Study Program, the same serialization row used for initial entry and publication. Read the Prodi's curriculum rows under that lock in ID order. Recheck the actor, stored assignment, expected source and every unfinished sibling, including exempt legacy rows.
2. Allocate the maximum per-Prodi version number plus one, record the exact earlier same-Prodi source, and save a Draft under the Phase 14B unfinished-slot and version-number constraints. A replay or stale submission receives HTTP 409 and leaves the existing draft and publication intact. Admin Prodi can return to the workspace to continue.
3. Carry forward name, description, credits, semester count and both years as editable values. Ratification date, old external URL, submission, approval, publication and archive metadata start empty. New creator/updater and timestamps belong to the draft. Both years may differ or recur on other versions. Minor and reconstruction updates require a positive Tahun Berlaku and the existing readiness check for Tahun Perbaikan.
4. Copy semester numbers, names and credits to new IDs, then map each assignment to its new semester. Preserve course master IDs, code/name snapshots, credits, course type, active flags and prerequisite notes. A cross-version semester reference aborts cloning. Earlier academic rows, reviews, notification records and audit entries are preserved.
5. Record `curriculum.update_draft_created` in the same transaction. Existing submission, revision, approval and publication services handle onward transitions. Approval leaves the current publication active. Successful publication archives it in the same transaction and retains its academic data and private files.

## PDFs, ratification and recovery

Ordinary curriculum PDFs with valid source-owned paths are copied to independent UUID paths on the private `documents` disk. Copy records preserve document display and content metadata and name the acting Admin Prodi. The SK stays on its source version. Each update starts with empty ratification date and link fields and requires a version-specific SK, date and valid HTTP/HTTPS link. Applying this rule to Regular updates preserves the existing readiness requirements while avoiding inherited evidence.

Admin Prodi may replace copies through Kelola Dokumen. At each submission or resubmission, the administrator confirms the continuing validity of every retained copy. The submission audit records the confirmed document IDs. Existing readiness requires at least one ordinary PDF and a separate SK. Published source files are managed independently from any draft replacements.

Missing files, unsafe paths and storage failures abort creation. The transaction rolls back the version, child records, slot and creation audit. Rollback callbacks remove the operation's destination paths, including an incomplete copy. The application logs each candidate path before copying and records cleanup failures. For an interrupted process or uncertain commit, pause affected writers, allow transactions to settle, and review the exact logged UUID paths against database document references. Retain referenced bytes. Quarantine an unreferenced candidate only after confirming it belongs to the interrupted operation and preserving evidence. Keep copies and database records together in backups. Use site-local log retention suitable for this recovery procedure.

## Verification

| Check | Evidence |
| --- | --- |
| Phase 14C, Phase 14B and release-upgrade tests | 27 tests and 252 assertions passed. Includes feature workflow, conflict and authorization checks, copy and rollback failures, SQLite upgrade, rollback and retry, and the legacy release upgrade. |
| Full isolated PHPUnit regression | 844 tests and 9,182 assertions passed, up 11 tests and 151 assertions from 833 / 9,031. The 11 Phase 14C tests accounted for 147 assertions. The suite includes curriculum management, readiness, review, publication, authorization, snapshots, private documents, faculty monitoring, notifications and Monev. |
| MySQL 8.0.30 | PASS, native MySQL driver. 20 migrations, legacy rollback/re-upgrade, version constraints, initial versus update, duplicate updates, failed concurrent copy transactions, publication contention, manual reminders and automatic Monev passed. Duplicate update observed three concurrent InnoDB lock waits and one successful draft. |
| MariaDB 10.11.19 | PASS with both the native MariaDB and Laravel MySQL drivers. Each observed two simultaneous waits during duplicate update creation. Both passed fresh migration, rollback/re-upgrade, full disposable reset and the same contention cases. |
| Browser and frontend | PASS in guarded Chromium at 360, 1024 and 1440 px. Eligible and pending workspace views and confirmation fit all three widths. The synthetic run covered validation, CSRF rejection, cloning, continuation, HTTP 409 replay, SK upload, copy confirmation, revision and resubmission, approval, publication and public history. Existing static assets serve the Blade changes. Vite entry points are outside this change. |
| Formatting | Laravel Pint and Git whitespace checks passed. |

The database SHA-256 was `cc2157a57092c80a756d2270168dd8b681acbb652a0a8b3d6f628222fffbdccd`. The before and after manifests matched the physical SHA-256, schema fingerprint and all 19 table fingerprints. SQLite integrity and foreign-key checks passed. The inventories and hashes matched for all 35 private documents, six other private files and two quarantined files.
Evidence is under ignored `storage/logs/phase14c-integrity/` and the isolated engine run directories. The guarded browser and console bootstrap verified that SQLite, private disks, upload temp, sessions, cache and logs were contained in the disposable QA run.

## Phase 14D prerequisites and release restriction

Phase 14C identifies the update kind, actor, exact source and new version. The existing academic publication workflow can be exercised in isolation for all three classifications. Phase 14D–14F must define cycle anchors and unresolved legacy states, introduce obligation linkage and verified-report prerequisites, and enforce them before release. A minor improvement retains the reconstruction deadline. Minor Monev without academic change can close by verification alone. Reconstruction completion requires both verified reporting and publication. Ordinary updates leave Monev obligations independent. The existing Monev scheduling code continues to apply its current ratification-date rules during intermediate development.

**Phase 14C is an intermediate development phase. Production release is prohibited until the required integration and release approval are complete.** Production access and deployment are outside this validation.
