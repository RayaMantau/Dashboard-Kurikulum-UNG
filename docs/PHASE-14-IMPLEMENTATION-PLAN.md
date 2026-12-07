# Phase 14 — Implementation Plan

Phase 14A supplies the architecture review. Phase 14B implementation is authorized. Use the approved [Phase 14 business rules](PHASE-14-BUSINESS-RULES.md) for year semantics, minor cycle carry-forward, report timing, evidence and report access. Exact dates, storage limits and legacy procedures require technical design in later phases. Use the current branch baseline `c2ed52c` or a verified successor. Preserve the production release lineage from `v1.3.0-workflow` at `95445d5`. [Architecture review](PHASE-14A-ARCHITECTURE-REVIEW.md)

## Order and dependencies

| Phase | Objective | Depends on |
| --- | --- | --- |
| 14B | Establish portable curriculum version identity, workspace selection and write constraints | Approved Phase 14A and approved handling of legacy conflicts |
| 14C | Create safe update drafts and preserve existing approval/publication workflow | 14B and approved curriculum evidence/year rules for the affected paths |
| 14D | Add exact-date Monev cycles, obligations and publication hooks | 14B–14C and approved date/closure policy |
| 14E | Add scoped report submission, revision, verification and private file history | 14D and approved report eligibility, access and retention |
| 14F | Integrate reminders, Notification Center and role-specific progress | 14D–14E and approved delivery/cutover rules |
| 14G | Rehearse legacy upgrade, concurrency, rollback and full regression | 14B–14F feature-complete |
| 14H | Prepare release evidence and operator handoff | Passing 14G and separate authorization for any production action |

Build cycle identity before report endpoints so reporting has a durable obligation to target. Switch the reminder reader/writer after verification is available so the sender can enforce completion suppression from its first run. Add the verified-report gate to publication in 14E. Keep draft preparation, submission and Kaprodi review available before verification. Enable interdependent features together after 14G. Phase 14B must not be released independently before the replacement update workflow is ready.

## 14B — Curriculum identity and workspace

**Implementation**

- Add positive per-Prodi version numbering, an optional source-version reference and a generated nullable unfinished slot with a unique index. Preserve publication serialization under the existing Prodi lock. Keep existing IDs, years, relationships and paths.
- Classify legacy conflicts in the workspace and backfill numbers in the guarded additive migration. Use ascending curriculum ID, keep unresolved source lineage unset and report anomalies. Coordinate activation so every approved application writer honors the same constraints. Establish how mixed versions and records with unset slots are handled.
- Update `Curriculum`, `StudyProgram`, `CurriculumPolicy`, `CurriculumService`, `Admin/CurriculumController`, `CurriculumIndexRequest`, `routes/web.php`, curriculum index/detail/history views and Admin Prodi dashboard as needed. Guard initial creation with fresh actor and parent locking, keep the scoped historical list and ship workspace projections for empty, pending, active-only, active-plus-pending, archive-only and conflict cases. Preserve authenticated version and history links.

**Acceptance and coverage**

- Existing rows, status and content remain intact. The published-plus-revision fixture selects both correct records. Multiple unfinished or published, archive-only and other exceptions have visible read-only disposition without automatic rewriting.
- First creation is reachable only by authorized Admin Prodi with zero records. Replayed, concurrent, stale and cross-scope requests cannot create a second row. Verify unique constraints, backfill reruns and two-connection behavior on a disposable database. Extend metadata, index, UI, policy, history and upgrade tests.

## 14C — Update drafts and academic workflow

Implementation and validation evidence are recorded in [Phase 14C validation](PHASE-14C-VALIDATION.md). The existing publication workflow is available on isolated development data. Phase 14D–14F must connect the report and cycle requirements before the Phase 14 release.

**Implementation**

- Add a dedicated start-update POST and clone service in `app/Services/Curriculum`. Validate expected active source, reserve the unfinished slot and version number, and preserve intentional retry behavior. Use a narrow snapshot-preserving assignment creation path and clone semester and assignment fields.
- Adjust `DocumentService`, relevant Form Requests and Blade views to copy permitted ordinary PDFs to owner-specific paths, surface missing source files and require fresh SK/date and URL evidence under the approved rule. Include compensated failed copies and draft-only replacement. Apply approved year validation via shared readiness and keep current checks at submission, approval and publication.
- Integrate `CurriculumSubmissionService`, `CurriculumReviewService`, `CurriculumPublicationService` and `CurriculumHistoryService` with the new workflow while preserving legacy review records and public endpoints. Reuse the 14B lineage and slot fields. Add the approved ordinary-update reason and update kind when the dedicated workflow needs them.

