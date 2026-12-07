# Phase 14E — Monev Report & Verification

Local implementation on `phase14e-monev-report-verification`, starting at Phase 14D commit `7324e86`. The production baseline is `v1.3.0-workflow` at `95445d5b0986de9e22e6b4b038606d321fc5432d`. Phase 14E authorizes isolated local work only. [Approved rules](PHASE-14-BUSINESS-RULES.md)

## Approved behavior

BR-14-01 through BR-14-12 govern the workflow. Admin Prodi can report Minor or Reconstruction activity early or late, independent of reminder delivery. LPMPP verifies reports separately from academic publication. A Minor report with no academic changes can complete its obligation on verification. A Minor improvement needs a new academic version with fresh ratification evidence and leaves the original reconstruction deadline in place. Reconstruction needs a verified report and publication. Users enter both academic years through the existing academic form. Different values and same-year versions remain valid. Regular updates continue under their established workflow. Authorized internal roles can access private report evidence in their scope. [Approved rules](PHASE-14-BUSINESS-RULES.md)

## Persistence

| Table | Contract |
| --- | --- |
| `monev_report_attempts` | One row per submission, with obligation FK, immutable sequence within the obligation, submitter ID, submission timestamp, WITA activity date, outcome and optional notes. Highest sequence identifies the current report. |
| `monev_report_files` | A file belongs to exactly one attempt. Unique attempt and position, with position zero for the required primary PDF. Unique server-generated path. Metadata includes sanitized original name, detected PDF type and byte size. |
| `monev_verifications` | An attempt ID serves as PK and FK, enforcing one decision per attempt. The row records verifier, decision, time and optional note. |
| `monev_completions` | One row per obligation, with a scoped FK through the verified attempt, unique decision, optional unique published curriculum and completion timestamp. A no-change Minor has no curriculum ID. |

The migration adds four tables without backfill. Existing academic records, Monev cycles, obligations, notices and audit history carry forward. InnoDB may durably apply individual DDL statements before failure. The migration checks table, index and FK creation independently for retry. Down drops the four tables in dependency order and is suitable only for disposable rehearsals. Production recovery after report writes requires preservation of database evidence and files, with a forward fix or coordinated restore. [Database contract](DATABASE.md)

## Eligibility, activity and decisions

Only active Admin Prodi may submit reports for their assigned active Prodi and Faculty. The obligation must belong to the active cycle. The submitted predecessor must equal the latest attempt number, or zero for a first attempt. Revision permits a new attempt and a new set of PDF paths. Pending, verified and completed obligations reject ordinary replacement. Closed-cycle submissions and verifications are blocked. Historical attempts remain readable within scope.

A Minor requires an explicit result of no academic changes or required academic improvement. Reconstruction derives its result from the obligation type. The activity date is between the cycle anchor and today in Asia/Makassar, inclusive. It is independent of scheduled due dates and the two curriculum year fields. An existing linked update or an unresolved editable or unfinished classified Minor version blocks a contradictory no-change report. If contradictory work exists at verification, LPMPP can request revision so Admin Prodi can explicitly correct the declared result. The workflow preserves the draft and earlier submissions.

LPMPP targets the exact current attempt. A competing or stale decision returns a conflict. Acceptance requires the submitted files to be available with their recorded sizes. Audit rows and Notification Center entries commit with the business transaction. Verification retains academic readiness and publication as separate actions.

| State | Source |
| --- | --- |
| Belum Jatuh Tempo, Jatuh Tempo, Terlambat, Jatuh Tempo Telah Lewat | WITA date compared with the exact deadline; completed overdue obligations display that the deadline has passed |
| Belum Ada Laporan, Menunggu Verifikasi, Perlu Revisi, Terverifikasi | Current report attempt and its immutable decision |
| Belum Selesai, Menunggu Publikasi Kurikulum, Selesai | Compatible verified evidence and an explicit completion row |

## Provisional technical defaults and private storage

