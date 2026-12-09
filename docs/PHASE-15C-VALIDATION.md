# Phase 15C — Document Classification & Repository

**Status: COMPLETE for authorized intermediate local development.** Phase 15B is the upgrade baseline. Production access, migration and deployment require separate authorization for a combined candidate.

## Approved rules and implementation

Phase 15C applies BR-15-05 through BR-15-10. Ordinary curriculum PDFs can be classified during academic preparation, and public delivery requires publication and eligible organizational scope. SK and Monev evidence are internal. Eligible public history and generic locked SK metadata remain available. All 19 Phase 14 rules and all 12 Phase 15 rules remain in force. The visibility feature leaves academic and Monev workflow gates intact, including copied-file confirmation, independent cycles, verification and revocation, reconstruction rollover, reminders, and audit evidence. The external curriculum URL remains stored and the existing readiness contract remains in force.

### Visibility and upgrade

Migration `2026_12_09_140034_add_visibility_to_documents_table` adds the nullable enum `documents.visibility` and a nonunique path index. New ordinary uploads default to explicit `internal`. The form offers `public` with the publication condition. `legacy_public` records compatibility. A null ordinary value means internal access with classification review required. Public access additionally requires ordinary type, active Faculty and Prodi, an eligible academic status, an owned and unshared path, and exact nested ownership for delivery. Existing SK records receive `internal`. SK type prevents public delivery regardless of stored visibility. Monev files remain under their attempt and obligation policies.

The deterministic backfill evaluates existing null rows only. It sets an ordinary row to `legacy_public` when all of the following hold:

- Its curriculum, Prodi and Faculty resolve, and both units are active.
- The curriculum is Published, or Archived with a recorded `published_at`.
- Its path matches the Phase 15B private download path contract exactly. That means `curricula/{curriculum ID}/documents/`, 36 lowercase hex-or-hyphen characters, and `.pdf`.
- No other document row shares its path.

The migration uses stored eligibility evidence. It performs no storage reads or writes. For an eligible metadata row whose bytes are missing, listing metadata can remain visible, the homepage omits the unavailable action, and the download returns 404. Before a combined release, inventory missing or unreadable files and review the effect of any restoration on legacy public compatibility. Archive rows without a publication timestamp, inactive units, ambiguous paths and unfinished curricula remain restricted. The prior route accepted Archived status alone, so archives without recorded publication evidence are a specific review case.

The migration leaves IDs, paths, timestamps, academic data, notifications, reviews, audit rows and Monev evidence intact. It checks for existing DDL before reapplying the transactional backfill. The down migration removes the visibility column and added index. Rolling back after new classification activity loses those choices, and restoring the Phase 15B application restores the broader Phase 15B authorization predicate. The combined release needs a matched database and storage recovery point and a reviewed procedure for withholding document routes during recovery.

### Admin Prodi, history and cloning

Kelola Dokumen offers a visibility form and explicit PDF replacement for an owned ordinary document in Draft or Revision. The upload and replacement use the existing validated PDF and 10 MiB limits. Replacement creates a new private path and record with the selected visibility, then retires the former editable record in the same transaction. Rollback cleans new bytes, and old bytes are cleaned after commit. A post-commit cleanup failure for an old replacement file is logged and leaves the new row and bytes usable. The old path becomes inaccessible through application routes once its record is retired. Classification changes are audited. Phase 15C exposes no visibility choice for SK or Monev.

A copied PDF gets an independent destination path. Explicit public or internal intent is carried forward. Compatibility or unresolved visibility becomes unresolved on the copy, which remains private until it has permission and is on an eligible version. Source classifications and files, the SK exclusion, copying rollback and the existing submission confirmation remain intact. Cloning rejects a source path shared with another document.

Historical content and metadata are immutable through the ordinary editor. Admin Prodi can resolve an ambiguous file in editable academic work. Published or archived exceptions stay restricted and require LPMPP review and owner approval of an institutional procedure. A subsequent editable version is available through the normal workflow where its eligibility rules permit it.

For emergency withdrawal, a separately approved workflow should record a deny decision against the immutable document ID and path, with actor, reason, timestamp and independent approval. Denial would apply across repository queries, detail links, download requests and any future viewer. Keep the original academic record and an append-only audit trail, and require a reviewed reinstatement decision. This is a proposal for the combined release, with no emergency override in the current application.

