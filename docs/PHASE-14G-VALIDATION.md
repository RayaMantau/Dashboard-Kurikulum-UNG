# Phase 14G — Business rule finalization, upgrade rehearsal and regression

Validation date **8 December 2026**. Status **COMPLETE for local development**. Candidate working tree `phase14g-upgrade-rehearsal-regression`. The proposed release name is `v1.4.0-monev`. Production smoke, actual hosted scheduler execution, hosting limits and cutover are Phase 14H gates.

## Business rules and implementation

The owner approved BR-14-13 through BR-14-19. The business rules register contains all 19 approved rules. The new rules cover Minor before Reconstruction, verification revocation, historical retention, archived-only handling, missing obligation links, ambiguous legacy reminders and application upload limits. [Business rules](PHASE-14-BUSINESS-RULES.md)

- **Revocation.** Active University Admin submits a dedicated CSRF-protected POST for the latest accepted attempt and a mandatory reason. The service reloads the actor and locks the Prodi before checking the cycle, attempt, acceptance, prior revocation, exact publication audit and completion evidence. A single append-only revocation shares the accepted verification's identity. Files and the original decision stay available in authorized history. The LPMPP page shows the action only for eligible evidence.
- **Publication and completion.** Both consume effective verification under the Prodi mutex. Minor without academic change completes in its verification transaction. Reconstruction requires valid Minor completion in the current cycle and then creates exactly one successor cycle and two obligations. Revocation keeps the academic approval intact while publication waits for the independently verified replacement attempt. Ordinary academic changes still follow Kaprodi review.
- **Status, audit and notifications.** The shared internal projection distinguishes `revoked` from `revision`. An auditable corrective event links scoped recipients to the report, without carrying the private reason. An existing attempt suppresses ordinary due-upload reminders. The next upload creates an independent attempt number and private paths.
- **Legacy reminders.** LPMPP opens the affected obligation from Monev or the missing-report queue, inspects the exact notification and current eligible recipient, supplies a reason with the evidence reference, and explicitly confirms match or unrelatedness. Keep the case unresolved when evidence is insufficient. The scheduler can later record the original notification as delivery evidence for a confirmed match. An unrelated source is ignored and a new delivery occurs only if ordinary conditions then pass. Original payloads and read states were verified. The composite key rejects conflicting decisions on the same source and obligation.

## Restricted operating cases

| Detection and state | Responsible role and supported procedure | Release consequence |
| --- | --- | --- |
| Archived history with no active publication. Workspace retains historical access and shows an LPMPP issue. | LPMPP records the Prodi, version IDs, SK and publication history for owner review. Authorized readers can retrieve existing records. Automatic reactivation and independent initial/update creation are prohibited. There is no in-app recovery of an active baseline from an archived-only history. | Blocks new workflow for the affected Prodi. Obtain an owner decision if production preflight finds affected Prodi. |
| Multiple unfinished versions or conflicting legacy slots. Workspace shows a conflict and blocks new creation. | LPMPP inventories the versions, their ownership, reviews and evidence. Admin Prodi may continue an existing editable version only through available scoped actions. Kaprodi follows ordinary review. Resolve the conflict through a supported, case-specific workflow if available. There is no general merge, bulk cancellation or administrative rewrite for unresolved conflicts. | Blocks starting a new version in the affected Prodi. Actual unsupported cases need owner review. |
| Submitted or approved Minor/Reconstruction proposal has an absent, wrong-scope, wrong-type or closed-cycle link. Publication is blocked. | LPMPP reviews the version, exact obligation, source, and Kaprodi history. Submitted work may return to Revision through Kaprodi's ordinary review, then Admin Prodi may link an eligible editable version and resubmit for a fresh review. The existing link action covers an unlinked editable Draft or Revision. An already approved version has no reopened-review path here. LPMPP cannot set or replace its link directly. Escalate those cases, and editable versions with an invalid existing non-null link, for an owner-approved correction procedure. | Blocks the affected version. Actual unusable cases require a release decision. |
| Existing cycle anchor is disputed, including dates or identity. Stored schedule remains visible. | LPMPP inspects SK and publication evidence, records the discrepancy for institutional review, and uses the existing exact-evidence resolution procedure only for an eligible Prodi with no established cycle. The application has no supported correction action for a persisted anchor. | Affects schedule for the Prodi. Review affected production cases before cutover. |
| Accepted verification has completion or publication evidence, or its cycle is closed. The historical decision has no revocation action. | LPMPP inspects scoped history and submits the consumed evidence, statutory records and proposed correction to the institution. Routine UI and database reassignment are prohibited. There is no in-app institutional correction workflow for consumed verification. | Blocks revocation of that decision. Escalate an actual correction need to the owner. |
| Legacy reminder lacks reliable scope, dates or mapping. Delivery is withheld. | LPMPP checks the historical register and same-Prodi recipient. Conflicting Prodi claims cannot be reconciled by the ordinary form. Escalate ambiguous scope or insufficient evidence and leave delivery withheld. | Affects that delivery and recipient. Assess the resulting coverage if production preflight finds unresolved cases. |

## Regression and security