One PDF is required, with up to five optional attachment PDFs. Every file is capped at 10 MiB and the aggregate file payload at 60 MiB. The application checks MIME, PDF signature and end marker, per-file size, attachment count and aggregate size. These upload settings are in `config/monev.php`. A revision note is required and an acceptance note is optional. The phase retains prior attempts and decisions without a direct edit, deletion or reopening action.

The existing `documents` disk stores files under `monev-reports/{obligation}/{operation UUID}/{position}.pdf`. Uploaded names are metadata. The download endpoint checks the exact Prodi, obligation, attempt and file, validates the server-generated path, and streams a private, non-cacheable attachment with `nosniff`. Reports have no public links and remain independent of curriculum PDFs and SK. [Permissions](PERMISSIONS.md)

Local PHP CLI, also used by guarded browser QA, reports `upload_max_filesize=2G`, `post_max_size=2G` and `max_file_uploads=20`. These values and the browser smoke do not establish the cPanel SAPI or proxy limits. Before release, check the web runtime, multipart overhead, body limits at each proxy and server, temporary upload capacity and private storage. Application-level upload errors and PHP request-size rejections have Indonesian feedback. [Release checks](RELEASE-CHECKLIST.md)

## Transaction and interruption recovery

The lock order is acting user, Study Program, then the scoped academic and report state for the operation. The parent serializes submissions, decisions, association changes and publication for that Prodi. State and permissions are rechecked after locking. Each upload assigns paths once per operation and reuses successfully written bytes on internal deadlock retries. The transaction stores the attempt, file metadata, audit and notifications together. On failure, compensation checks each operation-owned path for a committed DB reference before deletion. Older submission directories are outside that operation. If the database or disk is unavailable during compensation, the error is logged and the uncertain file is retained.

For an interrupted process, pause report writes for the affected Prodi and identify the specific obligation and operation UUID from the incident time and private storage inventory. Compare the operation directory with `monev_report_files.path` on the authoritative database after the transaction outcome is known. Preserve all referenced files. For unreferenced files, record the path and checksum, quarantine only that operation’s bytes under operator approval, and record the disposition. If metadata exists but bytes are missing or changed, restore the exact file from the matched backup and validate the checksum from the backup. Escalate a verified report with unrecoverable bytes to LPMPP. There is no periodic purge or automated repair.

## Publication evidence and rollover

The publication transaction checks classification and current-cycle obligation identity, current verified decision, compatible outcome, available report files, same-Prodi source lineage, Kaprodi approval and academic readiness including a version-specific decree. Ratification document paths shared with another curriculum are rejected. The verified report may precede the academic draft. Its exact binding to an academic version is recorded at publication, when a completion row consumes the decision for that obligation and version. Unique constraints prevent the decision, obligation or version from being consumed a second time. A report for another Prodi, another cycle or the other obligation type cannot authorize publication.

- **Minor without changes.** Acceptance records completion without generating or publishing any academic version.
- **Minor with improvements.** Acceptance leaves the obligation waiting. Publication archives the old version, publishes the new one and records completion in one transaction. The anchor and Reconstruction due date stay fixed.
- **Reconstruction.** Publication records completion, closes the old cycle and creates one successor anchored to the exact ratification date. The two successor obligations use the existing two-year and four-year date calculation with leap-year handling. Any failure rolls back publication and rollover together.

Publishing Reconstruction while Minor is still open is blocked even when Reconstruction evidence is complete. The message directs users to complete Minor or contact LPMPP. The institution must decide how to handle open Minor obligations before production release.

## Legacy and authorization

An active, assigned Admin Prodi can explicitly associate an editable Draft or Revision that already has a classified update type and traceable current source. The operation records an audit event and checks current-cycle eligibility and report outcome compatibility. Submitted and approved unlinked versions stay blocked pending an authorized resolution workflow. Missing or ambiguous anchors remain visible as LPMPP resolution cases. A future anchor workflow must show provenance and competing candidates, record the selected source and operator rationale, enforce one current cycle and exact dates under the Prodi lock, preserve historical evidence, and support authorization, replay and rollback checks. [Permissions and role matrix](PERMISSIONS.md)