### Repositories and role scope

Public navigation contains Beranda, Mata Kuliah and Repositori Dokumen. Masuk stays separate. Both navigation layouts use the same active state. Existing direct Faculty, Prodi, Monitoring and history routes remain available. The homepage retains its six columns, filters, pagination and persisted Monev dates. It chooses the highest eligible document ID with available bytes. Public curriculum detail and public monitoring counts use the same authorization query.

The public repository applies ordinary PDF and locked SK predicates before filtering, counting and paging. The GET form supports Faculty, Prodi, type, active/history, improvement year and bounded search. Faculty and Prodi options derive from the authorized unfiltered dataset. Invalid IDs and invalid pairings return 422. Ordering is by descending improvement year, version and document ID. Pages contain 15 rows and preserve validated filters. Search matches authorized titles and public academic context. The locked projection substitutes the generic title before search or rendering. An SK card contains public Faculty, Prodi, version, improvement year and a lock indicator. Login is the ordinary same-origin login without an SK-specific continuation. Original SK titles, filenames, storage paths, uploader details and download URLs are excluded.

| Actor | Curriculum repository access |
| --- | --- |
| Anonymous | Eligible ordinary PDFs and generic locked SK metadata. |
| Active Admin Prodi | Own Program Studi. Can edit ordinary visibility and replace ordinary PDFs only in Draft or Revision. |
| Active Kaprodi | Submitted, Published and Archived within the assigned Program Studi. The legacy review route separately requires Submitted. |
| Active Faculty Admin | Published and Archived for active units within the assigned active Faculty. Read-only. |
| Active University Admin / LPMPP | University-wide curriculum document reads and existing publication authority. Document editing stays in academic preparation. |

Internal listing scopes rows before search, count and paging. Monev primary and supporting files remain in the existing report, verification and historical detail workflows. There is no second master document table.

### Content route inventory

| Content route | Authorized delivery |
| --- | --- |
| `study-programs.curricula.documents.download` | `DocumentService::downloadForPublic` checks the same eligibility query as the public repository and verifies nested Prodi, curriculum and document ownership. |
| `internal.documents.download` | `DocumentService::downloadForRepository` checks the same scoped predicate as the internal repository and requires exact curriculum ownership. |
| `admin.curricula.documents.download` | Active authorized Admin Prodi and matching own curriculum and document. |
| `kaprodi.submissions.documents.download` | Active own-Prodi Kaprodi, Submitted curriculum and matching document. |
| `university-admin.publications.documents.download` | Active University Admin with curriculum read permission and exact document ownership. |
| `internal.monev-reports.download` | Existing scoped Monev policy, exact program/obligation/attempt/file chain and existing private evidence path validation. |

Each attachment route is registered for GET and HEAD. Curriculum attachments sanitize the filename, read from the private disk, use PDF attachment, nosniff and private no-store headers, and treat missing or invalid storage as 404. HEAD checks the object and has no response body. Curriculum attachments advertise `Accept-Ranges: none`. An authorized Range request can receive the full 200 attachment. The same authorization runs before any content is read. Monev retains its existing authorized streamed attachment contract. No filesystem path or range value from the caller selects a private file.

### Concurrency and query behavior

Ordinary document writers use a shared account lock before the Study Program mutex, with curriculum and document rows locked after the program. This protects against role changes while allowing publication notification foreign-key checks to share the account lock. Submission follows the same program ordering. Publication and cloning retain their prior program-based serialization. During the first actual contention run, a document writer held an exclusive recipient lock while awaiting the Study Program mutex and caused a deadlock during notification insertion. The shared account lock resolved the conflict on all three engine configurations.

On synthetic fixtures with 16 matching PDFs and hidden rows, each guarded driver executed four repository queries for a filtered page and nine homepage queries. The SQLite test verifies consistent query counts when matching and internal rows increase. The indexed path check protects against aliases, including an ordinary record pointing to an SK path. SQL handles repository pagination and counts. The repository opens no file streams, and the homepage checks existence only for eligible candidates. The measurement covers the synthetic fixture size.

## Validation evidence

