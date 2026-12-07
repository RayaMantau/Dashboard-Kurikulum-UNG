# Phase 14F — Reminders & Progress Monitoring

Phase 14F targets local development on `phase14f-monev-reminders-monitoring`, based on Phase 14E commit `fa69e48`. The authorized production baseline in the brief is `v1.3.0-workflow` at `95445d5b0986de9e22e6b4b038606d321fc5432d`. Production was outside the validation scope. [Approved rules](PHASE-14-BUSINESS-RULES.md)

Status for local development: **COMPLETE**. Production and Phase 14G require separate authorization.

## Deadline-reader audit

| Reader | Phase 14F source and behavior |
| --- | --- |
| `SendMonevReminders`, console schedule and `MonevReminderService` | Read `monev_cycles.current_slot` and `monev_obligations.due_on`, then check reports, completion and active assignments in the write transaction. The old `CurriculumMonitoringService::schedule()` reader was removed. |
| University Admin dashboard and monitoring | Current-obligation metrics from the shared projection. Scope is active Prodi and Faculties for dashboard counts and filter drill-down. The Phase 14E verification queue remains available. |
| Faculty dashboard, completeness list and detail | Current cycle and obligations are loaded in batches within Faculty scope. Filters combine with the existing completeness filters. Existing manual curriculum reminders retain target eligibility, cooldown and audit semantics. |
| Admin Prodi dashboard, workspace and history | Show the same current anchor, Minor and Reconstruction progress. History links open an explicitly associated obligation. Report upload and resubmission retain Phase 14E authorization. |
| Kaprodi dashboard, review queue and review detail | Show current-cycle progress and the linked obligation for classified updates. Approved work indicates whether report verification or academic publication is pending. |
| Public homepage, compatibility monitoring URL and curriculum detail | Published versions use the current stored cycle. Archived detail uses a directly recorded anchor or linked cycle when available. Unknown schedules display a neutral label. Public badges give calendar-period information. |
| Report detail, cycle history, verification and publication services | Continue reading Phase 14D/E obligation, attempt, verification and completion evidence. The Phase 14E publication gate, exact evidence link and rollover remain in force. |
| Curriculum forms, academic summaries and SK checks | Retain academic ratification metadata, year fields and private SK evidence. Calendar offsets are computed when a cycle is created, from its opening SK date. |

## Projection and monitoring

`MonevProgressService` batches current cycles, obligations, latest reports, decisions, completion and academic update status. `MonevObligation` derives calendar, report and completion states separately. An overdue report can still await verification. A verified improvement waits for publication until the completion row exists. A verified no-change Minor has its own persisted completion. Closed cycles and their evidence remain readable.

University counts cover current Minor and Reconstruction obligations, missing due reports, pending verification, revision, verified reports awaiting publication, completed current obligations and overdue incomplete obligations. They count obligations. The unresolved total counts active Prodi with publication history and no current cycle. Type, lifecycle and overdue totals can overlap. Historical closed completions remain in cycle history. A Prodi that has only initial draft work has no schedule. Public monitoring exposes the existing academic information and calendar-period labels while reports, file paths, decisions, revision reasons, audit and internal resolution details stay private.

The Faculty list and detail retain Phase 12 readiness and manual reminders alongside both academic years, version, calendar and report progress. The Admin Prodi workspace keeps published and unfinished academic versions separate. The Kaprodi review controls stay limited to academic review. The University Admin dashboard links to filtered monitoring and the existing verification queue.

## Scheduler, delivery identity and legacy records

The existing command remains `curriculum:send-monev-reminders`. Laravel registers it daily at 08:00 Asia/Makassar, with existing overlap protection and the same `schedule:run` cron integration. The sender checks obligations due today or earlier on the WITA calendar. A current published curriculum, open cycle, active Prodi and Faculty, and absence of any report attempt and completion are required. A revision continues through Phase 14E event notifications. Eligible recipients are active Admin Prodi and Kaprodi assigned to the Prodi and active Admin Fakultas assigned to its Faculty. A conflicting Faculty assignment on a Prodi role is excluded. LPMPP receives existing report submission events. Accounts that become eligible after candidate collection are checked on the next run.

