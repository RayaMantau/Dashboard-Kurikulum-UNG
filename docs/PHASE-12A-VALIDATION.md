# Phase 12A - Database safety, demo data, and validation

## Incident and preservation

The initial Phase 12A test run loaded an existing Laravel config cache. PHPUnit's
environment overrides did not replace the effective cached database configuration.
RefreshDatabase ran before database isolation was checked, touching development
SQLite. The affected file is `C:\laragon\www\Dashboard-Kurikulum-UNG\database\database.sqlite`.
Its core application tables were subsequently empty. The original data was dummy
and no pre-incident backup is known. This restoration creates representative data;
it does not recover the original records or claim they were preserved.

Pre-restoration backup (private, Git ignored):
`storage/app/private/incident-backups/20261126T213508Z-62a26c00/`.
`incident.sqlite` preserves the current raw file; `consistent.sqlite` is a SQLite
online backup with integrity_check=ok. `manifest.json` records source and hashes.
No WAL, SHM or journal files were present. Restore the consistent snapshot alone;
do not combine it with sidecars from another time. No production/hosting DB was used.

## Fail-fast testing

`tests/TestCase.php` checks immediately after LoadConfiguration and before providers,
RefreshDatabase, migrations or test queries. It rejects config cache, non-testing
environments, non-SQLite defaults, persistent database paths, unsafe URL overrides,
and read/write connection overrides. It uses Laravel's ConfigurationUrlParser to
inspect effective configuration without opening PDO. Only the SQLite in-memory
connection is exposed to the default suite; no other test DB is currently supported.

`TestDatabaseIsolationTest` starts subprocess probes with disposable sentinel
SQLite files. It verifies that unsafe configuration never reaches RefreshDatabase
and that the sentinel file/data fingerprint is unchanged. Tests do not point at
the real development DB. Run `php artisan config:clear` before the suite.

## Demo provisioning

Only local/testing environments are allowed. No truncate, delete, or migrate:fresh.
Back up first, check environment/DB path, then run:

```sh
php artisan db:seed --class=DashboardKurikulumSeeder --no-interaction
```

DatabaseSeeder delegates to the same seeder. No extra Test User is created.
A successful dataset is marked by a `demo.seeded` audit event with a versioned
key. Subsequent runs are no-ops and retain manual edits. Collisions with reserved
faculty/program/account identities abort without overwriting non-demo data.
The dataset is created in one DB transaction. Existing DocumentService rollback
cleanup handles newly created private PDFs. DB/filesystem are not one atomic store;
filesystem cleanup failures remain logged operational issues as in normal uploads.
Rerun does not repair missing files or re-create manually deleted demo records.

### Local-only accounts

All passwords: `password` (existing demo convention; never use in production).

| Role | Email |
|---|---|
| Admin Universitas | admin.universitas@example.test |
| Admin Fakultas Teknik | admin.fakultas@example.test |
| Admin Fakultas Ekonomi | admin.fakultas.ekonomi@example.test |
| Admin Prodi Teknik Sipil | admin.prodi@example.test |
| Kaprodi Teknik Sipil | kaprodi@example.test |
| Admin Prodi lainnya | admin.prodi.{code}@example.test |
| Kaprodi lainnya | kaprodi.{code}@example.test |

Codes: `si` Sistem Informasi, `ti` Teknik Informatika, `te` Teknik Elektro,
`tin` Teknik Industri, `mn` Manajemen, `ak` Akuntansi.

### Scenarios

- Teknik Sipil: archived predecessor, published Minor (+3 years), revision with notes,
  approved waiting for University Admin publication.
- Sistem Informasi: published Reconstruction (+5 years).
- Teknik Informatika: published upcoming (+1 year).
- Teknik Elektro: complete draft, not submitted.
- Teknik Industri: no curriculum.
- Manajemen: incomplete draft (metadata/SK present, structure/curriculum document absent).
- Akuntansi: submitted, waiting for Kaprodi review.

Ratification dates are relative to the local Asia/Makassar date at first seeding.
Eight complete versions each have 8 semesters, 144 SKS, matching attachment and
semester sums, and snapshot course identity. The demo course plan is illustrative,
not an official UNG curriculum. PDFs are valid single-page DATA SIMULASI files
with no signature or confidential information. SK stays private. External URLs
use example.test intentionally; they do not represent real hosted documents.

Approval/publication/revision/submission use existing services, so review records,
audit actors and notification recipients follow Phase 12A. Only University Admin
publishes. Reminder service creates the current Minor/Reconstruction notifications.
No historical dates or old publication actors are overwritten.

## Validation evidence

- Targeted isolation/demo/readiness/workflow tests: 27 passed, 444 assertions.
- Snapshot/demo/readiness/isolation follow-up: 20 passed, 1,075 assertions.
- Publication/UI regression after the final mobile spacing adjustment: 45 passed,
  482 assertions.
- Full suite before restoration and again after restoration: 739 passed,
  8,024 assertions in each run.
- Laravel Pint and frontend production build passed (Node 24.22.3). Vite reports
  the existing optional fontaine fallback warning; no dependency was added.
- Development DB SHA-256 before/after tests:
  `8f58e679e804b345ec875ad99a6d8dcc27fb9210de6020baf0ba703aa7cf5644`.
  Every table's row fingerprint and all private-document file hashes also matched.
  Counts alone were not used as proof of isolation.

Restored records: 2 faculties, 7 study programs, 17 users, 9 curricula, 64 semesters,
225 master courses, 360 curriculum-course snapshots, 6 reviews, 45 audit entries,
30 notifications, 8 curriculum PDFs and 9 SK PDFs. Curriculum statuses: draft 2,
submitted 1, revision 1, approved 1, published 3, archived 1. Existing unreferenced
private files were preserved; the document counts describe database attachments.

Actual headless Chrome QA used a separate private SQLite copy. Login, Admin Prodi
revision notes, recipient notifications, Kaprodi approval, University Admin queue
and publication, faculty scope, public monitoring and document downloads passed.
Anonymous SK download returned 404; authorized SK and public curriculum PDF
downloads succeeded. The downloaded PDF was also parsed by pdftotext, confirming
readable DATA SIMULASI content.

Revision notes, review controls, publication queue and detail were checked at
1440x900, 768x1024 and 390x844. No document-level horizontal overflow was found;
wide tables retain their own horizontal scroll. Long notes have bounded height
and keyboard scrolling was verified. Publication confirmation/button spacing
was adjusted using existing form classes after mobile inspection.

The QA copy and screenshots remain private, untracked, and are not deployment
assets. Browser mutations did not run against the development database.
Production/MySQL concurrency and load testing were not performed. The unavailable
testing-best-practices skill was replaced with existing PHPUnit conventions as
authorized. No production DB, migrations, commits, pushes or merges were involved.