**Acceptance and coverage**

- One draft can start from the current publication. Its child rows, private paths and timestamps belong to the new version, and snapshots stay byte-for-byte equivalent in their stored identity fields even after changed course masters. Source structure, SK, documents and histories remain accessible.
- Exercise metadata validation, replay/stale source, double draft, clone rollback after partial file copy or audit failure, physical absence of old SK in the draft, replacement isolation and every lifecycle transition. Confirm publication switches the single active version and preserves archived public and authorized private content. Extend snapshot, semester, document, publication, workflow side effect and public integration suites.

## 14D — Monev cycles and obligations

**Implementation**

- Add `monev_cycles` and `monev_obligations` with exact dates, unique cycle/kind and opening curriculum relationships. Add nullable curriculum cycle and obligation references after the tables exist. Restrict historical deletions and enforce same-Prodi associations. Add an open-cycle uniqueness guard if verified on both engines.
- Create cycle and obligation services. Use the existing publication transaction for initial/reconstruction activation and for associating minor and ordinary publications to the open cycle. Keep unresolved legacy attribution explicit. Respect the approved handling of reconstruction verification/publication ordering. Update the schedule projection in `CurriculumMonitoringService` behind the coordinated cutover, with a safe presentation for unresolved dates. Keep the new dispatch path inactive until 14F and cutover.

**Acceptance and coverage**

- Approved behavior covers initial publication, ordinary updates, minor updates, reconstruction, late publications and publication rollback. Schedule uses WITA and +2/+4 no-overflow calendar arithmetic. Freeze time for due day, one day before/after, leap day, timezone disagreement and overdue handling. Verify anchor preservation, exact once-only cycle creation and historical obligation links.
- Unresolved legacy rows remain readable and appear on a resolution report. Backfill reruns preserve prior attributions and do not invent dates.

## 14E — Private report submission and verification

**Implementation**

- Add immutable submission attempts and one decision per attempt, using additive migrations with sequence, replay and unique verification constraints. Implement models, policies, Form Requests, Admin Prodi endpoints and University Admin queue, detail, download and decision endpoints within existing application directories. Use the private documents disk, validated owner paths and append-only files. Keep retention and file counts aligned with stakeholder approval.
- Integrate obligation selection and report history into the workspace. Use `AuditLog` and Notification Center records in the report mutation transaction. Enforce the verified-report prerequisite at publication for Monev-linked versions. Apply closure semantics explicitly if both verification and publication are needed.

**Acceptance and coverage**

- Both obligation types support authorized first submission, revision, resubmission and verification. Preserve every attempt and decision plus audit/notification data. File and DB failures leave consistent state. Race two verifiers, retry upload with matching and stale keys, and verify exact attempt identity. Verification leaves academic fields and publication state untouched.
- Cover inactive users and units, wrong Prodi/Faculty, unauthorized roles, guessed IDs, invalid nesting, path validation, MIME/extension/size, missing-file responses, escaping and CSRF. Public requests cannot obtain report data or bytes.

## 14F — Notifications and role progress

**Implementation**

- Add a delivery ledger with unique obligation/recipient identity. Integrate legacy delivery backfill, preserve old messages and senders, and centralize the application cutover in the existing `SendMonevReminders` entry point and `MonevReminderService`. Retain daily 08:00 WITA. Integrate report events and new authorized targets in `NotificationTargetResolver` and Notification Center views as needed.
- Extend `FacultyCompletenessService` and role dashboard/monitoring queries and views with scoped report progress where appropriate. Preserve independent manual reminder/cooldown behavior. Update the sidebar, shared badges and responsive pages. Keep public monitoring limited to eligible schedule data.

**Acceptance and coverage**

- A scheduler retry or concurrent worker never duplicates a delivery. A verified obligation is skipped, including a permitted early verification, and a minor publication does not create a duplicate due event. Catch-up, expired/closed cycles, role changes, stale links, no eligible recipient, exact legacy dedup and notification rollback have deterministic tests.
- LPMPP, Kaprodi, Faculty Admin and Admin Prodi see only appropriate data and actions. Private notes and files do not enter public monitoring or message payloads. Existing Faculty reminders continue to work with the rolling 24-hour cooldown. Test pre/post-cutover scheduler registration using the isolated console path.

