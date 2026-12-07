# Phase 14D — Monev Cycles and Obligations

Phase 14D gives each resolved Prodi a persistent schedule independent of the currently published curriculum. An initial publication can establish the schedule in the publication transaction. Regular updates retain their existing workflow. Admin Prodi can link Minor and Reconstruction drafts to a current obligation before review. Publication of classified Monev work is blocked until Phase 14E can establish report verification. [Approved business rules](PHASE-14-BUSINESS-RULES.md)

## Dates and identity

| Value | Meaning |
| --- | --- |
| `ratified_at` | Official calendar date associated with one version's SK. |
| `published_at` | Timestamp at which a version becomes the active academic publication. Existing audit history records the responsible actor. |
| `year` and `effective_year` | Tahun Perbaikan and Tahun Berlaku. Each can differ and repeat across versions. Version number identifies the academic version. |
| `anchor_on` | Ratification date copied from the cycle's opening curriculum. It remains fixed through Regular and Minor updates. |
| `due_on` | Calendar anniversary of the anchor. Minor is two years later and Reconstruction is four years later. |
| Activity completion and report verification | Distinct future events supported by report evidence and a verifier decision. For Reconstruction, the verified report and academic publication together establish completion. |

The application compares date-only values in Asia/Makassar. A deadline is reached at 00:00 WITA on the due day. Adding calendar years clamps 29 February to 28 February where the target year lacks 29 February, matching the existing no-overflow rule. A 29 February 2024 anchor gives 28 February 2026 and 29 February 2028. The database stores calendar fields as `DATE`. SQL session time zones and academic year edits have no role in these calculations.

The reconstruction successor uses its own ratification date after verified completion and publication. If ratification predates late publication, the successor keeps that exact date. The successor's first deadline may already be past when the cycle opens. For example, a 29 February 2028 ratification published on 1 March 2031 gives a 28 February 2030 Minor deadline. The publication timestamp identifies the proposed closure event and the ratification date drives the resulting schedule.

## Schema and write paths

| Record | Fields and constraints |
| --- | --- |
| `monev_cycles` | PK, Prodi FK, unique anchor curriculum, `anchor_on`, nullable `closed_at`, generated `current_slot` and timestamps. Composite FK `(study_program_id, anchor_curriculum_id)` references the matching Prodi and curriculum. The generated slot is 1 for open cycles and null for closed ones. Its Prodi-scoped unique index permits multiple historical cycles. |
| `monev_obligations` | PK, cycle FK, explicit Minor or Reconstruction type, immutable scheduled `due_on` and timestamps. A unique `(monev_cycle_id, type)` constraint gives each present obligation a durable identity. The initializer and migration create both obligations atomically. |
| `curricula.monev_obligation_id` | Nullable indexed FK with restrictive deletion. The update service validates Prodi, current cycle and matching obligation type. The academic version model protects the association from ordinary editing. Multiple drafts over time can reference one obligation without imposing a universal report-to-version mapping. |

Cycle and obligation relationships retain historical references. The archive transition updates academic status while the anchor and obligation IDs remain readable. Regular versions have no obligation link. Current cycle identity resolves from Prodi, so a separate cycle FK on every curriculum version and a curriculum master table are unnecessary. Date and identity immutability are enforced on model writes. Raw SQL is reserved for migration and isolated integrity validation.

Publication locks the actor, then the Study Program, then the target and current curriculum rows in ID order. The initializer reuses the Prodi lock, rechecks the persisted candidate and history, and creates the cycle and obligations in the same transaction. A repeat for the same current opening version returns the existing cycle. Errors roll back publication, cycle, obligations, audit and notifications together. Update creation locks actor, Prodi and curriculum versions in the same order, then validates the obligation while the Prodi lock is held. Future report verification and rollover must use the same parent mutex before report, cycle or obligation mutations.

Minor and Reconstruction draft creation require the associated open obligation. Invalid, closed, unrelated and mismatched references are rejected. There is no due-day prerequisite, so report-free preparation can proceed early. Legacy classified drafts keep their type, lineage and empty obligation link. They can continue academic preparation and review. LPMPP needs an audited way to link them to an eligible obligation before verified publication. A Regular update and an ordinary initial publication remain available through the existing approval flow.

The runtime gate rejects both linked and unlinked classified Monev publication before archive or publication side effects. The reconstruction transition planner validates the published candidate, decree date, Prodi, open cycle and Reconstruction link. It produces the proposed closure time and successor dates without a runtime closure writer. Isolated tests exercise closure and successor records with synthetic data. Phase 14E must validate real report evidence and atomically apply the transition in the publication transaction.

## Obligation status contract