| Check | Result |
| --- | --- |
| Full PHPUnit | **883 passed, 9,927 assertions**, up 5 tests and 103 assertions from Phase 14F. Zero failures, errors, skips, incomplete tests or warnings. |
| Focused Monev, upgrade, request forgery and isolation suites | **74 passed, 943 assertions**. Added coverage for revocation and re-verification, completion protection, corrective-notification rollback, reconciliation, and six PDFs at the application cap. Existing security and workflow expectations remained in the suite. |
| Academic and Monev journeys | Initial version, existing Revision, Regular update, both Minor outcomes, revision and resubmission, controlled revocation, Reconstruction, exact historical resolution and reminder reconciliation exercised across the full suite, engine harness and guarded browser. |
| Authorization and private files | Anonymous, inactive, role and nested ownership denials, cross-Prodi and cross-Faculty scopes, CSRF, stale and duplicate writes, publication gating, path checks, safe names and private forced downloads exercised in the suite. Browser negative revocation POST without same-origin proof or token returned 419. Public monitoring showed schedules without private reasons or report data. |
| Upload limits | Exact 60 MiB accepted through a guarded multipart HTTP request with six 10 MiB PDFs. A file one byte over 10 MiB and a seventh file returned 422. A body above the guarded 64 MiB transport limit returned 413 with the application message. Invalid PDFs and a PHP partial-upload result were rejected by the tests. The first multipart run timed out at the transport segment; the repeat passed. |
| Scheduler | Guarded console reported `0 8 * * *` for `curriculum:send-monev-reminders`. The registered timezone remains Asia/Makassar. Real engine sessions at UTC+07:00 exercised WITA date boundaries. Due, submitted, revoked, completed, closed, ambiguous, reconciled and deduplicated behavior was tested with synthetic data. |
| Chromium at 360, 1024 and 1440 px | Passed all four dashboards, Admin Prodi workspace and update confirmation, uploads and attachments, Kaprodi review, LPMPP review and revocation with a publication blocker, corrective links, revision and replacement verification, open Minor blocker, Reconstruction, historical download, reminder reconciliation, historical cycle resolution, public monitoring and 403 cross-Prodi denial. The first run stopped on an incorrect same-origin CSRF expectation. A fresh guarded browser run checked the external POST and completed all segments. |

The application checks PDF type, signatures and size, serves attachments with private caching and forced download, and limits report access by persisted scope. PDFs may still contain malicious content or exploit a recipient's PDF viewer. The validation establishes request and storage controls and document access. Malware and viewer safety remain residual risks.

## Database engine evidence

The guarded harness passed MySQL 8.0.30, MariaDB 10.11.19 using Laravel MariaDB, and MariaDB 10.11.19 using Laravel MySQL. Each ran 25 migrations on 28 InnoDB tables and finished with a disposable migration reset. All three observed two simultaneous independent waiters for each new race.

| Contention | Observed invariant on all three drivers |
| --- | --- |
| Revocation vs publication and Reconstruction rollover, both queue orders | The first writer won. A publication winner consumed the evidence exactly once. A revocation winner kept the candidate approved and prevented completion and rollover. |
| Duplicate revocation | One revocation, one audit, one rejected request. |
| Revocation vs resubmission | Revocation queued first, then one independent replacement attempt succeeded. |
| Revocation vs immediate Minor completion | Verification completed Minor and the revocation request was rejected. |
| Reminder reconciliation vs scheduled dispatch | Both transactions completed. A later normal run had exactly one eligible delivery, and the source notification payload and read state matched. |
| Conflicting reconcilers | One decision recorded, one request rejected. |

The earlier initial, update, cycle, publication, report submission/resubmission, verification, rollover, scheduled delivery and Faculty manual reminder races also ran. SQLite, MySQL and both MariaDB drivers passed exact-tag backup, old-release restore and boot, historical preservation, injected failure and repeat upgrade. [Upgrade rehearsal](PHASE-14G-UPGRADE-REHEARSAL.md)

## Dependencies, build and local integrity

Composer validation and platform requirements passed on PHP 8.3.25 with Laravel 13.44.1. The December 8 audits found no Composer advisories in the full lockfile or production PHP dependencies. npm reported one high-severity advisory in locked `ws@8.22.2`, a transitive dependency of the optional Multiplex toolchain. The affected WebSocket runtime was absent from the installed local tree and the cPanel plan promotes static output only. Treat this as a development tooling limitation for deployments using only the built static output. Authorize an update and re-audit before running an exposed Multiplex service. The lockfiles were preserved. [GHSA-37g9-w4hg-h9qr](https://github.com/advisories/GHSA-37g9-w4hg-h9qr)

Vite built production assets and its manifests, with the existing optional font-fallback advisory. The guarded asset promotion rehearsal verified all manifest references and staged failure recovery. Pint and Git whitespace checks passed.

The normal development SQLite file `database/database.sqlite` was inspected read-only with `immutable=1`. Before and after SHA-256 was `cc2157a57092c80a756d2270168dd8b681acbb652a0a8b3d6f628222fffbdccd`. The schema, all 19 table fingerprints, 35 private document hashes, six other private file hashes and two quarantine hashes matched. Integrity and FK checks passed. PHPUnit used uncached SQLite `:memory:` and isolated storage. Browser and console QA verified confined database, cache, private disk, sessions and logs. Evidence is under ignored `storage/logs/phase14g/`.

## Release handoff

Before an authorized Phase 14H cutover, verify the actual web PHP and proxy/upload chain, temporary and private disk capacity, protected cPanel entry files and the hosted scheduler. Obtain prior-release production role smoke and actual scheduled-run evidence, plus an owner decision for unsupported legacy production cases. Use the staged static asset allowlist and the matched backup procedure. [Deployment](DEPLOYMENT.md) · [Release checklist](RELEASE-CHECKLIST.md)