| Validation | Final result |
| --- | --- |
| Focused PHPUnit | 413 tests and 5,529 assertions, covering documents, repositories, workflows, Phase 14 Monev, Phase 15B public paths, authorization, release upgrade and isolation. |
| Full PHPUnit | 896 tests and 10,260 assertions. Zero failures, errors, warnings, skips or incomplete tests. The Phase 15B baseline was 886 tests and 9,994 assertions. |
| SQLite | Phase 15B upgrade, rollback, interruption and retry passed. The guarded candidate contains 26 migrations and 28 application tables. Integrity and foreign-key checks passed. The query plan uses the path index for the correlated alias lookup. |
| MySQL 8.0.30, Laravel mysql | Upgrade, invalid enum rejection, injected backfill failure, partial DDL retry, rollback, replay and all three contention scenarios passed. |
| MariaDB 10.11.19, Laravel mariadb and mysql | Both driver configurations passed the same upgrade, enum, recovery, rollback, replay and contention checks. |
| Browser | The final guarded replay passed at 360, 1024 and 1440 px, with JS-independent GET filtering and a separate full classification-to-publication workflow. |
| Build and formatting | Vite production build, Laravel Pint and Git whitespace checks passed. Vite reported the existing optional Fontaine fallback advisory. |
| Development SQLite | Before and after SHA-256 matched at `cc2157a57092c80a756d2270168dd8b681acbb652a0a8b3d6f628222fffbdccd`. The schema and all 19 table fingerprints matched. |
| Private storage and quarantine | Before and after inventory and hashes matched for 35 private documents, six other private files and two quarantine files. |

PHP 8.3.25, Laravel 13.44.1 and PHPUnit 12.5.36 were used. The testing-best-practices skill was unavailable, so coverage follows existing project PHPUnit conventions. The first PHPUnit passes identified changed navigation and public-visibility fixture expectations, an internal filter view error, and a Windows mixed-path test harness problem. The final runs used native storage paths and the existing uncached in-memory guard.

The browser harness ran against synthetic SQLite and private storage through the existing guarded router and console. The first browser run stopped at 360 px on a selector that read the hidden drawer label as rendered text. The retry corrected the selector. The final run passed at 360, 1024 and 1440 px, covered filters, reset, history, pagination, full PDF attachment, HEAD, Range denial, public Monev absence, locked SK denial, authorized internal scope, access selection and horizontal overflow. It also verified server-rendered filtering with portal JavaScript blocked and exercised classification, submission, review approval and publication through the browser. The explicitly public PDF became eligible while the internal file remained denied after publication.

Engine startup retries addressed a harness prefix error, an occupied loopback port, and cache variables inherited by child workers. The contention retry after the account-lock change observed the competing transaction waiting in the SQL process list before finishing each of classification versus submission, replacement versus publication, and replacement versus cloning. Each contender was denied after reading the resulting locked state. The previous Phase 14G migration, recovery and contention runs remain historical evidence. [Phase 14G validation](PHASE-14G-VALIDATION.md)

Development isolation used the existing PHPUnit guard, SQLite in-memory, isolated storage and logs, guarded browser SQLite and verified disposable loopback database servers. The normal SQLite file was opened read-only with `immutable=1` for fingerprints. Evidence is stored in ignored `storage/logs/phase15c/`.

## Changed files and Git status

The working tree is on `phase15c-document-classification-repository`, based on `cbb272b`, with 35 modified tracked files and 10 new files. The changes cover document policy, controllers, validation requests, migration, services, routes, public and internal Blade layouts, repository screens, document management screens, portal CSS, and feature coverage. Canonical updates cover PRD, User Flow, Permissions, Database, Sitemap, UI Spec, Technical Spec, Development Plan, Deployment, Release Checklist and the Phase 15 Implementation Plan. No changes were committed, pushed, merged, tagged or deployed.

## Phase 15D and release gates

Phase 15D needs explicit authorization. Use the Phase 15C public academic and scope predicates as foundations, and bind future optional RPS to its curriculum-specific assignment with independent file ownership. RPS persistence and the integrated viewer remain deferred. Before the combined release, resolve historical exceptions with LPMPP, decide emergency restriction governance, review matched recovery and hosting checks in Phase 14H, and revalidate the previously reported npm Multiplex `ws@8.22.2` advisory in Phase 15G. Phase 15C is a local intermediate snapshot.

[Phase 15 rules](PHASE-15-BUSINESS-RULES.md) · [Phase 15 implementation plan](PHASE-15-IMPLEMENTATION-PLAN.md)