The additive ledger uses a primary key of obligation, event and recipient, plus a unique notification ID. Foreign keys retain delivery correspondence. An in-app notification and its delivery row commit together. Notifications include Prodi, obligation, type and due date for the scoped link, with report evidence kept behind the report policy. Existing manual reminders use their existing event types and rolling cooldown.

Legacy messages keep their original IDs, recipients, payloads, audit history and read flags. On dispatch, a historical notice can be linked when its type, exact version and Prodi scope, and stored deadline match. The version must be the opening anchor or be explicitly linked to the obligation. A notice clearly predating the previous closure cannot suppress a successor obligation. For ambiguous notices associated with the Prodi, the sender withholds that recipient/type for the current cycle and reports the count in command output. This conservative decision can withhold a valid catch-up notice until the history is reconciled. It creates no fabricated ledger entry. There is no bulk rewrite or inference from version order. Exact obligation notices also allow ledger recovery during disposable rollback and retry rehearsal. The oldest matching row supplies the link when multiple historical messages exist.

New messages open scoped obligation detail. Read/unread state and old Faculty-monitoring and curriculum-history targets are preserved. The resolver checks ownership and current policy, and the destination validates nested IDs again.

## Historical cycle resolution

An active University Admin may select an initial opening curriculum within an active Prodi and Faculty, enter the exact supported SK date, provide a reason and attest to the evidence. Eligible evidence includes a same-Prodi published or archived opening version with an SK record and publication history, one current published version, coherent archive chronology, and no recorded earlier publication or subsequent classified Reconstruction in the candidate history. Missing evidence, archived-only programs, established cycles and conflicting histories require separate action. The workflow uses exact stored academic evidence and the operator's attestation. It creates the cycle, two obligations and one audit entry in the same transaction. It does not change academic lifecycle, report evidence or file bytes. [Permissions](PERMISSIONS.md)

## Migration and locking

Migration `2026_12_08_061429_create_monev_reminder_deliveries_table.php` is additive. Its named foreign keys and unique notification index can be completed on retry after partially applied InnoDB DDL. SQLite creates the FK constraints with the table. Disposable rollback drops the ledger and retains the notification rows. Production recovery after writes requires a coordinated backup restore or a forward repair.

The scheduler takes ordered shared locks on candidate recipients and then the Faculty, takes the existing exclusive Prodi mutex, and reads current cycle, obligation, report and completion evidence. This follows actor and Faculty before Prodi. The manual sender only reads its recipient assignments and uses shared locks there, with its existing exclusive actor, Faculty and Prodi serialization. Report submission, verification, publication and resolution retain their existing actor/Prodi ordering. The scheduler rechecks scope after acquiring locks and retries transient conflicts with the transaction boundary intact. There is no external message transport in this implementation. On a race, a successful reminder represents eligibility at its own commit order. A later report does not rewrite that historical notice.

## Validation

