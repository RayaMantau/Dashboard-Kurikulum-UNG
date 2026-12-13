# Phase 14 — Implementation Plan

## 14H.1 — local preparation complete

14A–14G are complete. The [combined freeze and handoff](PHASE-14H-COMBINED-RELEASE-READINESS.md) carries forward all 19 Phase 14 rules. Phase 14H.2 awaits owner-assisted inspection authorization, including anchor, reminder, upload and scheduler evidence. Phase 16 remains NO-GO.

Phase 14A supplies the architecture review. Local implementation is authorized through Phase 14E. Use the approved [Phase 14 business rules](PHASE-14-BUSINESS-RULES.md) for year semantics, minor cycle carry-forward, report timing, evidence and report access. Preserve the production release lineage from `v1.3.0-workflow` at `95445d5`. [Architecture review](PHASE-14A-ARCHITECTURE-REVIEW.md)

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

Build cycle identity before report endpoints so reporting has a durable obligation to target. Switch the reminder reader/writer after verification is available so the sender can enforce completion suppression from its first run. Block Monev publication in 14D until 14E can validate a real verified report. Keep draft preparation, submission and Kaprodi review available before verification. Enable interdependent features together after 14G. Phase 14B must not be released independently before the replacement update workflow is ready.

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

- Persist one open cycle per Prodi and two exact-date obligations per cycle. Store the opening curriculum and the nullable curriculum-to-obligation reference. Carry current identity across ordinary academic versions without storing a cycle ID on every version.
- Anchor on exact ratification dates with decree and publication evidence. Resolve the single unambiguous opening record on upgrade. Preserve unclear history and require authorized, audited resolution before assigning a cycle.
- Initialize atomically in the initial publication transaction. Allow linked draft preparation and review before verification. Keep classified publications blocked pending Phase 14E, including legacy classified drafts without an obligation link.
- Prepare the academic transition for verified reconstruction rollover. Keep public, reminder and dashboard projections on the existing compatibility path pending 14F. [Phase 14D validation](PHASE-14D-VALIDATION.md)

## 14E — Private report submission and verification

The local workflow uses append-only attempts, PDF metadata and immutable decisions. The expected predecessor helps reject replayed uploads. Publication consumes only the current, compatible verification and records the exact version. Reconstruction completes the old obligation and opens the next cycle atomically. BR-14-13 makes completion of Minor on that cycle a publication prerequisite. [Phase 14E validation](PHASE-14E-VALIDATION.md)

## 14F — Notifications and role progress

**Implementation**

- `MonevReminderService` uses the unique obligation/event/recipient ledger and runs from the existing command at 08:00 WITA. It reconciles exact notices at dispatch time and holds ambiguous deliveries for review. Phase 14E event notifications retain their scoped links.
- All role dashboards and Faculty completeness use the shared progress projection. Public monitoring reads the cycle schedule. The Faculty manual reminder contract stays independent.
- LPMPP can initialize a historical cycle with supported same-Prodi evidence, explicit confirmation and an atomic audit record. [Phase 14F validation](PHASE-14F-VALIDATION.md)

**Acceptance and coverage**

- A scheduler retry or concurrent worker never duplicates a delivery. A verified obligation is skipped, including a permitted early verification, and a minor publication does not create a duplicate due event. Catch-up, expired/closed cycles, role changes, stale links, no eligible recipient, exact legacy dedup and notification rollback have deterministic tests.
- LPMPP, Kaprodi, Faculty Admin and Admin Prodi see only appropriate data and actions. Private notes and files do not enter public monitoring or message payloads. Existing Faculty reminders continue to work with the rolling 24-hour cooldown. Test pre/post-cutover scheduler registration using the isolated console path.

## 14G — Integrated validation and production upgrade rehearsal

- Apply BR-14-13 through BR-14-19. Record revocations and reconciliation decisions as separate evidence, preserve approved academic work and historical notifications, and document restricted cases for owner review. [Business rules](PHASE-14-BUSINESS-RULES.md)

- Keep default PHPUnit on uncached SQLite `:memory:` through `tests/TestCase.php` and existing test configuration. Extend `ReleaseUpgradeRehearsalTest`, `Phase12IntegrationTest`, isolation/security tests and the closest workflow suites. Use existing factories and frozen time. Test browser actions only through the guarded QA HTTP runtime. Verify effective DB identity, cache, private disk and log paths before mutation. Use the isolated console for schedule/route inspection. Record physical SQLite hash and private storage fingerprints before and after any runtime QA, and stop the run if they diverge.
- Extend `tests/mysql-concurrency.php` or its guarded opt-in coverage. Use a disposable loopback server with verified engine, data directory, port and random database. Exercise MariaDB 10.11.19 with InnoDB and MySQL 8.0.30 for compatibility. Run first create vs first create, same/different update starts, clone vs publication, coincident verification/upload/reminder and reconstruction vs scheduled delivery with independent connections and demonstrated overlap. Recheck prior publication, manual reminder and rollback scenarios. Use both migration-from-empty and migration-from-`v1.3.0-workflow` fixtures. Record results by engine without changing PHPUnit's isolation rules.
- Rehearse the upgrade on synthetic production-shaped fixtures, including the observed published plus revision state and every legacy exception. Capture originals using ID, status, timestamp, relationship, review/audit, delivery and private byte fingerprints. Measure migration/backfill steps and writer pause, verify engine constraints and the exception report, interrupt and safely resume backfill, and rehearse backup restore plus forward recovery on a disposable environment. Check public and internal reads before and after, plus WITA date/session behavior.
- Run focused tests as changes land, then the full guarded suite, Pint on changed PHP, whitespace checks and responsive role smoke tests. Compare results with the Phase 14F baseline of 878 tests and 9,824 assertions. Build and inspect the release assets and manifests. [Validation](PHASE-14G-VALIDATION.md) · [Upgrade rehearsal](PHASE-14G-UPGRADE-REHEARSAL.md)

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
