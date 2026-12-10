# Curriculum Workflow Rules

## Phase 12C - Manual reminder contract

Shared readiness determines Draft incomplete/ready; Revision always revision_pending.
Missing means no Curriculum records; archive-only is not missing. Locked statuses
ineligible. Manual reminders never change workflow and never reuse Monev types.
AuditLog is one immutable dispatch ledger entry; notification per eligible recipient.
Rolling24h per Prodi + nullable Curriculum + type, across senders/read state/content.
Lock/reload actor, Faculty, Prodi, recipients, exact Curriculum; audit+notifications
one transaction. No new writer may bypass FacultyReminderService mutex/cooldown.


## Phase 12B - Faculty Curriculum Completeness Monitoring

Faculty monitoring reuses CurriculumSubmissionService::readiness (four required
groups; all applicable), separate from authorization/status transitions. Batch
withReadiness is for read-only evaluation; mutations re-read locked records.
Percentage is rounded passed groups / 4 * 100, not an academic score. Never add
SKS sum equality or fixed degree/semester requirements through monitoring.
All pending versions plus current published contribute to Prodi flags; archives
are fallback only when neither exists. Manual reminders follow the Phase 12C contract above.


## Lifecycle

A curriculum follows:

draft
→ submitted
→ approved
→ published
→ archived

Revision flow:

submitted
→ revision
→ submitted

## Draft

Admin Prodi can create and edit draft curriculum.

## Submit

A curriculum may be submitted only when required data is complete.

Minimum validation:

- Curriculum information is complete.
- Semester numbers are exactly 1..curriculum.total_semesters before submission.
- At least one course exists.
- Curriculum total_sks must be greater than zero. Equality with attachment/semester
  sums remains deferred; Phase 7F must not add a new consistency requirement.
- At least one curriculum Document and a ratification_decree (SK) record exist.
  Required ratified_at and a safe HTTP/HTTPS external_document_url must be present.
  Readiness checks database records, not physical storage (approved monitoring revision).

Phase 7F readiness UI and submission validation share
CurriculumSubmissionService::readiness(). Metadata requirements remain nonblank
name, nonzero Tahun Perbaikan, valid Tahun Berlaku, positive total_sks and total_semesters. No
description requirement. POST must recheck fresh locked state, regardless of GET
readiness. Submission produces one audit and notifications to active same-program
Kaprodi; it does not create a CurriculumReview row. Existing history is preserved.

## Review

Kaprodi can:

- Approve
- Request revision

Revision must include a note explaining the required changes.

Review mutations must lock and reload the actor, then Study Program, then Curriculum,
inside the transaction before checking role/scope/activity and submitted status.
Never authorize the final mutation using only a caller's stale model instance.
Review, status, audit and notifications remain one database transaction.
Approve ends at approved; it must not publish or archive another curriculum.
The Kaprodi review surface uses kaprodi.submissions.* and snapshot course identity.
Revision form notes are required strings up to 10,000 characters; the service
also rejects whitespace-only notes. Private review downloads reuse DocumentService
and require both submitted own-program Curriculum and matching Document ownership.

## Publication

Only an approved curriculum may be published.

Publishing must:

1. Archive the previous published curriculum for the same study program.
2. Publish the selected curriculum.
3. Record publication time.
4. Record the responsible user.
5. Create appropriate audit log entries.
6. Create appropriate notifications.

These operations should be handled transactionally.

Phase 7H publication uses CurriculumPublicationService::publish(User, Curriculum).
Lock/reload active University Admin actor, then lock the target StudyProgram as the common publication mutex,
then lock target and current published Curricula in deterministic ID order.
Recheck fresh target ownership and approved status before mutation. Parent locking
also covers an empty published set and different University Admin actors in the same Prodi.
Archive all previous published rows in that Prodi, preserving historical published_at;
publish target with published_at and clear its archived_at. Keep audit/notifications
in the same transaction. Do not modify children, snapshots, documents or review history.
GET confirmation is only a preview; never trust client previous-publication IDs.
Phase 12A replaces Kaprodi publication routes with university-admin.publications.*.
Approval and publication must recheck CurriculumSubmissionService::readiness().
Approval notifies active University Admins; publication notifies active same-Prodi
Admin Prodi and Kaprodi. Historical actors and snapshots must not be rewritten.

## Archived Curriculum

Phase 7I history is a read-only projection, never a workflow writer. Match exact
Curriculum entity_type and entity_id plus an explicit lifecycle action allowlist.
Preserve repeated submissions/reviews; do not infer missing events from current
status or timestamps. AuditLog and CurriculumReview have no reliable event FK,
so show review notes separately rather than guessing matches. Actor name/role are
current user data, not historical snapshots. Never expose raw audit JSON, paths,
IP/user-agent or credentials. Scope uses existing view Policy plus valid assignment.

Archived curricula must remain available as historical records.

Do not convert archived curriculum back to draft.

Do not directly publish an archived curriculum.

Create a new curriculum version when a new curriculum is required.