| Validation | Evidence |
| --- | --- |
| Targeted PHPUnit | 335 tests and 2,988 assertions passed across Phase 14 regression, reminder, monitoring, authorization, Notification Center and isolation coverage. |
| Full PHPUnit | 878 tests and 9,824 assertions passed. Phase 14E baseline was 868 tests and 9,598 assertions. Existing ratification-based fixtures now initialize real cycles; a draft continues to have no schedule. |
| SQLite upgrade | Phase 14E upgrade with the ledger addition, release-upgrade regressions, ledger rollback and retry, notification preservation, durable duplicate constraint, and audit/notification failure rollback passed. |
| Existing engine harness | MySQL 8.0.30 and MariaDB 10.11.19 using both drivers passed fresh migration, legacy upgrades, injected Phase 14F foreign-key DDL failure and retry, concurrent scheduler delivery, prior Phase 14 contention regressions, and full disposable migration reset. |
| MySQL 8.0.30 | Independent worker contention verified using `performance_schema.data_lock_waits`. |
| MariaDB 10.11.19 | Independent worker contention verified using InnoDB wait tables with both the Laravel MariaDB and MySQL drivers. |
| Guarded Chromium | Passed at 360, 1024 and 1440 px. Covered all role dashboards, Faculty filters and detail, Admin Prodi workspace, Kaprodi review, LPMPP verification and resolution, Notification Center, public monitoring, status presentation, authorized historical PDF download and cross-Prodi denial. An expanded run reached its watchdog. Its guarded history and public segment passed on retry. |
| Vite, Pint and whitespace | Vite 8.3.8 exited 0. The existing optional font-fallback advisory remained. Pint and Git whitespace checks passed. |
| Integrity | The before/after manifests matched the development SQLite SHA-256 `cc2157a57092c80a756d2270168dd8b681acbb652a0a8b3d6f628222fffbdccd`, the schema, all 19 table fingerprints, and inventories and byte hashes for 35 private documents, six other private files and two quarantine files. SQLite integrity and foreign-key checks passed. |

The additional staged races used loopback servers with verified disposable data directories and random schemas. Each engine/driver measured two independent waiters for scheduler versus scheduler, followed by one waiting worker for each mutation-versus-scheduler race, duplicate ledger insertion and concurrent historical initialization. Polling detected waiters about 135–210 ms after sampling began. These are observation times. The holder released only after the expected wait rows appeared.

| Race | Observed outcome across MySQL and both MariaDB drivers |
| --- | --- |
| Two scheduler executions | One created two due notices, the other created zero. Each obligation/recipient had one delivery row. |
| Scheduler vs submission or verification | The other obligation received the one eligible notice. The submitted or reviewed obligation received zero. |
| Scheduler vs Minor completion and Minor publication | Reconstruction was still due on its original cycle. The completed Minor received zero upload notices. |
| Scheduler vs Reconstruction publication | The earlier cycle closed with completion evidence. Two already-due successor obligations received independent deliveries. |
| Recipient deactivation | Deactivation committed first. The later scheduler transaction created zero notices. |
| Two historical resolution attempts | One cycle and its obligations were committed. The second request rechecked under the mutex and rejected initialization. |
| Duplicate ledger insert | The waiting insert hit the database unique key and its extra notice rolled back. One delivery and one notice remained. |

WITA midnight and leap-day cases also ran with the SQL session at `+07:00`. SQL session time did not affect the obligation date comparisons. Browser QA used guarded HTTP and console bootstrap, and generated PDF fixtures. Logs and screenshots are stored in ignored `storage/logs/phase14f-integrity/`. The normal scheduler and development database were outside these runtime runs.

## Institutional decisions and handoff

- **Open Minor before Reconstruction.** The current restriction remains in force. Waivers, auto-completion and exception authority require policy approval.
- **Verified evidence correction or revocation.** Existing attempts and decisions remain immutable. A correction process needs approved authority and evidence rules.
- **Historical evidence retention.** The application preserves report bytes and delivery history. Retention periods and disposal approval remain pending.
- **Archived-only recovery and established-cycle correction.** The historical initializer does not reactivate archived curricula or replace existing cycles. Both workflows need separate rules.
- **Legacy approved/submitted updates with incomplete linkage.** Preserve the publication gate and the existing review requirements. Cases without trustworthy linkage need LPMPP review. Phase 14B academic conflicts are separate.
- **Ambiguous legacy reminders.** Withheld combinations require review before any release override or reconciliation.

Phase 14G may begin only after explicit authorization. Its prerequisites include owner review of these limitations, an integrated upgrade and matched restore rehearsal, reconciliation of legacy cases, and an operator-reviewed production cutover plan. Production also requires effective web-SAPI upload limits and proxy/body overhead, temp-space and private-storage confirmation, plus a separate release decision. No commit, push, merge, tag, deployment, production access or production migration was part of Phase 14F. [Deployment](DEPLOYMENT.md) · [Release checks](RELEASE-CHECKLIST.md)