| Role | Reporting authorization |
| --- | --- |
| Admin Prodi | Submit and resubmit, link eligible legacy drafts, view and download in assigned Prodi |
| Kaprodi | View and download in assigned Prodi. Academic review continues through the existing approval workflow |
| Admin Fakultas | View and download within assigned active Faculty and its active Prodi |
| Admin Universitas / LPMPP | View and download globally, verify or request revision. Publication uses the academic readiness and evidence gates |
| Public | Public curriculum access follows the established visibility rules. Report details and PDFs require an authorized internal session |

The Notification Center sends new and revised report notices to active University Admin users, and verification decisions and completion notices to active Admin Prodi and Kaprodi for the Prodi. Payloads contain obligation identity and a scoped link, with no private paths or notes. The resolver rechecks scope when displaying links. Audit events cover submission, resubmission, decisions, completion, publication evidence, legacy linkage and rollover.

## Validation evidence

| Check | Observed result |
| --- | --- |
| Phase 14E with Phase 14B–14D and release-upgrade regressions | 38 tests and 565 assertions passed |
| Full PHPUnit | 868 tests and 9,598 assertions passed. The Phase 14D baseline was 856 tests and 9,344 assertions. The increase was 12 tests and 254 assertions. |
| SQLite | In-memory additive upgrade, rollback, retry after partial DDL failure, historical record preservation and FK checks passed |
| MySQL 8.0.30 | Fresh install and synthetic legacy upgrade, Phase 14D upgrade and injected partial DDL recovery, full disposable reset, and all report contention cases passed |
| MariaDB 10.11.19, Laravel MariaDB driver | Same migration and contention checks passed; harness also exercised WITA application with WIB SQL session |
| MariaDB 10.11.19, Laravel MySQL driver | Same migration, contention and timezone checks passed |
| Browser | Guarded Chromium at 360, 1024 and 1440 px passed. Observed no-change completion, revision and resubmission through Minor publication, and Reconstruction after resolving the open Minor blocker. Queue filters, PDF validation, private downloads, cross-Prodi denial and historical evidence were checked |
| Tools | Laravel Pint, Git whitespace check and Vite build passed. Vite printed an advisory about the optional font fallback package |

The engine harness verified two simultaneous independent waiters for each new race on each driver. It exercised first submission, resubmission, acceptance versus revision, verification versus publication, Minor completion versus rollover, duplicate Reconstruction publication, and concurrent failed file operations. It checked history and file preservation, single decisions, and one valid successor. The browser used generated fixtures under the existing guarded HTTP and console bootstraps. Synthetic end-to-end tests exercised the reminder service in isolation. The operational scheduler was only inspected. Evidence is under ignored `storage/logs/phase14e-integrity/`.

## Development integrity and next phase

Read-only immutable SQLite inspection before and after runtime validation matched the physical SHA-256 `cc2157a57092c80a756d2270168dd8b681acbb652a0a8b3d6f628222fffbdccd`, schema fingerprint and all 19 table fingerprints. SQLite integrity and foreign-key checks passed. The inventories and byte hashes of 35 private documents, six other private files and two quarantined files matched. PHPUnit forced SQLite in-memory with uncached configuration. The browser, console, and engine rehearsals used independent data and private storage. The temporary servers were stopped.

The outstanding institutional decisions concern Reconstruction with an open Minor, verified evidence correction or revocation, and retention. Production hosting limits and the audited historical anchor workflow also remain outstanding. Phase 14F should preserve report links and events while moving reminder delivery to persisted obligations with scoped recipients and deduplication, and updating dashboard and public projections as approved. Phase 14F requires separate authorization. [Implementation plan](PHASE-14-IMPLEMENTATION-PLAN.md)