## 14G — Integrated validation and production upgrade rehearsal

- Keep default PHPUnit on uncached SQLite `:memory:` through `tests/TestCase.php` and existing test configuration. Extend `ReleaseUpgradeRehearsalTest`, `Phase12IntegrationTest`, isolation/security tests and the closest workflow suites. Use existing factories and frozen time. Test browser actions only through the guarded QA HTTP runtime. Verify effective DB identity, cache, private disk and log paths before mutation. Use the isolated console for schedule/route inspection. Record physical SQLite hash and private storage fingerprints before and after any runtime QA, and stop the run if they diverge.
- Extend `tests/mysql-concurrency.php` or its guarded opt-in coverage. Use a disposable loopback server with verified engine, data directory, port and random database. Exercise MariaDB 10.11.19 with InnoDB and MySQL 8.0.30 for compatibility. Run first create vs first create, same/different update starts, clone vs publication, coincident verification/upload/reminder and reconstruction vs scheduled delivery with independent connections and demonstrated overlap. Recheck prior publication, manual reminder and rollback scenarios. Use both migration-from-empty and migration-from-`v1.3.0-workflow` fixtures. Record results by engine without changing PHPUnit's isolation rules.
- Rehearse the upgrade on synthetic production-shaped fixtures, including the observed published plus revision state and every legacy exception. Capture originals using ID, status, timestamp, relationship, review/audit, delivery and private byte fingerprints. Measure migration/backfill steps and writer pause, verify engine constraints and the exception report, interrupt and safely resume backfill, and rehearse backup restore plus forward recovery on a disposable environment. Check public and internal reads before and after, plus WITA date/session behavior.
- Run focused tests as changes land, then the full guarded suite, Pint on changed PHP, whitespace checks and representative responsive role smoke tests. Compare results with the recorded 818 / 8,920 baseline and explain any intentional change in behavioral coverage. Inspect the release asset path and build only when relevant to changed files.

**Acceptance** — Targeted and full regressions pass. Both required engine rehearsals produce recorded results and exercise real contention. Legacy IDs, history and private bytes match the inventory. Stopping or retrying migrations keeps data consistent, and restoration is demonstrated. Development integrity and existing isolation protections are verified.

## 14H — Release readiness and operator handoff

- Record approved requirements and update canonical PRD, flow, permissions, schema, UI, sitemap, technical and deployment documentation only after architecture approval and implemented behavior are available. Provide a cPanel runbook for PHP/engine and upload-limit verification, public document root, persistent private storage, backups and restore, APP_KEY preservation, required cache/asset handling and one cron entry. Include additive migration order, launch controls, unresolved-data handling and exact stop conditions.
- Plan to pause web mutations and scheduler, inventory and back up database/files/config as a consistent set, apply and verify additive schema and backfill, and activate the compatible application and new scheduler path together. Verify pending migrations, permissions, queue counts, expected delivery exclusions and fallback for unresolved Prodi before reopening writes. Rehearse a code rollback with writes paused and additions retained. After Phase 14 writes, maintain those records/files and use a rehearsed forward fix or a coordinated restore with explicit handling of post-backup changes. Do not use schema-down operations that discard report history in live recovery.
- Obtain operator evidence for current-release role smoke and actual scheduled execution, which are pending in the brief. Prepare release smoke for anonymous public/PDF/private denial, Admin Prodi initial/update/report, Kaprodi review, Faculty scope/manual reminder, University Admin verification/publication, Notifications, historical bytes and scheduler execution at 08:00 WITA. Keep checks non-destructive where possible and use approved records for any production writes.

**Release readiness** — Stakeholder policy sign-off, successful 14G evidence, rehearsed rollback/restore, acceptable unresolved-data handling, passing security and platform checks, live verification responsibilities, release window and separate operator approval are all required. 14H prepares handoff and explicit go/no-go. Any commit, tag, push, merge or production deployment follows separate authorization.

## Explicit exclusions

- Phase 14A consists of static review and these two documents. No feature implementation, migration execution, database changes, scheduler execution, dependency/configuration changes or production access are part of this phase.
- No curriculum master table, destructive history rewrite, implicit SK reuse, automatic academic publication through report verification, private report public links or new user role are in the proposed scope.
- No live data import, reseed, wipe, destructive migration reset or weakening of test/QA isolation. Use synthetic or separately authorized sanitized rehearsal data. No new report formats, extra recipients, repeated reminder cadence, deletion workflow or academic gate without stakeholder agreement.