Phase 14D derives only calendar status, displayed as **Belum Jatuh Tempo** or **Sudah Jatuh Tempo**. Phase 14E can derive **Menunggu Laporan**, **Menunggu Verifikasi**, **Perlu Revisi** and **Terverifikasi** from actual obligation-scoped attempts and decisions. Keep publication status on the curriculum and derive **Selesai** from the approved completion rules. A verified Minor report can close the obligation without academic changes. A Minor academic version needs its own ratification evidence and verified report before publication and keeps the current anchor. Reconstruction needs both verified reporting and the publication associated with the prior cycle's Reconstruction obligation. Report submissions can be early or late without a reminder. Preserve the distinct timestamps and historical attempts. Recurring Minor obligations within the same cycle require a separate approved rule.

## Legacy upgrade and operator resolution

The additive migration recognizes a candidate only when exactly one curriculum has evidence of publication or an anomalous historical status. That record must be currently published, have a publication timestamp, have no archive timestamp, source lineage or classified update type, and have an exact valid ratification date and an SK document record. The SK check follows the application's record-based evidence convention. It does not inspect private PDF bytes or external URLs. Date strings must represent a calendar date in the existing permitted range of 1000–9995. Repeated migration runs preserve an existing cycle. The backfill writes only new Monev records.

| Legacy case | Result |
| --- | --- |
| No curricula or unpublished initial work | Wait for an eligible initial publication. |
| One reliably evidenced initial publication | Create one cycle and two obligations. The record's ID and version number play no role in deciding that it opened a cycle. |
| Published plus revision | Backfill if the published row qualifies and the revision has no publication/archive evidence. The pattern alone is insufficient. |
| Multiple archival/publication records or archive-only history | Await LPMPP review. |
| Missing, malformed or unsupported ratification evidence | Await LPMPP confirmation of the date, decree and publication. |
| Classified publication with uncertain lineage or unknown historic status | Await LPMPP review of the publication sequence and classification. |
| Grandfathered unfinished-version conflicts | Preserve Phase 14B guards. Purely unfinished conflicts do not disqualify a separately evidenced opening curriculum. |
| Phase 14C draft without link | Keep the relationship empty. Preserve workflow and history, and hold classified publication pending linkage and verified evidence. |

The scoped read view derives the unresolved reason from stored history and preserves the original records for investigation. There is no guarantee that production's reported published-plus-revision case qualifies. LPMPP should gather the exact Prodi and version IDs, original SK, recorded publication and audit evidence, and verified chronology with the data owner. A future resolution workflow must restrict writes to authorized LPMPP personnel, confirm scope and source, require the exact confirmed date and an explicit reason, and atomically audit the actor, evidence and resulting schedule. An existing cycle requires a separately reviewed correction and reconciliation of its obligations, reports and deliveries. Raw database edits are outside the operator workflow.

InnoDB DDL may survive a migration failure. Table, column, index and constraint creation is guarded for retry. Backfill commits by Prodi under its lock. A failure writing either obligation rolls back that Prodi's cycle. Rehearse rollback using a disposable copy. Down removes only Phase 14D's linkage and schedule data, so later rollout operators should preserve backups and assess the loss before rollback.

## Authorization and workspace

`MonevCyclePolicy` protects the named internal route. Active Admin Prodi and Kaprodi can read their assigned Prodi. Active Faculty Admins can read active Prodi of their assigned active Faculty. Active University Admins can read every Prodi. Admin Prodi chooses a current obligation only within the already authorized update flow. Existing Kaprodi review and University Admin publication roles remain in force. Cycle anchor editing and report actions have no route. Public pages retain their existing eligibility and expose no internal resolution guidance.

The Admin Prodi workspace shows opening version, anchor and deadlines, or LPMPP guidance. Its version-history table labels the existing per-version estimate separately. The update form lists the current cycle's two obligations. The internal history link preserves access to closed cycles and shows linked obligation details on academic versions. No upload or verification action is present.

## Phase 14F integration map

| Existing path | Phase 14D behavior and Phase 14F integration |
| --- | --- |
| `CurriculumMonitoringService::schedule` and `withCurrentCurriculum` | The only runtime legacy formula is `ratified_at +2/+4`. Retain the active academic version as a display record. At cutover, project persisted current obligations, dates and report progress. Handle unresolved cycles explicitly. |
| Public homepage and `PublicCurriculumMonitoringController`, `public/monitoring`, `components/monitoring-table` | Use current published legacy dates and existing active Prodi/Faculty eligibility. Move eligible schedules to persistent deadlines at cutover. |
| `public/curricula/show` and `components/monitoring-status` | Renders a legacy per-version schedule even on archive detail. Phase 14F must distinguish current cycle information from historical version dates with no private report metadata. |
| `InternalCurriculumMonitoringController`, `internal/monitoring` | University monitoring uses the shared legacy badge and publication reader. Keep scoped access when adding obligation calendars and progress. |
| Faculty dashboard, `DashboardService::faculty`, Faculty monitoring index/detail | Faculty dashboard uses the shared table. Monitoring pages display the badge on current publication and obtain completeness from `FacultyCompletenessService`. Add scoped cycle projections and preserve the distinct manual completeness reminder logic. |
| Admin Prodi workspace history, Prodi/Kaprodi/University dashboards | The workspace history table keeps per-version compatibility dates beside the new summary. Prodi and Kaprodi dashboard panels and the University dashboard summarize academic workflow. Add role-appropriate obligation progress at cutover. |
| `SendMonevReminders`, `MonevReminderService`, `routes/console.php` | Daily 08:00 WITA and overlap protection remain. Active Prodi/Faculty and active scoped Admin Prodi, Kaprodi and Faculty Admin recipients remain. Legacy dedup checks recipient, notification type and curriculum ID in JSON under the Prodi lock. Phase 14F needs a unique obligation/recipient delivery ledger, justified legacy attribution, skip-on-completion behavior and retry handling. |
| `NotificationController`, `NotificationTargetResolver` and Notification Center | Notifications remain owner-scoped. Automatic Monev targets curriculum history or Faculty monitoring using the stored curriculum ID. Keep legacy text/read state and validate current scope for new obligation targets. |

After a Regular publication, the old compatibility calculation may use a later ratification date than the stored cycle. The new internal cycle page explains the legacy reminder source. The release must coordinate the reader and writer cutover to avoid presenting a legacy estimate as the obligation deadline.

## Validation evidence

| Check | Result |
| --- | --- |
| Isolated Phase 14D, Phase 14B/C and release-upgrade tests | 12 Phase 14D tests and 158 assertions passed. The combined run passed 39 tests and 410 assertions. Covers publication rollback, exact dates, matching and stale links, role scope, migration and historical transitions. |
| Full isolated PHPUnit | 856 tests and 9,344 assertions passed. The Phase 14C baseline was 844 tests and 9,182 assertions, an increase of 12 tests and 162 assertions. Includes curriculum creation, review, publication, snapshots, private documents, authorization, Faculty monitoring, Monev and Notification Center. |
| SQLite | Phase 14C upgrade, down, retry and an injected second-obligation failure passed. Foreign-key checks passed. |
| MySQL 8.0.30 | Passed guarded migration and contention harness. Three simultaneous wait rows were seen for the key cycle, publication race and linked update scenarios. |
| MariaDB 10.11.19 | Passed guarded migration and contention with the Laravel MariaDB and Laravel MySQL drivers. Each driver observed two simultaneous waiters in the three new contention scenarios and exercised failure recovery, rollback, WITA calculations with a separate WIB SQL session, and full disposable migration reset. |
| Browser and frontend | Passed guarded Chromium at 360, 1024 and 1440 px on synthetic SQLite and private disks. Verified exact dates, LPMPP guidance, scoped cycle detail, linked Minor draft, mismatched selection rejection, active/pending layout, and the full Regular review and publication flow. Existing static assets serve the changed Blade views. Vite entry points are outside the change. |
| Tooling | Laravel Pint and Git whitespace checks. PHPUnit isolation checks exercised forced testing configuration, in-memory SQLite and cache rejection. Browser and console used the existing guarded bootstrap. |

The initial normal SQLite SHA-256 was `cc2157a57092c80a756d2270168dd8b681acbb652a0a8b3d6f628222fffbdccd`. The before and after manifests matched the physical file, schema and all 19 table fingerprints. SQLite integrity and foreign-key checks passed. Inventories and hashes matched for 35 private documents, six other private files and two quarantined files. Evidence is stored in the ignored `storage/logs/phase14d-integrity/` directory.

## Phase 14E prerequisites and release restriction

Use real report attempts and immutable verification decisions keyed by obligation. Add authorized legacy linking and anchor resolution, report-without-academic-change handling for Minor, and a publication gate that validates the approved report under lock. Test retries and reconstruction rollover with both real verified evidence and eligible publication. Confirm aggregate attachment/request limits, retirement of open Minor work when a reconstruction supersedes its cycle, and correction procedures before implementing their business policy. Phase 14F owns reminder integration and delivery deduplication.

Phase 14D is local development only. The production baseline remains `v1.3.0-workflow` at `95445d5b0986de9e22e6b4b038606d321fc5432d`. Production rollout requires the dependent implementation phases and explicit release approval. Phase 14E requires separate authorization.
